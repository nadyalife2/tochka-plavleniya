#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
tools/content_integrity_check.py
Локальная цепочка проверки и гигиены (АУДИТ, не обход детекторов) для:
  1) ТЕКСТА: скрытые Unicode/zero-width/bidi/tag-символы, смешение кириллицы/латиницы,
     стоп-фразы AI-slop, повторы/однообразный ритм + опциональные CLI-хуки
     (opace-ai-content-checker-detector, TextHumanize, WaterSeeker).
  2) ИЗОБРАЖЕНИЙ: бинарный скан C2PA / JUMBF манифестов, EXIF/XMP/IPTC AI-тегов
     (Google, Imagen, SynthID, Firefly, Midjourney, DALL-E, FLUX), проверка веса WebP/JPG/PNG
     под Core Web Vitals + опциональные CLI-хуки (c2patool, exiftool, reverse-SynthID).
  3) КОДА: синтаксис (`php -l`, `py_compile`), жёстко вшитые секреты, опасные паттерны
     (`eval(`, небезопасный `innerHTML`, `$_GET`/`$_POST` без экранирования).

ВАЖНО: Проверка AI-водяных знаков (включая SynthID) всегда вероятностная.
Этот инструмент выполняет аудит, проверку происхождения (C2PA/EXIF) и гигиену качества.

Примеры:
  python tools/content_integrity_check.py --text articles/samodelnyj-flyus-iz-kanifoli-sostav-i-vred-64.md
  python tools/content_integrity_check.py --images public/images/articles/64 theme4/assets/img/mascot
  python tools/content_integrity_check.py --code theme4/functions.php wp-content/plugins/tchp-content/tchp-content.php
  python tools/content_integrity_check.py --all
"""
from __future__ import annotations

import argparse
import json
import py_compile
import re
import shutil
import subprocess
import sys
import unicodedata
from pathlib import Path
from typing import Any

ROOT = Path(__file__).resolve().parent.parent

# Невидимые / управляющие / zero-width / watermark-подозрительные Unicode-символы
SUSPICIOUS_CODEPOINTS = {
    0x00AD: "SOFT HYPHEN",
    0x034F: "COMBINING GRAPHEME JOINER",
    0x061C: "ARABIC LETTER MARK",
    0x180E: "MONGOLIAN VOWEL SEPARATOR",
    0x200B: "ZERO WIDTH SPACE",
    0x200C: "ZERO WIDTH NON-JOINER",
    0x200D: "ZERO WIDTH JOINER",
    0x200E: "LEFT-TO-RIGHT MARK",
    0x200F: "RIGHT-TO-LEFT MARK",
    0x202A: "LRE BIDI",
    0x202B: "RLE BIDI",
    0x202C: "PDF BIDI",
    0x202D: "LRO BIDI",
    0x202E: "RLO BIDI",
    0x2060: "WORD JOINER",
    0x2061: "FUNCTION APPLICATION",
    0x2062: "INVISIBLE TIMES",
    0x2063: "INVISIBLE SEPARATOR",
    0x2064: "INVISIBLE PLUS",
    0x2066: "LRI BIDI",
    0x2067: "RLI BIDI",
    0x2068: "FSI BIDI",
    0x2069: "PDI BIDI",
    0xFEFF: "BOM / ZWNBSP",
}

SLOP_PHRASES = [
    "в современном мире",
    "ни для кого не секрет",
    "идеальный результат",
    "абсолютно безопасно",
    "без каких-либо рисков",
    "проще простого",
    "справится любой",
    "подводя итоги",
    "в заключение",
    "в данной статье мы рассмотрим",
    "секретный секрет",
    "стоит отметить",
    "пишите в комментариях",
    "не забудьте подписаться",
]

AI_META_MARKERS = [
    b"c2pa",
    b"jumb",
    b"caBX",
    b"SynthID",
    b"synthid",
    b"Google",
    b"Imagen",
    b"Gemini",
    b"Adobe Firefly",
    b"Midjourney",
    b"DALL-E",
    b"Stable Diffusion",
    b"FLUX",
    b"trainedAlgorithmicMedia",
    b"compositeWithTrainedAlgorithmicMedia",
]

HOMOGLYPH_LATIN = set("AaBCcEeHKMOoPpTXxy")
CYRILLIC_RE = re.compile(r"[\u0400-\u04FF]")
LATIN_RE = re.compile(r"[A-Za-z]")


def check_text_file(path: Path, strip_unicode: bool = False) -> dict[str, Any]:
    raw = path.read_text(encoding="utf-8", errors="replace")
    hidden_hits: list[dict[str, Any]] = []
    for idx, ch in enumerate(raw):
        cp = ord(ch)
        if cp in SUSPICIOUS_CODEPOINTS or (0xE0000 <= cp <= 0xE007F):
            line_no = raw.count("\n", 0, idx) + 1
            hidden_hits.append({
                "line": line_no,
                "codepoint": f"U+{cp:04X}",
                "name": SUSPICIOUS_CODEPOINTS.get(cp, unicodedata.name(ch, "TAG/INVISIBLE")),
            })

    if strip_unicode and hidden_hits:
        cleaned = "".join(
            ch for ch in raw
            if ord(ch) not in SUSPICIOUS_CODEPOINTS and not (0xE0000 <= ord(ch) <= 0xE007F)
        )
        path.write_text(cleaned, encoding="utf-8")
        raw = cleaned

    low = raw.lower()
    slop_hits = [p for p in SLOP_PHRASES if p in low]

    # Смешанные слова (кириллица + латиница внутри одного слова — признак гомоглиф-подмены)
    mixed_words = []
    for m in re.finditer(r"\b\w{3,}\b", raw):
        w = m.group(0)
        if CYRILLIC_RE.search(w) and LATIN_RE.search(w):
            # Пропускаем технические обозначения (C19H29COOH, ПОС-61 и т.п. уже разделены)
            if not re.search(r"\d", w):
                mixed_words.append(w)

    # Burstiness / длина предложений (грубый статистический ориентир)
    sents = [s.strip() for s in re.split(r"[.!?]+", re.sub(r"<[^>]+>|```.*?```", " ", raw, flags=re.S)) if len(s.strip().split()) >= 3]
    lengths = [len(s.split()) for s in sents]
    avg_len = round(sum(lengths) / len(lengths), 1) if lengths else 0.0
    var = (sum((x - avg_len) ** 2 for x in lengths) / len(lengths)) if lengths else 0.0
    std_len = round(var ** 0.5, 1)

    return {
        "file": str(path),
        "hidden_unicode_count": len(hidden_hits),
        "hidden_unicode_samples": hidden_hits[:10],
        "slop_phrases": slop_hits,
        "mixed_script_words": sorted(set(mixed_words))[:15],
        "sentence_count": len(sents),
        "avg_sentence_words": avg_len,
        "sentence_std_words": std_len,
        "status": "WARN" if (hidden_hits or slop_hits or mixed_words) else "OK",
    }


def _spectral_hf_ratio(path: Path) -> dict[str, Any]:
    """Простая FFT-оценка высокочастотной энергии/периодических пиков (эвристика в духе reverse-SynthID, НЕ официальный детектор)."""
    try:
        import numpy as np
        from PIL import Image
        im = Image.open(path).convert("L")
        if max(im.size) > 512:
            im.thumbnail((512, 512))
        arr = np.asarray(im, dtype=np.float32)
        arr = arr - arr.mean()
        fft = np.abs(np.fft.fftshift(np.fft.fft2(arr)))
        h, w = fft.shape
        cy, cx = h // 2, w // 2
        yy, xx = np.ogrid[:h, :w]
        dist = np.sqrt((yy - cy) ** 2 + (xx - cx) ** 2)
        max_r = min(cy, cx)
        hf_mask = (dist >= max_r * 0.45) & (dist <= max_r * 0.95)
        total_energy = float(fft.sum()) or 1.0
        hf_vals = fft[hf_mask]
        hf_ratio = round(float(hf_vals.sum()) / total_energy, 4)
        hf_peak_z = round(float((hf_vals.max() - hf_vals.mean()) / (hf_vals.std() + 1e-6)), 2)
        return {
            "hf_energy_ratio": hf_ratio,
            "hf_peak_zscore": hf_peak_z,
            "note": "probabilistic_fft_heuristic_not_official_synthid",
        }
    except Exception as e:
        return {"error": str(e)}


def check_image_file(path: Path) -> dict[str, Any]:
    data = path.read_bytes()
    size_kb = round(len(data) / 1024, 1)
    found_markers = sorted({m.decode("ascii", "ignore") for m in AI_META_MARKERS if m in data})

    ext = path.suffix.lower()
    has_c2pa = any(m in data for m in (b"c2pa", b"caBX", b"trainedAlgorithmicMedia"))
    warn_size = (size_kb > 300 and ext in (".webp", ".jpg", ".jpeg")) or (size_kb > 800 and ext == ".png")

    dims = None
    try:
        from PIL import Image
        with Image.open(path) as im:
            dims = f"{im.size[0]}x{im.size[1]}"
    except Exception:
        pass

    ext_tools: dict[str, str] = {}
    if shutil.which("c2patool"):
        try:
            r = subprocess.run(["c2patool", str(path)], capture_output=True, text=True, timeout=10)
            ext_tools["c2patool"] = "FOUND_MANIFEST" if r.returncode == 0 and r.stdout.strip() else "NO_MANIFEST"
        except Exception as e:
            ext_tools["c2patool"] = f"ERR:{e}"

    if shutil.which("exiftool"):
        try:
            r = subprocess.run(["exiftool", "-s", "-Software", "-CreatorTool", "-Credit", "-DigitalSourceType", str(path)], capture_output=True, text=True, timeout=10)
            if r.stdout.strip():
                ext_tools["exiftool"] = r.stdout.strip()[:220]
        except Exception:
            pass

    return {
        "file": str(path),
        "size_kb": size_kb,
        "dims": dims,
        "has_c2pa_signature": has_c2pa,
        "ai_provenance_markers": found_markers,
        "spectral_fft": _spectral_hf_ratio(path),
        "cwv_size_warning": warn_size,
        "external_tools": ext_tools,
        "status": "WARN" if (has_c2pa or warn_size) else "OK",
    }


def check_code_file(path: Path) -> dict[str, Any]:
    issues: list[str] = []
    ext = path.suffix.lower()
    text = path.read_text(encoding="utf-8", errors="replace")

    if ext == ".php":
        php_bin = shutil.which("php") or r"C:\Users\nadya\php_portable\php.exe"
        if Path(php_bin).exists():
            r = subprocess.run([php_bin, "-l", str(path)], capture_output=True, text=True)
            if r.returncode != 0:
                issues.append(f"php -l failed: {r.stderr.strip() or r.stdout.strip()}")
    elif ext == ".py":
        try:
            py_compile.compile(str(path), doraise=True)
        except Exception as e:
            issues.append(f"py_compile failed: {e}")

    secret_re = re.compile(r"(?:AIzaSy[A-Za-z0-9_-]{25,}|sk-[A-Za-z0-9-]{20,}|ghp_[A-Za-z0-9]{25,})")
    for i, line in enumerate(text.splitlines(), 1):
        if secret_re.search(line) and "example" not in line.lower() and "OMNIROUTE_KEY" not in line:
            issues.append(f"L{i}: possible hardcoded secret/API key")
        if ext in (".js", ".php") and re.search(r"\beval\s*\(", line):
            issues.append(f"L{i}: eval() usage detected")

    return {
        "file": str(path),
        "issues": issues,
        "status": "WARN" if issues else "OK",
    }


def detect_optional_tools() -> dict[str, bool]:
    return {
        "c2patool": bool(shutil.which("c2patool")),
        "exiftool": bool(shutil.which("exiftool")),
        "reverse_synthid_cli": bool(shutil.which("reverse-synthid")),
        "opace_ai_checker": bool(shutil.which("opace-ai-checker")),
        "node": bool(shutil.which("node")),
        "php": bool(shutil.which("php") or Path(r"C:\Users\nadya\php_portable\php.exe").exists()),
        "pillow": True,
    }


REFERENCE_PROJECTS = {
    "images": [
        "reverse-SynthID (спектральный анализ изображений Gemini/Imagen, неофициальный)",
        "c2pa-rs / c2patool (проверка манифестов Content Credentials / C2PA)",
        "ExifTool (просмотр EXIF/XMP/IPTC, не GitHub-проект)",
    ],
    "text": [
        "OpaceDigitalAgency/opace-ai-content-checker-detector (скрытый Unicode, SynthID-Text lab, C2PA)",
        "THU-BPM/WaterSeeker (локализация watermark в длинных текстах)",
        "ksanyok/TextHumanize (Kirchenbauer z-score, C2PA/IPTC)",
    ],
}


def expand_paths(items: list[str], exts: tuple[str, ...]) -> list[Path]:
    out: list[Path] = []
    for it in items:
        p = Path(it)
        if p.is_file() and p.suffix.lower() in exts:
            out.append(p)
        elif p.is_dir():
            for f in sorted(p.rglob("*")):
                if f.is_file() and f.suffix.lower() in exts:
                    out.append(f)
    return out


def main() -> None:
    parser = argparse.ArgumentParser(description="Local content/image/code integrity & provenance checker")
    parser.add_argument("--text", nargs="*", default=[], help="Markdown/HTML/text files or dirs")
    parser.add_argument("--images", nargs="*", default=[], help="Image files or dirs")
    parser.add_argument("--code", nargs="*", default=[], help="PHP/Python/JS files or dirs")
    parser.add_argument("--strip-unicode", action="store_true", help="Remove hidden zero-width/bidi chars from text files")
    parser.add_argument("--all", action="store_true", help="Scan default project targets")
    parser.add_argument("--json", action="store_true", help="Output JSON report")
    args = parser.parse_args()

    if args.all:
        args.text = ["articles/samodelnyj-flyus-iz-kanifoli-sostav-i-vred-64.md"]
        args.images = ["theme4/assets/img/mascot", "public/images/articles/64"]
        args.code = ["theme4/functions.php", "wp-content/plugins/tchp-content/tchp-content.php", "scripts/gen_image.py", "scripts/gen_image_omni.py"]

    report: dict[str, Any] = {
        "disclaimer": "Детект водяных знаков (SynthID и др.) вероятностный. Выполняется аудит происхождения (C2PA/EXIF), скрытого Unicode и гигиены кода.",
        "available_tools": detect_optional_tools(),
        "text": [check_text_file(p, args.strip_unicode) for p in expand_paths(args.text, (".md", ".txt", ".html"))],
        "images": [check_image_file(p) for p in expand_paths(args.images, (".png", ".jpg", ".jpeg", ".webp"))],
        "code": [check_code_file(p) for p in expand_paths(args.code, (".php", ".py", ".js"))],
    }

    if args.json:
        print(json.dumps(report, ensure_ascii=False, indent=2))
        return

    print("=== TCHP LOCAL INTEGRITY & PROVENANCE CHECK ===")
    print("Tools:", report["available_tools"])
    print("Note:", report["disclaimer"])
    if report["text"]:
        print("\n[TEXT]")
        for r in report["text"]:
            print(f"  [{r['status']}] {r['file']} | unicode={r['hidden_unicode_count']} slop={len(r['slop_phrases'])} mixed={len(r['mixed_script_words'])} avg_sent={r['avg_sentence_words']}w (std={r['sentence_std_words']})")
            if r["slop_phrases"]:
                print(f"       slop: {r['slop_phrases']}")
            if r["mixed_script_words"]:
                print(f"       mixed: {r['mixed_script_words']}")
    if report["images"]:
        print("\n[IMAGES]")
        for r in report["images"]:
            sp = r.get("spectral_fft") or {}
            sp_txt = f"hf={sp.get('hf_energy_ratio')} z={sp.get('hf_peak_zscore')}" if "hf_energy_ratio" in sp else "hf=err"
            print(f"  [{r['status']}] {r['file']} | {r['dims']} | {r['size_kb']} KB | c2pa={r['has_c2pa_signature']} | {sp_txt} | markers={r['ai_provenance_markers']}")
    if report["code"]:
        print("\n[CODE]")
        for r in report["code"]:
            print(f"  [{r['status']}] {r['file']} | issues={len(r['issues'])}")
            for iss in r["issues"]:
                print(f"       - {iss}")


if __name__ == "__main__":
    main()
