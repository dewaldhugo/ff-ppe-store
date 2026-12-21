#!/usr/bin/env python3
"""
Prepare Shop by industry images: square centre crop, colour grade, WebP.

Usage:
    pip install pillow numpy
    python tools/grade_industry_images.py <source_dir> public/images/industries

Name each source image by its slug, e.g. assembly.png, oil-gas.jpg.
Outputs {slug}-432.webp and {slug}-864.webp.
"""
import sys
from pathlib import Path

import numpy as np
from PIL import Image

# Per-image correction. Anything not listed gets the base grade.
COOL = {"automotive", "food-hospitality"}       # warm-cast images
TAME = {"logistics", "mining", "oil-gas"}       # heavily saturated orange

BASE = (np.array([[.97, 0, 0], [0, .98, 0], [0, 0, 1.00]]), np.array([.006, .008, .018]))
WARM_FIX = (np.array([[.93, 0, 0], [0, .98, 0], [0, 0, 1.03]]), np.array([.004, .008, .022]))


def saturation_matrix(s: float) -> np.ndarray:
    r, g, b = .2126, .7152, .0722
    return np.array([
        [r + (1 - r) * s, g - g * s, b - b * s],
        [r - r * s, g + (1 - g) * s, b - b * s],
        [r - r * s, g - g * s, b + (1 - b) * s],
    ])


def grade(img: Image.Image, slug: str) -> Image.Image:
    a = np.asarray(img.convert("RGB"), dtype=np.float32) / 255
    matrix, offset = WARM_FIX if slug in COOL else BASE
    a = np.clip(a @ matrix.T + offset, 0, 1)
    a = np.clip(a @ saturation_matrix(.80 if slug in TAME else .88).T, 0, 1)
    a = np.clip((a - .5) * .97 + .5, 0, 1)                 # contrast .97
    return Image.fromarray((a * 255 + .5).astype(np.uint8))


def square(img: Image.Image) -> Image.Image:
    w, h = img.size
    s = min(w, h)
    return img.crop(((w - s) // 2, (h - s) // 2, (w + s) // 2, (h + s) // 2))


def main(src: Path, dst: Path) -> None:
    dst.mkdir(parents=True, exist_ok=True)
    for f in sorted(src.iterdir()):
        if f.suffix.lower() not in {".png", ".jpg", ".jpeg", ".webp"}:
            continue
        slug = f.stem
        out = grade(square(Image.open(f)), slug)
        out.resize((864, 864), Image.LANCZOS).save(dst / f"{slug}-864.webp", "WEBP", quality=74, method=6)
        out.resize((432, 432), Image.LANCZOS).save(dst / f"{slug}-432.webp", "WEBP", quality=78, method=6)
        print(f"{slug}: done")


if __name__ == "__main__":
    if len(sys.argv) != 3:
        sys.exit(__doc__)
    main(Path(sys.argv[1]), Path(sys.argv[2]))
