import json
import re
import time
import urllib.request

def evaluate_via_smartphone(title: str, text: str):
    ep = "http://192.168.31.161:8080"
    try:
        if urllib.request.urlopen(f"{ep}/health", timeout=1.0).status != 200:
            return None
    except Exception:
        return None

    words = re.findall(r"\b\w+\b", text)
    wc = len(words)
    h2s = re.findall(r"(?m)^##\s+(.+)$", text)[:4]
    h2_str = "; ".join(h2s) if h2s else "Обзор процесса"

    prompt = (
        "<|im_start|>system\n"
        "Ты арт-директор портала Точка Плавления. Верни JSON с оценкой иллюстраций статьи.\n"
        "Правило: 1 визуал на 350-500 слов.<|im_end|>\n"
        "<|im_start|>user\n"
        f"Статья: «{title}». Слов: {wc}.\n"
        f"Разделы: {h2_str}.\n"
        "Оцени нужность картинок и назови главный фокус.<|im_end|>\n"
        "<|im_start|>assistant\n"
        "<think>\n</think>\n"
        '{\n  "total": '
    )

    body = {
        "prompt": prompt,
        "n_predict": 45,
        "temperature": 0.1,
        "stop": ["<|im_end|>", "}"],
    }
    req = urllib.request.Request(
        f"{ep}/completion",
        data=json.dumps(body).encode("utf-8"),
        headers={"Content-Type": "application/json"},
    )
    try:
        with urllib.request.urlopen(req, timeout=18.0) as r:
            raw_content = json.loads(r.read())["content"]
            full_str = '{\n  "total": ' + raw_content.strip()
            if not full_str.endswith("}"):
                full_str += "\n}"
            return json.loads(full_str)
    except Exception as e:
        print("Node err:", e)
        return None

if __name__ == "__main__":
    t0 = time.time()
    res = evaluate_via_smartphone(
        "Самодельный флюс из канифоли",
        "## Состав канифоли\nКанифоль сосновая.\n## Температурное окно\n180-250 градусов C.\n## Брак пайки\nНепропай и окислы.",
    )
    print(f"Done in {time.time()-t0:.1f}s:")
    print(json.dumps(res, indent=2, ensure_ascii=False))
