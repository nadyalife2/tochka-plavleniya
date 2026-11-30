#!/usr/bin/env python3
"""
scripts/gen_broll.py
Генератор B-Roll видео-перебивок через Gemini API (Gemini Omni 1.2 Flash / Veo).
Используется локальными сабагентами agy (footage_editor, drawing_explainer).
"""

import argparse
import os
import sys
import time
from pathlib import Path


def main():
    parser = argparse.ArgumentParser(
        description="Generate B-roll clip via Gemini API (Gemini Omni 1.2 Flash / Veo)"
    )
    parser.add_argument(
        "--prompt",
        required=True,
        help="Visual prompt in English detailing scene, motion, lighting, and textures",
    )
    parser.add_argument(
        "--out",
        required=True,
        help="Output .mp4 path (e.g. projects/01-footage-editor/public/media/solder_macro.mp4)",
    )
    parser.add_argument(
        "--aspect",
        default="9:16",
        choices=["9:16", "16:9"],
        help="Aspect ratio (default: 9:16)",
    )
    parser.add_argument(
        "--image",
        default=None,
        help="Optional path to starting image (Image-to-Video)",
    )
    parser.add_argument(
        "--model",
        default="gemini-omni-1.2-flash",
        help="Model ID (gemini-omni-1.2-flash or veo-2.0-generate-001)",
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
            "Set it in PowerShell before running:\n"
            "  $env:GEMINI_API_KEY=\"AIzaSy...Ваш_Ключ\"\n"
            "Or in bash:\n"
            "  export GEMINI_API_KEY=\"AIzaSy...Ваш_Ключ\"",
            file=sys.stderr,
        )
        sys.exit(1)

    try:
        from google import genai
        from google.genai import types
    except ImportError:
        print(
            "ERROR: google-genai is not installed. Run:\n  pip install google-genai",
            file=sys.stderr,
        )
        sys.exit(1)

    out_path.parent.mkdir(parents=True, exist_ok=True)
    client = genai.Client(api_key=api_key)

    kwargs = {
        "model": args.model,
        "prompt": args.prompt,
        "config": types.GenerateVideosConfig(
            aspect_ratio=args.aspect,
            number_of_videos=1,
        ),
    }

    if args.image:
        img_path = Path(args.image)
        if not img_path.exists():
            print(f"ERROR: Starting image not found: {img_path}", file=sys.stderr)
            sys.exit(1)
        kwargs["image"] = types.Image.from_file(location=str(img_path))

    print(f"Starting video generation ({args.model}, aspect: {args.aspect})...")
    print(f"Prompt: {args.prompt[:120]}...")

    try:
        operation = client.models.generate_videos(**kwargs)
        wait_seconds = 0
        while not operation.done:
            time.sleep(10)
            wait_seconds += 10
            operation = client.operations.get(operation)
            print(f"Waiting for video ({wait_seconds}s elapsed)...", flush=True)

        if not operation.response or not operation.response.generated_videos:
            print("ERROR: No video returned from Gemini API", file=sys.stderr)
            sys.exit(1)

        video = operation.response.generated_videos[0].video
        client.files.download(file=video)
        video.save(str(out_path))
        print(f"SAVED: {out_path}")
    except Exception as e:
        print(f"ERROR during video generation: {e}", file=sys.stderr)
        sys.exit(1)


if __name__ == "__main__":
    main()
