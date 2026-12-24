#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
seo/scripts/snyusya_director.py
Локальный ИИ-режиссёр расстановки маскотов Снюси в статьях «Точка Плавления».

Правило портала:
- В каждой большой статье должно быть >= 3 РАЗНЫХ Снюсь (из 1..10.webp + sleep-anim.webp / shock-anim.webp).
- Минимум 1 из них — анимированная (1/2/3/4/5/6/8-anim.webp, sleep-anim.webp, shock-anim.webp).
- Приоритет выбора: локальная модель на смартфоне (Mi 10T, http://192.168.31.161:8080).
  Если узел недоступен — срабатывает детерминированный семантический подбор по H2-заголовкам,
  чтобы конвейер никогда не зависал.

Запуск:
  python seo/scripts/snyusya_director.py --file articles/samodelnyj-flyus-iz-kanifoli-sostav-i-vred-64.md
  python seo/scripts/snyusya_director.py --file ... --json
"""
from __future__ import annotations

import argparse
import json
import re
import sys
import urllib.request
from pathlib import Path
from typing import Any

SMARTPHONE_ENDPOINT = "http://192.168.31.161:8080"
# Прямой LAN-opener в обход системного HTTP_PROXY (иначе на LAN приходит HTTP 400)
_LAN_OPENER = urllib.request.build_opener(urllib.request.ProxyHandler({}))

# Каталог всех одобренных маскотов (theme4/assets/img/mascot/)
TASTE_POLICY: dict[str, Any] = {
    "max_breakout_per_bento_page": 2,
    "allow_adjacent_breakout": False,
    "max_breakout_in_article_body": 1,
    "opaque_image_frame": "blueprint_inset",  # схемы/графики: белая подложка + рамка 1.5px; фото: object-cover в рамке 1.5px
    "never_breakout_opaque": True,
    "never_overlap": ["[ОТК-2026]", "штамп ОТК", "речевой пузырь", "CTA-кнопки", "заголовки", "паспорт температур"],
    "accent_roles": {
        "portal_green": "#6fc81f / #78d624 (норма, онлайн-статус, активный фильтр)",
        "rick_cyan": "#2fb7be / #42cad1 (подсказки, измерения, чертежи)",
        "portal_pink": "#e85492 / #f57ab0 (брак, риск, предупреждение, open-source бейдж)",
        "amber": "#ffc700 (главное действие, температура, выделение)",
    },
}

MASCOT_CATALOG: list[dict[str, Any]] = [
    {"id": "1", "file": "1.webp", "anim": "1-anim.webp", "mood": "приветствие / норма / одобрение / старт", "keywords": ["старт", "основы", "принцип", "норма", "приёмка", "подготовка", "как работает", "введение"]},
    {"id": "2", "file": "2.webp", "anim": "2-anim.webp", "mood": "ошибка / брак / перегрев / пожар", "keywords": ["ошибк", "брак", "нельзя", "перегрев", "пожар", "ловушк", "миф", "проблем", "дым", "астм"]},
    {"id": "3", "file": "3.webp", "anim": "3-anim.webp", "mood": "безопасность / очки и ТБ / вытяжка", "keywords": ["безопасн", "вытяжк", "защит", "перчатк", "сиз", "респиратор", "вред", "чеклист", "чек-лист", "дыхалк", "яд", "кадм", "токсич"]},
    {"id": "4", "file": "4.webp", "anim": "4-anim.webp", "mood": "диагностика / лупа / сравнение / ОТК", "keywords": ["сравн", "выбор", "покупн", "таблиц", "контроль", "диагност", "осмотр", "провер", "smd", "термопрофил"]},
    {"id": "5", "file": "5.webp", "anim": "5-anim.webp", "mood": "замер / формулы / химия / расчёт", "keywords": ["состав", "хими", "формул", "пропорц", "расчёт", "расчет", "замер", "рецепт", "температур", "внутри"]},
    {"id": "6", "file": "6.webp", "anim": "6-anim.webp", "mood": "практика с паяльником / монтаж", "keywords": ["как ", "намеша", "приготов", "пошагов", "инструмент", "жало", "монтаж", "лужен", "пайк"]},
    {"id": "7", "file": "7.webp", "anim": "", "mood": "нюанс / подсказка / стикер-заметка", "keywords": ["нюанс", "совет", "заметк", "почему", "особенност", "услов"]},
    {"id": "8", "file": "8.webp", "anim": "8-anim.webp", "mood": "отмывка / чистка / финал операции", "keywords": ["смыв", "отмыв", "чист", "спирт", "остатк", "изопропанол"]},
    {"id": "9", "file": "9.webp", "anim": "", "mood": "документация / стандарты / ГОСТ / IPC", "keywords": ["источник", "гост", "ipc", "стандарт", "норматив", "faq"]},
    {"id": "10", "file": "10.webp", "anim": "", "mood": "финальный вывод / готова к работе", "keywords": ["вывод", "запуст", "готов", "итого", "результат"]},
    {"id": "shock", "file": "shock-anim.webp", "anim": "shock-anim.webp", "mood": "шок / ток / ESD / КЗ / искра", "keywords": ["ток", "220", "esd", "статик", "разряд", "замыкан", "шок", "искра"]},
    {"id": "sleep", "file": "sleep-anim.webp", "anim": "sleep-anim.webp", "mood": "сон / автовыключение / простой / остывание", "keywords": ["сон", "выключ", "простой", "остыв", "пауз", "хранен", "перерыв"]},
]

CATALOG_BY_ID = {m["id"]: m for m in MASCOT_CATALOG}

_FLUFF_BUBBLES = (
    "поехали", "начнём", "начнем", "вперёд", "вперед", "мелочь, а решает всё",
    "классная статья", "читай дальше", "реплика", "фраза", "короткая фраза",
    "совет", "текст", "комментарий", "подпись", "bubble",
)

_PRACTICAL_BUBBLES: dict[str, str] = {
    "1": "Сначала проверь сплав и Т плавления.",
    "2": "Выше 260 °C канифоль горит!",
    "3": "Вытяжка 10–15 см от жала.",
    "4": "Сверь мениск по IPC-A-610J.",
    "5": "Держи пропорции 20–30% по массе.",
    "6": "Грей площадку, потом подавай припой.",
    "7": "Без TDS класс флюса не доказан.",
    "8": "Активный флюс смывай изопропанолом.",
    "9": "Сверяй ГОСТ 21931 и J-STD-004D.",
    "10": "Перед работой проверь чек-лист.",
    "shock": "Обесточь плату и разряди ёмкости!",
    "sleep": "Не оставляй станцию без сна.",
}


def extract_sections(md_text: str) -> list[dict[str, str]]:
    title_m = re.search(r"(?m)^#\s+(.+)$", md_text)
    title = title_m.group(1).strip() if title_m else "Статья"
    h2s = re.findall(r"(?m)^##\s+(.+)$", md_text)
    sections = [{"slot": "hero", "heading": title}]
    for i, h in enumerate(h2s, 1):
        sections.append({"slot": f"section_{i}", "heading": h.strip()})
    return sections


def _extract_json_array(raw: str) -> list[dict[str, Any]] | None:
    text = raw.strip()
    if text.startswith("```"):
        text = re.sub(r"^```(?:json)?\s*|\s*```$", "", text, flags=re.I | re.S).strip()
    candidate = text if text.startswith("[") else "[" + text
    candidate = candidate.rstrip().rstrip(",")
    if not candidate.endswith("]"):
        candidate += "]"
    for attempt in (candidate,):
        try:
            obj = json.loads(attempt)
            if isinstance(obj, list):
                return [x for x in obj if isinstance(x, dict)]
        except Exception:
            pass
    # Fallback: recover individual {...} JSON objects even if truncated
    objs = re.findall(r"\{[^{}]*\}", text)
    parsed = []
    for o in objs:
        try:
            d = json.loads(o)
            if isinstance(d, dict) and (d.get("mascot_id") or d.get("id")):
                parsed.append(d)
        except Exception:
            continue
    return parsed if len(parsed) >= 3 else None


def _normalize_ai_item(item: dict[str, Any]) -> dict[str, Any]:
    """Приводит компактные ключи (s/id/a/b/t) от локальной модели к полному контракту."""
    raw_slot = str(item.get("slot") or item.get("s") or "").strip()
    slot_map = {"h": "hero", "s1": "section_1", "s2": "section_2", "s3": "section_3", "s4": "section_4", "r": "result_strip"}
    slot = slot_map.get(raw_slot, raw_slot or "section_1")
    mid = str(item.get("mascot_id") or item.get("id") or "1").strip().lower()
    raw_a = item.get("animate") if "animate" in item else item.get("a", False)
    raw_b = item.get("breakout") if "breakout" in item else item.get("b", False)
    bubble = str(item.get("bubble") if "bubble" in item else item.get("t", "")).strip()
    return {
        "slot": slot,
        "heading": str(item.get("heading") or ""),
        "mascot_id": mid,
        "animate": bool(raw_a),
        "breakout": bool(raw_b),
        "bubble": bubble,
    }


def _is_valid_bubble(text: str) -> bool:
    t = text.strip().lower().strip("«»\"'.,!?:;—- ")
    if len(t) < 8 or len(t) > 75:
        return False
    if t in _FLUFF_BUBBLES or t.startswith("<") or t.endswith(">"):
        return False
    return not any(fl in t for fl in ("поехали", "начнём", "начнем", "вперёд", "вперед", "мелочь, а решает всё", "классная статья", "читай дальше"))


def _parse_pipe_lines(raw: str) -> list[dict[str, Any]] | None:
    """Парсит компактный строчный формат: slot|id|a|b|bubble (устойчив к малым моделям без JSON-сбоев)."""
    slot_map = {"h": "hero", "s1": "section_1", "s2": "section_2", "s3": "section_3", "s4": "section_4", "r": "result_strip"}
    items: list[dict[str, Any]] = []
    for line in raw.splitlines():
        line = line.strip().strip("`").lstrip("-•* ").strip()
        if not line or "|" not in line:
            continue
        parts = [p.strip() for p in line.split("|", 4)]
        if len(parts) < 5:
            continue
        raw_slot, mid, anim_s, br_s, bubble = parts
        mid = mid.lower().replace("id=", "").strip()
        if mid not in CATALOG_BY_ID:
            continue
        items.append({
            "slot": slot_map.get(raw_slot.lower(), raw_slot.lower()),
            "heading": "",
            "mascot_id": mid,
            "animate": anim_s in ("1", "true", "yes", "да", "a"),
            "breakout": br_s in ("1", "true", "yes", "да", "b"),
            "bubble": bubble.strip("«»\"'"),
        })
    return items if len(items) >= 3 else None


SNYUSYA_MODELS: list[dict[str, str]] = [
    {"id": "heuristic", "label": "Быстрый подбор (офлайн, 0 сек)"},
    {"id": "local_ai", "label": "Локальный Mi 10T (brain.gguf, 0 ₽)"},
    {"id": "omniroute:auto/thinking", "label": "OmniRoute Auto (:20128)"},
    {"id": "omniroute:deepseek-chat", "label": "OmniRoute: DeepSeek Chat (:20128)"},
    {"id": "omniroute:antigravity/claude-sonnet-4-6", "label": "OmniRoute: Claude Sonnet 4.6 (:20128)"},
    {"id": "omniroute:gemini/gemini-3.8-flash-high", "label": "OmniRoute: Gemini 3.8 Flash (:20128)"},
    {"id": "deepseek", "label": "DeepSeek API (без VPN, нужен ключ)"},
]


def _build_director_prompts(title: str, sections: list[dict[str, str]]) -> tuple[str, str]:
    short_slots = [("h", sections[0]["heading"])] + [
        (f"s{i}", s["heading"]) for i, s in enumerate(sections[1:4], 1)
    ]
    sec_lines = "\n".join(f"{code}: {hdr[:64]}" for code, hdr in short_slots)
    cat_compact = (
        "1:старт/норма 2:ошибка/перегрев 3:ТБ/вытяжка/дым 4:осмотр/сравнение "
        "5:химия/пропорции 6:практика/приготовление 7:нюанс 8:отмывка 9:ГОСТ/IPC "
        "10:вывод shock:ток/ESD sleep:остыв"
    )
    sys_msg = (
        "Ты арт-директор «Точка Плавления». Выдай 4 строки, по одной на каждый раздел (h, s1, s2, s3).\n"
        "Формат полей через |: код|id|аним|вылет|текст_подсказки\n"
        "Правила: все 4 id РАЗНЫЕ и подходят по смыслу; аним=1 только у 1–2 строк (id не 7/9/10); "
        "вылет=1 только у 1 строки (не h); текст_подсказки — 3–6 слов по теме раздела с цифрой или запретом.\n"
        "Выведи ТОЛЬКО 4 строки без пояснений."
    )
    user_msg = f"Статья: {title[:64]}\n{sec_lines}\nКаталог: {cat_compact}"
    return sys_msg, user_msg


def _parse_model_output(raw: str) -> tuple[list[dict[str, Any]] | None, str]:
    parsed = _parse_pipe_lines(raw)
    if parsed and len(parsed) >= 3:
        return parsed, "ok"
    parsed_json = _extract_json_array(raw)
    if parsed_json and len(parsed_json) >= 3:
        return [_normalize_ai_item(x) for x in parsed_json], "ok_json"
    return None, f"unparsed:{raw[:160]!r}"


def _try_local_ai(title: str, sections: list[dict[str, str]]) -> tuple[list[dict[str, Any]] | None, str]:
    try:
        with _LAN_OPENER.open(f"{SMARTPHONE_ENDPOINT}/health", timeout=2.5) as r:
            if r.status != 200:
                return None, "offline"
    except Exception:
        return None, "offline"

    sys_msg, user_msg = _build_director_prompts(title, sections)
    prompt = (
        f"<|im_start|>system\n{sys_msg}<|im_end|>\n"
        f"<|im_start|>user\n{user_msg}<|im_end|>\n"
        "<|im_start|>assistant\n<think>\n</think>\n"
    )
    body = {
        "prompt": prompt,
        "n_predict": 160,
        "temperature": 0.2,
        "cache_prompt": True,
        "stop": ["<|im_end|>"],
    }
    req = urllib.request.Request(
        f"{SMARTPHONE_ENDPOINT}/completion",
        data=json.dumps(body).encode("utf-8"),
        headers={"Content-Type": "application/json"},
    )
    try:
        with _LAN_OPENER.open(req, timeout=110.0) as r:
            raw = json.loads(r.read().decode("utf-8")).get("content", "")
        return _parse_model_output(raw)
    except Exception as exc:
        return None, f"error:{exc}"


def _try_external_model(model_spec: str, title: str, sections: list[dict[str, str]]) -> tuple[list[dict[str, Any]] | None, str]:
    sys_msg, user_msg = _build_director_prompts(title, sections)
    try:
        import writer_practico as wp
    except Exception as exc:
        return None, f"import_error:{exc}"

    raw: str | None = None
    try:
        if model_spec.startswith("omniroute:"):
            m_id = model_spec.split(":", 1)[1].strip() or "auto/thinking"
            # Быстрая проверка доступности OmniRoute (:20128), чтобы UI не висел зря
            try:
                with _LAN_OPENER.open("http://127.0.0.1:20128/v1/models", timeout=2.0) as r:
                    if r.status >= 400:
                        return None, "offline_omniroute"
            except Exception:
                return None, "offline_omniroute"
            raw = wp.call_omniroute(user_msg, sys_msg, model=m_id, min_chars=25)
        elif model_spec == "deepseek":
            try:
                from keys import get_key
                if not get_key("DEEPSEEK_API_KEY"):
                    return None, "no_deepseek_key"
            except Exception:
                return None, "no_deepseek_key"
            raw = wp.call_deepseek(user_msg, sys_msg)
        else:
            return None, f"unknown_model:{model_spec}"
    except Exception as exc:
        return None, f"error:{exc}"

    if not raw:
        return None, "empty_or_offline"
    return _parse_model_output(raw)


def _heuristic_pick(sections: list[dict[str, str]]) -> list[dict[str, Any]]:
    chosen: list[dict[str, Any]] = []
    used_ids: set[str] = set()

    for sec in sections:
        heading_l = sec["heading"].lower()
        if sec["slot"] == "hero":
            best = "1"
        else:
            scored = []
            for idx, m in enumerate(MASCOT_CATALOG):
                if m["id"] in used_ids:
                    continue
                score = sum(1 for kw in m["keywords"] if kw in heading_l)
                if m["anim"]:
                    score += 0.2
                scored.append((score, -idx, m["id"]))
            if not scored:
                break
            scored.sort(key=lambda x: (-x[0], -x[1]))
            best = scored[0][2]

        used_ids.add(best)
        chosen.append({
            "slot": sec["slot"],
            "heading": sec["heading"],
            "mascot_id": best,
            "animate": False,
            "bubble": _PRACTICAL_BUBBLES.get(best, "Проверь перед пайкой!"),
        })
        if len(chosen) >= 4:
            break

    # Добор минимум до 3 РАЗНЫХ маскотов
    for fallback_id in ("4", "3", "2", "1"):
        if len(chosen) >= 3:
            break
        if fallback_id not in used_ids:
            used_ids.add(fallback_id)
            chosen.append({
                "slot": "result_strip",
                "heading": "Итоговая проверка",
                "mascot_id": fallback_id,
                "animate": False,
                "bubble": _PRACTICAL_BUBBLES[fallback_id],
            })

    # Гарантируем минимум 1 анимированную Снюсю
    anim_candidates = [c for c in chosen if CATALOG_BY_ID.get(str(c["mascot_id"]), {}).get("anim")]
    if not anim_candidates:
        chosen[-1]["mascot_id"] = "3" if "3" not in used_ids else "4"
        chosen[-1]["animate"] = True
    else:
        anim_candidates[-1]["animate"] = True

    return chosen


def plan_snyusya_placements(md_text: str, use_local_ai: bool = True, model: str | None = None) -> dict[str, Any]:
    sections = extract_sections(md_text)
    heading_by_slot = {s["slot"]: s["heading"] for s in sections}
    title = sections[0]["heading"] if sections else "Статья"

    selected_model = (model or ("local_ai" if use_local_ai else "heuristic")).strip()
    source = "heuristic_fallback"
    ai_note = "disabled"
    raw_picks = None
    if selected_model == "heuristic" or (model is None and not use_local_ai):
        ai_note = "offline_selected"
    elif selected_model == "local_ai":
        raw_picks, ai_note = _try_local_ai(title, sections)
        if raw_picks:
            source = f"local_ai ({SMARTPHONE_ENDPOINT})"
    else:
        raw_picks, ai_note = _try_external_model(selected_model, title, sections)
        if raw_picks:
            source = selected_model
    if not raw_picks:
        raw_picks = _heuristic_pick(sections)

    # Нормализация и строгий контракт: >=3 уникальных, >=1 anim, <=1 breakout (никогда подряд)
    normalized: list[dict[str, Any]] = []
    seen_ids: set[str] = set()
    breakout_used = 0
    prev_breakout = False
    for idx, p in enumerate(raw_picks):
        mid = str(p.get("mascot_id", "1")).strip().lower()
        if mid not in CATALOG_BY_ID or mid in seen_ids:
            continue
        seen_ids.add(mid)
        meta = CATALOG_BY_ID[mid]
        slot = str(p.get("slot") or f"section_{idx}")
        heading = str(p.get("heading") or heading_by_slot.get(slot) or "")
        anim = bool(p.get("animate")) and bool(meta["anim"])
        is_result_slot = slot == "result_strip"
        wants_breakout = bool(p.get("breakout")) or is_result_slot or (idx == len(raw_picks) - 1 and len(raw_picks) >= 3)
        allow_breakout = (
            wants_breakout
            and breakout_used < TASTE_POLICY["max_breakout_in_article_body"]
            and not prev_breakout
            and slot != "hero"
        )
        if allow_breakout:
            breakout_used += 1
        prev_breakout = allow_breakout
        raw_bubble = str(p.get("bubble", "")).strip()[:70]
        bubble_txt = raw_bubble if _is_valid_bubble(raw_bubble) else _PRACTICAL_BUBBLES.get(mid, "Проверь перед пайкой!")
        normalized.append({
            "slot": slot,
            "heading": heading,
            "mascot_id": mid,
            "file": meta["file"],
            "anim_file": meta["anim"] if anim else "",
            "animate": anim,
            "breakout": allow_breakout,
            "frame_style": "cutout_transparent",
            "mood": meta["mood"],
            "bubble": bubble_txt,
            "shortcode": (
                f'[tchp_result_strip title="Итоговая проверка" mascot="{meta["file"]}" '
                + (f'anim_mascot="{meta["anim"]}" ' if anim else "")
                + f'cta_text="Открыть верстак" cta_url="/interactive.php" breakout="{"1" if allow_breakout else "0"}"]'
                f'{bubble_txt}[/tchp_result_strip]'
                if is_result_slot
                else f'[tchp_step_split title="{heading[:60]}" image="{meta["file"]}"'
                     + (f' anim_image="{meta["anim"]}"' if anim else "")
                     + f' bubble="{bubble_txt}" media_position="{"right" if len(normalized) % 2 else "left"}"]...[/tchp_step_split]'
            ),
        })

    # Финальная гарантия >= 3 уникальных и >= 1 anim
    for fid in ("1", "2", "3", "4", "shock"):
        if len(normalized) >= 3:
            break
        if fid not in seen_ids:
            seen_ids.add(fid)
            meta = CATALOG_BY_ID[fid]
            btxt = _PRACTICAL_BUBBLES.get(fid, "Проверь перед пайкой!")
            allow_br = breakout_used < TASTE_POLICY["max_breakout_in_article_body"] and not prev_breakout
            if allow_br:
                breakout_used += 1
            prev_breakout = allow_br
            normalized.append({
                "slot": "result_strip",
                "heading": "Итоговая проверка",
                "mascot_id": fid,
                "file": meta["file"],
                "anim_file": meta["anim"],
                "animate": bool(meta["anim"]),
                "breakout": allow_br,
                "frame_style": "cutout_transparent",
                "mood": meta["mood"],
                "bubble": btxt,
                "shortcode": (
                    f'[tchp_result_strip title="Итоговая проверка" mascot="{meta["file"]}" '
                    + (f'anim_mascot="{meta["anim"]}" ' if meta["anim"] else "")
                    + f'cta_text="Открыть верстак" cta_url="/interactive.php" breakout="{"1" if allow_br else "0"}"]'
                    f'{btxt}[/tchp_result_strip]'
                ),
            })

    if not any(item["animate"] for item in normalized):
        for item in reversed(normalized):
            meta = CATALOG_BY_ID[item["mascot_id"]]
            if meta["anim"]:
                item["animate"] = True
                item["anim_file"] = meta["anim"]
                break
    # Умеренность анимации: не более 2 анимированных Снюсь на статью (приоритет — breakout и не-hero слоты).
    anim_items = [it for it in normalized if it["animate"]]
    if len(anim_items) > 2:
        keep = sorted(
            anim_items,
            key=lambda it: (0 if it.get("breakout") else 1, 1 if it.get("slot") == "hero" else 0),
        )[:2]
        keep_ids = {it["mascot_id"] for it in keep}
        for it in normalized:
            if it["animate"] and it["mascot_id"] not in keep_ids:
                it["animate"] = False
                it["anim_file"] = ""
                it["shortcode"] = re.sub(r'\s+(?:anim_image|anim_mascot)="[^"]*"', "", it["shortcode"])

    bubble_fallbacks_used = sum(1 for it in normalized if it["bubble"] == _PRACTICAL_BUBBLES.get(it["mascot_id"]))
    return {
        "title": title,
        "source": source,
        "ai_status": ai_note,
        "bubble_fallbacks_used": bubble_fallbacks_used,
        "count_unique": len({i["mascot_id"] for i in normalized}),
        "count_animated": sum(1 for i in normalized if i["animate"]),
        "meets_rule": len({i["mascot_id"] for i in normalized}) >= 3 and any(i["animate"] for i in normalized),
        "placements": normalized,
    }


def inspect_preview_image(image_path: str | Path) -> dict[str, Any]:
    """
    Проверяет превью перед добавлением в статью/сетку:
    - Непрозрачные схемы (.svg / /schematics/) и фото НИКОГДА не выходят за рамку.
    - Растровые PNG/WebP проверяются по альфа-каналу 4 углов (через Pillow):
      если >= 3 углов прозрачны (alpha < 40) — это прозрачная вырезка (можно умеренный breakout).
    """
    raw = str(image_path).replace("\\", "/")
    lower = raw.lower()
    if "/assets/img/mascot/" in lower or "/img/mascot/" in lower:
        return {
            "path": raw,
            "kind": "mascot",
            "is_transparent": True,
            "allow_breakout": True,
            "frame_style": "cutout_transparent",
            "css_class": "article-card__img article-card__img--mascot",
            "reason": "прозрачный маскот Снюси (breakout допускается умеренно: max 2 на 6 карточек)",
        }
    if "/schematics/" in lower or lower.endswith(".svg"):
        return {
            "path": raw,
            "kind": "schematic",
            "is_transparent": False,
            "allow_breakout": False,
            "frame_style": "blueprint_inset",
            "css_class": "article-card__img article-card__img--contained article-card__img--schematic",
            "reason": "инженерная схема/SVG — строго внутри чертёжной рамки 1.5px на белой подложке",
        }

    p = Path(image_path)
    if p.is_file() and p.suffix.lower() in (".png", ".webp"):
        try:
            from PIL import Image
            with Image.open(p) as im:
                if im.mode in ("RGBA", "LA") or "transparency" in im.info:
                    rgba = im.convert("RGBA")
                    w, h = rgba.size
                    corners = [(0, 0), (max(0, w - 1), 0), (0, max(0, h - 1)), (max(0, w - 1), max(0, h - 1))]
                    transp = sum(1 for cx, cy in corners if rgba.getpixel((cx, cy))[3] < 40)
                    if transp >= 3:
                        return {
                            "path": raw,
                            "kind": "mascot",
                            "is_transparent": True,
                            "allow_breakout": True,
                            "frame_style": "cutout_transparent",
                            "css_class": "article-card__img article-card__img--mascot",
                            "reason": f"подтверждена прозрачность углов ({transp}/4) — умеренный breakout разрешён",
                        }
        except Exception:
            pass

    return {
        "path": raw,
        "kind": "photo",
        "is_transparent": False,
        "allow_breakout": False,
        "frame_style": "photo_frame",
        "css_class": "article-card__img article-card__img--contained article-card__img--photo",
        "reason": "непрозрачное изображение — строго внутри рамки карточки без вылета",
    }


def main() -> None:
    parser = argparse.ArgumentParser(description="Local AI Snyusya mascot placement director")
    parser.add_argument("--file", help="Path to markdown article")
    parser.add_argument("--check-preview", help="Check whether a preview image may break out of a card frame")
    parser.add_argument("--offline", action="store_true", help="Skip smartphone HTTP probe")
    parser.add_argument("--model", help="Model id: heuristic, local_ai, omniroute:<id>, deepseek")
    parser.add_argument("--json", action="store_true", help="Output JSON only")
    args = parser.parse_args()

    if args.check_preview:
        verdict = inspect_preview_image(args.check_preview)
        print(json.dumps(verdict, ensure_ascii=False, indent=2))
        return

    if not args.file:
        parser.error("укажи --file <article.md> или --check-preview <image>")

    text = Path(args.file).read_text(encoding="utf-8")
    plan = plan_snyusya_placements(text, use_local_ai=not args.offline, model=args.model)
    plan["taste_policy"] = TASTE_POLICY
    if args.json:
        print(json.dumps(plan, ensure_ascii=False, indent=2))
        return

    print(f"Статья: {plan['title']}")
    print(f"Источник подбора: {plan['source']}")
    print(f"Уникальных Снюсь: {plan['count_unique']} | Анимированных: {plan['count_animated']} | Правило (>=3, >=1 anim): {'OK' if plan['meets_rule'] else 'FAIL'}")
    for i, item in enumerate(plan["placements"], 1):
        anim_tag = f" [ANIM: {item['anim_file']}]" if item["animate"] else ""
        br_tag = " [BREAKOUT]" if item.get("breakout") else " [CONTAINED]"
        print(f"  {i}. [{item['slot']}] {item['file']}{anim_tag}{br_tag} — «{item['bubble']}» ({item['heading']})")
        print(f"     WP: {item['shortcode']}")


if __name__ == "__main__":
    main()
