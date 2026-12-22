#!/usr/bin/env python3
"""scripts/gen_image_omni.py
Генератор объёмных 3D-иллюстраций и макро-фотографий через локальный шлюз OmniRoute (:20128).
Использует подключённые в OmniRoute модели NVIDIA FLUX / Gemini Image без отдельных платных ключей.

Пример:
  python scripts/gen_image_omni.py --prompt "3D cutaway of solder joint..." --out public/images/articles/64/art-64-defect-vs-norm-3d.png
"""
from __future__ import annotations

import argparse
import base64
import json
import sys
import urllib.error
import urllib.request
from pathlib import Path

OMNIROUTE_URL = "http://127.0.0.1:20128/v1/images/generations"
OMNIROUTE_KEY = "sk-01a319ba0d286aea-446556-8d390834"

FALLBACK_MODELS = [
    "gemini/gemini-3.1-flash-image",
    "gemini/gemini-3.1-flash-image-preview",
    "gemini/gemini-2.5-flash-image",
    "gemini/gemini-3-pro-image",
    "nvidia/black-forest-labs/flux.1-dev",
]

DESIGN_STYLE_SUFFIX = (
    ", clean Tochka Plavleniya Snyusya notebook-zine editorial style, bright #FFFFFF/#F5F5F1 graph-paper workbench "
    "background, crisp #111111 ink line clarity, restrained triad accents (#FFC700 amber rosin, #8CFF1A lime norm, "
    "#5CE1E6 cyan diagram, #FF6DB6 portal pink defect alert), bright natural studio softbox lighting, opaque framed editorial photo (no fake checkerboard transparency), "
    "zero dark moody charcoal, zero neon, zero purple glow, zero thick side-border stripes, zero fake text clutter."
)


def request_image(model: str, prompt: str, size: str) -> bytes:
    payload: dict[str, object] = {
        "model": model,
        "prompt": prompt,
        "n": 1,
    }
    if "flux.1-schnell" not in model and "nvidia/" not in model:
        payload["size"] = size
        payload["response_format"] = "b64_json"
    data = json.dumps(payload).encode("utf-8")
    req = urllib.request.Request(
        OMNIROUTE_URL,
        data=data,
        headers={
            "Authorization": f"Bearer {OMNIROUTE_KEY}",
            "Content-Type": "application/json",
        },
        method="POST",
    )
    with urllib.request.urlopen(req, timeout=60) as resp:
        res = json.loads(resp.read().decode("utf-8"))

    items = res.get("data") or []
    if not items:
        raise RuntimeError(f"Empty image response from {model}")

    first = items[0]
    if first.get("b64_json"):
        return base64.b64decode(first["b64_json"])
    if first.get("url"):
        with urllib.request.urlopen(first["url"], timeout=30) as img_resp:
            return img_resp.read()
    raise RuntimeError(f"No b64_json or url in response from {model}")


def main() -> None:
    parser = argparse.ArgumentParser(description="Generate 3D/macro image via OmniRoute")
    parser.add_argument("--prompt", required=True, help="English visual prompt")
    parser.add_argument("--out", required=True, help="Output file path (.png or .jpg)")
    parser.add_argument("--size", default="1024x576", help="Image size (e.g. 1024x576 or 1024x1024)")
    parser.add_argument("--model", default="", help="Optional specific OmniRoute image model")
    parser.add_argument("--raw-prompt", action="store_true", help="Do not append /DESIGN.md style suffix")
    args = parser.parse_args()

    out_path = Path(args.out)
    out_path.parent.mkdir(parents=True, exist_ok=True)

    full_prompt = args.prompt if args.raw_prompt else (args.prompt.rstrip(". ") + DESIGN_STYLE_SUFFIX)
    models = [args.model] if args.model else FALLBACK_MODELS

    last_err = None
    for m in models:
        try:
            print(f"[OMNI-IMAGE] Trying {m}...", flush=True)
            img_bytes = request_image(m, full_prompt, args.size)
            out_path.write_bytes(img_bytes)
            print(f"SAVED: {out_path} ({len(img_bytes)} bytes, model={m})")
            return
        except Exception as e:
            last_err = e
            print(f"[WARN] {m} failed: {e}", file=sys.stderr)

    print(f"ERROR: All OmniRoute image models failed. Last error: {last_err}", file=sys.stderr)
    sys.exit(1)


if __name__ == "__main__":
    main()
