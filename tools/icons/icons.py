#!/usr/bin/env python3
"""
The site's icons: the logo's flask, its cracks reduced to one path that forks.

    python tools/icons/icons.py          (needs Pillow and rsvg-convert)

favicon.svg beside this is drawn by hand. This makes from it favicon.ico (32 and 48; the 16 is drawn
below, pixel by pixel, as nothing shrinks well to that) and images/apple-touch-icon.png,
images/choosology31.gif, the 16-color one in Choosology 3.1's title bar, and
images/choosology31-large.gif, the same with a black outline for its About window, which is white.
"""
import io
import os
import subprocess

from PIL import Image

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.dirname(os.path.dirname(HERE))
SVG = os.path.join(HERE, 'favicon.svg')


def pixels(rows, colors):
    im = Image.new('RGBA', (16, 16), (0, 0, 0, 0))
    assert len(rows) == 16 and all(len(r) == 16 for r in rows), [len(r) for r in rows]
    for y, row in enumerate(rows):
        for x, c in enumerate(row):
            if c != '.':
                im.putpixel((x, y), colors[c] + (255,))
    return im


# K ink, L pale glass, V violet, H the halo that shows on a dark tab
TAB = pixels([
    '...HHHHHHHHHH...',
    '...HKKKKKKKKH...',
    '...HHKLLLLKHH...',
    '....HKLLLLKH....',
    '....HKLLLLKH....',
    '....HKLLLLKH....',
    '...HHKLLLLKHH...',
    '...HKLLLLLLKH...',
    '..HHKVVKKVVKHH..',
    '..HKVVVKKVVVKH..',
    '.HHKVVVKKVVVKHH.',
    '.HKVVVKVVKVVVKH.',
    'HHKVVKVVVVKVVKHH',
    'HKVVKVVVVVVKVVKH',
    'HKKKKKKKKKKKKKKH',
    'HHHHHHHHHHHHHHHH',
], {'K': (27, 27, 36), 'L': (219, 217, 237), 'V': (104, 80, 170), 'H': (243, 242, 250)})

# The 16 colors every PC had: W white, S silver, M magenta, P purple, K black
WINDOW = pixels([
    '....WWWWWWWW....',
    '....WSSSSSSS....',
    '.....W....S.....',
    '.....W....S.....',
    '.....W....S.....',
    '.....W.W..S.....',
    '....W......S....',
    '....W...W..S....',
    '...WMMMKKMPPS...',
    '...WMMMKKMMPS...',
    '..WMMMMKKMMPPS..',
    '..WMMMKMMKMMPS..',
    '.WMMMKMMMMKMPPS.',
    '.WMMKMMMMMMKMPS.',
    '.WPPPPPPPPPPPPS.',
    '..SSSSSSSSSSSS..',
], {'W': (255, 255, 255), 'S': (192, 192, 192), 'M': (255, 0, 255), 'P': (128, 0, 128), 'K': (0, 0, 0)})


def drawn(size):
    png = subprocess.run(['rsvg-convert', '-w', str(size), '-h', str(size), SVG], check=True, capture_output=True).stdout
    return Image.open(io.BytesIO(png)).convert('RGBA')


def window_large():
    """The drawing at 32, every pixel put on one of the old colors: lit from the left, shaded by a checker."""
    sharp = open(SVG).read().replace('<svg ', '<svg shape-rendering="crispEdges" ').split('\n')
    del sharp[1]                                                          # no halo
    png = subprocess.run(['rsvg-convert', '-w', '32', '-h', '32'], input='\n'.join(sharp).encode(), check=True, capture_output=True).stdout
    src, out = Image.open(io.BytesIO(png)).convert('RGBA'), Image.new('RGBA', (32, 32), (0, 0, 0, 0))
    for y in range(32):
        row = [x for x in range(32) if src.getpixel((x, y))[3] > 127]
        for x in row:
            r, g, b, _ = src.getpixel((x, y))
            right = x - row[0] > (row[-1] - row[0]) * 0.72
            if b < 80:
                c = (0, 0, 0)
            elif r > 180:
                c = (192, 192, 192) if x - row[0] > (row[-1] - row[0]) * 0.55 else (255, 255, 255)
            else:
                c = (128, 0, 128) if right or (x - row[0] > (row[-1] - row[0]) * 0.55 and (x + y) % 2) else (255, 0, 255)
            out.putpixel((x, y), c + (255,))
    return out


def gif(im, name):
    flat, clear = im.convert('RGB').quantize(15), 15
    flat.putdata([clear if a == 0 else i for i, a in zip(flat.tobytes(), im.getchannel('A').tobytes())])
    flat.save(os.path.join(ROOT, 'images', name), transparency=clear)


def main():
    drawn(48).save(os.path.join(ROOT, 'favicon.ico'), sizes=[(16, 16), (32, 32), (48, 48)], append_images=[TAB, drawn(32)])
    touch = Image.new('RGBA', (180, 180), (236, 240, 247, 255))         # phones fill what's see-through with black
    touch.alpha_composite(drawn(156), (12, 12))
    touch.convert('RGB').save(os.path.join(ROOT, 'images', 'apple-touch-icon.png'), optimize=True)
    gif(WINDOW, 'choosology31.gif')
    gif(window_large(), 'choosology31-large.gif')


if __name__ == '__main__':
    main()
