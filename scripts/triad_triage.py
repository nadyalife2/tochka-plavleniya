#!/usr/bin/env python3
"""scripts/triad_triage.py
Лёгкая делегация микро-оценки и SEO alt-тегов на локальный кластер из 2 смартфонов (Triad-Omni).
Работает по SSE с отключённым <think>, лимитом 40 токенов ответа (15-20 сек) и мгновенным fallback на ПК.

Примеры:
  python scripts/triad_triage.py --mode density --title "Самодельный флюс из канифоли" --words 1250
  python scripts/triad_triage.py --mode alt --title "Температурное окно канифоли 180-250 °C"
  python scripts/triad_triage.py --mode check --title "Пайка меди ПОС-61 при 320 °C по ГОСТ 21931-76"
"""
from __future__ import annotations

import argparse
import json
import sys
import urllib.request
from typing import Optional

import os
import re
import time

ROUTER_ENDPOINTS = [
    os.getenv("DUO_OMNI_URL", "").strip().rstrip("/"),
    "http://192.168.31.161:8000",
    "http://192.168.31.48:8000",
    "http://127.0.0.1:8000",
]

NODES = [
    ("Node-1 Mi10T (9B)", "http://192.168.31.161:8080/completion"),
    ("Node-2 NordN10 (8B)", "http://192.168.31.57:8081/completion"),
]


def _query_router(prompt: str, max_tokens: int = 120, timeout: float = 60.0) -> Optional[tuple[str, str]]:
    body = json.dumps(
        {
            "model": "qwen3.5-9b-tochka",
            "messages": [
                {"role": "system", "content": "Ты строгий инженер-редактор. Отвечай кратко на русском без лишних слов."},
                {"role": "user", "content": prompt},
            ],
            "max_tokens": max_tokens,
            "temperature": 0.1,
        },
        ensure_ascii=False,
    ).encode("utf-8")

    for ep in ROUTER_ENDPOINTS:
        if not ep:
            continue
        for attempt in range(2):
            try:
                req = urllib.request.Request(
                    f"{ep}/v1/chat/completions",
                    data=body,
                    headers={"Content-Type": "application/json"},
                    method="POST",
                )
                with urllib.request.urlopen(req, timeout=timeout) as resp:
                    obj = json.loads(resp.read().decode("utf-8"))
                tier = str(obj.get("tier") or "")
                text = str(obj["choices"][0]["message"]["content"] or "")
                text = re.sub(r"<think>.*?</think>", "", text, flags=re.DOTALL).strip()
                if "BUSY_SHEDDING" in tier or text.startswith("⏳ Мозг сейчас занят"):
                    if attempt == 0:
                        time.sleep(4.0)
                        continue
                    break
                if text:
                    return f"Duo-Omni Router ({ep})", text
                break
            except Exception:
                break
    return None


def query_phone(prompt: str, max_tokens: int = 60, timeout: float = 45.0) -> Optional[tuple[str, str]]:
    routed = _query_router(prompt, max_tokens=max(max_tokens, 120), timeout=max(timeout, 60.0))
    if routed:
        return routed
    payload = {
        "prompt": (
            "<|im_start|>system\n"
            "Ты строгий инженер-редактор. Отвечай кратко на русском без лишних слов.<|im_end|>\n"
            f"<|im_start|>user\n{prompt}<|im_end|>\n"
            "<|im_start|>assistant\n<think>\n</think>\n"
        ),
        "n_predict": max_tokens,
        "temperature": 0.1,
        "stream": True,
        "stop": ["<|im_end|>", "<|endoftext|>", "\n\n"],
    }
    data = json.dumps(payload).encode("utf-8")

    for name, url in NODES:
        try:
            req = urllib.request.Request(
                url, data=data, headers={"Content-Type": "application/json"}, method="POST"
            )
            chunks: list[str] = []
            with urllib.request.urlopen(req, timeout=timeout) as resp:
                for raw_line in resp:
                    line = raw_line.decode("utf-8", errors="ignore").strip()
                    if not line.startswith("data: "):
                        continue
                    body = line[6:].strip()
                    if body == "[DONE]":
                        break
                    try:
                        obj = json.loads(body)
                        if obj.get("content"):
                            chunks.append(obj["content"])
                        if obj.get("stop"):
                            break
                    except Exception:
                        pass
            text = "".join(chunks).strip()
            if text:
                return name, text
        except Exception:
            continue
    return None


def local_fallback(mode: str, title: str, words: int) -> str:
    if mode == "density":
        count = max(2, min(5, round(max(words, 400) / 420)))
        return f"ПК-эвристика: {count} иллюстраций (норма 1 на 350–500 слов; обложка + SVG-схемы по теме)."
    if mode == "alt":
        clean = " ".join(title.split()[:10])
        return f"Инженерная схема и фото по теме: {clean}"
    return "ПК-проверка: укажите сплав (ПОС-61), температуру с пробелом (°C) и ГОСТ/IPC."


def main() -> None:
    parser = argparse.ArgumentParser(description="Triad-Omni edge triage (2 smartphones)")
    parser.add_argument("--mode", choices=["density", "alt", "check"], default="density")
    parser.add_argument("--title", required=True, help="Короткий заголовок или тезис (до 150 символов)")
    parser.add_argument("--words", type=int, default=900, help="Количество слов в статье (для density)")
    args = parser.parse_args()

    title_short = args.title.strip()[:160]
    if args.mode == "density":
        prompt = (
            f"Статья: «{title_short}», объём {args.words} слов. Норма: 1 картинка на 400 слов. "
            "Напиши в 1 строку: сколько картинок нужно и какие форматы (SVG/Macro/3D)."
        )
    elif args.mode == "alt":
        prompt = f"Составь короткий технический alt-тег для фото/схемы (до 10 слов, без кавычек): {title_short}"
    else:
        prompt = f"Проверь тезис на наличие стандарта ГОСТ/IPC и температуры (°C) в 1 строку: {title_short}"

    res = query_phone(prompt)
    if res:
        node_name, answer = res
        print(json.dumps({"source": node_name, "mode": args.mode, "result": answer}, ensure_ascii=False))
    else:
        fb = local_fallback(args.mode, title_short, args.words)
        print(json.dumps({"source": "pc_fallback", "mode": args.mode, "result": fb}, ensure_ascii=False))


if __name__ == "__main__":
    main()
