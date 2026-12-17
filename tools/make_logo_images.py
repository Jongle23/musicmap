"""Makes the logo images from the pixel sprite, each on a whole-pixel grid (run draw_logo_sprite.py's art through this):

  wordpress-plugin/musicmap/assets/musicmap-logo-{64,192,512}.png   globe icon (lock screens), 64x64 cells
  dist/MusicMap-Pixel-Card.png                                      1344x896 (3:2) with the name, the website's featured image

  python tools/make_logo_images.py      then: python tools/make_share_card.py
"""
from pathlib import Path
from PIL import Image
from draw_logo_sprite import img as SPRITE

ROOT = Path(__file__).resolve().parent.parent
NIGHT, GREEN, WHITE = (11, 16, 48, 255), (155, 234, 47, 255), (255, 255, 255, 255)
LETTERS = {
    'M': ['11...11', '111.111', '1111111', '1111111', '11.1.11', '11...11', '11...11'],
    'u': ['.......', '.......', '11..11.', '11..11.', '11..11.', '11..11.', '.11111.'],
    's': ['.......', '.......', '.11111.', '11.....', '.1111..', '....11.', '11111..'],
    'i': ['..11...', '.......', '.111...', '..11...', '..11...', '..11...', '.1111..'],
    'c': ['.......', '.......', '.11111.', '11.....', '11.....', '11.....', '.11111.'],
    'a': ['.......', '.......', '.1111..', '....11.', '.11111.', '11..11.', '.11111.'],
    'p': ['.......', '.......', '11111..', '11..11.', '11..11.', '11111..', '11.....'],
}


def outlined(color=NIGHT):
    """The sprite with a one-cell outline, so it holds up on any background."""
    out = Image.new('RGBA', (SPRITE.width + 2, SPRITE.height + 2), (0, 0, 0, 0))
    solid = Image.new('RGBA', SPRITE.size, color)
    for dx, dy in ((0, 1), (2, 1), (1, 0), (1, 2)):
        out.paste(solid, (dx, dy), SPRITE)
    out.paste(SPRITE, (1, 1), SPRITE)
    return out


def wordmark(shadow=None):
    """'MusicMap' in 8-cell pixel letters, 'Music' green and 'Map' white."""
    out = Image.new('RGBA', (64, 8), (0, 0, 0, 0))
    for layer, off in ((shadow, 1), (None, 0)):
        if off and not shadow:
            continue
        for i, ch in enumerate('MusicMap'):
            for y, line in enumerate(LETTERS[ch]):
                for x, bit in enumerate(line):
                    if bit == '1':
                        out.putpixel((i * 8 + x + off, y + off), layer or (GREEN if i < 5 else WHITE))
    return out


def up(im, n):
    return im.resize((im.width * n, im.height * n), Image.NEAREST)


if __name__ == '__main__':
    icon = Image.new('RGBA', (64, 64), NIGHT)
    icon.paste(SPRITE, (8, 11), SPRITE)
    for n in (1, 3, 8):
        up(icon, n).save(ROOT / f'wordpress-plugin/musicmap/assets/musicmap-logo-{64 * n}.png', optimize=True)

    wide = Image.new('RGBA', (96, 64), NIGHT)  # 3:2, so the site's project cards show all of it
    wide.paste(SPRITE, (24, 3), SPRITE)
    for i, h in enumerate((3, 5, 9, 4)):  # the equalizer, mirrored on each side
        for y in range(h):
            for x in (12 + i * 2, 83 - i * 2):
                wide.putpixel((x, 40 - y), GREEN)
    w = wordmark()
    wide.paste(w, (16, 51), w)
    up(wide, 14).convert('RGB').save(ROOT / 'dist/MusicMap-Pixel-Card.png', optimize=True)
    print('saved the icons and dist/MusicMap-Pixel-Card.png', up(wide, 14).size)
