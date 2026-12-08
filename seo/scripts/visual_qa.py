"""Локальный агент визуального ОТК (Visual QA) для статей «Точка Плавления».

Уровень 1 (Python + Pillow, 0 ₽, <50 мс):
- проверяет наличие файлов изображений на диске, их размер и разрешение;
- сверяет width/height с реальными пропорциями (защита от CLS);
- проверяет loading="eager" fetchpriority="high" на Hero и loading="lazy" на остальных;
- проверяет заполненность alt и figcaption, а также отсутствие синтетического неона/фиолетового перекоса.

Уровень 2 (Локальный Duo-Omni 192.168.31.161:8000, 0 ₽):
- сверяет подписи (alt, figcaption) и разделы вставки с физикой пайки, ГОСТ/IPC и темой статьи;
- автоматически проверяет поддержку Vision (mmproj) на :8080/props.
"""
from __future__ import annotations

import json
import re
import urllib.request
from pathlib import Path
from typing import Any

ROOT = Path(__file__).resolve().parents[2]


def _check_local_vision_capability() -> bool:
    """Проверяет, запущен ли локальный llama-server (:8080) с mmproj (Vision)."""
    try:
        with urllib.request.urlopen("http://192.168.31.161:8080/props", timeout=1.5) as resp:
            if resp.status == 200:
                data = json.loads(resp.read().decode("utf-8"))
                return bool((data.get("modalities") or {}).get("vision"))
    except Exception:
        pass
    return False


def _resolve_local_image(src: str) -> Path | None:
    """Преобразует URL изображения (/public/images/... или /images/...) в безопасный путь внутри ROOT/public."""
    clean = (src or "").strip().split("?", 1)[0]
    if not clean or ".." in clean:
        return None
    if clean.startswith("/public/"):
        rel = clean[len("/public/"):]
    elif clean.startswith("/images/"):
        rel = clean.lstrip("/")
    else:
        return None
    pub_root = (ROOT / "public").resolve()
    cand = (pub_root / rel).resolve()
    if not str(cand).startswith(str(pub_root)):
        return None
    return cand


def _inspect_image_pixels(path: Path) -> dict[str, Any]:
    """Читает реальные размеры файла и оценивает долю неона/фиолетового AI-перекоса."""
    try:
        from PIL import Image
    except ImportError:
        return {"width": 0, "height": 0, "neon_pct": 0.0, "pil_available": False}

    with Image.open(path) as im:
        w, h = im.size
        thumb = im.convert("RGB").resize((96, 54))
        pixels = list(thumb.getdata())
        total = max(1, len(pixels))
        neon_cnt = sum(1 for r, g, b in pixels if b > 170 and r > 130 and g < 95)
        return {
            "width": int(w),
            "height": int(h),
            "neon_pct": round(100.0 * neon_cnt / total, 1),
            "pil_available": True,
        }


def _extract_images_with_sections(text: str) -> list[dict[str, Any]]:
    """Извлекает все <img> (и <figcaption>) вместе с ближайшим заголовком H1/H2."""
    items: list[dict[str, Any]] = []
    heading_positions: list[tuple[int, str]] = [
        (m.start(), m.group(2).strip())
        for m in re.finditer(r"^(#{1,3})\s+(.+)$", text, flags=re.MULTILINE)
    ]

    def _section_at(pos: int) -> str:
        cur = "Введение"
        for h_pos, h_title in heading_positions:
            if h_pos <= pos:
                cur = h_title
            else:
                break
        return cur

    # 1. Ищем <figure>...</figure> и отдельные <img>
    fig_spans: list[tuple[int, int]] = []
    for m in re.finditer(r"<figure\b[^>]*>([\s\S]*?)</figure>", text, flags=re.IGNORECASE):
        fig_spans.append((m.start(), m.end()))
        block = m.group(1)
        img_m = re.search(r"<img\b([^>]+)>", block, flags=re.IGNORECASE)
        if not img_m:
            continue
        cap_m = re.search(r"<figcaption[^>]*>([\s\S]*?)</figcaption>", block, flags=re.IGNORECASE)
        caption = re.sub(r"<[^>]+>", "", cap_m.group(1)).strip() if cap_m else ""
        items.append(_parse_img_attrs(img_m.group(1), caption, _section_at(m.start())))

    for m in re.finditer(r"<img\b([^>]+)>", text, flags=re.IGNORECASE):
        if any(s <= m.start() <= e for s, e in fig_spans):
            continue
        items.append(_parse_img_attrs(m.group(1), "", _section_at(m.start())))

    return items


def _parse_img_attrs(attr_str: str, caption: str, section: str) -> dict[str, Any]:
    def _attr(name: str) -> str:
        m = re.search(rf'\b{name}\s*=\s*["\']([^"\']*)["\']', attr_str, flags=re.IGNORECASE)
        return m.group(1).strip() if m else ""

    return {
        "src": _attr("src"),
        "alt": _attr("alt"),
        "width": _attr("width"),
        "height": _attr("height"),
        "loading": _attr("loading").lower(),
        "fetchpriority": _attr("fetchpriority").lower(),
        "caption": caption,
        "section": section,
    }


def verify_article_images(text: str, title: str = "", use_duo_omni: bool = True) -> dict[str, Any]:
    """Выполняет полный локальный аудит изображений статьи (Pillow + Duo-Omni)."""
    images = _extract_images_with_sections(text or "")
    issues: list[str] = []
    warnings: list[str] = []
    checked_items: list[dict[str, Any]] = []

    if not images:
        return {
            "status": "missing",
            "count": 0,
            "ok_count": 0,
            "local_vision": _check_local_vision_capability(),
            "duo_omni_verdict": "",
            "issues": ["В тексте статьи не найдено ни одной встроенной иллюстрации (<figure>/<img>)."],
            "warnings": [],
            "items": [],
        }

    for idx, img in enumerate(images, start=1):
        src = img["src"]
        item_issues: list[str] = []
        item_warnings: list[str] = []
        local_path = _resolve_local_image(src)
        exists = bool(local_path and local_path.is_file())
        size_kb = round(local_path.stat().st_size / 1024.0, 1) if exists and local_path else 0.0
        px = {"width": 0, "height": 0, "neon_pct": 0.0}

        if not exists:
            item_issues.append(f"Файл не найден на диске: {src}")
        else:
            if size_kb < 5.0 and (local_path.suffix.lower() != ".svg"):
                item_issues.append(f"Подозрительно маленький файл ({size_kb} КБ)")
            if local_path.suffix.lower() in (".png", ".jpg", ".jpeg", ".webp"):
                try:
                    px = _inspect_image_pixels(local_path)
                    if px.get("neon_pct", 0.0) > 12.0:
                        item_warnings.append(f"Возможный AI-неон/фиолетовый перекос ({px['neon_pct']}% пикселей)")
                except Exception as ex:
                    item_warnings.append(f"Не удалось прочитать пиксели: {str(ex)[:60]}")

        if not img["alt"] or len(img["alt"]) < 10:
            item_issues.append("Пустой или слишком короткий alt-тег (< 10 зн.)")
        if not img["caption"]:
            item_warnings.append("Отсутствует подпись <figcaption>")
        if not img["width"] or not img["height"]:
            item_warnings.append("Не указаны width/height (риск CLS)")
        elif px["width"] > 0 and px["height"] > 0:
            try:
                html_ratio = int(img["width"]) / max(1, int(img["height"]))
                real_ratio = px["width"] / max(1, px["height"])
                if abs(html_ratio - real_ratio) > 0.25:
                    item_warnings.append(
                        f"Пропорции width/height ({img['width']}x{img['height']}) расходятся с файлом ({px['width']}x{px['height']})"
                    )
            except ValueError:
                item_warnings.append("Нечисловые width/height")

        if idx == 1:
            if img["loading"] != "eager" or img["fetchpriority"] != "high":
                item_warnings.append("Для обложки (#1) рекомендуется loading=\"eager\" fetchpriority=\"high\"")
        elif img["loading"] != "lazy":
            item_warnings.append(f"Для иллюстрации #{idx} рекомендуется loading=\"lazy\"")

        issues.extend([f"Рис. {idx}: {m}" for m in item_issues])
        warnings.extend([f"Рис. {idx}: {m}" for m in item_warnings])
        checked_items.append({
            "index": idx,
            "src": src,
            "section": img["section"],
            "exists": exists,
            "size_kb": size_kb,
            "real_size": f"{px['width']}x{px['height']}" if px["width"] else "vector/unknown",
            "alt": img["alt"],
            "caption": img["caption"],
            "ok": len(item_issues) == 0,
            "issues": item_issues,
            "warnings": item_warnings,
        })

    # Уровень 2: Локальный Duo-Omni проверяет логическую связность подписей, температур и разделов
    duo_verdict = ""
    if use_duo_omni and checked_items:
        try:
            from writer_practico import call_triad_omni
            summary_lines = [
                f"{it['index']}. Раздел: «{it['section']}» | Файл: {it['src']} ({it['real_size']}, {it['size_kb']} КБ) | alt: «{it['alt']}» | подпись: «{it['caption']}»"
                for it in checked_items
            ]
            duo_prompt = (
                f"Статья: «{title}».\n"
                "Проверь список иллюстраций по правилам ОТК «Точка Плавления» (ПОС-61 плавление 183-190°C, жало 260-350°C, канифоль активна 180-250°C, IPC-A-610: норма θ<30°, брак θ>90°).\n"
                "Список:\n" + "\n".join(summary_lines) + "\n\n"
                "Ответь в 2-3 коротких предложениях: логично ли картинки привязаны к разделам и нет ли ошибок в подписях/температурах?"
            )
            duo_ans = call_triad_omni(
                duo_prompt,
                "Ты инженер ОТК по визуальному контролю. Отвечай кратко и по делу.",
                min_chars=15,
                timeout=12.0,
                fast_qa=True,
            )
            if duo_ans:
                duo_verdict = duo_ans.strip()
        except Exception:
            duo_verdict = ""

    ok_count = sum(1 for it in checked_items if it["ok"])
    status = "ok" if not issues else "issues"
    return {
        "status": status,
        "count": len(checked_items),
        "ok_count": ok_count,
        "local_vision": _check_local_vision_capability(),
        "duo_omni_verdict": duo_verdict,
        "issues": issues,
        "warnings": warnings,
        "items": checked_items,
    }
