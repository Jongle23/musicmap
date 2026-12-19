"""The app's own drawings (vehicles, stickers), read from musicmap.html, and a way to turn a bit of page into a picture.

Used by make_share_card.py and make_traverse_cards.py. Needs Pillow and Chrome or Edge.
"""
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path
from PIL import Image

ROOT = Path(__file__).resolve().parent.parent
ASSETS = ROOT / 'wordpress-plugin' / 'musicmap' / 'assets'
APP = (ROOT / 'musicmap.html').read_text(encoding='utf-8')


def cut(start, end):
    i = APP.index(start)
    return APP[i:APP.index(end, i)]


ART = cut('const TRAVEL_PIX={', '// The mode tabs show each') + cut('function cloudSvg(', 'function travelIconHtml(') + cut('const STAMP_LOOKS=', 'function stampLook(')


def browser():
    for p in (r'C:\Program Files\Google\Chrome\Application\chrome.exe', r'C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe'):
        if Path(p).exists():
            return p
    return shutil.which('google-chrome') or shutil.which('chromium') or sys.exit('Needs Chrome or Edge')


def picture(body, w=1200, h=630):
    """Whatever the page doesn't paint stays see-through. The app's drawing functions are there for its scripts."""
    with tempfile.TemporaryDirectory(ignore_cleanup_errors=True) as tmp:
        page, shot = Path(tmp) / 'card.html', Path(tmp) / 'card.png'
        page.write_text(f'<!doctype html><meta charset="utf-8"><script>{ART}</script>{body}', encoding='utf-8')
        subprocess.run([browser(), '--headless=new', f'--user-data-dir={tmp}/profile', '--no-first-run', '--hide-scrollbars',
                        '--force-device-scale-factor=1', f'--window-size={w},{h}', '--virtual-time-budget=8000',
                        '--default-background-color=00000000', f'--screenshot={shot}', page.as_uri()], check=True, capture_output=True, timeout=90)
        im = Image.open(shot).convert('RGBA')
    if im.size != (w, h):
        sys.exit(f'Got a {im.size} picture, wanted {w}x{h}')
    return im
