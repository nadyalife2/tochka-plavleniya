"""Локальный RAG-проверяльщик стандартов и нормативов (NODE-2) для проекта «Точка Плавления».

Читает `seo/data/standards/standards_registry.json`, сверяет упомянутые в тексте
стандарты, сплавы и классы флюсов, указывает точную версию стандарта и сообщает,
если в тексте встретился стандарт/норматив, отсутствующий в локальной базе.
"""
from __future__ import annotations

import json
import re
from pathlib import Path
from typing import Any

REGISTRY_PATH = Path(__file__).resolve().parents[1] / "data" / "standards" / "standards_registry.json"


def load_standards_registry() -> dict[str, Any]:
    if not REGISTRY_PATH.exists():
        return {"standards": [], "alloys": {}}
    try:
        return json.loads(REGISTRY_PATH.read_text(encoding="utf-8"))
    except Exception:
        return {"standards": [], "alloys": {}}


def verify_text_against_standards(text: str) -> dict[str, Any]:
    registry = load_standards_registry()
    standards = registry.get("standards") or []
    alloys = registry.get("alloys") or {}

    matched: list[dict[str, str]] = []
    seen_ids: set[str] = set()

    for std in standards:
        aliases = std.get("aliases") or []
        for alias in aliases:
            if alias.lower() in text.lower():
                sid = std["id"]
                if sid not in seen_ids:
                    seen_ids.add(sid)
                    matched.append({
                        "id": sid,
                        "title": std.get("title", ""),
                        "version": std.get("version", "версия не указана"),
                    })
                break

    # Поиск упомянутых в тексте ГОСТ / IPC / ГН / СанПиН, которых нет в базе
    raw_refs = set()
    for m in re.finditer(r"(?:ГОСТ\s*(?:Р\s*)?\d[\d\.\-]*|IPC[\s\-]J[\-\s]STD[\-\s]\d+[A-Z]?|ГН\s*\d[\d\.\-]*|СанПиН\s*\d[\d\.\-]*)", text, flags=re.IGNORECASE):
        raw_refs.add(re.sub(r"\s+", " ", m.group(0)).strip())

    all_known_aliases = {a.lower() for s in standards for a in (s.get("aliases") or [])}
    missing: list[str] = []
    for ref in sorted(raw_refs):
        ref_low = ref.lower()
        if not any(ka in ref_low or ref_low in ka for ka in all_known_aliases):
            missing.append(ref)

    issues: list[str] = []
    # Проверка устаревших / некорректных обозначений
    if re.search(r"\bкласс(?:а|у|ом|е)?\s+RO\b", text):
        issues.append("Упомянут неполный класс флюса «RO» — по IPC J-STD-004 укажите активность (ROL0, ROL1, ROM0, ROM1 и т.д.).")
    if re.search(r"ПДК[^.\n]{0,40}ГОСТ\s*12\.1\.005", text, flags=re.IGNORECASE):
        issues.append("ПДК привязана к ГОСТ 12.1.005-88 — сам ГОСТ задаёт общие требования, конкретные ПДК нужно проверять по ГН или NIOSH/OSHA.")

    # Проверка упомянутых сплавов
    matched_alloys: list[str] = []
    for alloy_name, info in alloys.items():
        if alloy_name.lower() in text.lower():
            matched_alloys.append(f"{alloy_name} ({info.get('melting_c')} °C, жало {info.get('iron_tip_c')} °C · {info.get('standard')})")

    status = "ok"
    if issues or missing:
        status = "fix" if issues else "missing"

    parts = []
    if matched:
        parts.append("Подтверждено по базе: " + "; ".join(f"{m['id']} [{m['version']}]" for m in matched))
    if matched_alloys:
        parts.append("Сплавы: " + "; ".join(matched_alloys))
    if missing:
        parts.append("Не найдено в seo/data/standards/ (нужно добавить): " + ", ".join(missing))
    if issues:
        parts.append("Замечания: " + " ".join(issues))

    return {
        "status": status,
        "matched": matched,
        "matched_alloys": matched_alloys,
        "missing": missing,
        "issues": issues,
        "summary": "\n".join(parts) if parts else "В тексте не найдено ссылок на стандарты из seo/data/standards/.",
    }
