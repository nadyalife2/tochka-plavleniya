"""Python client wrapper for isolated Mock-WP execution via lib/wp_harness.php."""

from __future__ import annotations

import json
import subprocess
import tempfile
from pathlib import Path
from typing import Any

from .runtime import resolve_php_bin

HARNESS_PHP = Path(__file__).resolve().parent / "wp_harness.php"


class WpHarnessClient:
    """Invokes wp_harness.php in an isolated PHP CLI subprocess per request."""

    def __init__(self, php_bin: str | None = None) -> None:
        self.php_bin = resolve_php_bin(php_bin)

    def run(self, spec: dict[str, Any], timeout: float = 20.0) -> dict[str, Any]:
        with tempfile.NamedTemporaryFile(
            mode="w", suffix=".json", encoding="utf-8", delete=False
        ) as tmp:
            json.dump(spec, tmp, ensure_ascii=False)
            tmp_path = Path(tmp.name)

        try:
            proc = subprocess.run(
                [self.php_bin, str(HARNESS_PHP), f"--request-file={tmp_path}"],
                capture_output=True,
                text=True,
                encoding="utf-8",
                errors="replace",
                timeout=timeout,
            )
        finally:
            try:
                tmp_path.unlink(missing_ok=True)
            except Exception:
                pass

        stdout = (proc.stdout or "").strip()
        stderr = (proc.stderr or "").strip()
        if not stdout:
            raise RuntimeError(
                f"wp_harness.php returned empty output (rc={proc.returncode}): stderr={stderr}"
            )
        try:
            data = json.loads(stdout)
        except json.JSONDecodeError as exc:
            raise RuntimeError(
                f"wp_harness.php returned invalid JSON (rc={proc.returncode}): {exc}\n"
                f"stdout={stdout[:400]}\nstderr={stderr[:400]}"
            ) from exc
        data["_returncode"] = proc.returncode
        data["_stderr"] = stderr
        return data

    def self_test(self, timeout: float = 20.0) -> subprocess.CompletedProcess[str]:
        return subprocess.run(
            [self.php_bin, str(HARNESS_PHP), "--self-test"],
            capture_output=True,
            text=True,
            encoding="utf-8",
            errors="replace",
            timeout=timeout,
        )


def sample_wp_post(
    post_id: int = 101,
    slug: str = "temperaturnye-profili",
    title: str = "Температурные профили пайки BGA",
    content: str = "<p>Инженерное руководство по настройке профиля нагрева.</p><h2>Профиль нагрева</h2><p>Детали процесса.</p>",
    excerpt: str = "Практический регламент настройки термопрофиля для бессвинцовых и свинцовых сплавов.",
    alloy: str = "pos61",
    meta_overrides: dict[str, Any] | None = None,
) -> dict[str, Any]:
    meta: dict[str, Any] = {
        "tchp_content_id": "tchp-art-101",
        "tchp_schema_version": "1.1",
        "tchp_reading_time": 8,
        "tchp_difficulty": "Инженер",
        "tchp_solder_alloy": alloy,
        "tchp_temp_kind": "joint_temperature",
        "tchp_temp_range": "210–230 °C",
        "tchp_temp_peak": "245 °C",
        "tchp_standard": "IPC-A-610G",
        "tchp_standard_class": "КЛАСС 2",
        "tchp_standard_description": "Смещение вывода не более 25%",
        "tchp_tools": [
            {"name": "Паяльная станция T12", "model": "KSGER", "purpose": "Пайка SMD"}
        ],
        "tchp_faq_items": [
            {"q": "Какая температура для ПОС-61?", "a": "Рабочее окно жала 240–320 °C."},
            {"q": "Нужен ли нижний подогрев?", "a": "Да, 140–160 °C для многослойных плат."},
        ],
        "tchp_sources": [
            {"title": "IPC-A-610G", "standard": "IPC-A-610G", "url": "https://ipc.org"},
            {"title": "ГОСТ 21930-76", "standard": "ГОСТ 21930-76", "url": "https://gost.ru"},
        ],
        "tchp_review_status": "unreviewed",
    }
    if meta_overrides:
        meta.update(meta_overrides)
    return {
        "ID": post_id,
        "post_title": title,
        "post_content": content,
        "post_excerpt": excerpt,
        "post_name": slug,
        "post_status": "publish",
        "post_type": "post",
        "post_author": 42,
        "post_date": "2026-08-10 12:00:00",
        "meta": meta,
        "categories": [
            {
                "term_id": 10,
                "name": "Материалы и сплавы",
                "slug": "materialy",
                "description": "Сплавы, припои и флюсы.",
            }
        ],
        "tags": [
            {"term_id": 20, "name": "ПОС-61", "slug": "pos61"},
        ],
    }
