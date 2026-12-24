#!/usr/bin/env python3
"""Барсук-Иллюстратор (05-illustrator): Генератор визуальных инженерных материалов.

Создает:
1. Векторные SVG-схемы термопрофилей пайки и диаграммы сплавов (0 токенов, стиль инженерного блокнота #F5F5F1 / #111111).
2. Спецификации и промпты для Hero-обложек (светлая миллиметровка #F5F5F1, чёткий чертёжный контур, матовый акцент #FFC700, без неона и киберпанка).
3. Интегрирует media в контракт статьи по схеме v1.2 / v1.1.
"""
from __future__ import annotations

import json
import re
from pathlib import Path
from datetime import datetime
import canonical_alloys as canonical
from db import get_connection

ROOT = Path(__file__).resolve().parents[2]
SCHEMATICS_DIR = ROOT / "theme4" / "assets" / "schematics"
IMAGES_DIR = ROOT / "media" / "articles"


def generate_alloy_reflow_svg(alloy_key: str, title: str, melt_temp: int, peak_temp: int) -> str:
    """Генерирует чистый SVG-график термопрофиля в стиле инженерного блокнота (#F5F5F1 / #111111, без glow и неона)."""
    label = canonical.alloy_label(alloy_key)
    return f"""<svg viewBox="0 0 720 340" class="w-full h-auto" fill="none" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Термопрофиль пайки для {label}">
  <title>Технологический термопрофиль пайки: {label}</title>
  <defs>
    <pattern id="mmGrid_{alloy_key}" width="20" height="20" patternUnits="userSpaceOnUse">
      <path d="M 20 0 L 0 0 0 20" fill="none" stroke="#E2E2DC" stroke-width="0.8"/>
    </pattern>
  </defs>

  <!-- Бумажная миллиметровая подложка без теней и неона -->
  <rect width="720" height="340" fill="#F5F5F1" stroke="#111111" stroke-width="2" rx="6"/>
  <rect x="60" y="34" width="620" height="246" fill="url(#mmGrid_{alloy_key})" stroke="#111111" stroke-width="1.5" rx="2"/>

  <!-- Горизонтальные линии температур -->
  <line x1="60" y1="230" x2="680" y2="230" stroke="#A3A39B" stroke-dasharray="4 4"/>
  <text x="52" y="234" fill="#3F3F3A" font-size="11" font-family="monospace" text-anchor="end">100°C</text>

  <line x1="60" y1="160" x2="680" y2="160" stroke="#A3A39B" stroke-dasharray="4 4"/>
  <text x="52" y="164" fill="#3F3F3A" font-size="11" font-family="monospace" text-anchor="end">150°C</text>

  <!-- Линия ликвидуса сплава -->
  <line x1="60" y1="105" x2="680" y2="105" stroke="#E85492" stroke-dasharray="5 3" stroke-width="1.5"/>
  <text x="52" y="109" fill="#0C0C0C" font-size="11" font-family="monospace" font-weight="bold" text-anchor="end">{melt_temp}°C</text>
  <rect x="500" y="83" width="174" height="18" rx="3" fill="#FCE6F0" stroke="#111111" stroke-width="1"/>
  <text x="587" y="96" fill="#0C0C0C" font-size="10" font-family="monospace" font-weight="bold" text-anchor="middle">Ликвидус {label}: {melt_temp}°C</text>

  <!-- Зоны профиля -->
  <line x1="180" y1="34" x2="180" y2="280" stroke="#C4C4BC" stroke-width="1"/>
  <line x1="360" y1="34" x2="360" y2="280" stroke="#C4C4BC" stroke-width="1"/>
  <line x1="520" y1="34" x2="520" y2="280" stroke="#C4C4BC" stroke-width="1"/>

  <text x="120" y="54" fill="#111111" font-size="11" font-family="sans-serif" text-anchor="middle">1. Нагрев (1–3°C/c)</text>
  <text x="270" y="54" fill="#111111" font-size="11" font-family="sans-serif" text-anchor="middle">2. Активация флюса</text>
  <rect x="372" y="40" width="136" height="19" rx="3" fill="#FFF4CC" stroke="#111111" stroke-width="1"/>
  <text x="440" y="53" fill="#0C0C0C" font-size="11" font-family="sans-serif" font-weight="bold" text-anchor="middle">3. Оплавление (TAL)</text>
  <text x="600" y="54" fill="#111111" font-size="11" font-family="sans-serif" text-anchor="middle">4. Охлаждение</text>

  <!-- Кривая профиля (матовый принт, без glow) -->
  <path d="M 60 270 Q 120 200, 180 160 T 360 140 Q 420 120, 440 60 Q 460 60, 520 130 T 660 270 L 660 280 L 60 280 Z"
        fill="#FFF4CC" opacity="0.65"/>
  <path d="M 60 270 Q 120 200, 180 160 T 360 140 Q 420 120, 440 60 Q 460 60, 520 130 T 660 270"
        stroke="#111111" stroke-width="3" stroke-linecap="round"/>

  <!-- Пиковая точка -->
  <circle cx="445" cy="61" r="5" fill="#FFC700" stroke="#111111" stroke-width="1.8"/>
  <rect x="394" y="10" width="112" height="22" rx="3" fill="#FFC700" stroke="#111111" stroke-width="1.5"/>
  <text x="450" y="25" fill="#0C0C0C" font-size="11" font-family="monospace" font-weight="bold" text-anchor="middle">ПИК: {peak_temp}°C</text>

  <!-- Подписи осей -->
  <text x="370" y="308" fill="#111111" font-size="11" font-family="sans-serif" text-anchor="middle">Время цикла оплавления (рефлоу-профиль, ориентир IPC/JEDEC J-STD-020)</text>
  <text x="60" y="328" fill="#4A4A44" font-size="10" font-family="monospace">Точка Плавления · инженерная схема (светлый блокнот)</text>
</svg>"""


def design_visual_package_for_topic(topic_id: int) -> dict:
    """Генерирует полный комплект визуальных материалов для темы #ID."""
    SCHEMATICS_DIR.mkdir(parents=True, exist_ok=True)
    IMAGES_DIR.mkdir(parents=True, exist_ok=True)

    with get_connection() as conn:
        row = conn.execute("SELECT id, title, slug, content_markdown FROM topics WHERE id = ?", (topic_id,)).fetchone()
        if not row:
            return {"status": "error", "message": f"Тема #{topic_id} не найдена"}

    title = row["title"]
    slug = row["slug"] or f"topic-{topic_id}"
    text = row["content_markdown"] or ""

    # 1. Детектируем сплав по реестру
    alloy_key, _ = canonical.detect_alloy(text, title)
    melt_r = canonical.melt_range(alloy_key)
    work_r = canonical.work_range(alloy_key)

    melt_temp = melt_r[1] if melt_r else 183
    peak_temp = (work_r[1] if work_r else 260)

    # 2. Генерируем векторную SVG-схему
    svg_filename = f"{slug}-reflow-profile.svg"
    svg_path = SCHEMATICS_DIR / svg_filename
    svg_code = generate_alloy_reflow_svg(alloy_key, title, melt_temp, peak_temp)
    svg_path.write_text(svg_code, encoding="utf-8")

    # 3. Формируем спецификацию для Hero-баннера
    hero_prompt = (
        f"Bright clean editorial macro photography of a modern soldering workbench matching the notebook-zine style. "
        f"Off-white millimeter grid mat (#F5F5F1), soldering iron tip with molten {canonical.alloy_label(alloy_key)} solder joint, "
        f"clean green PCB with crisp copper pads, translucent amber pine rosin (#FFC700), subtle matte fume wisp, "
        f"even 5000K diffuse daylight softbox, sharp focus, zero neon glow, zero dark cyberpunk background, "
        f"technical editorial print clarity, no humans, no cartoon."
    )
    hero_url = f"/assets/images/hero-{slug}.webp"

    # 4. Собираем контрактный media-блок
    media_data = {
        "hero_image": {
            "url": hero_url,
            "alt": f"Инженерный монтаж и пайка сплавом {canonical.alloy_label(alloy_key)}: {title}",
            "width": 1200,
            "height": 630,
            "prompt": hero_prompt
        },
        "illustrations": [
            {
                "type": "inline_svg",
                "caption": f"Технологический температурный профиль оплавления для {canonical.alloy_label(alloy_key)} ({melt_temp}–{peak_temp} °C)",
                "content_or_url": f"/assets/schematics/{svg_filename}"
            }
        ]
    }

    # 5. Сохраняем в БД и привязываем
    with get_connection() as conn:
        conn.execute(
            "UPDATE topics SET media_json = ?, updated_at = ? WHERE id = ?",
            (json.dumps(media_data, ensure_ascii=False), datetime.now().isoformat(timespec="seconds"), topic_id)
        )
        conn.commit()

    return {
        "status": "success",
        "topic_id": topic_id,
        "alloy": alloy_key,
        "svg_file": str(svg_path.relative_to(ROOT)),
        "media": media_data,
        "summary": f"✓ Отрисована векторная схема {svg_filename} ({melt_temp}–{peak_temp} °C) и сформирован промпт для Hero-обложки."
    }


if __name__ == "__main__":
    import sys
    tid = int(sys.argv[1]) if len(sys.argv) > 1 else 1
    res = design_visual_package_for_topic(tid)
    print(json.dumps(res, ensure_ascii=False, indent=2))
