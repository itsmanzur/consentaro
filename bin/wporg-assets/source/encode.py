"""Turns the frames from build.js into looping animated PNGs named the way wordpress.org wants.

Usage: python3 encode.py <framesDir> <outDir>
wordpress.org takes only .png/.jpg for banners (4 MB) and .png/.gif/.jpg for icons (1 MB);
an animated PNG is a valid .png, and its first frame is the still that other software shows.
"""
import pathlib
import sys

from PIL import Image

LIMIT = {"banner": 4 * 1024 * 1024, "icon": 1024 * 1024}
frames_dir, out_dir = map(pathlib.Path, sys.argv[1:3])
out_dir.mkdir(parents=True, exist_ok=True)

for name, loop_ms, mode, sizes in (
    ("banner", 9600, "RGB", ((1544, 500), (772, 250))),
    ("icon", 4200, "RGBA", ((256, 256), (128, 128))),
):
    files = sorted((frames_dir / name).glob("*.png"))
    source = [Image.open(f).convert(mode) for f in files]
    starts = [int(f.stem) for f in files]
    for size in sizes:
        frames, begin = [], []
        for image, start in zip(source, starts):
            image = image if image.size == size else image.resize(size, Image.LANCZOS)
            if frames and frames[-1].tobytes() == image.tobytes():
                continue
            frames.append(image)
            begin.append(start)
        if name == "banner":
            # One shared 256-colour palette: the art is flat, and it cuts the file to a fraction.
            picks = frames[:: max(1, len(frames) // 12)]
            sheet = Image.new("RGB", (size[0], size[1] * len(picks)))
            for i, image in enumerate(picks):
                sheet.paste(image, (0, i * size[1]))
            palette = sheet.quantize(256, method=Image.Quantize.MEDIANCUT, kmeans=2)
            frames = [f.quantize(palette=palette, dither=Image.Dither.NONE) for f in frames]
        durations = [b - a for a, b in zip(begin, begin[1:] + [loop_ms])]
        target = out_dir / f"{name}-{size[0]}x{size[1]}.png"
        frames[0].save(target, save_all=True, append_images=frames[1:], duration=durations,
                       loop=0, disposal=0, blend=0, optimize=True)
        bytes_ = target.stat().st_size
        assert bytes_ < LIMIT[name], f"{target} is too large"
        print(target.name, len(frames), "frames", sum(durations), "ms", bytes_ // 1024, "KB")
