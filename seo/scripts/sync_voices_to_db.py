"""Синхронизирует системные промпты из writer_practico.py в seo/data/seo.db (таблица voices)."""
import sys, sqlite3
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / "seo" / "scripts"))

from writer_practico import (
    PRACTICO_SYSTEM_PROMPT,
    PRACTICO2_SYSTEM_PROMPT,
    PRACTICO3_SYSTEM_PROMPT,
    PRACTICO4_SYSTEM_PROMPT,
)

DB_PATH = ROOT / "seo" / "data" / "seo.db"

VOICES = [
    ("practico",  PRACTICO_SYSTEM_PROMPT,  "Practico 1 — инженер"),
    ("practico2", PRACTICO2_SYSTEM_PROMPT, "Practico 2 — голос мастера"),
    ("practico3", PRACTICO3_SYSTEM_PROMPT, "Practico 3 — объяснялка в голосе автора"),
    ("practico4", PRACTICO4_SYSTEM_PROMPT, "Practico 4 — живая инженерная энциклопедия (+SEO/GEO/ГОСТ)"),
]

conn = sqlite3.connect(str(DB_PATH))
cur = conn.cursor()

for voice_id, prompt, name in VOICES:
    cur.execute("SELECT id FROM voices WHERE id=?", (voice_id,))
    row = cur.fetchone()
    if row:
        cur.execute("UPDATE voices SET system_prompt=?, name=? WHERE id=?", (prompt, name, voice_id))
        print(f"[OK] обновлён: {voice_id}")
    else:
        cur.execute("INSERT INTO voices (id, name, system_prompt) VALUES (?,?,?)", (voice_id, name, prompt))
        print(f"[OK] добавлен: {voice_id}")

conn.commit()
conn.close()
print("БД синхронизирована.")
