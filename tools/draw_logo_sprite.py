"""Draws the header logo: the MusicMap globe and headphones as a true pixel-grid sprite (48x42, fixed palette).
Show it only at whole-number sizes (the app uses 2x) so every pixel stays square and the same size.

  python tools/draw_logo_sprite.py out.png [preview.png]
"""
import sys
from PIL import Image

W, H = 48, 42
C = dict(sky='#36aef7', sky2='#6fcbff', cloud='#ffffff', rock='#5b6478', rock2='#414a60', snow='#ffffff',
         grass='#49a823', grass2='#2c7d1c', leaf='#5dc22a', leaf2='#2f8f1f', pine='#1c5a24', trunk='#7a4418',
         sand='#f8b92c', sand2='#d78a17', stone='#8d4d18', cactus='#1f8a35', sea='#1f86ee', sea2='#4fb4ff',
         deep='#1159b8', foam='#e9fbff', pin='#0b1030', note='#0b1030', white='#ffffff',
         band='#5d6076', band2='#3a3c50', band3='#83879f', glow='#9bea2f')
rgb = lambda h: tuple(int(h[i:i + 2], 16) for i in (1, 3, 5))
img = Image.new('RGBA', (W, H), (0, 0, 0, 0))
px = img.load()
CX, CY, R = 23.5, 24.5, 16.2


def inside(x, y):
    return (x - CX) ** 2 + (y - CY) ** 2 <= R * R


def put(x, y, c, clip=True):
    if 0 <= x < W and 0 <= y < H and (not clip or inside(x, y)):
        px[x, y] = rgb(C[c]) + (255,)


def row(y, x0, x1, c, clip=True):
    for x in range(x0, x1 + 1):
        put(x, y, c, clip)


def art(x0, y0, rows, key, clip=True):
    for dy, line in enumerate(rows):
        for dx, ch in enumerate(line):
            if ch in key:
                put(x0 + dx, y0 + dy, key[ch], clip)


# ── the globe ──
for y in range(H):
    row(y, 0, W - 1, 'sky' if y > 12 else 'sky2')
art(16, 10, ['.###..', '######'], {'#': 'cloud'})
art(26, 10, ['.##.', '####'], {'#': 'cloud'})
# mountains: lit on the left, shaded on the right, snow on top
for peak, top, base in ((15, 13, 21), (21, 16, 21)):
    for y in range(top, base + 1):
        half = y - top
        for x in range(peak - half, peak + half + 1):
            put(x, y, 'rock' if x <= peak else 'rock2')
        if half < 3:
            for x in range(peak - half, peak + half + 1):
                if half < 2 or (x + y) % 2:
                    put(x, y, 'snow')
# land: grass, then desert bottom left, sea bottom right with a channel up the middle
for y in range(21, 28):
    row(y, 0, W - 1, 'grass')
for x, y in ((9, 25), (12, 24), (13, 24), (17, 23), (18, 23), (32, 24), (33, 24), (37, 22), (35, 26), (36, 26)):
    put(x, y, 'grass2')
edge = {27: 13, 28: 16, 29: 18, 30: 18, 31: 19, 32: 19, 33: 20, 34: 20, 35: 20, 36: 21, 37: 21, 38: 22, 39: 22, 40: 22}
for y in range(26, 42):
    row(y, 0, edge.get(y, 10), 'sand')
for y in range(22, 41):
    left = edge.get(y, 0) + 1 if y in edge else {22: 19, 23: 18, 24: 17, 25: 16, 26: 15}[y]
    right = {22: 28, 23: 29, 24: 30, 25: 30, 26: 31, 27: 33, 28: 36}.get(y, 47)
    row(y, left, right, 'sea')
for y in range(34, 42):
    row(y, 25 + (y < 36), 47, 'deep')
for x0, x1, y in ((32, 33, 27), (34, 36, 28), (37, 39, 29)):
    row(y, x0, x1, 'foam')
for x0, x1, y in ((17, 18, 25), (30, 32, 31), (35, 37, 32), (22, 23, 37), (25, 27, 39), (34, 36, 35), (19, 20, 28)):
    row(y, x0, x1, 'sea2')
for x0, x1, y in ((10, 11, 29), (17, 18, 32), (12, 13, 37), (18, 19, 38)):
    row(y, x0, x1, 'sand2')
art(16, 35, ['.##.', '####'], {'#': 'stone'})
# trees
for x, y in ((10, 19), (14, 20)):
    art(x - 1, y, ['.#.', '.#.', '###', '###', '.|.'], {'#': 'pine', '|': 'trunk'})
art(28, 12, ['..####..', '.#oo###.', '#oo#####', '#o####xx', '####x##x', '.#xx#xx.', '...||...', '...||...', '...||...', '..||||..'],
    {'#': 'leaf', 'o': 'leaf', 'x': 'leaf2', '|': 'trunk'})
for x, y in ((30, 13), (31, 13), (29, 14), (30, 14)):
    put(x, y, 'leaf')
art(12, 29, ['..#..', '..#.#', '#.#.#', '#.###', '###..', '..#..', '..#..'], {'#': 'cactus'})
art(28, 31, ['.##.##.', '#..#..#', '...|...', '...|...', '.sssss.'], {'#': 'leaf', '|': 'trunk', 's': 'sand'})
# the map pin, with a note in it
art(18, 17, ['...######...', '.##########.', '.##oooooo##.', '##oonnnnoo##', '##oonoonoo##', '##oonoonoo##', '##onnonnoo##', '##onnonnoo##',
             '.##oooooo##.', '.##########.', '..########..', '...######...', '...######...', '....####....', '....####....', '.....##.....'],
    {'#': 'pin', 'o': 'white', 'n': 'note'}, clip=False)
# shade the lower right rim, so it reads as a ball
for y in range(H):
    for x in range(W):
        if inside(x, y):
            d = ((x - CX) ** 2 + (y - CY) ** 2) ** .5
            if d > 14.4 and (x - CX) + (y - CY) > 3:
                r, g, b, a = px[x, y]
                px[x, y] = (int(r * .68), int(g * .68), int(b * .74), a)

# ── the headphones ── drawn on the left, mirrored on the right
half = {1: (19, 23), 2: (15, 23), 3: (12, 18), 4: (10, 14), 5: (9, 11), 6: (8, 10), 7: (7, 9), 8: (6, 8), 9: (6, 7), 10: (5, 7),
        11: (5, 6), 12: (5, 6), 13: (4, 6), 14: (4, 5), 15: (4, 5), 16: (4, 5), 17: (4, 5), 18: (4, 5)}
def both(x, y, c):
    put(x, y, c, False)
    put(W - 1 - x, y, c, False)
for y, (a, b) in half.items():
    for x in range(a, b + 1):
        both(x, y, 'band3' if y == 1 or (x == a and y < 10) else 'band')
cup = ['...bb..', '..bBBB.', '.bgBBB.', 'bbgBBBd', 'bbgBBBd', 'bbgBBBd', 'bbgBBBd', 'bbgBBBd', 'bbgBBBd', 'bbgBBBd', '.bgBBB.', '..bBBB.', '...BB..']
for dy, line in enumerate(cup):
    for dx, ch in enumerate(line):
        c = {'b': 'band', 'B': 'band2', 'g': 'glow', 'd': 'band2'}.get(ch)
        if c:
            both(1 + dx, 19 + dy, c)

if __name__ == '__main__':
    img.save(sys.argv[1], optimize=True)
    print(img.size, 'colors', len(img.getcolors()))
    if len(sys.argv) > 2:
        z = 9
        bg = Image.new('RGBA', (W * 2 + 12, H + 8), rgb('#3191c8') + (255,))
        bg.paste(rgb('#f5e9bd') + (255,), (W + 6, 0, W * 2 + 12, H + 8))
        bg.paste(img, (3, 4), img)
        bg.paste(img, (W + 9, 4), img)
        bg.resize((bg.size[0] * z, bg.size[1] * z), 0).save(sys.argv[2])
