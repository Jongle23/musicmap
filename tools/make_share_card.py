#!/usr/bin/env python3
"""Draws MusicMap's link-preview card: wordpress-plugin/musicmap/assets/musicmap-share-card.png

1200x630 is the size Facebook, iMessage, Discord and others expect. Needs Pillow (pip install pillow)
the Segoe UI fonts that ship with Windows (point F at another folder on other systems), and Chrome or Edge
for the vehicles, which are the app's own.
"""
from pathlib import Path
from PIL import Image, ImageDraw, ImageFont, ImageFilter
from app_art import picture
from make_logo_images import NIGHT, outlined, up, wordmark

W, H = 1200, 630
ROOT = Path(__file__).resolve().parent.parent / 'wordpress-plugin' / 'musicmap' / 'assets'
F = Path(r'C:\Windows\Fonts')

# background: the app's ocean gradient, deepening to night blue
bg = Image.new('RGB', (W, H))
px = bg.load()
c1, c2, c3 = (0, 119, 182), (0, 92, 150), (22, 33, 62)
for y in range(H):
    for x in range(W):
        t = (x / W) * 0.55 + (y / H) * 0.45
        if t < 0.5:
            k = t / 0.5; c = tuple(int(c1[i] + (c2[i] - c1[i]) * k) for i in range(3))
        else:
            k = (t - 0.5) / 0.5; c = tuple(int(c2[i] + (c3[i] - c2[i]) * k) for i in range(3))
        px[x, y] = c
d = ImageDraw.Draw(bg, 'RGBA')
# faint map grid + a few "roads"
for x in range(0, W, 60): d.line([(x, 0), (x, H)], fill=(255, 255, 255, 14))
for y in range(0, H, 60): d.line([(0, y), (W, y)], fill=(255, 255, 255, 14))
d.line([(0, 470), (380, 400), (700, 520), (1200, 430)], fill=(255, 255, 255, 30), width=6)
d.line([(820, 0), (760, 250), (900, 630)], fill=(255, 255, 255, 24), width=5)
# listening pins
for (x, y, r) in [(856, 84, 7), (1140, 300, 8), (470, 572, 7)]:
    d.ellipse([x - r * 3, y - r * 3, x + r * 3, y + r * 3], fill=(255, 255, 255, 18))
    d.ellipse([x - r, y - r, x + r, y + r], fill=(255, 255, 255, 170))

# the pixel globe and name, both at exactly 8 pixels per cell, with a soft shadow under the globe
globe, name = up(outlined(), 8), up(wordmark(NIGHT), 8)
glow = Image.new('RGBA', (W, H), (0, 0, 0, 0))
ImageDraw.Draw(glow).ellipse([100, 500, 356, 530], fill=(0, 0, 0, 130))
blur = glow.filter(ImageFilter.GaussianBlur(10))
bg.paste(blur, (0, 0), blur)
bg.paste(globe, (28, 139), globe)
bg.paste(name, (464, 190), name)

d = ImageDraw.Draw(bg, 'RGBA')
tag = ImageFont.truetype(str(F / 'segoeuib.ttf'), 40)
sub = ImageFont.truetype(str(F / 'segoeui.ttf'), 30)
foot = ImageFont.truetype(str(F / 'segoeuib.ttf'), 26)
note = ImageFont.truetype(str(F / 'seguisym.ttf'), 28)  # Segoe UI has no music note
X = 464
d.text((X, 290), 'Wander your world in music', font=tag, fill=(214, 240, 255))
d.text((X, 352), 'Biome soundtracks · local radio ·', font=sub, fill=(200, 225, 240))
d.text((X, 392), 'the songs made around you', font=sub, fill=(200, 225, 240))
d.rounded_rectangle([X, 470, X + 270, 516], 23, fill=(255, 255, 255, 38), outline=(255, 255, 255, 90), width=2)
d.text((X + 22, 474), '♪', font=note, fill=(255, 255, 255))
d.text((X + 52, 476), 'Tap to listen', font=foot, fill=(255, 255, 255))
# Biome Beats' car (8 pixels per cell, like the globe), and Local Listening's plane and boat
RIDES = '''<style>body{margin:0}div{position:absolute}</style><div id="a"></div><script>
const at=(x,y,size,deg,svg,o)=>'<div style="left:'+(x-size/2)+'px;top:'+(y-size/2)+'px;opacity:'+(o||1)+';transform:rotate('+deg+'deg)">'+svg+'</div>';
const shadow=(d,size)=>toyLayer('<path d="'+d+'" fill="#06122b"/>',size);
document.getElementById('a').innerHTML='<svg style="position:absolute" width="1200" height="630" fill="none" stroke-linecap="round"><path d="M770 168Q900 40 985 105" stroke="#fff" stroke-opacity=".75" stroke-width="6" stroke-dasharray="4 16"/>'
  +'<path d="M900 590q14-10 28 0t28 0 28 0M1100 596q12-8 24 0t24 0" stroke="#9fd8f2" stroke-opacity=".8" stroke-width="4"/></svg>'
  +at(1082,178,190,62,shadow(PLANE_SHAPE,190),.28)+at(1056,132,190,62,toySvg('plane','',190))
  +at(1066,540,150,74,shadow(TOY_SHAPE.boat,150),.28)+at(1060,530,150,74,toySvg('boat','#c8381c',150))
  +'<div style="left:866px;top:412px">'+travelPixelSvg(TRAVEL_PIX.car,8)+'</div>';
</script>'''
rides = picture(RIDES)
bg.paste(rides, (0, 0), rides)
bg.save(ROOT / 'musicmap-share-card.png', optimize=True)
print('saved', ROOT / 'musicmap-share-card.png')

# The website's featured image: the same card with more sky and sea, 1200x800 (3:2), so the site's project cards show all of it
TALL, TOP = 800, 85
tall = Image.new('RGB', (W, TALL))
px = tall.load()
for y in range(TALL):
    for x in range(W):
        t = max(0, min(1, (x / W) * 0.55 + ((y - TOP) / H) * 0.45))
        a, b, k = (c1, c2, t / 0.5) if t < 0.5 else (c2, c3, (t - 0.5) / 0.5)
        px[x, y] = tuple(int(a[i] + (b[i] - a[i]) * k) for i in range(3))
d = ImageDraw.Draw(tall, 'RGBA')
for x in range(0, W, 60): d.line([(x, 0), (x, TALL)], fill=(255, 255, 255, 14))
for y in range(TOP % 60, TALL, 60): d.line([(0, y), (W, y)], fill=(255, 255, 255, 14))
d.line([(820 + 60 * TOP / 250, 0), (820, TOP)], fill=(255, 255, 255, 24), width=5)
d.line([(900, TOP + H), (900 + 140 * TOP / 380, TALL)], fill=(255, 255, 255, 24), width=5)
tall.paste(bg, (0, TOP))
tall.save(ROOT.parents[2] / 'dist' / 'MusicMap-Vehicles-Card.png', optimize=True)
print('saved dist/MusicMap-Vehicles-Card.png')
