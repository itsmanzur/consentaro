# wordpress.org banner and icon

The `.png` files one folder up are animated PNGs for the SVN `assets/` folder. wordpress.org accepts no GIF banners, but plays animated PNGs. Do not upload a GIF or SVG icon beside them.

To rebuild (needs Playwright, Python with Pillow, and the Inter and Inter Display fonts installed):

    node build.js /tmp/frames 25
    python3 encode.py /tmp/frames ..

The first frame is the still shown where animation is not played, so keep it a finished picture.
