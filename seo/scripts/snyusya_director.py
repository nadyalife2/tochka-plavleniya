#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
seo/scripts/snyusya_director.py
Локальный ИИ-режиссёр расстановки маскотов Снюси в статьях «Точка Плавления».

Правило портала:
- В каждой большой статье должно быть >= 3 РАЗНЫХ Снюсь (1..10.webp).
- Минимум 1 из них — анимированная (1-anim.webp, 2-anim.webp, 3-anim.webp, 4-anim.webp).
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

# Каталог всех 10 доступных маскотов (theme4/assets/img/mascot/)
# Используются ТОЛЬКО проверенные старые маскоты (1..10.webp, 1-anim..4-anim.webp)
TASTE_POLICY: dict[str, Any] = {
    "max_breakout_per_bento_page": 2,
    "allow_adjacent_breakout": False,
    "max_breakout_in_article_body": 1,
    "opaque_image_frame": "blueprint_inset",  # схемы/графики: белая подложка + рамка 1.5px; фото: object-cover в рамке 1.5px
    "never_breakout_opaque": True,
    "never_overlap": ["[ОТК-2026]", "штамп ОТК", "речевой пузырь", "CTA-кнопки", "заголовки", "паспорт температур"],
    "accent_roles": {
        "portal_green": "#8cff1a (норма, онлайн-статус, активный фильтр)",
        "portal_pink": "#ff6db6 (Rick & Morty pink: брак, риск, open-source бейдж, практика)",
        "amber": "#ffc700 (главное действие, температура, выделение)",
    },
}

MASCOT_CATALOG: list[dict[str, Any]] = [
    {"id": "1", "file": "1.webp", "anim": "1-anim.webp", "mood": "приветствие / норма / одобрение / базовый старт", "keywords": ["старт", "основы", "принцип", "норма", "приёмка", "подготовка", "как работает", "введение"]},
    {"id": "2", "file": "2.webp", "anim": "2-anim.webp", "mood": "ошибка / брак / рука-лицо / перегрев / пожар", "keywords": ["ошибк", "брак", "нельзя", "перегрев", "вред", "дым", "астм", "пожар", "опасн", "ловушк", "миф", "проблем"]},
    {"id": "3", "file": "3.webp", "anim": "3-anim.webp", "mood": "безопасность / защитные очки и респиратор / ТБ", "keywords": ["безопасн", "вытяжк", "защит", "перчатк", "сиз", "респиратор", "220", "ток", "итог", "чеклист", "чек-лист"]},
    {"id": "4", "file": "4.webp", "anim": "4-anim.webp", "mood": "диагностика / осмотр / сравнение / лупа / контроль", "keywords": ["сравн", "выбор", "покупн", "таблиц", "контроль", "диагност", "осмотр", "провер", "smd", "термопрофил"]},
    {"id": "5", "file": "5.webp", "anim": "", "mood": "замер / формулы / химия / расчёт", "keywords": ["состав", "хими", "формул", "пропорц", "расчёт", "расчет", "замер", "рецепт", "температур"]},
    {"id": "6", "file": "6.webp", "anim": "", "mood": "пошаговая практика / работа с инструментом", "keywords": ["как ", "намеша", "приготов", "пошагов", "инструмент", "жало", "монтаж", "лужен"]},
    {"id": "7", "file": "7.webp", "anim": "", "mood": "нюанс / подсказка / стикер-заметка", "keywords": ["нюанс", "совет", "заметк", "почему", "особенност", "услов"]},
    {"id": "8", "file": "8.webp", "anim": "", "mood": "отмывка / чистка / финал операции", "keywords": ["смыв", "отмыв", "чист", "спирт", "остатк"]},
    {"id": "9", "file": "9.webp", "anim": "", "mood": "документация / стандарты / ГОСТ / IPC", "keywords": ["источник", "гост", "ipc", "стандарт", "норматив", "faq"]},
    {"id": "10", "file": "10.webp", "anim": "", "mood": "финальный вывод / готова к работе", "keywords": ["вывод", "запуст", "готов", "итого", "результат"]},
]

CATALOG_BY_ID = {m["id"]: m for m in MASCOT_CATALOG}


def extract_sections(md_text: str) -> list[dict[str, str]]:
    title_m = re.search(r"(?m)^#\s+(.+)$", md_text)
    title = title_m.group(1).strip() if title_m else "Статья"
    h2s = re.findall(r"(?m)^##\s+(.+)$", md_text)
    sections = [{"slot": "hero", "heading": title}]
    for i, h in enumerate(h2s, 1):
        sections.append({"slot": f"section_{i}", "heading": h.strip()})
    return sections


def _try_local_ai(title: str, sections: list[dict[str, str]]) -> list[dict[str, Any]] | None:
    try:
        with _LAN_OPENER.open(f"{SMARTPHONE_ENDPOINT}/health", timeout=2.5) as r:
            if r.status != 200:
                return None
    except Exception:
        return None

    sec_lines = "\n".join(f"- {s['slot']}: {s['heading']}" for s in sections[:6])
    cat_lines = "\n".join(f"{m['id']}: {m['mood']} (anim={'yes' if m['anim'] else 'no'})" for m in MASCOT_CATALOG)
    prompt = (
        "<|im_start|>system\n"
        "Ты арт-директор блога «Точка Плавления» с хорошим вкусом и чувством меры. "
        "Подбери 3-4 РАЗНЫХ маскота Снюси (id 1..10) под разделы статьи. Минимум 1 должен иметь anim=yes (id 1,2,3,4). "
        "ПРАВИЛА ВКУСА И УМЕРЕННОСТИ:\n"
        "1) НЕ каждый маскот должен выходить за рамку (breakout=true максимум у 1 блока в теле статьи, "
        "предпочтительно у итогового result_strip или одного ключевого предупреждения, и НИКОГДА в двух блоках подряд).\n"
        "2) Непрозрачные фото, схемы и графики НИКОГДА не выходят за рамку (они всегда внутри рамки 1.5px).\n"
        "3) Маскот не перекрывает [ОТК-2026], штамп ОТК, речевой пузырь, заголовки, паспорт температур и CTA-кнопки.\n"
        "4) Цвета акцентов: #8cff1a (норма/статус), #ff6db6 (портальный розовый Рика и Морти: брак/предупреждение/open-source), #ffc700 (главное действие).\n"
        "Ответь ТОЛЬКО валидным JSON-массивом объектов: "
        '[{"slot":"hero","mascot_id":"1","animate":false,"breakout":false,"bubble":"короткая инженерная реплика <=7 слов"}].<|im_end|>\n'
        "<|im_start|>user\n"
        f"Статья: «{title}»\nРазделы:\n{sec_lines}\n\nМаскоты:\n{cat_lines}<|im_end|>\n"
        "<|im_start|>assistant\n<think>\n</think>\n["
    )
    body = {
        "prompt": prompt,
        "n_predict": 220,
        "temperature": 0.15,
        "stop": ["<|im_end|>", "]"],
    }
    req = urllib.request.Request(
        f"{SMARTPHONE_ENDPOINT}/completion",
        data=json.dumps(body).encode("utf-8"),
        headers={"Content-Type": "application/json"},
    )
    try:
        with _LAN_OPENER.open(req, timeout=90.0) as r:
            raw = json.loads(r.read().decode("utf-8"))["content"]
            parsed = json.loads("[" + raw.strip().rstrip(",") + "]")
            if isinstance(parsed, list) and len(parsed) >= 3:
                return parsed
    except Exception:
        return None
    return None


def _heuristic_pick(sections: list[dict[str, str]]) -> list[dict[str, Any]]:
    chosen: list[dict[str, Any]] = []
    used_ids: set[str] = set()

    bubble_map = {
        "1": "Сначала разберём физику!",
        "2": "Тут легко спалить плату!",
        "3": "Вытяжка 10–15 см от жала!",
        "4": "Сверяй по IPC-A-610!",
        "5": "Считаем пропорции точно.",
        "6": "Греем площадку, не припой.",
        "7": "Мелочь, а решает всё.",
        "8": "Активный флюс смываем сразу!",
        "9": "Нормы по ГОСТ и IPC.",
        "10": "Готово к проверке ОТК.",
    }

    for sec in sections:
        heading_l = sec["heading"].lower()
        if sec["slot"] == "hero":
            best = "1"
        else:
            scored = []
            for m in MASCOT_CATALOG:
                if m["id"] in used_ids:
                    continue
                score = sum(1 for kw in m["keywords"] if kw in heading_l)
                if m["anim"]:
                    score += 0.2
                scored.append((score, int(m["id"]), m["id"]))
            if not scored:
                break
            scored.sort(key=lambda x: (-x[0], x[1]))
            best = scored[0][2]

        used_ids.add(best)
        chosen.append({
            "slot": sec["slot"],
            "heading": sec["heading"],
            "mascot_id": best,
            "animate": False,
            "bubble": bubble_map.get(best, "Проверь перед пайкой!"),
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
                "slot": f"result_strip",
                "heading": "Итоговая проверка",
                "mascot_id": fallback_id,
                "animate": False,
                "bubble": bubble_map[fallback_id],
            })

    # Гарантируем минимум 1 анимированную Снюсю (1..4)
    anim_candidates = [c for c in chosen if CATALOG_BY_ID.get(str(c["mascot_id"]), {}).get("anim")]
    if not anim_candidates:
        chosen[-1]["mascot_id"] = "3" if "3" not in used_ids else "4"
        chosen[-1]["animate"] = True
    else:
        # Анимируем последний (итоговый / предупредительный) слот, либо первый доступный
        anim_candidates[-1]["animate"] = True

    return chosen


def plan_snyusya_placements(md_text: str, use_local_ai: bool = True) -> dict[str, Any]:
    sections = extract_sections(md_text)
    title = sections[0]["heading"] if sections else "Статья"

    source = "heuristic_fallback"
    raw_picks = _try_local_ai(title, sections) if use_local_ai else None
    if raw_picks:
        source = f"local_ai ({SMARTPHONE_ENDPOINT})"
    else:
        raw_picks = _heuristic_pick(sections)

    # Нормализация и строгий контракт: >=3 уникальных, >=1 anim, <=1 breakout (никогда подряд)
    normalized: list[dict[str, Any]] = []
    seen_ids: set[str] = set()
    breakout_used = 0
    prev_breakout = False
    for p in raw_picks:
        mid = str(p.get("mascot_id", "1")).strip()
        if mid not in CATALOG_BY_ID or mid in seen_ids:
            continue
        seen_ids.add(mid)
        meta = CATALOG_BY_ID[mid]
        anim = bool(p.get("animate")) and bool(meta["anim"])
        is_result_slot = p.get("slot") == "result_strip" or (anim and len(normalized) >= 2)
        wants_breakout = bool(p.get("breakout")) or is_result_slot
        allow_breakout = (
            wants_breakout
            and breakout_used < TASTE_POLICY["max_breakout_in_article_body"]
            and not prev_breakout
            and p.get("slot") != "hero"
        )
        if allow_breakout:
            breakout_used += 1
        prev_breakout = allow_breakout
        bubble_txt = str(p.get("bubble", "")).strip()[:70]
        normalized.append({
            "slot": str(p.get("slot", "section")),
            "heading": str(p.get("heading", "")),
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
                else f'[tchp_step_split title="{str(p.get("heading", ""))[:60]}" image="{meta["file"]}"'
                     + (f' anim_image="{meta["anim"]}"' if anim else "")
                     + f' bubble="{bubble_txt}" media_position="{"right" if len(normalized) % 2 else "left"}"]...[/tchp_step_split]'
            ),
        })

    # Финальная гарантия >= 3 уникальных и >= 1 anim
    for fid in ("1", "2", "3", "4"):
        if len(normalized) >= 3:
            break
        if fid not in seen_ids:
            seen_ids.add(fid)
            meta = CATALOG_BY_ID[fid]
            normalized.append({
                "slot": "result_strip",
                "heading": "Итоговая проверка",
                "mascot_id": fid,
                "file": meta["file"],
                "anim_file": meta["anim"],
                "animate": True,
                "mood": meta["mood"],
                "bubble": "Проверь результат перед работой!",
                "shortcode": f'[tchp_result_strip title="Итоговая проверка" mascot="{meta["file"]}" anim_mascot="{meta["anim"]}" breakout="1"]Проверь результат перед работой![/tchp_result_strip]',
            })

    if not any(item["animate"] for item in normalized):
        for item in reversed(normalized):
            meta = CATALOG_BY_ID[item["mascot_id"]]
            if meta["anim"]:
                item["animate"] = True
                item["anim_file"] = meta["anim"]
                break

    return {
        "title": title,
        "source": source,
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
    parser.add_argument("--json", action="store_true", help="Output JSON only")
    args = parser.parse_args()

    if args.check_preview:
        verdict = inspect_preview_image(args.check_preview)
        print(json.dumps(verdict, ensure_ascii=False, indent=2))
        return

    if not args.file:
        parser.error("укажи --file <article.md> или --check-preview <image>")

    text = Path(args.file).read_text(encoding="utf-8")
    plan = plan_snyusya_placements(text, use_local_ai=not args.offline)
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
