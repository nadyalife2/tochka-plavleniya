#!/usr/bin/env python3
"""Бесплатная генерация русской озвучки (edge-tts) и пословных субтитров для Remotion.
Ноль токенов и ноль затрат на API.

Использование:
  python scripts/tts_subtitles.py --text "При перегреве канифоли..." --out projects/article-64/public/audio/voice.mp3 --captions projects/article-64/src/captions.json
"""
from __future__ import annotations

import argparse
import asyncio
import json
import sys
from pathlib import Path


async def synthesize(text: str, voice: str, out_mp3: Path, out_captions: Path | None) -> None:
    try:
        import edge_tts
    except ImportError:
        print(
            "Ошибка: пакет edge-tts не установлен. Установите: pip install edge-tts",
            file=sys.stderr,
        )
        sys.exit(1)

    out_mp3.parent.mkdir(parents=True, exist_ok=True)
    communicate = edge_tts.Communicate(text, voice)
    submaker = edge_tts.SubMaker()

    captions = []
    with open(out_mp3, "wb") as audio_file:
        async for chunk in communicate.stream():
            if chunk["type"] == "audio":
                audio_file.write(chunk["data"])
            elif chunk["type"] in ("WordBoundary", "SentenceBoundary"):
                submaker.feed(chunk)
                if chunk["type"] == "WordBoundary":
                    offset_ms = int(chunk["offset"] / 10_000)
                    duration_ms = int(chunk["duration"] / 10_000)
                    captions.append({
                        "text": chunk["text"],
                        "startMs": offset_ms,
                        "endMs": offset_ms + max(duration_ms, 80),
                        "timestampMs": offset_ms,
                        "confidence": 1.0,
                    })

    print(f"AUDIO_SAVED: {out_mp3}")
    if out_captions:
        out_captions.parent.mkdir(parents=True, exist_ok=True)
        out_captions.write_text(json.dumps(captions, ensure_ascii=False, indent=2), encoding="utf-8")
        print(f"CAPTIONS_SAVED: {out_captions} ({len(captions)} words)")


def main() -> None:
    parser = argparse.ArgumentParser(description="Бесплатный TTS + пословные субтитры для Remotion")
    parser.add_argument("--text", required=True, help="Текст дикторской озвучки")
    parser.add_argument("--voice", default="ru-RU-DmitryNeural", help="Голос (по умолчанию ru-RU-DmitryNeural)")
    parser.add_argument("--out", required=True, help="Путь сохранения .mp3")
    parser.add_argument("--captions", default="", help="Путь сохранения captions.json для @remotion/captions")
    args = parser.parse_args()

    out_mp3 = Path(args.out)
    out_captions = Path(args.captions) if args.captions else None
    asyncio.run(synthesize(args.text, args.voice, out_mp3, out_captions))


if __name__ == "__main__":
    main()
