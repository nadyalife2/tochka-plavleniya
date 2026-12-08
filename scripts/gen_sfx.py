#!/usr/bin/env python3
"""Генератор процедурных микро-звуков верстака (Foley SFX) для Remotion без внешних зависимостей.
Создает WAV-файлы в remotion-engine/public/sfx/:
  - switch_click.wav  : чёткий механический щелчок тумблера паяльной станции
  - pencil_stroke.wav : штрих маркера / карандаша по миллиметровке
  - check_tick.wav    : лёгкий тактильный клик для пунктов чек-листа
"""
from __future__ import annotations

import math
import random
import struct
import wave
from pathlib import Path

SAMPLE_RATE = 44100


def write_wav(path: Path, samples: list[float]) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    with wave.open(str(path), "w") as wf:
        wf.setnchannels(1)
        wf.setsampwidth(2)
        wf.setframerate(SAMPLE_RATE)
        frames = bytearray()
        for s in samples:
            clamped = max(-1.0, min(1.0, s))
            frames.extend(struct.pack("<h", int(clamped * 32767)))
        wf.writeframes(bytes(frames))


def gen_switch_click() -> list[float]:
    dur = 0.09
    n = int(SAMPLE_RATE * dur)
    rng = random.Random(42)
    out = []
    for i in range(n):
        t = i / SAMPLE_RATE
        env = math.exp(-t * 95.0)
        tone = math.sin(2 * math.pi * 1650 * t) * 0.45 + math.sin(2 * math.pi * 420 * t) * 0.35
        noise = (rng.random() * 2 - 1) * 0.35
        out.append((tone + noise) * env * 0.7)
    return out


def gen_pencil_stroke() -> list[float]:
    dur = 0.35
    n = int(SAMPLE_RATE * dur)
    rng = random.Random(77)
    out = []
    prev = 0.0
    for i in range(n):
        t = i / SAMPLE_RATE
        env = math.sin(math.pi * (i / n)) ** 1.2
        raw = rng.random() * 2 - 1
        # Простой high-pass фильтр для шероховатости бумаги
        hp = raw - prev * 0.72
        prev = raw
        out.append(hp * env * 0.22)
    return out


def gen_check_tick() -> list[float]:
    dur = 0.08
    n = int(SAMPLE_RATE * dur)
    out = []
    for i in range(n):
        t = i / SAMPLE_RATE
        env = math.exp(-t * 70.0)
        freq = 920 + 480 * min(1.0, t / 0.025)
        out.append(math.sin(2 * math.pi * freq * t) * env * 0.55)
    return out


def main() -> None:
    root = Path(__file__).resolve().parents[1] / "remotion-engine" / "public" / "sfx"
    write_wav(root / "switch_click.wav", gen_switch_click())
    write_wav(root / "pencil_stroke.wav", gen_pencil_stroke())
    write_wav(root / "check_tick.wav", gen_check_tick())
    print(f"SFX generated in {root}")


if __name__ == "__main__":
    main()
