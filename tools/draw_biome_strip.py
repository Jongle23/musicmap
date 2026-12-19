"""Draws the scenery on the Biome Beats tab: seven biomes side by side, a seamless 280x18 pixel strip shown at exactly 2x.
Run from the repo root: python tools/draw_biome_strip.py   (writes the strip into musicmap.html)
With a file name it also saves an 8x preview:  python tools/draw_biome_strip.py preview.png"""
import base64, io, re, sys
from PIL import Image

W, H, B = 280, 18, 40   # the strip, and one biome's width
ROAD = 14               # the road's top row; everything stands on it
im = Image.new('RGBA', (W, H), (0, 0, 0, 0))

def px(x, y, c, w=1, h=1):
    rgb = tuple(int(c[i:i+2], 16) for i in (1, 3, 5)) + (255,)
    for j in range(max(0, y), min(H, y+h)):
        for i in range(x, x+w): im.putpixel((i % W, j), rgb)

def hill(x, w, top, c, step=2):  # a stepped mound from the road up to `top`
    for k, y in enumerate(range(top, ROAD)):
        n = min(w, w - 2*step*(ROAD-1-y))
        if n > 0: px(x+(w-n)//2, y, c, n)

def pine(x, top, c, snow=None):
    for y in range(top, ROAD-1):
        r = (y-top) % 3 + (y-top)//3
        px(x-r, y, c, 2*r+1)
        if snow and (y-top) % 3 == 0: px(x-r, y, snow, 2*r+1)
    px(x, ROAD-1, '#5a3a22')

def ground(x, c, dark):
    px(x, ROAD, '#3a3d52', B, 2)
    for i in range(x+2, x+B, 8): px(i, ROAD+1, '#c9c27a', 3)
    px(x, ROAD+2, c, B)
    for i in range(B):  # the bottom edge is notched, so the tab runs into the page below
        if (i//4) % 3 != 2: px(x+i, ROAD+3, dark)

# forest
x = 0; hill(x, 40, 10, '#1d4f46', 3)
for a, t in ((4, 4), (11, 6), (18, 2), (26, 5), (34, 3)): pine(x+a, t, ('#2c8a4b', '#1f6e42')[a % 2])
ground(x, '#2f9e58', '#1c6b3a')
# city
x = 40
for a, t, w, c in ((1, 6, 7, '#3b4a86'), (9, 2, 8, '#4b5ca3'), (18, 8, 6, '#33417a'), (25, 4, 6, '#4b5ca3'), (32, 7, 7, '#3b4a86')):
    px(x+a, t, c, w, ROAD-t)
    for j in range(t+2, ROAD-1, 2):
        for i in range(a+1, a+w-1, 2): px(x+i, j, '#ffd966' if (i*7+j*5) % 4 else '#22305f')
px(x+13, 0, '#ff6b6b'); px(x+13, 1, '#8d9ad0')
ground(x, '#7d86ad', '#565f8a')
# beach: the road is a bridge over the sea
x = 80; px(x, 10, '#2673c9', B, 4)
for i, j in ((2, 11), (9, 12), (15, 10), (33, 11), (37, 12), (28, 12)): px(x+i, j, '#9fdcff', 3)
hill(x+17, 14, 11, '#f2d58a', 2)
for k, y in enumerate(range(4, 12)): px(x+23+(k < 4), y, '#8a5a34')
for a, y, w in ((21, 3, 3), (25, 3, 3), (19, 4, 3), (27, 4, 3), (19, 5, 1), (29, 5, 1), (23, 2, 3)): px(x+a, y, '#37b36b', w)
px(x+6, 9, '#c84b3a', 6); px(x+7, 10, '#c84b3a', 4); px(x+8, 4, '#ffffff', 1, 5); px(x+9, 6, '#ffffff', 2, 2); px(x+9, 5, '#ffffff')
ground(x, '#2673c9', '#1b549a')
for i in range(x+3, x+B, 8): px(i, ROAD+2, '#c9b38a', 2)
# desert
x = 120; hill(x+12, 26, 3, '#d9a648', 1)
for y in range(3, ROAD): px(x+25, y, '#b27f33', max(0, y-3+1))
hill(x, 18, 11, '#e0b25c', 3)
for a, t in ((6, 6), (37, 8)):
    px(x+a, t, '#3f9b4f', 2, ROAD-t); px(x+a-2, t+2, '#3f9b4f', 1, 3); px(x+a-1, t+4, '#3f9b4f')
    if a < 37: px(x+a+3, t+1, '#3f9b4f', 1, 3); px(x+a+2, t+3, '#3f9b4f')
ground(x, '#e8bf6a', '#c2924a')
# volcano
x = 160; hill(x+3, 34, 3, '#4a2a3c', 1)
px(x+3+11, 3, '#ff7a2a', 12); px(x+17, 4, '#ffb03a', 6)
for a, y, h in ((18, 4, 6), (21, 5, 8), (24, 4, 4)): px(x+a, y, '#ff5a2a', 1, h)
for a, y in ((17, 1), (21, 0), (25, 1)): px(x+a, y, '#ffb03a')
px(x+1, 12, '#ff5a2a', 4, 2); px(x+35, 12, '#ff5a2a', 4, 2)
ground(x, '#5c3040', '#3c1f2e')
# snow
x = 200
for a, w, t in ((-1, 26, 2), (17, 23, 5)):
    hill(x+a, w, t, '#6f8fc4', 1)
    for y in range(t, t+4):
        n = w - 2*(ROAD-1-y); px(x+a+(w-n)//2, y, '#f4faff', max(0, n))
for a, t in ((5, 6), (30, 5), (36, 8)): pine(x+a, t, '#2f7f78', '#e8f4ff')
ground(x, '#e8f4ff', '#a9c4e6')
# haunted swamp: bare trees, a ghost and glowing mushrooms
x = 240; hill(x, 40, 11, '#3a2a5c', 4)
for a, t in ((6, 3), (31, 4)):
    px(x+a, t, '#1a1230', 2, ROAD-t)
    for i, j, w in ((-3, t+3, 3), (2, t+2, 3), (-4, t+1, 1), (-3, t+2, 1), (5, t, 1), (4, t+1, 1), (2, t+6, 2), (4, t+5, 1)): px(x+a+i, j, '#1a1230', w)
px(x+17, 4, '#f0ecff', 4); px(x+16, 5, '#f0ecff', 6, 5)
for i in (16, 18, 20): px(x+i, 10, '#f0ecff', 1 + (i == 20))
px(x+17, 6, '#2a1c4a', 1, 2); px(x+20, 6, '#2a1c4a', 1, 2)
for a in (12, 25, 37): px(x+a, 11, '#6ff0c0', 3); px(x+a+1, 12, '#d8fff0', 1, 2)
ground(x, '#5a3f8a', '#3c2a63')

buf = io.BytesIO(); im.quantize(64, method=Image.Quantize.FASTOCTREE).save(buf, 'PNG', optimize=True)
uri = 'data:image/png;base64,' + base64.b64encode(buf.getvalue()).decode()
raw = open('musicmap.html', 'rb').read().decode()
new, n = re.subn(r'(/\*biome-strip\*/ url\(")[^"]*', lambda m: m.group(1) + uri, raw)
assert n == 1, 'the strip has no place in musicmap.html'
open('musicmap.html', 'wb').write(new.encode())
print('strip', len(uri), 'characters')
if len(sys.argv) > 1:
    bg = Image.new('RGBA', (W, H), (23, 38, 90, 255)); bg.alpha_composite(im); bg.resize((W*5, H*5), 0).save(sys.argv[1])
