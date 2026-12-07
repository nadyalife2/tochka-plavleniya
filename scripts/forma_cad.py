#!/usr/bin/env python3
"""scripts/forma_cad.py
Лёгкий CAD-генератор 3D-моделей (.glb) и технических векторных чертежей (.svg)
без Blender и GPU на базе pure-Rust WASM движка forma-3d (wrong-nebula/forma).

Примеры:
  python scripts/forma_cad.py --preset solder_pad --glb remotion-engine/public/models/solder_pad.glb --svg public/images/articles/64/pad-blueprint.svg
  python scripts/forma_cad.py --preset solder_tip --glb remotion-engine/public/models/t12_tip.glb --render scratch/t12_tip.png
  python scripts/forma_cad.py --preset teg_radiator --glb projects/teg_radiator.glb --svg scratch/teg_radiator.svg
  python scripts/forma_cad.py --script scratch/custom.forma --glb out/model.glb --svg out/blueprint.svg
"""
from __future__ import annotations

import argparse
import re
import subprocess
import sys
import tempfile
from pathlib import Path

PRESETS: dict[str, str] = {
    "solder_pad": (
        "pcb = box(20, 20, 1.6) | color(0.11, 0.25, 0.18)\n"
        "pad = cyl(3.2, 0.2) | align_z0(1.6) | color(0.85, 0.47, 0.02)\n"
        "solder = sphere(2.3) | scale(1, 1, 0.55) | align_z0(1.75) | color(0.88, 0.90, 0.94)\n"
    ),
    "solder_tip": (
        "shank = cyl(2.75, 42) | rot(0, 90, 0) | color(0.75, 0.78, 0.82)\n"
        "collar = cyl(3.2, 6) | rot(0, 90, 0) | move(21, 0, 0) | color(0.85, 0.47, 0.02)\n"
        "cone_tip = cone(2.75, 0.6, 14) | rot(0, 90, 0) | move(24, 0, 0) | color(0.88, 0.90, 0.94)\n"
    ),
    "teg_radiator": (
        "base_plate = box(40, 40, 3) | align_z0(0) | color(0.72, 0.75, 0.79)\n"
        "teg_module = box(30, 30, 3.6) | align_z0(3) | color(0.95, 0.95, 0.95)\n"
        "fin_1 = box(40, 2, 18) | move(0, -14, 15.6) | color(0.55, 0.58, 0.62)\n"
        "fin_2 = box(40, 2, 18) | move(0, -7, 15.6) | color(0.55, 0.58, 0.62)\n"
        "fin_3 = box(40, 2, 18) | move(0, 0, 15.6) | color(0.55, 0.58, 0.62)\n"
        "fin_4 = box(40, 2, 18) | move(0, 7, 15.6) | color(0.55, 0.58, 0.62)\n"
        "fin_5 = box(40, 2, 18) | move(0, 14, 15.6) | color(0.55, 0.58, 0.62)\n"
        "heatsink_base = box(40, 40, 2.5) | align_z0(6.6) | color(0.60, 0.63, 0.67)\n"
    ),
}


def apply_design_md_svg_style(svg_path: Path) -> None:
    """Адаптирует фон и цвета чертежа forma-3d под стиль /DESIGN.md (#FAF6F0)."""
    if not svg_path.exists():
        return
    txt = svg_path.read_text(encoding="utf-8", errors="ignore")
    # Подменяем белый/серый фон на тёплую миллиметровку #FAF6F0
    txt = re.sub(r'fill="#ffffff"|fill="white"|fill="#f[0-9a-f]{5}"', 'fill="#FAF6F0"', txt, count=1, flags=re.IGNORECASE)
    if 'fill="#FAF6F0"' not in txt and "<svg" in txt:
        txt = re.sub(
            r"(<svg[^>]*>)",
            r'\1\n  <rect width="100%" height="100%" fill="#FAF6F0"/>',
            txt,
            count=1,
        )
    svg_path.write_text(txt, encoding="utf-8")


def run_forma(
    script_path: Path,
    glb_out: Path | None = None,
    svg_out: Path | None = None,
    render_out: Path | None = None,
    unit: str = "mm",
    view: str = "quad",
    size: int = 512,
) -> int:
    cmd = ["npx", "-y", "forma-3d", "eval", "--scene", "--unit", unit]
    if glb_out:
        glb_out.parent.mkdir(parents=True, exist_ok=True)
        cmd.extend(["--out", str(glb_out)])
    if svg_out:
        svg_out.parent.mkdir(parents=True, exist_ok=True)
        cmd.extend(["--draw", str(svg_out)])
    if render_out:
        render_out.parent.mkdir(parents=True, exist_ok=True)
        cmd.extend(["--render", str(render_out), "--view", view, "--size", str(size)])
    cmd.append(str(script_path))

    proc = subprocess.run(cmd, shell=(sys.platform == "win32"), check=False)
    if proc.returncode == 0 and svg_out:
        apply_design_md_svg_style(svg_out)
    return proc.returncode


def main() -> None:
    parser = argparse.ArgumentParser(description="forma-3d CAD/SVG wrapper for Tochka Plavleniya")
    group = parser.add_mutually_exclusive_group(required=True)
    group.add_argument("--preset", choices=sorted(PRESETS.keys()), help="Встроенный пресет модели")
    group.add_argument("--script", help="Путь к .forma файлу")
    parser.add_argument("--glb", help="Куда сохранить 3D-модель .glb")
    parser.add_argument("--svg", help="Куда сохранить чертёж .svg (forma draw)")
    parser.add_argument("--render", help="Куда сохранить превью .png")
    parser.add_argument("--unit", default="mm", choices=["m", "cm", "mm", "um", "in", "ft"])
    parser.add_argument("--view", default="quad", choices=["quad", "front", "back", "right", "left", "top", "iso"])
    parser.add_argument("--size", type=int, default=512)
    args = parser.parse_args()

    if not (args.glb or args.svg or args.render):
        parser.error("Укажите хотя бы один выходной файл: --glb, --svg или --render")

    glb_p = Path(args.glb) if args.glb else None
    svg_p = Path(args.svg) if args.svg else None
    ren_p = Path(args.render) if args.render else None

    if args.script:
        rc = run_forma(Path(args.script), glb_p, svg_p, ren_p, args.unit, args.view, args.size)
        sys.exit(rc)

    with tempfile.NamedTemporaryFile("w", suffix=".forma", delete=False, encoding="utf-8") as tmp:
        tmp.write(PRESETS[args.preset])
        tmp_path = Path(tmp.name)
    try:
        rc = run_forma(tmp_path, glb_p, svg_p, ren_p, args.unit, args.view, args.size)
        sys.exit(rc)
    finally:
        tmp_path.unlink(missing_ok=True)


if __name__ == "__main__":
    main()
