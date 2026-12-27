#!/usr/bin/env python3
"""
Draw the My Office pixel art (images/office/*.png).

Every room layer is a 320x200 transparent PNG drawn on the same grid, so layers
stack in the browser (mystuff/office.php) and any variant can be swapped in.
The page scales them up with crisp pixels.

    python tools/office-art.py [output dir]     (needs Pillow)

Grid (native pixels): back wall y 0-129, floor y 130-199.
  bookshelf x 4-60 · filing cabinet x 64-96 · desk x 98-222 (top surface y 108)
  window view x 126-192, y 22-76 · window frame + sill x 118-200, y 18-84 · CLIC tube x 200-216 · display shelf x 220-281 (y 62)
  corner x 226-282 (floor) · door x 286-316, in the wall (y 40-129)
Hotspot and pedestal positions in style/choosology.css follow this grid.
"""

import os
import random
import sys

from PIL import Image

W, H = 320, 200
WALL_BOTTOM = 130
DESK_TOP = 108

# ---------------------------------------------------------------- palette
INK = (36, 33, 40)
SHADOW = (24, 22, 28)
WHITE = (240, 236, 222)
PAPER = (226, 220, 198)
PAPER_SH = (196, 188, 164)
BRASS = (200, 156, 72)
BRASS_LT = (236, 198, 112)
BRASS_DK = (140, 104, 46)
RED = (170, 64, 56)
RED_DK = (120, 44, 42)
BLUE = (70, 102, 150)
BLUE_DK = (48, 70, 108)
GREEN = (86, 126, 82)
GREEN_DK = (58, 90, 60)
TEAL = (72, 128, 128)
OCHRE = (196, 150, 70)
STEEL = (150, 158, 164)
STEEL_LT = (186, 194, 198)
STEEL_DK = (104, 112, 120)
STEEL_XDK = (72, 78, 88)
WOOD = (150, 98, 58)
WOOD_LT = (182, 128, 80)
WOOD_DK = (106, 66, 40)
WOOD_XDK = (74, 46, 30)
BEIGE = (210, 196, 166)
BEIGE_LT = (230, 220, 194)
BEIGE_DK = (170, 154, 122)
BEIGE_XDK = (130, 116, 92)
CARD = (186, 148, 98)
CARD_DK = (146, 112, 72)


def shade(c, k):
    return tuple(max(0, min(255, int(v * k))) for v in c[:3])


def mix(a, b, t):
    return tuple(int(a[i] + (b[i] - a[i]) * t) for i in range(3))


class Canvas:
    """A layer with a few pixel-art primitives. Colors may carry alpha."""

    def __init__(self, w=W, h=H):
        self.w, self.h = w, h
        self.im = Image.new("RGBA", (w, h), (0, 0, 0, 0))
        self.px = self.im.load()

    def put(self, x, y, c):
        if not (0 <= x < self.w and 0 <= y < self.h):
            return
        if len(c) == 3 or c[3] >= 255:
            self.px[x, y] = (c[0], c[1], c[2], 255)
            return
        a = c[3] / 255.0
        if a <= 0:
            return
        r, g, b, da = self.px[x, y]
        da /= 255.0
        oa = a + da * (1 - a)
        if oa <= 0:
            return
        nr = (c[0] * a + r * da * (1 - a)) / oa
        ng = (c[1] * a + g * da * (1 - a)) / oa
        nb = (c[2] * a + b * da * (1 - a)) / oa
        self.px[x, y] = (int(nr), int(ng), int(nb), int(oa * 255))

    def clear(self, x, y):
        if 0 <= x < self.w and 0 <= y < self.h:
            self.px[x, y] = (0, 0, 0, 0)

    def rect(self, x0, y0, x1, y1, c):
        for y in range(y0, y1 + 1):
            for x in range(x0, x1 + 1):
                self.put(x, y, c)

    def hline(self, x0, x1, y, c):
        self.rect(x0, y, x1, y, c)

    def vline(self, x, y0, y1, c):
        self.rect(x, y0, x, y1, c)

    def box(self, x0, y0, x1, y1, fill, edge=INK):
        """Filled rectangle with a 1px outline."""
        self.rect(x0, y0, x1, y1, edge)
        if x1 - x0 >= 2 and y1 - y0 >= 2:
            self.rect(x0 + 1, y0 + 1, x1 - 1, y1 - 1, fill)

    def bevel(self, x0, y0, x1, y1, fill, light=None, dark=None, edge=INK):
        """Outlined box with a light top-left and dark bottom-right inner edge."""
        light = light or shade(fill, 1.18)
        dark = dark or shade(fill, 0.78)
        self.box(x0, y0, x1, y1, fill, edge)
        self.hline(x0 + 1, x1 - 1, y0 + 1, light)
        self.vline(x0 + 1, y0 + 1, y1 - 1, light)
        self.hline(x0 + 1, x1 - 1, y1 - 1, dark)
        self.vline(x1 - 1, y0 + 2, y1 - 1, dark)

    def dither(self, x0, y0, x1, y1, c, phase=0):
        for y in range(y0, y1 + 1):
            for x in range(x0, x1 + 1):
                if (x + y + phase) % 2 == 0:
                    self.put(x, y, c)

    def disc(self, cx, cy, r, c):
        for y in range(int(cy - r), int(cy + r) + 1):
            for x in range(int(cx - r), int(cx + r) + 1):
                if (x - cx) ** 2 + (y - cy) ** 2 <= r * r + 0.3:
                    self.put(x, y, c)

    def ellipse(self, cx, cy, rx, ry, c):
        for y in range(int(cy - ry), int(cy + ry) + 1):
            for x in range(int(cx - rx), int(cx + rx) + 1):
                if ((x - cx) / max(rx, 0.5)) ** 2 + ((y - cy) / max(ry, 0.5)) ** 2 <= 1.0:
                    self.put(x, y, c)

    def line(self, x0, y0, x1, y1, c):
        dx, dy = abs(x1 - x0), -abs(y1 - y0)
        sx = 1 if x0 < x1 else -1
        sy = 1 if y0 < y1 else -1
        err = dx + dy
        while True:
            self.put(x0, y0, c)
            if x0 == x1 and y0 == y1:
                break
            e2 = 2 * err
            if e2 >= dy:
                err += dy
                x0 += sx
            if e2 <= dx:
                err += dx
                y0 += sy

    def shadow_under(self, x0, x1, y, depth=3, alpha=70):
        """Soft floor shadow below a standing object."""
        for i in range(depth):
            a = int(alpha * (1 - i / depth))
            self.hline(x0 - i, x1 + i, y + i, (0, 0, 0, a))

    def save(self, path):
        self.im.save(path)


# ---------------------------------------------------------------- window views
WIN = (122, 18, 196, 80)          # frame outer box
OPEN = (126, 22, 192, 76)         # glass opening (view layer fills this)


def sky(cv, top, bottom, x0, y0, x1, y1, bands=6):
    for y in range(y0, y1 + 1):
        t = (y - y0) / max(1, (y1 - y0))
        t = round(t * bands) / bands
        cv.hline(x0, x1, y, mix(top, bottom, t))


def view_courtyard():
    cv = Canvas()
    x0, y0, x1, y1 = OPEN
    sky(cv, (168, 180, 186), (204, 208, 204), x0, y0, x1, y1)
    # far building with window grid
    cv.rect(x0, 40, x0 + 40, y1, (150, 150, 142))
    for wy in range(44, y1, 7):
        for wx in range(x0 + 3, x0 + 38, 7):
            cv.rect(wx, wy, wx + 3, wy + 3, (112, 120, 124))
    cv.rect(x0 + 41, 52, x1, y1, (164, 160, 150))
    cv.hline(x0 + 41, x1, 52, (184, 180, 170))
    for wx in range(x0 + 44, x1, 6):
        cv.rect(wx, 57, wx + 2, 62, (122, 128, 130))
    # courtyard wall and paving
    cv.rect(x0, 66, x1, y1, (138, 136, 128))
    cv.hline(x0, x1, 66, (160, 158, 150))
    for px in range(x0, x1, 9):
        cv.vline(px, 67, y1, (124, 122, 116))
    # bare tree
    tx = x0 + 50
    cv.vline(tx, 48, 66, (84, 76, 70))
    cv.line(tx, 56, tx - 6, 48, (84, 76, 70))
    cv.line(tx, 54, tx + 7, 45, (84, 76, 70))
    cv.line(tx, 60, tx + 5, 55, (84, 76, 70))
    for (lx, ly) in [(tx - 7, 46), (tx - 4, 44), (tx + 6, 43), (tx + 9, 46), (tx + 2, 42), (tx - 1, 47)]:
        cv.disc(lx, ly, 3, (122, 134, 110))
        cv.put(lx - 1, ly - 1, (146, 156, 128))
    return cv


def view_dusk():
    cv = Canvas()
    x0, y0, x1, y1 = OPEN
    sky(cv, (64, 58, 112), (232, 150, 96), x0, y0, x1, y1, bands=8)
    cv.disc(x0 + 46, 62, 7, (250, 204, 132))
    cv.disc(x0 + 46, 62, 5, (255, 226, 160))
    # campus skyline silhouettes with lit windows
    rnd = random.Random(7)
    sil = (46, 40, 70)
    blocks = [(x0, 54, 12), (x0 + 12, 46, 9), (x0 + 21, 58, 14), (x0 + 35, 50, 8),
              (x0 + 43, 60, 12), (x0 + 55, 44, 6)]
    for bx, by, bw in blocks:
        cv.rect(bx, by, min(x1, bx + bw - 1), y1, sil)
        for wy in range(by + 3, y1 - 1, 4):
            for wx in range(bx + 2, min(x1, bx + bw - 2), 3):
                if rnd.random() < 0.35:
                    cv.put(wx, wy, (250, 214, 120))
    # observatory dome
    cv.ellipse(x0 + 58, 44, 5, 4, sil)
    cv.vline(x0 + 58, 38, 40, sil)
    cv.rect(x0, 72, x1, y1, (36, 32, 54))
    return cv


def view_rain():
    cv = Canvas()
    x0, y0, x1, y1 = OPEN
    sky(cv, (112, 120, 128), (150, 156, 160), x0, y0, x1, y1)
    cv.rect(x0, 50, x0 + 26, y1, (110, 114, 118))
    cv.rect(x0 + 30, 58, x1, y1, (118, 122, 124))
    cv.rect(x0, 70, x1, y1, (100, 104, 108))
    rnd = random.Random(11)
    for _ in range(70):
        sx = rnd.randint(x0, x1)
        sy = rnd.randint(y0, y1)
        ln = rnd.randint(3, 7)
        for i in range(ln):
            px, py = sx - i // 3, sy + i
            if x0 <= px <= x1 and py <= y1:        # streaks stay in the glass
                cv.put(px, py, (190, 198, 206, 150))
    for _ in range(26):
        dx, dy = rnd.randint(x0 + 1, x1 - 1), rnd.randint(y0 + 1, y1 - 2)
        cv.put(dx, dy, (214, 222, 228))
        cv.put(dx, dy + 1, (160, 168, 176))
    return cv


# ---------------------------------------------------------------- wallpaper
def wall_base(cv, fill):
    cv.rect(0, 0, W - 1, WALL_BOTTOM - 1, fill)


def cut_window(cv):
    x0, y0, x1, y1 = OPEN
    for y in range(y0, y1 + 1):
        for x in range(x0, x1 + 1):
            cv.clear(x, y)


def wall_light_falloff(cv):
    """Darken the wall gently toward the corners and the ceiling."""
    for y in range(0, WALL_BOTTOM):
        for x in range(W):
            d = abs(x - 160) / 160.0
            a = int(26 * d * d + (10 if y < 6 else 0))
            if a > 0:
                cv.put(x, y, (0, 0, 0, a))


def wallpaper_plain():
    cv = Canvas()
    base = (128, 148, 124)
    wall_base(cv, base)
    # subtle vertical paint rolls and a chair rail
    for x in range(0, W, 12):
        cv.vline(x, 0, 92, shade(base, 0.96))
    cv.rect(0, 94, W - 1, WALL_BOTTOM - 1, (112, 132, 110))
    cv.hline(0, W - 1, 92, (150, 168, 144))
    cv.hline(0, W - 1, 93, (92, 108, 90))
    wall_light_falloff(cv)
    cut_window(cv)
    return cv


def wallpaper_blueprint():
    cv = Canvas()
    base = (62, 92, 128)
    wall_base(cv, base)
    minor = (76, 108, 146)
    major = (104, 138, 176)
    for x in range(0, W, 8):
        cv.vline(x, 0, WALL_BOTTOM - 1, major if x % 32 == 0 else minor)
    for y in range(0, WALL_BOTTOM, 8):
        cv.hline(0, W - 1, y, major if y % 32 == 0 else minor)
    # faint drafting marks
    ink = (150, 178, 206)
    cv.line(70, 104, 116, 104, ink)
    cv.vline(70, 101, 107, ink)
    cv.vline(116, 101, 107, ink)
    for i in range(12):
        cv.put(240 + i * 4, 112, ink)
    cv.ellipse(268, 14, 8, 8, ink)
    cv.ellipse(268, 14, 6, 6, base)
    wall_light_falloff(cv)
    cut_window(cv)
    return cv


def wallpaper_cork():
    cv = Canvas()
    base = (176, 132, 84)
    wall_base(cv, base)
    rnd = random.Random(3)
    for _ in range(2600):
        x, y = rnd.randrange(W), rnd.randrange(WALL_BOTTOM)
        cv.put(x, y, rnd.choice([(158, 116, 72), (194, 150, 98), (146, 106, 66)]))
    # pin holes and a couple of stray pins
    for _ in range(40):
        cv.put(rnd.randrange(W), rnd.randrange(WALL_BOTTOM - 4), (96, 70, 46))
    for (px, py, c) in [(96, 12, RED), (214, 108, BLUE), (24, 20, OCHRE), (300, 18, GREEN)]:
        cv.rect(px, py, px + 1, py + 1, c)
        cv.put(px + 1, py + 2, INK)
    # frame strip at the top and a wood chair rail
    cv.rect(0, 0, W - 1, 2, WOOD_DK)
    cv.rect(0, 94, W - 1, 96, WOOD)
    cv.hline(0, W - 1, 94, WOOD_LT)
    cv.hline(0, W - 1, 96, WOOD_XDK)
    wall_light_falloff(cv)
    cut_window(cv)
    return cv


# ---------------------------------------------------------------- flooring
def floor_rows():
    """Rows that grow toward the viewer, for a hint of depth."""
    rows, y, h = [], WALL_BOTTOM, 5
    while y < H:
        rows.append((y, min(H - 1, y + h - 1)))
        y += h
        h += 1
    return rows


def floor_shade(cv):
    # darker toward the back wall
    for y in range(WALL_BOTTOM, WALL_BOTTOM + 10):
        a = int(70 * (1 - (y - WALL_BOTTOM) / 10))
        cv.hline(0, W - 1, y, (0, 0, 0, a))


def flooring_linoleum():
    cv = Canvas()
    base = (176, 170, 150)
    cv.rect(0, WALL_BOTTOM, W - 1, H - 1, base)
    rnd = random.Random(5)
    for _ in range(1500):
        x, y = rnd.randrange(W), rnd.randrange(WALL_BOTTOM, H)
        cv.put(x, y, rnd.choice([(152, 146, 128), (196, 190, 170), (140, 136, 122), (160, 150, 120)]))
    for y0, y1 in floor_rows()[::2]:
        cv.hline(0, W - 1, y0, (160, 154, 136))
    for x in range(0, W, 40):
        cv.line(x, WALL_BOTTOM, x + (x - 160) // 4, H - 1, (160, 154, 136))
    floor_shade(cv)
    return cv


def flooring_tile():
    cv = Canvas()
    a, b = (190, 184, 166), (98, 104, 104)
    for ri, (y0, y1) in enumerate(floor_rows()):
        # tiles widen toward the viewer, centered on the room
        t = (y0 - WALL_BOTTOM) / (H - WALL_BOTTOM)
        tw = int(14 + 12 * t)
        off = (W // 2) % tw
        for x in range(-tw, W + tw, tw):
            col = a if ((x - off) // tw + ri) % 2 == 0 else b
            cv.rect(x + off, y0, x + off + tw - 1, y1, col)
        cv.hline(0, W - 1, y0, (70, 74, 76, 90))
    floor_shade(cv)
    return cv


def flooring_wood():
    cv = Canvas()
    rnd = random.Random(9)
    tones = [(150, 102, 62), (138, 92, 56), (162, 112, 70), (128, 86, 52)]
    for ri, (y0, y1) in enumerate(floor_rows()):
        x = -rnd.randint(0, 40)
        while x < W:
            ln = rnd.randint(36, 70)
            c = rnd.choice(tones)
            cv.rect(max(0, x), y0, min(W - 1, x + ln - 1), y1, c)
            for _ in range(ln // 10):
                gx = x + rnd.randint(2, max(3, ln - 3))
                gy = rnd.randint(y0, y1)
                cv.hline(gx, gx + rnd.randint(2, 6), gy, shade(c, 0.88))
            cv.vline(x, y0, y1, WOOD_XDK)
            x += ln
        cv.hline(0, W - 1, y0, WOOD_XDK)
        cv.hline(0, W - 1, y0 + 1, (184, 134, 86, 110))
    floor_shade(cv)
    return cv


# ---------------------------------------------------------------- window frame (its own slot)
def draw_window_frame(cv):
    """The painted frame, mullions and sill around the glass (OPEN stays clear)."""
    x0, y0, x1, y1 = WIN
    frame, frame_lt, frame_dk = (222, 214, 194), (240, 234, 218), (170, 160, 140)
    cv.rect(x0, y0, x1, y1, frame)
    cv.rect(OPEN[0], OPEN[1], OPEN[2], OPEN[3], (0, 0, 0, 0))
    for y in range(OPEN[1], OPEN[3] + 1):
        for x in range(OPEN[0], OPEN[2] + 1):
            cv.clear(x, y)
    cv.hline(x0, x1, y0, INK)
    cv.vline(x0, y0, y1, INK)
    cv.vline(x1, y0, y1, INK)
    cv.hline(x0 + 1, x1 - 1, y0 + 1, frame_lt)
    cv.hline(OPEN[0] - 1, OPEN[2] + 1, OPEN[1] - 1, frame_dk)
    mx = (OPEN[0] + OPEN[2]) // 2
    cv.rect(mx - 1, OPEN[1], mx + 1, OPEN[3], frame)
    cv.vline(mx + 1, OPEN[1], OPEN[3], frame_dk)
    cv.rect(OPEN[0], 48, OPEN[2], 50, frame)
    cv.hline(OPEN[0], OPEN[2], 50, frame_dk)
    # glass glint
    for i in range(5):
        cv.put(OPEN[0] + 3 + i, OPEN[1] + 6 - i, (255, 255, 255, 90))
        cv.put(mx + 4 + i, 54 + 6 - i, (255, 255, 255, 70))
    # sill
    cv.rect(x0 - 4, y1, x1 + 4, y1 + 3, frame)
    cv.hline(x0 - 4, x1 + 4, y1, frame_lt)
    cv.hline(x0 - 4, x1 + 4, y1 + 3, INK)
    cv.vline(x0 - 4, y1, y1 + 3, INK)
    cv.vline(x1 + 4, y1, y1 + 3, INK)
    cv.hline(x0 - 3, x1 + 3, y1 + 4, (0, 0, 0, 60))



def frame_painted():
    cv = Canvas()
    draw_window_frame(cv)
    return cv


def frame_broken_blinds():
    """Venetian blinds that have seen better days: gaps, a bent slat, one hanging loose."""
    cv = Canvas()
    draw_window_frame(cv)
    x0, y0, x1, y1 = OPEN
    slat, slat_dk, slat_lt = (226, 220, 200), (176, 168, 146), (244, 240, 226)
    cv.rect(x0 - 1, y0, x1 + 1, y0 + 2, (204, 198, 178))          # head rail
    cv.hline(x0 - 1, x1 + 1, y0, slat_lt)
    cv.hline(x0 - 1, x1 + 1, y0 + 3, (0, 0, 0, 60))
    for lx in (x0 + 14, x1 - 14):                                  # ladder cords
        cv.vline(lx, y0 + 3, 62, (150, 146, 136))
    rows = list(range(y0 + 5, 66, 4))
    missing = {rows[4], rows[5]}                                    # a gap where two slats fell out
    for i, y in enumerate(rows):
        if y in missing:
            continue
        if i == 2:                                                  # a bent slat, kinked in the middle
            mid = (x0 + x1) // 2
            cv.line(x0, y, mid, y + 2, slat)
            cv.line(mid, y + 2, x1, y, slat)
            cv.line(x0, y + 1, mid, y + 3, slat_dk)
            cv.line(mid, y + 3, x1, y + 1, slat_dk)
            continue
        if i == len(rows) - 1:                                      # the bottom slat hangs from one cord
            cv.line(x0 + 14, y, x1 - 2, y + 14, slat)
            cv.line(x0 + 14, y + 1, x1 - 2, y + 15, slat_dk)
            continue
        cv.hline(x0, x1, y, slat)
        cv.hline(x0, x1, y + 1, slat_dk)
        cv.put(x0, y, slat_lt)
    # bottom rail, pulled up crooked on the left
    cv.line(x0, 64, x0 + 30, 66, (196, 188, 166))
    cv.line(x0, 65, x0 + 30, 67, slat_dk)
    # pull cord with a tassel, dangling to the sill
    cv.vline(x1 - 4, y0 + 3, y1 + 6, (120, 112, 100))
    cv.rect(x1 - 5, y1 + 6, x1 - 3, y1 + 8, (196, 160, 96))
    return cv


# ---------------------------------------------------------------- room fixtures (always present)
DOOR = (286, 40, 316, WALL_BOTTOM - 1)   # in the wall, so it ends where the floor begins
SHELF = (220, 62, 281, 67)        # display shelf plank under the three pedestals
PEDESTAL_X = (223, 242, 261)      # pedestal left edges (18 px wide, y 41-58)


def fixtures():
    cv = Canvas()
    # ceiling molding and baseboard
    cv.rect(0, 0, W - 1, 3, (214, 206, 186))
    cv.hline(0, W - 1, 4, (150, 142, 124))
    cv.rect(0, WALL_BOTTOM - 5, W - 1, WALL_BOTTOM - 1, (90, 82, 72))
    cv.hline(0, W - 1, WALL_BOTTOM - 5, (122, 112, 98))

    # Degrees: two framed diplomas (x 66-118, y 20-52)
    for fx in (68, 94):
        cv.rect(fx + 1, 21, fx + 23, 51, (0, 0, 0, 50))
        cv.box(fx, 20, fx + 22, 50, WOOD_DK)
        cv.rect(fx + 2, 22, fx + 20, 48, PAPER)
        cv.hline(fx + 5, fx + 17, 26, INK)
        cv.hline(fx + 4, fx + 18, 30, PAPER_SH)
        cv.hline(fx + 4, fx + 18, 33, PAPER_SH)
        cv.hline(fx + 6, fx + 16, 36, PAPER_SH)
        cv.disc(fx + 16, 43, 3, RED)
        cv.put(fx + 15, 47, RED_DK)
        cv.put(fx + 17, 47, RED_DK)
        cv.hline(fx + 4, fx + 11, 44, INK)
    # Results: wall chart on a clip board (x 70-114, y 58-98)
    cv.rect(71, 59, 115, 99, (0, 0, 0, 50))
    cv.box(70, 58, 114, 98, (120, 92, 60))
    cv.rect(73, 62, 111, 96, WHITE)
    cv.rect(86, 55, 98, 61, STEEL)
    cv.hline(86, 98, 55, INK)
    cv.vline(86, 55, 61, INK)
    cv.vline(98, 55, 61, INK)
    cv.vline(77, 66, 92, INK)
    cv.hline(77, 108, 92, INK)
    for i, h in enumerate([6, 10, 8, 15, 12, 20]):
        bx = 80 + i * 5
        cv.rect(bx, 92 - h, bx + 3, 91, [BLUE, TEAL, BLUE, GREEN, TEAL, RED][i])
    cv.line(79, 86, 85, 80, RED_DK)
    cv.line(85, 80, 95, 77, RED_DK)
    cv.line(95, 77, 107, 68, RED_DK)

    # CLIC pneumatic tube from the ceiling into a receiver box (x 200-218)
    cv.rect(205, 4, 211, 70, STEEL)
    cv.vline(205, 4, 70, INK)
    cv.vline(211, 4, 70, INK)
    cv.vline(206, 4, 70, STEEL_LT)
    cv.vline(210, 4, 70, STEEL_DK)
    for by in (16, 40):
        cv.rect(204, by, 212, by + 2, BRASS)
        cv.hline(204, 212, by, BRASS_LT)
        cv.hline(204, 212, by + 2, BRASS_DK)
    cv.bevel(200, 70, 216, 98, (122, 134, 128), edge=INK)
    cv.rect(203, 74, 213, 84, SHADOW)
    cv.rect(204, 76, 212, 82, (60, 64, 70))
    cv.rect(205, 77, 211, 81, BRASS)              # capsule waiting in the hatch
    cv.hline(205, 211, 77, BRASS_LT)
    cv.rect(203, 88, 213, 92, PAPER)              # label plate
    cv.hline(205, 211, 90, INK)
    cv.disc(208, 95, 1, RED)                      # message lamp

    # display shelf for the three pedestals (x 222-292)
    sx0, sy0, sx1, sy1 = SHELF
    for bx in (226, 274):
        cv.rect(bx, sy1 + 1, bx + 2, sy1 + 7, STEEL_DK)
        cv.vline(bx, sy1 + 1, sy1 + 7, INK)
    cv.rect(sx0, sy0, sx1, sy1, WOOD)
    cv.hline(sx0, sx1, sy0, WOOD_LT)
    cv.hline(sx0, sx1, sy1, WOOD_XDK)
    cv.vline(sx0, sy0, sy1, INK)
    cv.vline(sx1, sy0, sy1, INK)
    cv.hline(sx0 + 1, sx1 - 1, sy1 + 1, (0, 0, 0, 70))
    for px in PEDESTAL_X:
        cv.rect(px + 1, sy0 - 3, px + 16, sy0 - 1, (176, 168, 150))  # plinth
        cv.hline(px + 1, px + 16, sy0 - 3, (206, 200, 184))
        cv.vline(px + 1, sy0 - 3, sy0 - 1, INK)
        cv.vline(px + 16, sy0 - 3, sy0 - 1, INK)

    # a door, set into the wall: casing all round, meeting the baseboard; nothing opens it
    dx0, dy0, dx1, dy1 = DOOR
    casing = (196, 188, 168)
    cv.rect(dx0 - 3, dy0 - 3, dx1 + 3, dy1, casing)
    cv.hline(dx0 - 2, dx1 + 2, dy0 - 2, (220, 212, 192))
    cv.vline(dx0 - 3, dy0 - 3, dy1, INK)
    cv.vline(dx1 + 3, dy0 - 3, dy1, INK)
    cv.hline(dx0 - 3, dx1 + 3, dy0 - 3, INK)
    cv.rect(dx0 - 2, dy1 - 5, dx0 - 1, dy1, shade(casing, 0.88))    # plinth blocks
    cv.rect(dx1 + 1, dy1 - 5, dx1 + 2, dy1, shade(casing, 0.88))
    cv.bevel(dx0, dy0, dx1, dy1, WOOD)
    cv.bevel(dx0 + 4, dy0 + 6, dx1 - 4, dy0 + 38, shade(WOOD, 0.92))
    cv.rect(dx0 + 7, dy0 + 9, dx1 - 7, dy0 + 29, (150, 176, 180))  # frosted glass
    cv.dither(dx0 + 7, dy0 + 9, dx1 - 7, dy0 + 29, (190, 210, 210))
    cv.rect(dx0 + 9, dy0 + 16, dx1 - 9, dy0 + 22, BRASS)            # name plate
    cv.hline(dx0 + 9, dx1 - 9, dy0 + 16, BRASS_LT)
    cv.hline(dx0 + 11, dx1 - 11, dy0 + 19, BRASS_DK)
    cv.bevel(dx0 + 4, dy0 + 43, dx1 - 4, dy1 - 7, shade(WOOD, 0.92))
    cv.rect(dx0 + 1, dy0 + 48, dx0 + 3, dy0 + 51, BRASS)            # knob
    cv.put(dx0 + 1, dy0 + 48, BRASS_LT)
    cv.rect(dx0 + 1, dy0 + 1, dx1 - 1, dy0 + 2, (0, 0, 0, 70))      # it stands back from its casing
    cv.vline(dx0 + 1, dy0 + 3, dy1 - 1, (0, 0, 0, 40))
    cv.hline(dx0, dx1, dy1, WOOD_XDK)                               # threshold

    # Resources: filing cabinet with a camera and a box of slides (x 64-96)
    cv.shadow_under(64, 96, 151)
    cv.bevel(64, 108, 96, 150, STEEL)
    for dy in (110, 124, 138):
        cv.bevel(67, dy, 93, dy + 11, STEEL)
        cv.rect(75, dy + 4, 85, dy + 6, STEEL_DK)
        cv.hline(76, 84, dy + 5, STEEL_LT)
        cv.rect(78, dy + 2, 82, dy + 3, PAPER)
    # camera
    cv.box(68, 97, 86, 107, (58, 56, 60))
    cv.rect(71, 95, 76, 97, (58, 56, 60))
    cv.hline(71, 76, 94, INK)
    cv.disc(77, 102, 4, INK)
    cv.disc(77, 102, 3, (92, 108, 128))
    cv.disc(76, 101, 1, (180, 200, 220))
    cv.rect(83, 99, 84, 100, (230, 220, 170))
    # slide box
    cv.box(87, 101, 95, 107, (196, 92, 70))
    cv.hline(88, 94, 102, (224, 128, 100))

    # wall clock above the door
    cx, cy = 302, 22
    cv.disc(cx + 1, cy + 1, 7, (0, 0, 0, 50))
    cv.disc(cx, cy, 7, INK)
    cv.disc(cx, cy, 6, WHITE)
    cv.vline(cx, cy - 4, cy, INK)
    cv.hline(cx, cx + 3, cy, INK)
    for (tx, ty) in [(cx, cy - 5), (cx + 5, cy), (cx, cy + 5), (cx - 5, cy)]:
        cv.put(tx, ty, STEEL_DK)
    return cv


def desk_props():
    """Ledger and nameplate, always on the desk top (y 108)."""
    cv = Canvas()
    # ledger: a thick green cloth-bound book with a gold band (x 164-184)
    cv.hline(164, 185, 108, (0, 0, 0, 70))
    cv.box(164, 99, 184, 107, GREEN_DK)
    cv.rect(165, 100, 183, 101, GREEN)
    cv.rect(165, 104, 183, 106, PAPER)                 # page edges
    cv.hline(165, 183, 105, PAPER_SH)
    cv.rect(170, 100, 178, 102, BRASS)                 # gold label
    cv.hline(171, 177, 101, BRASS_DK)
    cv.vline(164, 99, 107, INK)
    cv.line(176, 98, 184, 96, OCHRE)                   # pencil on top
    cv.put(184, 96, INK)
    # nameplate (x 187-205)
    cv.hline(187, 205, 108, (0, 0, 0, 70))
    cv.box(187, 101, 205, 107, WOOD_DK)
    cv.rect(189, 102, 203, 105, BRASS)
    cv.hline(189, 203, 102, BRASS_LT)
    cv.hline(191, 201, 104, BRASS_DK)
    return cv


# ---------------------------------------------------------------- bookshelf (x 4-60, y 34-146)
BS = (4, 34, 60, 146)


def binder(cv, x, base_y, w, h, col, label=True):
    cv.box(x, base_y - h, x + w - 1, base_y, col)
    cv.vline(x + 1, base_y - h + 1, base_y - 1, shade(col, 1.2))
    if label and h > 8:
        cv.rect(x + 1, base_y - h + 3, x + w - 2, base_y - h + 5, PAPER)


def bookshelf_frame(cv, col, lt, dk, shelves):
    x0, y0, x1, y1 = BS
    cv.shadow_under(x0, x1, y1 + 1, 4, 80)
    cv.box(x0, y0, x1, y1, col)
    cv.rect(x0 + 3, y0 + 3, x1 - 3, y1 - 4, dk)
    cv.hline(x0 + 1, x1 - 1, y0 + 1, lt)
    for sy in shelves:
        cv.rect(x0 + 1, sy, x1 - 1, sy + 2, col)
        cv.hline(x0 + 1, x1 - 1, sy, lt)
        cv.hline(x0 + 3, x1 - 3, sy + 3, (0, 0, 0, 60))
    cv.rect(x0 + 1, y1 - 3, x1 - 1, y1 - 1, col)


SHELVES = (60, 86, 112)               # shelf plank tops; contents sit on y-1


def bookshelf_empty():
    cv = Canvas()
    bookshelf_frame(cv, STEEL, STEEL_LT, (92, 98, 104), SHELVES)
    x0 = BS[0]
    # a few lonely things
    binder(cv, x0 + 6, SHELVES[0] - 1, 5, 18, BLUE)
    binder(cv, x0 + 11, SHELVES[0] - 1, 5, 18, BLUE_DK)
    cv.box(x0 + 18, SHELVES[0] - 5, x0 + 36, SHELVES[0] - 1, RED)      # a binder lying flat
    cv.hline(x0 + 19, x0 + 35, SHELVES[0] - 4, (200, 96, 86))
    cv.box(x0 + 30, SHELVES[1] - 10, x0 + 46, SHELVES[1] - 1, CARD)
    cv.hline(x0 + 31, x0 + 45, SHELVES[1] - 7, CARD_DK)
    cv.box(x0 + 8, SHELVES[2] - 4, x0 + 24, SHELVES[2] - 1, PAPER)     # stack of paper
    cv.hline(x0 + 9, x0 + 23, SHELVES[2] - 3, PAPER_SH)
    cv.box(x0 + 34, BS[3] - 12, x0 + 44, BS[3] - 4, (92, 88, 84))       # tape dispenser
    return cv


def bookshelf_filled():
    cv = Canvas()
    bookshelf_frame(cv, WOOD, WOOD_LT, WOOD_XDK, SHELVES)
    rnd = random.Random(21)
    cols = [BLUE, RED, GREEN, OCHRE, TEAL, BLUE_DK, RED_DK, (120, 96, 140), PAPER_SH]
    tops = [BS[1] + 4] + [s + 3 for s in SHELVES]
    bases = [s - 1 for s in SHELVES] + [BS[3] - 4]
    for top, base in zip(tops, bases):
        x = BS[0] + 4
        while x < BS[2] - 6:
            w = rnd.choice([4, 4, 5, 6])
            h = rnd.randint(base - top - 9, base - top - 2)
            if rnd.random() < 0.08 and x < BS[2] - 16:
                # a short lying stack of manuals
                for i in range(3):
                    cv.box(x, base - 3 * (i + 1) + 1, x + 10, base - 3 * i, rnd.choice(cols))
                x += 12
                continue
            binder(cv, x, base, min(w, BS[2] - 4 - x), h, rnd.choice(cols))
            x += w
    return cv


def bookshelf_glass():
    cv = Canvas()
    bookshelf_frame(cv, WOOD_DK, WOOD, WOOD_XDK, SHELVES)
    x0, y0, x1, y1 = BS
    # specimen jars and curios
    for i, base in enumerate([s - 1 for s in SHELVES] + [y1 - 4]):
        for j, jx in enumerate(range(x0 + 6, x1 - 8, 12)):
            kind = (i + j) % 3
            if kind == 0:   # jar with a green specimen
                cv.box(jx, base - 13, jx + 8, base, (150, 178, 170))
                cv.rect(jx + 1, base - 7, jx + 7, base - 1, (118, 156, 112))
                cv.disc(jx + 4, base - 5, 2, (78, 120, 74))
                cv.rect(jx, base - 15, jx + 8, base - 13, (90, 84, 80))
            elif kind == 1:  # flask
                cv.rect(jx + 3, base - 14, jx + 5, base - 8, (170, 196, 200))
                cv.ellipse(jx + 4, base - 4, 4, 4, (170, 196, 200))
                cv.ellipse(jx + 4, base - 3, 3, 2, (186, 90, 120))
                cv.hline(jx + 3, jx + 5, base - 14, INK)
            else:            # two bound volumes
                binder(cv, jx, base, 4, 16, RED_DK)
                binder(cv, jx + 4, base, 4, 14, BLUE_DK)
    # glass doors: a pale tint, center rail and glints
    for y in range(y0 + 3, y1 - 3):
        for x in range(x0 + 3, x1 - 2):
            cv.put(x, y, (200, 226, 232, 46))
    cv.rect((x0 + x1) // 2 - 1, y0 + 1, (x0 + x1) // 2 + 1, y1 - 3, WOOD_DK)
    for k in range(3):
        for i in range(10):
            gx = x0 + 8 + i + k * 20
            if gx < x1 - 3:                        # glints stay on the glass
                cv.put(gx, y0 + 30 - i + k * 22, (255, 255, 255, 110))
    cv.rect((x0 + x1) // 2 - 4, 92, (x0 + x1) // 2 - 3, 96, BRASS)
    cv.rect((x0 + x1) // 2 + 3, 92, (x0 + x1) // 2 + 4, 96, BRASS)
    return cv


# ---------------------------------------------------------------- desk (x 98-222, top y 108)
DX0, DX1 = 98, 222


def desk_beige():
    cv = Canvas()
    cv.shadow_under(DX0, DX1, 171, 4, 80)
    cv.bevel(DX0, DESK_TOP, DX1, DESK_TOP + 5, BEIGE, BEIGE_LT, BEIGE_DK)
    cv.rect(DX0 + 4, DESK_TOP + 6, DX1 - 4, DESK_TOP + 8, BEIGE_XDK)        # modesty panel shadow
    cv.bevel(DX0 + 4, DESK_TOP + 6, DX0 + 10, 170, BEIGE_DK)              # left panel leg
    cv.bevel(DX1 - 40, DESK_TOP + 6, DX1 - 4, 170, BEIGE)                 # drawer pedestal
    for dy in (DESK_TOP + 9, DESK_TOP + 27, DESK_TOP + 45):
        cv.bevel(DX1 - 37, dy, DX1 - 7, dy + 15, BEIGE)
        cv.rect(DX1 - 26, dy + 6, DX1 - 18, dy + 7, BEIGE_XDK)
    cv.rect(DX0 + 11, DESK_TOP + 6, DX1 - 41, DESK_TOP + 30, (120, 108, 86))  # back panel
    cv.hline(DX0 + 11, DX1 - 41, DESK_TOP + 30, BEIGE_XDK)
    return cv


def desk_metal():
    cv = Canvas()
    cv.shadow_under(DX0, DX1, 171, 4, 80)
    cv.bevel(DX0, DESK_TOP, DX1, DESK_TOP + 4, (164, 172, 176), STEEL_LT, STEEL_DK)
    cv.hline(DX0 + 1, DX1 - 1, DESK_TOP + 5, (0, 0, 0, 80))
    for lx in (DX0 + 4, DX1 - 8):
        cv.box(lx, DESK_TOP + 5, lx + 4, 170, STEEL)
        cv.vline(lx + 1, DESK_TOP + 6, 169, STEEL_LT)
        cv.box(lx - 1, 168, lx + 5, 170, STEEL_XDK)
    cv.box(DX0 + 8, 150, DX1 - 8, 153, STEEL)              # crossbar
    cv.hline(DX0 + 9, DX1 - 9, 151, STEEL_LT)
    cv.box(DX0 + 30, DESK_TOP + 5, DX1 - 30, DESK_TOP + 13, STEEL_DK)   # shallow drawer
    cv.rect(DX0 + 50, DESK_TOP + 8, DX1 - 50, DESK_TOP + 9, STEEL_LT)
    # a coffee ring on the steel
    return cv


def desk_oak():
    cv = Canvas()
    cv.shadow_under(DX0, DX1, 171, 4, 80)
    cv.bevel(DX0 - 2, DESK_TOP, DX1 + 2, DESK_TOP + 5, WOOD, WOOD_LT, WOOD_DK)
    for x in range(DX0 + 6, DX1, 17):
        cv.hline(x, x + 6, DESK_TOP + 3, WOOD_DK)
    for px in (DX0 + 2, DX1 - 36):
        cv.bevel(px, DESK_TOP + 6, px + 34, 170, WOOD)
        for dy in (DESK_TOP + 9, DESK_TOP + 28):
            cv.bevel(px + 3, dy, px + 31, dy + 16, shade(WOOD, 1.05))
            cv.rect(px + 15, dy + 7, px + 19, dy + 8, BRASS)
            cv.put(px + 15, dy + 7, BRASS_LT)
        cv.rect(px + 1, 168, px + 33, 170, WOOD_XDK)
    cv.bevel(DX0 + 37, DESK_TOP + 6, DX1 - 37, DESK_TOP + 16, shade(WOOD, 1.05))   # center drawer
    cv.rect(160, DESK_TOP + 10, 164, DESK_TOP + 11, BRASS)
    return cv


# ---------------------------------------------------------------- computer (on the desk, x 112-162)
def keyboard(cv, x0, x1, col, key):
    cv.box(x0, DESK_TOP - 4, x1, DESK_TOP - 1, col)
    for kx in range(x0 + 2, x1 - 1, 2):
        cv.put(kx, DESK_TOP - 3, key)
    cv.hline(x0 + 6, x1 - 6, DESK_TOP - 2, key)
    cv.hline(x0, x1, DESK_TOP, (0, 0, 0, 70))


def screen_lines(cv, x0, y0, x1, y1, bg, fg, seed):
    cv.rect(x0, y0, x1, y1, bg)
    rnd = random.Random(seed)
    for y in range(y0 + 2, y1 - 1, 3):
        n = rnd.randint(3, x1 - x0 - 4)
        cv.hline(x0 + 2, x0 + 2 + n, y, fg)
    for y in range(y0, y1 + 1, 2):
        cv.hline(x0, x1, y, (0, 0, 0, 30))
    cv.rect(x0 + 2, y1 - 3, x0 + 3, y1 - 2, fg)       # cursor


def computer_crt():
    cv = Canvas()
    bx0, bx1 = 116, 152
    cv.bevel(bx0, 74, bx1, 100, (88, 84, 78))
    cv.box(bx0 + 4, 77, bx1 - 4, 95, SHADOW)
    screen_lines(cv, bx0 + 5, 78, bx1 - 5, 94, (52, 32, 12), (240, 170, 70), 4)
    cv.rect(bx0 + 6, 79, bx0 + 9, 79, (255, 220, 150, 120))
    cv.rect(bx1 - 8, 97, bx1 - 6, 98, (240, 170, 70))
    cv.box(bx0 + 10, 100, bx1 - 10, 104, (72, 68, 64))   # stand
    cv.box(bx0 + 4, 104, bx1 - 4, 107, (88, 84, 78))
    keyboard(cv, 120, 156, (92, 88, 82), (150, 144, 134))
    return cv


def computer_beige():
    cv = Canvas()
    bx0, bx1 = 112, 148
    cv.bevel(bx0, 72, bx1, 100, BEIGE, BEIGE_LT, BEIGE_DK)
    cv.box(bx0 + 4, 75, bx1 - 4, 95, SHADOW)
    screen_lines(cv, bx0 + 5, 76, bx1 - 5, 94, (24, 62, 132), (210, 222, 240), 8)
    cv.rect(bx0 + 6, 77, bx0 + 11, 78, (90, 130, 200))          # title bar
    cv.rect(bx1 - 9, 97, bx1 - 7, 98, (90, 200, 90))
    cv.box(bx0 + 8, 100, bx1 - 8, 107, BEIGE_DK)
    # tower beside the monitor
    cv.bevel(150, 80, 162, 107, BEIGE, BEIGE_LT, BEIGE_DK)
    cv.rect(152, 84, 160, 86, BEIGE_XDK)
    cv.rect(152, 89, 160, 91, BEIGE_XDK)
    cv.hline(153, 159, 85, SHADOW)
    cv.put(158, 102, (90, 200, 90))
    cv.put(158, 104, (230, 120, 60))
    keyboard(cv, 116, 150, BEIGE, BEIGE_XDK)
    cv.box(152, DESK_TOP - 3, 158, DESK_TOP - 1, BEIGE_LT)       # mouse
    return cv


def computer_slate():
    cv = Canvas()
    bx0, bx1 = 114, 156
    cv.bevel(bx0 - 2, 94, bx1 + 2, 107, (70, 78, 90))           # base unit
    cv.rect(bx0 + 2, 99, bx0 + 16, 100, SHADOW)
    for i in range(4):
        cv.put(bx1 - 4 - i * 3, 100, (110, 220, 140) if i == 0 else (98, 108, 120))
    cv.bevel(bx0, 66, bx1, 94, (84, 94, 108))
    cv.box(bx0 + 4, 69, bx1 - 4, 89, SHADOW)
    screen_lines(cv, bx0 + 5, 70, bx1 - 5, 88, (10, 40, 24), (110, 236, 150), 13)
    cv.rect(bx0 + 7, 72, bx0 + 14, 72, (170, 255, 200))
    cv.rect(bx1 - 9, 91, bx1 - 6, 92, (110, 236, 150))
    keyboard(cv, 118, 158, (70, 78, 90), (122, 132, 146))
    return cv


# ---------------------------------------------------------------- corner (floor, x 226-282)
def corner_sparse():
    cv = Canvas()
    cv.shadow_under(236, 268, 156)
    cv.bevel(236, 136, 268, 155, CARD, shade(CARD, 1.15), CARD_DK)
    cv.rect(236, 134, 268, 137, CARD_DK)
    cv.line(236, 134, 230, 129, CARD)            # open flap
    cv.line(237, 134, 231, 129, CARD)
    cv.hline(230, 236, 129, INK)
    cv.rect(246, 141, 258, 146, PAPER)
    cv.hline(248, 256, 143, INK)
    # a loose extension cable
    pts = [(268, 150), (272, 153), (276, 157), (272, 160), (264, 160), (258, 159)]
    for (a, b) in zip(pts, pts[1:]):
        cv.line(a[0], a[1], b[0], b[1], INK)
    cv.box(254, 157, 258, 161, (220, 214, 196))
    return cv


def corner_plant():
    cv = Canvas()
    cv.shadow_under(242, 268, 161)
    # pot
    cv.box(242, 142, 268, 160, (168, 92, 62))
    cv.rect(240, 140, 270, 144, (188, 108, 74))
    cv.hline(240, 270, 140, INK)
    cv.vline(240, 140, 144, INK)
    cv.vline(270, 140, 144, INK)
    cv.vline(244, 145, 159, (196, 122, 88))
    cv.rect(242, 139, 268, 140, (70, 52, 40))
    # fronds
    rnd = random.Random(2)
    import math
    for k in range(13):
        ang = math.radians(200 + k * 11 + rnd.randint(-4, 4))
        ln = rnd.randint(26, 46)
        x0, y0 = 255, 139
        for i in range(ln):
            t = i / ln
            x = x0 + int(round(math.cos(ang) * i * 0.9))
            y = y0 + int(round(math.sin(ang) * i + (t * t) * 14))
            col = GREEN if (i // 4) % 2 == 0 else (104, 150, 92)
            cv.put(x, y, GREEN_DK)
            if i > 4:
                cv.put(x - 1, y + 1, col)
                cv.put(x + 1, y + 1, col)
    return cv


def corner_crates():
    cv = Canvas()
    cv.shadow_under(228, 280, 161, 4, 80)

    def crate(x0, y0, x1, y1):
        cv.bevel(x0, y0, x1, y1, (170, 128, 78), (196, 154, 98), (128, 92, 56))
        cv.line(x0 + 2, y0 + 2, x1 - 2, y1 - 2, (128, 92, 56))
        cv.rect(x0 + 1, y0 + 3, x1 - 1, y0 + 4, (128, 92, 56))
        cv.rect(x0 + 1, y1 - 4, x1 - 1, y1 - 3, (128, 92, 56))
        cv.rect(x0 + 5, (y0 + y1) // 2 - 2, x0 + 14, (y0 + y1) // 2 + 2, PAPER)
        cv.hline(x0 + 6, x0 + 12, (y0 + y1) // 2, INK)

    crate(228, 136, 256, 160)
    crate(256, 140, 280, 160)
    crate(236, 114, 262, 136)
    cv.rect(266, 132, 274, 139, (112, 120, 124))     # a sealed specimen tin on top
    cv.box(265, 130, 275, 133, (140, 150, 156))
    return cv


# ---------------------------------------------------------------- lighting (normal blend, drawn last)
def vignette(cv, strength, warm=None):
    for y in range(H):
        for x in range(W):
            d = ((x - 160) / 160.0) ** 2 + ((y - 100) / 110.0) ** 2
            a = int(strength * min(1.0, d))
            if a > 0:
                cv.put(x, y, (12, 10, 20, a))


def pool(cv, cx, cy, rx, ry, col, alpha, steps=4):
    """A banded pool of light (retro stepped falloff)."""
    for s in range(steps, 0, -1):
        k = s / steps
        a = int(alpha * (1 - k) + alpha * 0.25)
        cv.ellipse(cx, cy, rx * k, ry * k, col + (a // steps + 4,))


def lighting_fluorescent():
    cv = Canvas()
    for y in range(H):
        cv.hline(0, W - 1, y, (196, 220, 236, 16 if y < 100 else 8))
    vignette(cv, 50)
    for fx in (36, 232):
        cv.box(fx, 5, fx + 50, 9, (214, 218, 214))
        cv.rect(fx + 2, 7, fx + 48, 8, (244, 252, 255))
        cv.rect(fx + 1, 10, fx + 49, 12, (230, 244, 255, 60))
    return cv


def lighting_desk_lamp():
    """A green banker's lamp at the desk's right end, under the CLIC box."""
    cv = Canvas()
    vignette(cv, 110)
    cx = 214
    for y in range(101, DESK_TOP + 1):                 # warm spill down onto the desk
        t = (y - 101) / (DESK_TOP - 101)
        half = int(8 + t * 30)
        for x in range(cx - half, cx + half + 1):
            band = 1 - abs(x - cx) / max(1, half)
            cv.put(x, y, (255, 214, 140, int(18 + 40 * band)))
    pool(cv, cx - 6, DESK_TOP + 1, 46, 5, (255, 210, 130), 100)
    for y in range(40, 101):                           # soft glow on the wall above
        for x in range(cx - 30, cx + 31):
            d = ((x - cx) / 30.0) ** 2 + ((y - 100) / 60.0) ** 2
            if d < 1:
                cv.put(x, y, (255, 210, 140, int(34 * (1 - d))))
    # the lamp (x 207-221)
    cv.box(209, 105, 219, 107, BRASS_DK)
    cv.hline(210, 218, 105, BRASS)
    cv.vline(214, 101, 104, BRASS)
    cv.put(213, 102, BRASS_LT)
    cv.box(207, 98, 221, 101, (48, 110, 70))           # green glass shade
    cv.hline(208, 220, 99, (90, 164, 110))
    cv.hline(208, 220, 101, (255, 236, 170))           # lit underside
    cv.vline(220, 101, 103, BRASS)                     # pull chain
    cv.put(220, 104, BRASS_LT)
    return cv


def lighting_lonely_bulb():
    """One bare bulb over the desk; the rest of the lab falls into shadow."""
    cv = Canvas()
    bx, by = 168, 56                                   # the bulb, between monitor and ledger
    cx, cy, rx, ry = 164, 104, 92, 68                  # the pool of light around the desk
    for y in range(H):
        for x in range(W):
            d = (((x - cx) / rx) ** 2 + ((y - cy) / ry) ** 2) ** 0.5
            t = min(1.0, max(0.0, (d - 0.42) / 0.58))  # 0 inside the pool, 1 in the dark
            t = round(t * 5) / 5                       # stepped falloff, like the other lights
            if t > 0:
                cv.put(x, y, (10, 8, 18, int(200 * t)))
            elif (x + y) % 2 == 0:
                cv.put(x, y, (255, 214, 140, 22))      # warm wash where the light lands
    pool(cv, cx, DESK_TOP + 1, 70, 6, (255, 214, 140), 90)
    cv.vline(bx, 0, by - 5, (40, 36, 40))             # flex cord from the ceiling
    cv.rect(bx - 2, by - 5, bx + 2, by - 3, (96, 92, 88))   # socket
    cv.disc(bx, by, 4, (255, 236, 170))
    cv.disc(bx, by, 2, (255, 252, 230))
    for r, a in ((10, 46), (7, 70)):                   # halo
        cv.disc(bx, by, r, (255, 226, 150, a // 2))
    return cv


def lighting_spot():
    cv = Canvas()
    vignette(cv, 120)
    cv.rect(20, 5, 300, 7, (60, 58, 62))
    cv.hline(20, 300, 5, (110, 106, 110))
    targets = [(32, 70, 30), (94, 50, 26), (258, 52, 32)]
    for sx, ty, rx in targets:
        cv.box(sx - 3, 8, sx + 3, 13, (70, 66, 70))
        cv.rect(sx - 2, 13, sx + 2, 14, (255, 232, 170))
        for y in range(15, ty + 40):
            t = (y - 15) / (ty + 25)
            half = int(2 + t * rx)
            for x in range(sx - half, sx + half + 1):
                if (x + y) % 2 == 0:
                    cv.put(x, y, (255, 214, 140, 24))
        pool(cv, sx, ty + 10, rx, rx * 0.9, (255, 206, 130), 70)
    return cv


# ---------------------------------------------------------------- Degree levels
# Higher levels of a Degree: (mid, light, dark, name). Level 1 keeps the plain pedestal and picture.
METALS = {
    2: ((190, 112, 66), (236, 170, 122), (118, 62, 36), "copper"),
    3: ((178, 188, 198), (242, 247, 250), (104, 116, 130), "silver"),
    4: ((230, 178, 44), (255, 240, 150), (156, 104, 14), "gold"),
}
SPARK = (255, 255, 240)


def pedestal(level):
    """The plinth and a plate on the shelf edge below it; covers x 0-17 of a pedestal, y 59-67."""
    mid, lt, dk, _ = METALS[level]
    cv = Canvas(18, 9)
    cv.hline(0, 17, 0, lt)
    cv.hline(1, 16, 1, mid)
    cv.hline(0, 17, 2, dk)
    cv.put(0, 0, mid)
    cv.put(17, 0, dk)
    cv.rect(4, 4, 13, 7, dk)
    cv.rect(4, 4, 12, 6, mid)
    cv.hline(4, 12, 4, lt)
    cv.hline(6, 10, 5, dk)
    if level == 4:
        cv.put(3, 0, SPARK)
        cv.put(5, 4, SPARK)
    return cv


def sparkle(cv, x, y):
    for dx, dy in ((0, 0), (1, 0), (-1, 0), (0, 1), (0, -1)):
        cv.put(x + dx, y + dy, SPARK)


# ---------------------------------------------------------------- trinkets (32x32 icons)
def icon():
    return Canvas(32, 32)


def upgraded_lab_initiate(level):
    mid, lt, dk, _ = METALS[level]
    cv = trinket_lab_initiate()
    cv.rect(8, 8, 23, 23, mid)                 # plate in the level's metal
    cv.hline(8, 23, 8, lt)
    cv.vline(8, 8, 23, lt)
    cv.hline(9, 23, 23, dk)
    cv.hline(10, 21, 12, dk)
    cv.hline(11, 20, 15, dk)
    cv.rect(13, 18, 18, 21, (64, 56, 120))
    cv.rect(15, 17, 16, 17, (64, 56, 120))
    for x in (5, 25):                          # corner caps
        for y in (5, 25):
            cv.rect(x, y, x + 1, y + 1, mid)
            cv.put(x, y, lt)
    if level >= 3:                             # hanging ring
        cv.rect(14, 1, 17, 3, mid)
        cv.rect(15, 2, 16, 3, dk)
    if level == 4:
        sparkle(cv, 21, 10)
    return cv


def upgraded_screenwright(level):
    mid, lt, dk, _ = METALS[level]
    cv = trinket_screenwright()
    cv.box(6, 22, 26, 28, mid)                 # inkwell in the level's metal
    cv.hline(7, 25, 23, lt)
    cv.hline(7, 25, 27, dk)
    cv.hline(10, 22, 18, lt)
    cv.hline(10, 22, 21, dk)
    if level >= 3:                             # feather edged with it
        for i in range(7, 16):
            cv.put(13 + i // 2 + i // 4 + 3, 18 - i, mid)
    if level == 4:
        for i in range(3, 16):
            cv.put(13 + i // 2 + i // 4 + 2, 18 - i, lt)
        sparkle(cv, 9, 25)
    return cv


def upgraded_field_release(level):
    mid, lt, dk, _ = METALS[level]
    cv = trinket_field_release()
    if level >= 3:                             # rays behind the medal
        for dx, dy in ((0, -11), (8, -8), (11, 0), (8, 8), (-8, 8), (-11, 0), (-8, -8)):
            cv.rect(16 + dx - 1, 13 + dy - 1, 16 + dx + 1, 13 + dy + 1, dk)
            cv.put(16 + dx, 13 + dy, lt)
    cv.disc(16, 13, 9, INK)
    cv.disc(16, 13, 8, mid)
    cv.disc(16, 13, 6, lt)
    cv.disc(16, 13, 4, RED)
    cv.rect(15, 9, 17, 17, WHITE)
    cv.rect(12, 12, 20, 14, WHITE)
    if level == 4:
        sparkle(cv, 11, 8)
    return cv


def upgraded_taskmaster(level):
    mid, lt, dk, _ = METALS[level]
    cv = icon()
    cv.disc(16, 16, 13, INK)
    cv.disc(16, 16, 12, mid)                   # rim in the level's metal
    cv.disc(15, 15, 10, lt)
    cv.disc(16, 16, 9, dk)
    cv.disc(16, 16, 8, GREEN)
    cv.disc(15, 15, 6, (104, 150, 92))
    for i in range(4):
        cv.rect(10 + i, 15 + i, 11 + i, 16 + i, WHITE)
    for i in range(8):
        cv.rect(13 + i, 18 - i, 14 + i, 19 - i, WHITE)
    if level >= 3:                             # studs
        for x, y in ((16, 5), (27, 16), (16, 27), (5, 16)):
            cv.put(x, y, WHITE)
    if level == 4:
        sparkle(cv, 24, 8)
    return cv


def upgraded_results_analyst(level):
    mid, lt, dk, _ = METALS[level]
    cv = trinket_results_analyst()
    for k, c in ((0, INK), (1, mid), (2, mid)):   # framed in the level's metal
        x0, y0, x1, y1 = 3 + k, 4 + k, 28 - k, 26 - k
        cv.hline(x0, x1, y0, c)
        cv.hline(x0, x1, y1, c)
        cv.vline(x0, y0, y1, c)
        cv.vline(x1, y0, y1, c)
    cv.hline(4, 27, 5, lt)
    cv.vline(4, 5, 25, lt)
    cv.hline(4, 27, 25, dk)
    cv.rect(14, 27, 17, 28, dk)
    cv.rect(9, 29, 22, 30, mid)
    cv.hline(9, 22, 29, lt)
    if level >= 3:                             # finial
        cv.rect(14, 1, 17, 3, mid)
        cv.hline(14, 17, 1, lt)
    if level == 4:
        sparkle(cv, 25, 8)
    return cv


def upgraded_terminal_specimen(level):
    mid, lt, dk, _ = METALS[level]
    cv = trinket_terminal_specimen()
    cv.box(8, 4, 24, 8, mid)                   # lid and foot in the level's metal
    cv.hline(9, 23, 5, lt)
    cv.hline(9, 23, 7, dk)
    cv.box(6, 26, 26, 29, mid)
    cv.hline(7, 25, 27, lt)
    if level >= 3:                             # knob, and a band around the glass
        cv.box(13, 1, 19, 4, mid)
        cv.hline(14, 18, 2, lt)
        cv.hline(8, 24, 24, mid)
        cv.hline(8, 24, 25, dk)
    if level == 4:                             # the specimen glows
        cv.rect(12, 15, 20, 21, (92, 58, 14))
        cv.hline(13, 19, 17, (255, 224, 130))
        cv.hline(13, 17, 19, (255, 224, 130))
        for x, y in ((10, 13), (22, 13), (10, 23), (22, 23)):
            cv.put(x, y, lt)
        sparkle(cv, 22, 10)
    return cv


UPGRADED = {
    "terminal_specimen": upgraded_terminal_specimen,
    "lab_initiate": upgraded_lab_initiate, "screenwright": upgraded_screenwright,
    "field_release": upgraded_field_release, "taskmaster": upgraded_taskmaster,
    "results_analyst": upgraded_results_analyst,
}


def trinket_lab_initiate():
    cv = icon()
    cv.box(4, 4, 27, 27, WOOD_DK)
    cv.rect(6, 6, 25, 25, WOOD)
    cv.rect(8, 8, 23, 23, BRASS)
    cv.hline(8, 23, 8, BRASS_LT)
    cv.vline(8, 8, 23, BRASS_LT)
    cv.hline(10, 21, 12, BRASS_DK)
    cv.hline(11, 20, 15, BRASS_DK)
    cv.rect(13, 18, 18, 21, (64, 56, 120))     # beaker crest
    cv.put(15, 17, (64, 56, 120))
    cv.put(16, 17, (64, 56, 120))
    return cv


def trinket_screenwright():
    cv = icon()
    cv.box(6, 22, 26, 28, (60, 64, 72))       # inkwell base
    cv.rect(10, 18, 22, 22, (36, 40, 60))
    cv.hline(10, 22, 18, INK)
    for i in range(16):                        # quill
        x, y = 13 + i // 2 + i // 4, 18 - i
        cv.put(x, y, INK)
        cv.put(x + 1, y, WHITE)
        cv.put(x + 2, y, PAPER_SH if i > 4 else WHITE)
        if i > 6:
            cv.put(x + 3, y, PAPER)
    return cv


def trinket_field_release():
    cv = icon()
    cv.disc(16, 13, 9, INK)
    cv.disc(16, 13, 8, BRASS)
    cv.disc(16, 13, 6, BRASS_LT)
    cv.disc(16, 13, 4, RED)
    cv.rect(15, 9, 17, 17, WHITE)
    cv.rect(12, 12, 20, 14, WHITE)
    for i in range(7):                         # ribbon tails
        cv.put(11 - i // 3, 21 + i, BLUE)
        cv.put(12 - i // 3, 21 + i, BLUE)
        cv.put(20 + i // 3, 21 + i, BLUE)
        cv.put(21 + i // 3, 21 + i, BLUE)
    return cv


def trinket_clipboard_clerk():
    cv = icon()
    cv.box(7, 5, 25, 28, (140, 104, 64))
    cv.rect(9, 9, 23, 26, WHITE)
    cv.box(12, 3, 20, 8, STEEL)
    cv.hline(13, 19, 4, STEEL_LT)
    for y in (12, 15, 18, 21):
        cv.hline(11, 21, y, PAPER_SH)
        cv.rect(11, y - 1, 12, y, GREEN)
    return cv


def trinket_scribbler():
    cv = icon()
    cv.box(8, 6, 24, 27, (246, 236, 150))
    for x in range(9, 24, 3):
        cv.rect(x, 4, x + 1, 7, STEEL)
    for y in range(10, 26, 3):
        cv.hline(9, 23, y, (170, 190, 220))
    cv.line(10, 12, 20, 12, INK)
    cv.line(10, 15, 17, 15, INK)
    cv.line(10, 18, 21, 18, INK)
    cv.line(19, 27, 27, 17, OCHRE)
    cv.put(19, 27, INK)
    return cv


def trinket_taskmaster():
    cv = icon()
    cv.disc(16, 16, 11, INK)
    cv.disc(16, 16, 10, GREEN)
    cv.disc(15, 15, 8, (104, 150, 92))
    for i in range(4):
        cv.rect(10 + i, 15 + i, 11 + i, 16 + i, WHITE)
    for i in range(8):
        cv.rect(13 + i, 18 - i, 14 + i, 19 - i, WHITE)
    return cv


def trinket_results_analyst():
    cv = icon()
    cv.box(4, 6, 27, 25, WHITE)
    cv.vline(7, 9, 22, INK)
    cv.hline(7, 24, 22, INK)
    for i, h in enumerate([4, 7, 5, 10, 13]):
        cv.rect(9 + i * 3, 22 - h, 10 + i * 3, 21, [BLUE, TEAL, BLUE, GREEN, RED][i])
    cv.rect(14, 25, 17, 28, STEEL_DK)
    cv.hline(10, 21, 28, INK)
    return cv


def trinket_terminal_specimen():
    cv = icon()
    cv.box(8, 4, 24, 8, (90, 84, 80))         # lid
    cv.box(7, 8, 25, 28, (164, 196, 190))
    cv.rect(8, 16, 24, 27, (128, 170, 150))
    cv.box(11, 14, 21, 22, SHADOW)            # tiny END screen floating inside
    cv.rect(12, 15, 20, 21, (52, 32, 12))
    cv.hline(13, 19, 17, (240, 170, 70))
    cv.hline(13, 17, 19, (240, 170, 70))
    for i in range(8):
        cv.put(10, 10 + i, (220, 240, 240))
    return cv


def trinket_orientation_complete():
    cv = icon()
    cv.disc(16, 16, 12, INK)
    cv.disc(16, 16, 11, BRASS)
    cv.disc(16, 16, 9, (236, 230, 210))
    for (x, y) in [(16, 8), (24, 16), (16, 24), (8, 16)]:
        cv.put(x, y, STEEL_DK)
    for i in range(7):                          # needle: red north, steel south
        w = (7 - i) // 3
        cv.hline(16 - w, 16 + w, 15 - i, RED if i < 6 else RED_DK)
        cv.hline(16 - w, 16 + w, 17 + i, STEEL_DK)
    cv.rect(15, 15, 17, 17, INK)
    cv.put(16, 16, BRASS_LT)
    return cv


def trinket_red_letter_day():
    """A tear-off desk calendar with a gold star on today's page."""
    cv = icon()
    cv.box(4, 26, 27, 29, WOOD_DK)             # the stand
    cv.hline(5, 26, 27, WOOD)
    cv.box(6, 5, 25, 26, WHITE)
    cv.hline(7, 24, 25, PAPER_SH)              # pages still to come
    cv.hline(7, 24, 23, PAPER_SH)
    cv.rect(7, 6, 24, 10, RED)
    cv.hline(7, 24, 10, RED_DK)
    for x in (10, 20):                         # rings
        cv.rect(x, 3, x + 1, 8, STEEL)
        cv.put(x, 4, STEEL_LT)
    star = ["......#......", ".....###.....", ".....###.....", "#############", ".###########.",
            "...#######...", "...#######...", "..####.####..", "..##.....##.."]
    for y, row in enumerate(star):
        for x, c in enumerate(row):
            if c == "#":
                edge = any(not (0 <= y + dy < len(star) and 0 <= x + dx < 13 and star[y + dy][x + dx] == "#")
                           for dx, dy in ((1, 0), (-1, 0), (0, 1), (0, -1)))
                cv.put(9 + x, 12 + y, BRASS_DK if edge else BRASS_LT)
    return cv


# ---------------------------------------------------------------- trophy room tile
def trophy_bay_tile():
    """Repeats every 280 CSS px = two 140 px bays; one panel and one picture light per bay."""
    cv = Canvas(140, 120)
    cv.rect(0, 0, 139, 119, (62, 54, 64))
    for x in (0, 70):                            # wood paneling, one panel per bay
        cv.rect(x, 0, x + 69, 102, (96, 66, 50))
        cv.rect(x + 5, 8, x + 64, 96, (110, 76, 56))
        cv.hline(x + 5, x + 64, 8, (128, 90, 66))
        cv.vline(x + 5, 8, 96, (124, 86, 62))
        cv.hline(x + 5, x + 64, 96, (84, 58, 44))
        cv.vline(x, 0, 102, (64, 42, 32))
        cx = x + 35
        cv.rect(cx - 8, 2, cx + 8, 4, BRASS)     # picture light
        cv.hline(cx - 8, cx + 8, 2, BRASS_LT)
        for y in range(5, 103):
            half = 4 + (y - 5) // 4
            for xx in range(cx - half, cx + half + 1):
                if (xx + y) % 2 == 0:
                    cv.put(xx, y, (255, 220, 150, 20))
    cv.rect(0, 103, 139, 107, WOOD_LT)           # display shelf the trinkets stand on
    cv.hline(0, 139, 103, (214, 168, 110))
    cv.hline(0, 139, 107, WOOD_XDK)
    cv.rect(0, 108, 139, 119, (78, 58, 50))
    for y in range(110, 120, 4):
        cv.hline(0, 139, y, (70, 52, 46))
    return cv


# ---------------------------------------------------------------- mascot dolls (sitting on the computer)
# Drawn on the CRT: seated on PERCH, legs hanging over the screen's edge. The page moves the layer
# to the top of whichever computer is in use (choosology_office_perch() in lib/office-helpers.php).
PERCH = (134, 74)
COAT_WHITE, COAT_SHADE = (246, 243, 232), (204, 198, 180)


def doll(cv, head, face, limb):
    """A stuffed figure in a lab coat: outlined head, coat, two arms on its lap."""
    x, y = PERCH
    cv.rect(x - 6, y - 9, x + 6, y - 1, INK)
    cv.rect(x - 5, y - 9, x + 5, y - 1, COAT_WHITE)
    cv.vline(x + 5, y - 7, y - 1, COAT_SHADE)
    cv.vline(x, y - 6, y - 1, COAT_SHADE)
    head(cv, x, y - 15)
    face(cv, x, y - 15)
    for side in (-1, 1):                                     # arms, resting on the monitor
        cv.box(x + side * 7 - 1, y - 8, x + side * 7 + 1, y - 2, COAT_WHITE)
        cv.rect(x + side * 7 - 1, y - 2, x + side * 7 + 1, y - 1, limb)


def mascot_lab_guide():
    cv = Canvas()
    fur, dark, light = (128, 108, 168), (94, 76, 130), (164, 146, 200)

    def head(cv, x, y):
        for sx in (-8, 8):                                   # a little fuzz
            cv.put(x + sx, y - 3, INK)
            cv.put(x + sx + (1 if sx > 0 else -1), y, INK)
        cv.vline(x - 1, y - 10, y - 7, INK)
        cv.vline(x + 1, y - 9, y - 7, INK)
        cv.ellipse(x, y, 8, 7, INK)
        cv.ellipse(x, y, 7, 6, fur)
        cv.hline(x - 4, x - 2, y - 5, light)
        cv.put(x - 5, y - 4, light)
        cv.hline(x - 3, x + 4, y + 5, dark)

    def face(cv, x, y):
        for ex in (x - 3, x + 3):                            # round glasses
            cv.rect(ex - 2, y - 1, ex + 2, y + 1, INK)
            cv.rect(ex - 1, y - 2, ex + 1, y + 2, INK)
            cv.rect(ex - 1, y - 1, ex + 1, y + 1, WHITE)
            cv.put(ex, y, INK)
        for ex, ey in ((-4, -4), (-1, -4), (2, -4), (5, -3)):
            cv.put(x + ex, y + ey, INK)
        cv.hline(x - 2, x + 2, y + 4, INK)
        cv.put(x - 1, y + 5, WHITE)
        cv.put(x + 1, y + 5, WHITE)
        cv.rect(x - 2, y + 7, x + 2, y + 8, BRASS)           # bow tie
        cv.put(x, y + 7, BRASS_DK)
        cv.put(x, y + 8, BRASS_DK)

    doll(cv, head, face, fur)
    x, y = PERCH
    for side in (-1, 1):                                     # the second pair of arms
        cv.line(x + side * 9, y - 5, x + side * 10, y - 1, INK)
        cv.put(x + side * 10, y - 1, fur)
    for lx in (-6, -2, 2, 6):                                # four legs over the edge
        cv.rect(x + lx - 1, y, x + lx + 1, y + 3, INK)
        cv.vline(x + lx, y, y + 2, fur)
    return cv


def mascot_specimen_scout():
    cv = Canvas()
    skin, hair, hair_lt = (232, 188, 146), (78, 58, 44), (112, 86, 66)

    def head(cv, x, y):
        cv.ellipse(x, y, 7, 7, INK)
        cv.ellipse(x, y, 6, 6, skin)
        cv.rect(x - 5, y - 6, x + 5, y - 3, hair)
        cv.hline(x - 3, x + 3, y - 7, INK)
        cv.vline(x - 6, y - 3, y, hair)
        cv.vline(x + 6, y - 3, y, hair)
        cv.hline(x - 4, x - 1, y - 5, hair_lt)
        cv.put(x + 1, y - 8, INK)

    def face(cv, x, y):
        for ex in (x - 3, x + 3):                            # square glasses
            cv.box(ex - 2, y - 2, ex + 2, y + 2, WHITE)
            cv.put(ex, y, INK)
        cv.hline(x - 1, x + 1, y + 4, (150, 70, 60))
        cv.rect(x - 1, y + 7, x + 1, y + 10, BRASS)          # tie
        cv.put(x, y + 11, BRASS_DK)

    doll(cv, head, face, skin)
    x, y = PERCH
    for lx in (-3, 3):
        cv.rect(x + lx - 2, y, x + lx + 2, y + 5, INK)
        cv.rect(x + lx - 1, y, x + lx + 1, y + 2, STEEL_DK)
        cv.rect(x + lx - 1, y + 3, x + lx + 1, y + 4, WOOD_DK)
    return cv


# ---------------------------------------------------------------- output
DECOR = {
    "window": {"courtyard": view_courtyard, "dusk": view_dusk, "rain": view_rain},
    "frame": {"painted": frame_painted, "broken_blinds": frame_broken_blinds},
    "wallpaper": {"plain": wallpaper_plain, "blueprint": wallpaper_blueprint, "cork": wallpaper_cork},
    "flooring": {"linoleum": flooring_linoleum, "tile": flooring_tile, "wood": flooring_wood},
    "bookshelf": {"empty": bookshelf_empty, "filled": bookshelf_filled, "glass": bookshelf_glass},
    "corner": {"sparse": corner_sparse, "plant": corner_plant, "crates": corner_crates},
    "desk": {"beige": desk_beige, "metal": desk_metal, "oak": desk_oak},
    "computer": {"crt": computer_crt, "beige": computer_beige, "slate": computer_slate},
    "lighting": {"fluorescent": lighting_fluorescent, "desk_lamp": lighting_desk_lamp, "spot": lighting_spot,
                 "lonely_bulb": lighting_lonely_bulb},
    "mascot": {"lab_guide": mascot_lab_guide, "specimen_scout": mascot_specimen_scout},
}
STARTER = {"window": "courtyard", "frame": "painted", "wallpaper": "plain", "flooring": "linoleum", "bookshelf": "empty",
           "corner": "sparse", "desk": "beige", "computer": "crt", "mascot": "lab_guide", "lighting": "fluorescent"}
TRINKETS = {
    "lab_initiate": trinket_lab_initiate, "screenwright": trinket_screenwright,
    "field_release": trinket_field_release, "clipboard_clerk": trinket_clipboard_clerk,
    "scribbler": trinket_scribbler, "taskmaster": trinket_taskmaster,
    "results_analyst": trinket_results_analyst, "terminal_specimen": trinket_terminal_specimen,
    "orientation_complete": trinket_orientation_complete, "red_letter_day": trinket_red_letter_day,
}
# Stacking order, back to front (must match mystuff/office.php).
ORDER = ["window", "wallpaper", "flooring", "frame", "_fixtures", "bookshelf", "corner", "desk", "computer", "mascot",
         "_desk_props", "lighting"]
# Where each slot's art may go (x0, y0, x1, y1; x1/y1 exclusive): the samples' extent
# plus a few pixels. Admin uploads (lib/office-admin-helpers.php) use the same areas;
# lighting covers the whole office so it can darken or tint everything.
SLOT_REGIONS = {
    "window": (122, 18, 197, 81), "frame": (114, 14, 205, 89), "wallpaper": (0, 0, 320, 130), "flooring": (0, 130, 320, 200),
    "bookshelf": (0, 30, 68, 155), "corner": (221, 108, 290, 169), "desk": (91, 104, 230, 179),
    "computer": (108, 62, 167, 113), "mascot": (120, 46, 148, 82), "lighting": (0, 0, 320, 200),
}
# Shop thumbnail crop per slot (4:3), in native pixels.
THUMB_CROP = {
    "window": (112, 12, 208, 84), "frame": (108, 10, 212, 88), "wallpaper": (0, 0, 160, 120), "flooring": (100, 110, 220, 200),
    "bookshelf": (0, 30, 90, 150), "corner": (210, 100, 290, 160), "desk": (90, 70, 230, 175),
    "computer": (104, 62, 172, 113), "mascot": (106, 46, 162, 88), "lighting": (60, 0, 260, 150),
}


def clip_to_region(img, slot):
    """Clear anything drawn outside the slot's area."""
    x0, y0, x1, y1 = SLOT_REGIONS[slot]
    mask = Image.new("L", (W, H), 0)
    mask.paste(255, (x0, y0, x1, y1))
    alpha = Image.composite(img.getchannel("A"), Image.new("L", (W, H), 0), mask)
    img.putalpha(alpha)
    return img


def greyed(img):
    """A placeholder: the layer in light, flat grey, keeping its shape."""
    grey = img.convert("L").point(lambda v: int(150 + v * 0.35))
    out = Image.merge("RGBA", (grey, grey, grey, img.getchannel("A")))
    return out


def thumbnail_room(images, pick, slot):
    """The room for a shop thumbnail: everything grey but the item itself."""
    out = Image.new("RGBA", (W, H), (176, 176, 176, 255))
    only = ("window", "wallpaper", "flooring", "frame") if slot == "flooring" else None
    for name in ORDER:
        if only and name not in only:
            continue
        if name in ("lighting", "mascot") and slot != name:
            continue                                   # placeholders skip the lighting effect and the doll
        layer = images[name] if name.startswith("_") else images[(name, pick[name])]
        out = Image.alpha_composite(out, layer if name == slot else greyed(layer))
    return out


def compose(images, pick, only=None):
    out = Image.new("RGBA", (W, H), (60, 60, 60, 255))
    for name in ORDER:
        if only and name not in only:
            continue
        out = Image.alpha_composite(out, images[name] if name.startswith("_") else images[(name, pick[name])])
    return out


def main():
    out = sys.argv[1] if len(sys.argv) > 1 else os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "images", "office")
    os.makedirs(os.path.join(out, "thumbs"), exist_ok=True)
    images = {}
    for slot, variants in DECOR.items():
        for variant, fn in variants.items():
            img = clip_to_region(fn().im, slot)
            images[(slot, variant)] = img
            img.save(os.path.join(out, "%s__%s.png" % (slot, variant)))
    images["_fixtures"] = fixtures().im
    images["_desk_props"] = desk_props().im
    images["_fixtures"].save(os.path.join(out, "room__fixtures.png"))
    images["_desk_props"].save(os.path.join(out, "room__desk_props.png"))
    for key, fn in TRINKETS.items():
        fn().im.save(os.path.join(out, "trinket__%s.png" % key))
    for level, metal in METALS.items():
        pedestal(level).im.save(os.path.join(out, "pedestal__%s.png" % metal[3]))
        for key, fn in UPGRADED.items():
            fn(level).im.save(os.path.join(out, "trinket__%s__%d.png" % (key, level)))
    trophy_bay_tile().im.save(os.path.join(out, "trophy_bay__tile.png"))

    # Shop thumbnails: the item in color, the starter room around it in grey, cropped to the item.
    for slot, variants in DECOR.items():
        for variant in variants:
            pick = dict(STARTER)
            pick[slot] = variant
            room = thumbnail_room(images, pick, slot)
            x0, y0, x1, y1 = THUMB_CROP[slot]
            room.crop((x0, y0, x1, y1)).convert("RGB").save(
                os.path.join(out, "thumbs", "%s__%s.png" % (slot, variant)))


if __name__ == "__main__":
    main()
