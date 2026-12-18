#!/usr/bin/env python3
"""Draws the link-preview banners for Traverse links (1200x630), with the app's own car, boat, plane and stickers:

  wordpress-plugin/musicmap/assets/musicmap-traverse-biome-beats.png      ?traverse=biome-beats
  wordpress-plugin/musicmap/assets/musicmap-traverse-local-listening.png  ?traverse=local-listening

Needs Pillow, Chrome or Edge, and the internet (for the app's fonts).
"""
import json
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path
from PIL import Image
from make_logo_images import LETTERS

ROOT = Path(__file__).resolve().parent.parent
ASSETS = ROOT / 'wordpress-plugin' / 'musicmap' / 'assets'
APP = (ROOT / 'musicmap.html').read_text(encoding='utf-8')
FONTS = ('<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Press+Start+2P&family=DM+Sans:wght@500;600'
         '&family=Sofia+Sans+Extra+Condensed:wght@700;800&display=block">')


def cut(start, end):
    i = APP.index(start)
    return APP[i:APP.index(end, i)]


ART = cut('const TRAVEL_PIX={', 'function travelIconHtml(') + cut('const STAMP_LOOKS=', 'function stampLook(')

# Every square of the picture is one 10px cell, like a handheld game's screen
BIOME = '''<style>body{margin:0;background:#141b4d}canvas{display:block}</style>
<span style="font-family:'Press Start 2P';position:absolute;opacity:0">.</span><canvas id="c" width="1200" height="630"></canvas><script>
const g=document.getElementById('c').getContext('2d'), P=(x,y,w,h,c,s=10)=>{g.fillStyle=c;g.fillRect(x*s,y*s,w*s,h*s)};
const art=(rows,x,y,ink,s=10)=>rows.forEach((r,j)=>[...r].forEach((c,i)=>{if(ink[c])P(x+i,y+j,1,1,ink[c],s)}));
[['#141b4d',0],['#1b2560',12],['#26327a',22],['#3a4592',29],['#5a5aa6',34]].forEach(([c,y])=>P(0,y,120,63-y,c));
[[4,3],[40,2],[62,4],[74,9],[81,2],[108,5],[71,20],[113,17],[78,27],[104,28]].forEach(([x,y])=>P(x,y,1,1,'#f1faee'));
[[4,0,6],[2,1,10],[1,2,12],[0,4,14],[0,5,14],[0,6,14],[0,7,14],[0,8,14],[1,10,12],[2,12,10],[4,13,6]].forEach(([x,y,w])=>P(88+x,10+y,w,y===2||y===10?2:1,'#ffd000')); P(88,13,14,7,'#ffd000');
const hill=(x,w,top,c)=>{for(let i=0;i<w;i++){const t=Math.round(Math.sin(i/(w-1)*Math.PI)*(43-top));P(x+i,43-t,1,t+6,c)}};
hill(-8,46,33,'#2c3a86');hill(30,42,35,'#2c3a86');hill(64,50,32,'#2c3a86');hill(96,40,35,'#2c3a86');
hill(-14,40,38,'#1f7a53');hill(18,46,39,'#1f7a53');hill(52,34,38,'#1f7a53');
P(0,43,84,20,'#35a052');P(0,43,84,1,'#5ac96a');
P(84,43,36,20,'#1e78c8');P(84,43,36,1,'#48cae4');P(82,43,4,20,'#ffd98a');P(81,52,3,11,'#ffd98a');
[[90,47,5],[104,46,6],[113,51,5],[92,59,6],[108,58,5],[100,61,4]].forEach(([x,y,w])=>P(x,y,w,1,'#48cae4'));
P(0,51,81,8,'#3b3b52');P(0,51,81,1,'#1b1b2f');P(0,58,81,1,'#1b1b2f');for(let x=2;x<78;x+=9)P(x,54,5,1,'#ffd166');
const tree=(x,y)=>{P(x+1,y,3,1,'#14532d');P(x,y+1,5,3,'#14532d');P(x+1,y+1,2,1,'#2f9e5a');P(x+2,y+4,1,3,'#6b3f1d')};
[[4,38],[13,40],[46,39],[70,39],[62,41]].forEach(t=>tree(...t));
const puff=TRAVEL_INK; [['.SSS..','SSSSS.','SSPSSS','.SSSS.','..SS..']].forEach(r=>{art(r,16,48,puff)}); P(12,47,3,2,'#b8b8c4'); P(8,45,2,2,'#e4e4ec');
art(TRAVEL_PIX.car,24,47,TRAVEL_INK); art(TRAVEL_PIX.boat,94,44,TRAVEL_INK);
const L=__LETTERS__; [...'MusicMap'].forEach((ch,i)=>L[ch].forEach((r,y)=>[...r].forEach((b,x)=>{if(b==='1')P(12+i*8+x+1,9+y+1,1,1,'#0b1030',5)})));
[...'MusicMap'].forEach((ch,i)=>L[ch].forEach((r,y)=>[...r].forEach((b,x)=>{if(b==='1')P(12+i*8+x,9+y,1,1,i<5?'#9bea2f':'#fff',5)})));
const T=(t,x,y,s,c)=>{g.font=s+"px 'Press Start 2P'";g.textBaseline='top';g.fillStyle='#0b1030';const d=s>40?10:3;g.fillText(t,x+d,y+d);g.fillStyle=c;g.fillText(t,x,y)};
document.fonts.load("80px 'Press Start 2P'").then(()=>{T('TRAVERSE',60,110,80,'#ffd000');T('A road trip with a new',60,222,24,'#fff');T('soundtrack at every stop',60,262,24,'#fff')});
</script>'''

LOCAL = '''<style>
body{margin:0;width:1200px;height:630px;overflow:hidden;position:relative;background:#b4d2c8;color:#14231f;font-family:'DM Sans'}
svg.bg{position:absolute;inset:0}.abs{position:absolute}
h1{left:64px;top:104px;margin:0;font:800 190px/.9 'Sofia Sans Extra Condensed';letter-spacing:-1px}
.name{left:66px;top:44px;font:800 50px/1 'Sofia Sans Extra Condensed'}.name b{color:#c8321c}
.sub{left:68px;top:292px;font-size:33px;line-height:1.32;font-weight:600}
.st{width:max-content;padding:9px 22px 11px;border:3px solid #f5e9bd;color:#fff8e1;text-align:center;text-transform:uppercase;box-shadow:0 0 0 4px var(--t),0 8px 16px rgba(20,35,31,.4);background:var(--i)}
.st b{display:block;font-size:29px;line-height:1.15}.st small{font-size:18px;letter-spacing:1.5px}
.dial{left:0;right:0;bottom:0;height:150px;background:#12332f;border-top:6px solid #14231f;box-shadow:inset 0 8px 18px rgba(0,0,0,.45)}
.dial span{position:absolute;color:#f5e9bd;font:700 38px/1 'Sofia Sans Extra Condensed';transform:translateX(-50%)}
</style><svg class="bg" width="1200" height="630" id="bg"></svg>
<div class="abs name"><b>Music</b>Map</div><h1 class="abs">Traverse</h1>
<div class="abs sub">Fly the world by ear:<br>a new city every few songs</div><div id="more"></div><div class="abs dial" id="dial"></div><script>
let b=''; for(let i=0;i<9;i++) b+='<ellipse cx="860" cy="240" rx="'+(i*62)+'" ry="420" fill="none" stroke="#14231f" stroke-opacity=".13" stroke-width="2"/>';
for(let y=-120;y<=600;y+=80) b+='<path d="M0 '+(y+40)+'Q860 '+(y+(y-240)*.16)+' 1200 '+(y+20)+'" fill="none" stroke="#14231f" stroke-opacity=".13" stroke-width="2"/>';
const C=[[640,382],[800,30],[1080,190]], at=t=>[0,1].map(k=>(1-t)**2*C[0][k]+2*t*(1-t)*C[1][k]+t*t*C[2][k]);
b+='<path d="M'+C[0]+'Q'+C[1]+' '+C[2]+'" fill="none" stroke="#c8321c" stroke-width="6" stroke-dasharray="4 16" stroke-linecap="round"/>';
document.getElementById('bg').innerHTML=b;
const f=.52,p=at(f),q=at(f+.01),h=Math.atan2(q[0]-p[0],-(q[1]-p[1]))*180/Math.PI, size=200;
const plane=(art,x,y,o)=>'<div class="abs" style="left:'+(x-size/2)+'px;top:'+(y-size/2)+'px;opacity:'+o+';transform:rotate('+h+'deg)">'+planeSvg(art).replace('width="44" height="44"','width="'+size+'" height="'+size+'"')+'</div>';
const stamp=(cc,city,land,x,y,tilt,r)=>{const s=STAMP_LOOKS[cc];return '<div class="abs st" style="left:'+x+'px;top:'+y+'px;transform:translateX(-50%) rotate('+tilt+'deg);--i:'+s.ink+';--t:'+s.tint+';border-radius:'+r+'"><b>'+s.mark+' '+city+'</b><small>'+land+'</small></div>'};
const cloud=(x,y,w)=>'<div class="abs" style="left:'+x+'px;top:'+y+'px">'+cloudSvg().replace('width="120" height="73"','width="'+w+'" height="'+w*.608+'"')+'</div>';
document.getElementById('more').innerHTML=cloud(1010,30,150)+cloud(560,52,110)+plane('<path d="'+PLANE_SHAPE+'" fill="#14231f"/>',p[0]+34,p[1]+50,.2)+plane(PLANE_ART,p[0],p[1],1)
  +stamp('fr','Paris','France',640,366,-5,'16px')+stamp('jp','Tokyo','Japan',1070,196,5,'999px');
let d=''; for(let x=20;x<1200;x+=29) d+='<i style="position:absolute;left:'+x+'px;bottom:0;width:3px;height:'+((x-20)%145?18:34)+'px;background:#f5e9bd"></i>';
[['Rio',60,22],['London',200,58],['Paris',330,20],['Cairo',470,58],['Nairobi',610,20],['Mumbai',735,58],['Seoul',845,20],['Sydney',1150,20]].forEach(([n,x,y])=>d+='<span style="left:'+x+'px;top:'+y+'px">'+n+'</span>');
d+='<span style="left:935px;top:58px;color:#fff">Tokyo</span><i style="position:absolute;left:978px;top:0;bottom:0;width:5px;background:#ff5a3c"></i>'; document.getElementById('dial').innerHTML=d;
</script>'''


def browser():
    for p in (r'C:\Program Files\Google\Chrome\Application\chrome.exe', r'C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe'):
        if Path(p).exists():
            return p
    return shutil.which('google-chrome') or shutil.which('chromium') or sys.exit('Needs Chrome or Edge')


def shoot(name, body, colors):
    with tempfile.TemporaryDirectory(ignore_cleanup_errors=True) as tmp:
        page, shot = Path(tmp) / 'card.html', Path(tmp) / 'card.png'
        page.write_text(f'<!doctype html><meta charset="utf-8">{FONTS}<script>{ART}</script>{body}', encoding='utf-8')
        subprocess.run([browser(), '--headless=new', f'--user-data-dir={tmp}/profile', '--no-first-run', '--hide-scrollbars',
                        '--force-device-scale-factor=1', '--window-size=1200,630', '--virtual-time-budget=8000',
                        f'--screenshot={shot}', page.as_uri()], check=True, capture_output=True, timeout=90)
        im = Image.open(shot).convert('RGB')
        if im.size != (1200, 630):
            sys.exit(f'{name}: got {im.size}, wanted 1200x630')
        out = ASSETS / f'musicmap-traverse-{name}.png'
        im.quantize(colors, dither=Image.Dither.NONE).save(out, optimize=True)
        print('saved', out.name, f'{out.stat().st_size:,} B')


shoot('biome-beats', BIOME.replace('__LETTERS__', json.dumps(LETTERS)), 128)
shoot('local-listening', LOCAL, 256)
