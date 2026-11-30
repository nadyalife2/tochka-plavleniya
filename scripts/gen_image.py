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

# Фирменный стиль лаборатории «Точка Плавления» (DESIGN.md)
STYLE_PREFIX = (
    "Authentic documentary macro photography inside a clean electronics engineering workshop: "
    "clean paper-toned workbench mat (#FAF6F0), dark graphite tools (#1A1A1A), genuine amber rosin and copper tones (#D97706), "
    "diffuse soft natural overhead ring lighting, 50mm f/2.8 macro lens, crisp focal plane, realistic surface reflections. "
)

STYLE_NEGATIVE_CONSTRAINTS = (
    "Strictly avoid: NO neon glow, NO purple or violet AI gradients, NO cyberpunk lighting, "
    "NO glassmorphism, NO cartoonish 3D rendering, NO futuristic holograms, NO messy dust, natural realistic electronics workshop only."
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
