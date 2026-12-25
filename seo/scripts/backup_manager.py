"""Менеджер полных резервных копий (.zip), расписания и облачной выгрузки DSH.

Поддерживает:
- Горячий снимок SQLite (`sqlite3.Connection.backup()`) без блокировки WAL.
- Упаковку `seo.db`, `seo/data/standards/`, `config/`, `articles/`, `сами статьи/` и `manifest.json`.
- Изоляцию секретов (`.env` / `api-keys.local.yaml` только при `include_secrets=True`).
- Хранение в `backups/` + `backups/index.json` + таблицу `backups` в `seo.db`.
- Ротацию (`keep_last_n`, `max_days`) с синхронным удалением с диска и из БД.
- Облачную выгрузку на Яндекс.Диск (WebDAV PUT) и Google Drive / произвольный Webhook (POST).
"""
from __future__ import annotations

import base64
import hashlib
import json
import os
import re
import sqlite3
import tempfile
import urllib.error
import urllib.request
import zipfile
from datetime import datetime, timedelta
from pathlib import Path
from typing import Any

from db import DB_PATH, get_connection

PROJECT_ROOT = Path(__file__).resolve().parents[2]
BACKUPS_DIR = PROJECT_ROOT / "backups"
BACKUP_INDEX_PATH = BACKUPS_DIR / "index.json"
BACKUP_CONFIG_PATH = PROJECT_ROOT / "seo" / "data" / "backup_config.json"

DEFAULT_CONFIG: dict[str, Any] = {
    "schedule_mode": "off",       # off | daily | weekly
    "schedule_time": "03:00",     # HH:MM
    "schedule_weekday": 0,        # 0=Пн .. 6=Вс
    "keep_last_n": 10,
    "max_days": 14,
    "default_includes": ["db", "standards", "config", "articles"],
    "cloud_provider": "none",     # none | yandex_webdav | gdrive_webhook | custom_webhook
    "cloud_url": "",
    "cloud_auto_upload": False,
    "last_run_at": "",
    "last_status": "",
    "last_error": "",
}


def _read_dsh_env() -> dict[str, str]:
    env_map: dict[str, str] = {}
    env_file = Path.home() / ".dsh" / ".env"
    if env_file.exists():
        for line in env_file.read_text(encoding="utf-8", errors="replace").splitlines():
            s = line.strip()
            if not s or s.startswith("#") or "=" not in s:
                continue
            k, v = s.split("=", 1)
            env_map[k.strip()] = v.strip().strip('"').strip("'")
    return env_map


def _get_secret(name: str) -> str:
    val = (os.getenv(name) or "").strip()
    if val:
        return val
    return _read_dsh_env().get(name, "")


def load_backup_config() -> dict[str, Any]:
    cfg = dict(DEFAULT_CONFIG)
    if BACKUP_CONFIG_PATH.exists():
        try:
            raw = json.loads(BACKUP_CONFIG_PATH.read_text(encoding="utf-8"))
            if isinstance(raw, dict):
                cfg.update(raw)
        except Exception:
            pass
    cfg["has_webdav_credentials"] = bool(_get_secret("BACKUP_WEBDAV_USER") and _get_secret("BACKUP_WEBDAV_PASS"))
    cfg["has_webhook_token"] = bool(_get_secret("BACKUP_WEBHOOK_TOKEN"))
    return cfg


def save_backup_config(patch: dict[str, Any]) -> dict[str, Any]:
    cfg = load_backup_config()
    allowed_modes = {"off", "daily", "weekly"}
    allowed_providers = {"none", "yandex_webdav", "gdrive_webhook", "custom_webhook"}

    if "schedule_mode" in patch and patch["schedule_mode"] in allowed_modes:
        cfg["schedule_mode"] = patch["schedule_mode"]
    if "schedule_time" in patch:
        t = str(patch["schedule_time"] or "").strip()
        if re.match(r"^\d{2}:\d{2}$", t):
            hh, mm = int(t[:2]), int(t[3:])
            if 0 <= hh <= 23 and 0 <= mm <= 59:
                cfg["schedule_time"] = t
    if "schedule_weekday" in patch:
        try:
            wd = int(patch["schedule_weekday"])
            if 0 <= wd <= 6:
                cfg["schedule_weekday"] = wd
        except Exception:
            pass
    if "keep_last_n" in patch:
        try:
            cfg["keep_last_n"] = max(1, min(100, int(patch["keep_last_n"])))
        except Exception:
            pass
    if "max_days" in patch:
        try:
            cfg["max_days"] = max(1, min(365, int(patch["max_days"])))
        except Exception:
            pass
    if "default_includes" in patch and isinstance(patch["default_includes"], list):
        cfg["default_includes"] = [x for x in patch["default_includes"] if x in ("db", "standards", "config", "articles")]
    if "cloud_provider" in patch and patch["cloud_provider"] in allowed_providers:
        cfg["cloud_provider"] = patch["cloud_provider"]
    if "cloud_url" in patch:
        u = str(patch["cloud_url"] or "").strip()
        if not u or u.startswith(("http://", "https://")):
            cfg["cloud_url"] = u
    if "cloud_auto_upload" in patch:
        cfg["cloud_auto_upload"] = bool(patch["cloud_auto_upload"])

    for k in ("last_run_at", "last_status", "last_error"):
        if k in patch:
            cfg[k] = str(patch[k] or "")

    to_write = {k: v for k, v in cfg.items() if k not in ("has_webdav_credentials", "has_webhook_token")}
    BACKUP_CONFIG_PATH.parent.mkdir(parents=True, exist_ok=True)
    BACKUP_CONFIG_PATH.write_text(json.dumps(to_write, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    return load_backup_config()


def _sha256_file(path: Path) -> str:
    h = hashlib.sha256()
    with path.open("rb") as f:
        for chunk in iter(lambda: f.read(65536), b""):
            h.update(chunk)
    return h.hexdigest()


def _write_index_json(records: list[dict[str, Any]]) -> None:
    BACKUPS_DIR.mkdir(parents=True, exist_ok=True)
    BACKUP_INDEX_PATH.write_text(json.dumps(records, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")


def _sync_index_from_db() -> None:
    try:
        with get_connection() as conn:
            rows = conn.execute("SELECT * FROM backups ORDER BY id DESC LIMIT 100").fetchall()
        _write_index_json([dict(r) for r in rows])
    except Exception:
        pass


def create_full_backup(
    includes: list[str] | None = None,
    include_secrets: bool = False,
    mode: str = "manual",
    upload_to_cloud: bool = False,
) -> dict[str, Any]:
    """Создаёт полный .zip архив проекта и регистрирует его в БД и index.json."""
    cfg = load_backup_config()
    inc = includes if includes is not None else list(cfg.get("default_includes") or ["db", "standards", "config", "articles"])
    inc_set = {x for x in inc if x in ("db", "standards", "config", "articles")}
    if not inc_set:
        inc_set = {"db"}

    BACKUPS_DIR.mkdir(parents=True, exist_ok=True)
    now = datetime.now()
    stamp = now.strftime("%Y-%m-%d_%H-%M-%S")
    safe_mode = re.sub(r"[^a-z0-9_]+", "", mode.lower()) or "manual"
    filename = f"dsh_backup_{stamp}_{safe_mode}.zip"
    zip_path = BACKUPS_DIR / filename

    records_count = 0
    manifest_files: list[dict[str, Any]] = []

    with tempfile.TemporaryDirectory() as tmp_dir:
        tmp_path = Path(tmp_dir)
        with zipfile.ZipFile(zip_path, "w", compression=zipfile.ZIP_DEFLATED) as zf:
            if "db" in inc_set and DB_PATH.exists():
                snap_db = tmp_path / "seo.db"
                src = sqlite3.connect(str(DB_PATH))
                dst = sqlite3.connect(str(snap_db))
                try:
                    src.backup(dst)
                    records_count = src.execute("SELECT COUNT(*) FROM topics").fetchone()[0]
                finally:
                    dst.close()
                    src.close()
                zf.write(snap_db, "db/seo.db")
                manifest_files.append({"arcname": "db/seo.db", "size": snap_db.stat().st_size, "sha256": _sha256_file(snap_db)})

            def _add_dir(src_dir: Path, arc_prefix: str, skip_secrets: bool = True) -> None:
                if not src_dir.exists():
                    return
                for p in sorted(src_dir.rglob("*")):
                    if not p.is_file():
                        continue
                    name_low = p.name.lower()
                    if skip_secrets and (name_low == "api-keys.local.yaml" or name_low.endswith(".local.yaml") or name_low.endswith(".key")):
                        continue
                    arc = f"{arc_prefix}/{p.relative_to(src_dir).as_posix()}"
                    zf.write(p, arc)
                    manifest_files.append({"arcname": arc, "size": p.stat().st_size, "sha256": _sha256_file(p)})

            if "standards" in inc_set:
                _add_dir(PROJECT_ROOT / "seo" / "data" / "standards", "standards", skip_secrets=False)
            if "config" in inc_set:
                _add_dir(PROJECT_ROOT / "config", "config", skip_secrets=not include_secrets)
            if "articles" in inc_set:
                _add_dir(PROJECT_ROOT / "articles", "articles", skip_secrets=False)
                _add_dir(PROJECT_ROOT / "сами статьи", "сами статьи", skip_secrets=False)

            env_ex = PROJECT_ROOT / ".env.example"
            if env_ex.exists():
                zf.write(env_ex, ".env.example")
                manifest_files.append({"arcname": ".env.example", "size": env_ex.stat().st_size, "sha256": _sha256_file(env_ex)})
            if include_secrets:
                env_real = PROJECT_ROOT / ".env"
                if env_real.exists():
                    zf.write(env_real, ".env")
                    manifest_files.append({"arcname": ".env", "size": env_real.stat().st_size, "sha256": _sha256_file(env_real)})

            manifest = {
                "schema_version": "1.0",
                "created_at": now.isoformat(timespec="seconds"),
                "mode": safe_mode,
                "includes": sorted(inc_set),
                "contains_secrets": bool(include_secrets),
                "records_count": records_count,
                "files_count": len(manifest_files),
                "files": manifest_files,
            }
            zf.writestr("manifest.json", json.dumps(manifest, ensure_ascii=False, indent=2))

    size_bytes = zip_path.stat().st_size
    archive_sha256 = _sha256_file(zip_path)
    created_at = now.strftime("%Y-%m-%d %H:%M:%S")
    inc_json = json.dumps(sorted(inc_set), ensure_ascii=False)

    with get_connection() as conn:
        cur = conn.execute(
            """
            INSERT INTO backups (
                filename, filepath, size_bytes, records_count, created_at,
                format, sha256, mode, includes_json, contains_secrets, status, cloud_status, cloud_url, error_text
            ) VALUES (?, ?, ?, ?, ?, 'zip', ?, ?, ?, ?, 'ready', 'local', '', '')
            """,
            (
                filename,
                str(zip_path),
                size_bytes,
                records_count,
                created_at,
                archive_sha256,
                safe_mode,
                inc_json,
                1 if include_secrets else 0,
            ),
        )
        backup_id = cur.lastrowid
        conn.commit()

    apply_rotation(keep_last_n=int(cfg.get("keep_last_n", 10)), max_days=int(cfg.get("max_days", 14)))
    _sync_index_from_db()

    result: dict[str, Any] = {
        "id": backup_id,
        "filename": filename,
        "filepath": str(zip_path),
        "size_bytes": size_bytes,
        "records_count": records_count,
        "sha256": archive_sha256,
        "mode": safe_mode,
        "includes": sorted(inc_set),
        "contains_secrets": bool(include_secrets),
        "cloud_status": "local",
        "created_at": created_at,
    }

    if upload_to_cloud and cfg.get("cloud_provider", "none") != "none" and cfg.get("cloud_url"):
        up_res = upload_backup_to_cloud(backup_id)
        result["cloud_upload"] = up_res
        result["cloud_status"] = up_res.get("cloud_status", "error")

    return result


def list_backups(limit: int = 50) -> list[dict[str, Any]]:
    rows: list[dict[str, Any]] = []
    try:
        with get_connection() as conn:
            db_rows = conn.execute("SELECT * FROM backups ORDER BY id DESC LIMIT ?", (limit,)).fetchall()
        for r in db_rows:
            d = dict(r)
            fp = Path(d.get("filepath") or "")
            d["exists_on_disk"] = fp.exists()
            if not d["exists_on_disk"] and d.get("status") != "missing":
                d["status"] = "missing"
            rows.append(d)
    except Exception:
        if BACKUP_INDEX_PATH.exists():
            rows = json.loads(BACKUP_INDEX_PATH.read_text(encoding="utf-8"))
    return rows


def get_backup_record(backup_id: int) -> dict[str, Any] | None:
    with get_connection() as conn:
        row = conn.execute("SELECT * FROM backups WHERE id = ?", (backup_id,)).fetchone()
    if not row:
        return None
    d = dict(row)
    fp = Path(d.get("filepath") or "")
    d["exists_on_disk"] = fp.exists()
    return d


def delete_backup(backup_id: int) -> bool:
    rec = get_backup_record(backup_id)
    if not rec:
        return False
    fp = Path(rec.get("filepath") or "").resolve()
    try:
        if fp.exists() and BACKUPS_DIR.resolve() in fp.parents:
            fp.unlink(missing_ok=True)
        elif fp.exists() and fp.parent.name == "_backup":
            fp.unlink(missing_ok=True)
    except Exception:
        pass
    with get_connection() as conn:
        conn.execute("DELETE FROM backups WHERE id = ?", (backup_id,))
        conn.commit()
    _sync_index_from_db()
    return True


def apply_rotation(keep_last_n: int = 10, max_days: int = 14) -> int:
    deleted = 0
    now = datetime.now()
    with get_connection() as conn:
        rows = conn.execute("SELECT id, filepath, created_at FROM backups ORDER BY id DESC").fetchall()
        for idx, r in enumerate(rows):
            fp = Path(r["filepath"] or "")
            should_del = idx >= keep_last_n
            if not should_del and r["created_at"]:
                try:
                    dt = datetime.fromisoformat(str(r["created_at"]).replace(" ", "T"))
                    if (now - dt) > timedelta(days=max_days):
                        should_del = True
                except Exception:
                    pass
            if should_del:
                try:
                    if fp.exists() and (BACKUPS_DIR.resolve() in fp.resolve().parents or fp.parent.name == "_backup"):
                        fp.unlink(missing_ok=True)
                except Exception:
                    pass
                conn.execute("DELETE FROM backups WHERE id = ?", (r["id"],))
                deleted += 1
        conn.commit()
    return deleted


def _webdav_headers() -> dict[str, str]:
    user = _get_secret("BACKUP_WEBDAV_USER")
    pwd = _get_secret("BACKUP_WEBDAV_PASS")
    if user and pwd:
        token = base64.b64encode(f"{user}:{pwd}".encode("utf-8")).decode("ascii")
        return {"Authorization": f"Basic {token}"}
    return {}


def test_cloud_connection(cloud_provider: str, cloud_url: str) -> dict[str, Any]:
    url = (cloud_url or "").strip()
    if cloud_provider == "none" or not url:
        return {"ok": False, "message": "Выберите провайдера и укажите ссылку облака"}
    if not url.startswith(("http://", "https://")):
        return {"ok": False, "message": "URL должен начинаться с http:// или https://"}

    if cloud_provider == "yandex_webdav":
        headers = _webdav_headers()
        req = urllib.request.Request(url, headers=headers, method="OPTIONS")
        try:
            with urllib.request.urlopen(req, timeout=10) as resp:
                return {"ok": True, "status": resp.status, "message": f"Яндекс.Диск WebDAV доступен (HTTP {resp.status})"}
        except urllib.error.HTTPError as e:
            if e.code in (200, 204, 207, 405):
                return {"ok": True, "status": e.code, "message": f"Яндекс.Диск WebDAV отвечает (HTTP {e.code})"}
            return {"ok": False, "status": e.code, "message": f"Ошибка WebDAV HTTP {e.code} (проверьте BACKUP_WEBDAV_USER/PASS)"}
        except Exception as ex:
            return {"ok": False, "message": f"Ошибка сети WebDAV: {ex}"}

    headers = {"Content-Type": "application/json"}
    tok = _get_secret("BACKUP_WEBHOOK_TOKEN")
    if tok:
        headers["Authorization"] = f"Bearer {tok}"
    payload = json.dumps({"action": "ping", "source": "tochka-plavleniya-dsh"}).encode("utf-8")
    req = urllib.request.Request(url, data=payload, headers=headers, method="POST")
    try:
        with urllib.request.urlopen(req, timeout=10) as resp:
            return {"ok": True, "status": resp.status, "message": f"Webhook отвечает (HTTP {resp.status})"}
    except urllib.error.HTTPError as e:
        return {"ok": False, "status": e.code, "message": f"Webhook вернул HTTP {e.code}"}
    except Exception as ex:
        return {"ok": False, "message": f"Ошибка подключения к Webhook: {ex}"}


def upload_backup_to_cloud(backup_id: int) -> dict[str, Any]:
    rec = get_backup_record(backup_id)
    if not rec or not rec.get("exists_on_disk"):
        return {"ok": False, "cloud_status": "error", "message": "Файл архива не найден на диске"}

    cfg = load_backup_config()
    provider = cfg.get("cloud_provider", "none")
    cloud_url = (cfg.get("cloud_url") or "").strip()
    if provider == "none" or not cloud_url:
        return {"ok": False, "cloud_status": "error", "message": "Облачный URL не настроен"}

    fp = Path(rec["filepath"])
    filename = rec["filename"]
    raw_bytes = fp.read_bytes()

    try:
        if provider == "yandex_webdav":
            target = f"{cloud_url.rstrip('/')}/{filename}"
            headers = _webdav_headers()
            headers["Content-Type"] = "application/zip"
            req = urllib.request.Request(target, data=raw_bytes, headers=headers, method="PUT")
            with urllib.request.urlopen(req, timeout=60) as resp:
                status_code = resp.status
            cloud_status = "synced"
            msg = f"Загружено на Яндекс.Диск (HTTP {status_code})"
            final_url = target
        else:
            headers = {"Content-Type": "application/json"}
            tok = _get_secret("BACKUP_WEBHOOK_TOKEN")
            if tok:
                headers["Authorization"] = f"Bearer {tok}"
            payload = json.dumps({
                "action": "upload_backup",
                "filename": filename,
                "sha256": rec.get("sha256", ""),
                "size_bytes": len(raw_bytes),
                "content_base64": base64.b64encode(raw_bytes).decode("ascii"),
            }).encode("utf-8")
            req = urllib.request.Request(cloud_url, data=payload, headers=headers, method="POST")
            with urllib.request.urlopen(req, timeout=60) as resp:
                status_code = resp.status
            cloud_status = "synced"
            msg = f"Отправлено в облачный Webhook (HTTP {status_code})"
            final_url = cloud_url

        with get_connection() as conn:
            conn.execute(
                "UPDATE backups SET cloud_status = ?, cloud_url = ?, error_text = '' WHERE id = ?",
                (cloud_status, final_url, backup_id),
            )
            conn.commit()
        _sync_index_from_db()
        return {"ok": True, "cloud_status": cloud_status, "cloud_url": final_url, "message": msg}
    except Exception as ex:
        err = str(ex)[:200]
        with get_connection() as conn:
            conn.execute(
                "UPDATE backups SET cloud_status = 'error', error_text = ? WHERE id = ?",
                (err, backup_id),
            )
            conn.commit()
        _sync_index_from_db()
        return {"ok": False, "cloud_status": "error", "message": err}
