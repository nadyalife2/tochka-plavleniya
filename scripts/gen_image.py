#!/usr/bin/env python3
"""
scripts/gen_image.py
Генератор растровых иллюстраций для статей «Точка Плавления» через Gemini API (Imagen 3).
Строго соблюдает лабораторно-инженерную эстетику /DESIGN.md:
тёплый верстак, бумага #FAF6F0, графит #1A1A1A, янтарь #D97706, без фиолетового ИИ-неона.
"""

import argparse
import os
import sys
from pathlib import Path

# Фирменный стиль «Точка Плавления · Снюся» (tетрадь-справочник на светлой миллиметровке + triad-акценты)
STYLE_PREFIX = (
    "Clean editorial technical illustration / documentary macro workbench visual for the Tochka Plavleniya "
    "notebook-zine redesign: bright off-white graph-paper/mat background (#FFFFFF / #F5F5F1), crisp graphite-black "
    "ink outlines and sharp contours (#111111), restrained brand triad accents matching the site palette — "
    "rosin amber (#FFC700), acceptance lime (#8CFF1A), technical cyan (#5CE1E6), portal pink (#FF6DB6). "
    "Opaque editorial illustration meant to sit strictly inside a crisp 1.5px rounded frame — no fake transparent checkerboard. "
    "Even bright natural softbox lighting, high clarity, zero visual clutter, fits seamlessly inside a rounded "
    "white .zine-card with 1.5px #111111 outline. "
)

STYLE_NEGATIVE_CONSTRAINTS = (
    "Strictly avoid: NO dark moody charcoal backgrounds, NO neon glow, NO purple or violet AI gradients, "
    "NO cyberpunk lighting, NO glassmorphism, NO thick left-edge stripes, NO futuristic holograms, "
    "NO illegible fake text, NO messy dirty workbench, NO watermarks."
)


def main():
    parser = argparse.ArgumentParser(
        description="Generate article illustration via Imagen 3 adhering to DESIGN.md style"
    )
    parser.add_argument(
        "--prompt",
        required=True,
        help="Technical subject description (e.g. 'Molten Sn61Pb39 solder droplet on copper trace with rosin flux')",
    )
    parser.add_argument(
        "--out",
        required=True,
        help="Output image path (e.g. public/images/articles/64/rosin_macro.jpg)",
    )
    parser.add_argument(
        "--aspect",
        default="16:9",
        choices=["16:9", "4:3", "1:1", "9:16"],
        help="Aspect ratio (default: 16:9)",
    )
    parser.add_argument(
        "--model",
        default="imagen-3.0-generate-002",
        help="Model ID (default: imagen-3.0-generate-002)",
    )
    parser.add_argument(
        "--force",
        action="store_true",
        help="Overwrite if file already exists",
    )

    args = parser.parse_args()
    out_path = Path(args.out)

    if out_path.exists() and not args.force:
        print(f"SKIP: {out_path} already exists (use --force to regenerate)")
        return

    api_key = os.environ.get("GEMINI_API_KEY")
    if not api_key:
        print(
            "ERROR: GEMINI_API_KEY environment variable is not set.\n"
            "Set it before running:\n"
            "  $env:GEMINI_API_KEY=\"AIzaSy...\"",
            file=sys.stderr,
        )
        sys.exit(1)

    try:
        from google import genai
        from google.genai import types
    except ImportError:
        print(
            "ERROR: google-genai is not installed. Run: pip install google-genai",
            file=sys.stderr,
        )
        sys.exit(1)

    out_path.parent.mkdir(parents=True, exist_ok=True)
    client = genai.Client(api_key=api_key)

    full_prompt = f"{STYLE_PREFIX} Subject: {args.prompt}. {STYLE_NEGATIVE_CONSTRAINTS}"
    print(f"Generating illustration via {args.model} ({args.aspect})...")
    print(f"Subject: {args.prompt[:100]}...")

    try:
        result = client.models.generate_images(
            model=args.model,
            prompt=full_prompt,
            config=types.GenerateImagesConfig(
                number_of_images=1,
                aspect_ratio=args.aspect,
                output_mime_type="image/jpeg",
            ),
        )

        if not result.generated_images:
            print("ERROR: No image returned from Imagen API", file=sys.stderr)
            sys.exit(1)

        img_bytes = result.generated_images[0].image.image_bytes
        out_path.write_bytes(img_bytes)
        print(f"SAVED: {out_path} ({len(img_bytes)} bytes)")
    except Exception as e:
        print(f"ERROR during image generation: {e}", file=sys.stderr)
        sys.exit(1)


if __name__ == "__main__":
    main()
