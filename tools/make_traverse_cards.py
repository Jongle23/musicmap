#!/usr/bin/env python3
"""Draws the link-preview banners for Traverse, Christmas and New Year links (1200x630), with the app's own car, boat, plane and stickers:

  wordpress-plugin/musicmap/assets/musicmap-traverse-biome-beats.png      ?traverse=biome-beats
  wordpress-plugin/musicmap/assets/musicmap-traverse-local-listening.png  ?traverse=local-listening
  wordpress-plugin/musicmap/assets/musicmap-christmas.png                 Christmas packs
  wordpress-plugin/musicmap/assets/musicmap-christmas-local.png           the Christmas tour
  wordpress-plugin/musicmap/assets/musicmap-newyear.png                   the New Year's Eve tour (set YEAR)

Names after the command draw only those: python tools/make_traverse_cards.py newyear

Needs Pillow, Chrome or Edge, and the internet (for the app's fonts).
"""
import json
import sys
from PIL import Image
from app_art import ASSETS, picture
from make_logo_images import LETTERS

FONTS = ('<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Press+Start+2P&family=DM+Sans:wght@500;600'
         '&family=Sofia+Sans+Extra+Condensed:wght@700;800&display=block">')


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

# The same screen on Christmas night: snow, a village and the sleigh across the moon
XMAS = BIOME[:BIOME.index("[['#141b4d',0]")] + '''
[['#0b1238',0],['#121b4c',14],['#1b2763',26],['#2a3a80',35]].forEach(([c,y])=>P(0,y,120,63-y,c));
let seed=7; const R=n=>(seed=(seed*16807)%2147483647)%n;
[[4,3],[44,2],[62,3],[72,8],[70,21],[115,17],[116,4],[6,33],[30,34]].forEach(([x,y])=>P(x,y,1,1,'#ffe9a8'));
[[5,0,12],[3,1,16],[2,2,18],[1,3,20],[1,4,20],[0,5,22],[0,16,22],[1,17,20],[1,18,20],[2,19,18],[3,20,16],[5,21,12]].forEach(([x,y,w])=>P(88+x,3+y,w,1,'#fff3c4')); P(88,9,22,11,'#fff3c4');
[[93,7,4,3],[101,17,5,3],[104,6,3,2],[92,16,2,2]].forEach(([x,y,w,h])=>P(x,y,w,h,'#f3dd97'));
const hill=(x,w,top,c,cap)=>{for(let i=0;i<w;i++){const t=Math.round(Math.sin(i/(w-1)*Math.PI)*(47-top));P(x+i,47-t,1,t+16,c);P(x+i,47-t,1,cap,'#fff')}};
hill(-10,56,36,'#8ea6da',1);hill(34,52,38,'#8ea6da',1);hill(74,60,35,'#8ea6da',1);
hill(-20,70,42,'#c4d4f2',1);hill(40,90,43,'#c4d4f2',1);
P(0,50,120,13,'#eaf2ff');P(0,50,120,1,'#fff');P(0,56,120,1,'#d3e1f8');
const pine=(x,y,n)=>{for(let i=0;i<n;i++){const w=3+i*2;P(x-1-i,y+i*2,w,2,i%2?'#1f6f4a':'#17573a');P(x-1-i,y+i*2,w>3?2:1,1,'#fff');P(x+i,y+i*2,1,1,'#fff')}P(x,y+n*2,1,2,'#6b3f1d')};
pine(6,42,4);pine(16,44,3);pine(49,43,4);pine(84,44,3);pine(113,42,4);
const house=(x,y,w,c)=>{P(x,y,w,8,c);P(x,y,w,1,'#1b1b2f');for(let i=0;i<w;i+=2)P(x+i,y+(i%4?1:0),1,1,['#ff5a5a','#ffd166','#4cc9f0','#5ac96a'][(i/2)%4]);for(let i=0;i<4;i++)P(x-1+i,y-1-i,w+2-2*i,1,i===3?'#fff':i===2?'#fff':'#fff');P(x+w-3,y-6,2,3,'#7a3b2e');P(x+w-3,y-6,2,1,'#fff');P(x+1,y+3,2,2,'#ffd166');P(x+w-3,y+3,2,2,'#ffd166');P(x+(w>>1)-1,y+4,2,4,'#5a2d1a')};
house(24,46,11,'#b4453c');house(37,47,9,'#3f6ea8');house(60,46,12,'#2f7d5b');house(93,46,11,'#c98a3a');
art(SANTA_PIX.fly[1],64,18,{...TRAVEL_INK,H:'#9a6234',X:'#1f8a4c'});
art(SANTA_PIX.chute[0],138,76,{...TRAVEL_INK,R:'#e63946'},5); art(SANTA_PIX.chute[0],104,72,{...TRAVEL_INK,R:'#2a9d8f'},5);
for(let i=0;i<110;i++){const x=R(240),y=R(126);if(x>130||y<6||y>60)P(x,y,i%3?1:2,i%3?1:2,'#fff',5)}
''' + "const L=__LETTERS__;" + BIOME[BIOME.index("const L=__LETTERS__;")+20:]
XMAS = XMAS.replace("T('TRAVERSE',60,110,80,'#ffd000')", "T('CHRISTMAS',60,110,64,'#ff5a5a')").replace('A road trip with a new', 'Festive music for every').replace('soundtrack at every stop', 'place on the map')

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
const stamp=(cc,city,land,x,y,tilt,r)=>{const s=STAMP_LOOKS[cc];return '<div class="abs st" style="left:'+x+'px;top:'+y+'px;transform:translateX(-50%) rotate('+tilt+'deg);--i:'+s.ink+';--t:'+s.tint+';border-radius:'+r+'"><b>'+city+'</b><small>'+land+'</small></div>'};
const cloud=(x,y,w)=>'<div class="abs" style="left:'+x+'px;top:'+y+'px">'+cloudSvg().replace('width="120" height="73"','width="'+w+'" height="'+w*.608+'"')+'</div>';
document.getElementById('more').innerHTML=cloud(1010,30,150)+cloud(560,52,110)+plane('<path d="'+PLANE_SHAPE+'" fill="#14231f"/>',p[0]+34,p[1]+50,.2)+plane(PLANE_ART,p[0],p[1],1)
  +stamp('fr','Paris','France',640,366,-5,'16px')+stamp('jp','Tokyo','Japan',1070,196,5,'999px');
let d=''; for(let x=20;x<1200;x+=29) d+='<i style="position:absolute;left:'+x+'px;bottom:0;width:3px;height:'+((x-20)%145?18:34)+'px;background:#f5e9bd"></i>';
[['Rio',60,22],['London',200,58],['Paris',330,20],['Cairo',470,58],['Nairobi',610,20],['Mumbai',735,58],['Seoul',845,20],['Sydney',1150,20]].forEach(([n,x,y])=>d+='<span style="left:'+x+'px;top:'+y+'px">'+n+'</span>');
d+='<span style="left:935px;top:58px;color:#fff">Tokyo</span><i style="position:absolute;left:978px;top:0;bottom:0;width:5px;background:#ff5a3c"></i>'; document.getElementById('dial').innerHTML=d;
</script>'''


# The radio's Christmas: the tin sleigh over a night-green world, with a string of lights along the dial
XMAS_LOCAL = LOCAL
for a, b in (
    ('background:#b4d2c8;color:#14231f', 'background:#17453b;color:#fff8e1'),
    ('font:800 190px/.9', 'font:800 178px/.9'), ('.name b{color:#c8321c}', '.name b{color:#ff6a4d}'),
    ('stroke="#14231f" stroke-opacity=".13"', 'stroke="#fff8e1" stroke-opacity=".12"'),
    ('stroke="#c8321c" stroke-width="6"', 'stroke="#f2b705" stroke-width="6"'),
    ('>Traverse</h1>', '>Christmas</h1>'),
    ('Fly the world by ear:<br>a new city every few songs', 'Local songs and carols<br>from around the world'),
    ("cloud(1010,30,150)+cloud(560,52,110)+plane('<path d=\"'+PLANE_SHAPE+'\" fill=\"#14231f\"/>',p[0]+34,p[1]+50,.2)+plane(PLANE_ART,p[0],p[1],1)",
     "snow+plane('<path d=\"'+TEAM_SHAPE+'\" fill=\"#0b1f1a\"/>',p[0]+34,p[1]+56,.4)+plane(santaParts('plane','#c8381c').slice(1).join(''),p[0],p[1],1)"),
    ("stamp('fr','Paris','France',640,366,-5,'16px')+stamp('jp','Tokyo','Japan',1070,196,5,'999px')",
     "stamp('at','Oberndorf','Austria',655,366,-5,'16px')+stamp('jp','Tokyo','Japan',1080,186,5,'999px')+lights"),
    ("const cloud=", "let n=11; const R=k=>(n=(n*16807)%2147483647)%k; let snow='',lights=''; for(let i=0;i<70;i++){const x=R(1200),y=R(440),w=3+R(6); if(x>600||y<30||y>400) snow+='<i class=\"abs\" style=\"left:'+x+'px;top:'+y+'px;width:'+w+'px;height:'+w+'px;border-radius:50%;background:#fff;opacity:'+(.45+R(5)/10)+'\"></i>'}"
     "\nconst hang=x=>26*Math.sin((x%200)/200*Math.PI); let wire='M0 452'; for(let x=10;x<=1200;x+=10) wire+='L'+x+' '+(452+hang(x)); lights='<svg class=\"abs\" style=\"left:0;top:0;z-index:2\" width=\"1200\" height=\"630\"><path d=\"'+wire+'\" fill=\"none\" stroke=\"#0b1f1a\" stroke-width=\"4\"/>';"
     "\nfor(let x=20,k=0;x<1200;x+=40,k++){const y=452+hang(x), c=['#e5432d','#f2b705','#4fa8d8','#5fbf6a'][k%4]; lights+='<circle cx=\"'+x+'\" cy=\"'+(y+13)+'\" r=\"19\" fill=\"'+c+'\" opacity=\".22\"/><path d=\"M'+(x-4)+' '+(y-1)+'h8v6h-8z\" fill=\"#0b1f1a\"/><path d=\"M'+(x-6)+' '+(y+5)+'h12q4 8-6 18q-10-10-6-18z\" fill=\"'+c+'\" stroke=\"#0b1f1a\" stroke-width=\"1.500\"/>'} lights+='</svg>';\nconst cloud="),
    ("planeSvg(art)", "planeSvg(art).replace('<svg','<svg style=\"overflow:visible\"')"),
):
    assert XMAS_LOCAL.count(a) >= 1, a
    XMAS_LOCAL = XMAS_LOCAL.replace(a, b)


# New Year's Eve: the plane crosses a night sky full of fireworks, and the dial tunes from the old year to the new
YEAR = 2027
NEWYEAR = LOCAL
i, j = NEWYEAR.index("[['Rio',60,22]"), NEWYEAR.index("document.getElementById('dial').innerHTML=d;")
NEWYEAR = NEWYEAR[:i] + '''[['6',330],['7',440],['8',550],['9',660],['10',770],['11',880]].forEach(([n,x])=>d+='<span style="left:'+x+'px;top:52px">'+n+'</span>');
d+='<span style="left:140px;top:28px;font-size:84px">__OLD__</span><span style="left:1060px;top:28px;font-size:84px;color:#ffd166;text-shadow:0 0 26px rgba(255,209,102,.85)">__NEW__</span><i style="position:absolute;left:950px;top:0;bottom:0;width:5px;background:#ff5a3c;box-shadow:0 0 14px #ff5a3c"></i>'; '''.replace('__OLD__', str(YEAR - 1)).replace('__NEW__', str(YEAR)) + NEWYEAR[j:]
for a, b in (
    ('background:#b4d2c8;color:#14231f', 'background:#14283f;color:#fff8e1'),
    ('font:800 190px/.9', 'font:800 184px/.9'), ('.name b{color:#c8321c}', '.name b{color:#ff6a4d}'),
    ('stroke="#14231f" stroke-opacity=".13"', 'stroke="#fff8e1" stroke-opacity=".1"'),
    ('stroke="#c8321c" stroke-width="6"', 'stroke="#ffd166" stroke-width="6"'),
    ('>Traverse</h1>', '>New Year</h1>'),
    ('Fly the world by ear:<br>a new city every few songs', 'Live countdowns and music,<br>midnight by midnight'),
    ("cloud(1010,30,150)+cloud(560,52,110)+plane(", "sky+plane("),
    ('fill="#14231f"/>\',p[0]+34,p[1]+50,.2)', 'fill="#060d18"/>\',p[0]+34,p[1]+50,.45)'),
    ("stamp('fr','Paris','France',640,366,-5,'16px')+stamp('jp','Tokyo','Japan',1070,196,5,'999px')",
     "stamp('au','Sydney','Australia',650,352,-5,'16px')+stamp('us','New York','United States',1060,196,5,'16px')+flags"),
    ("const cloud=", '''const rays=(n,a,b,w,c)=>Array.from({length:n},(_,i)=>{const t=i/n*2*Math.PI,x=Math.cos(t),y=Math.sin(t);return '<path d="M'+x*a+' '+y*a+'L'+x*b+' '+y*b+'" stroke="'+c+'" stroke-width="'+w+'" stroke-linecap="round"/><circle cx="'+x*(b+6)+'" cy="'+y*(b+6)+'" r="'+w*.8+'" fill="'+c+'"/>'}).join('');
let sky='<svg class="abs" style="left:0;top:0" width="1200" height="630">'; let n=23; const R=k=>(n=(n*16807)%2147483647)%k;
for(let i=0;i<60;i++){const x=R(1200),y=R(440); if(x>640||y<34||y>400) sky+='<circle cx="'+x+'" cy="'+y+'" r="'+(1+R(3)*.7)+'" fill="#fff8e1" opacity="'+(.35+R(5)/10)+'"/>'}
[[700,96,1.5,'#ff6a4d','#ffd166'],[1010,70,1.15,'#5fd0c5','#fff6dc'],[1120,372,1.35,'#ffd166','#ff6a4d'],[868,350,.95,'#f7edcf','#5fd0c5'],[508,412,.6,'#ffd166','#ff6a4d']].forEach(([x,y,k,a,b])=>sky+='<g transform="translate('+x+' '+y+') scale('+k+')">'+rays(16,20,40,2.6,a)+'<g transform="rotate(11)">'+rays(12,9,22,2,b)+'</g><circle r="4" fill="#fffdf4"/></g>'); sky+='</svg>';
let flags='<svg class="abs" style="left:0;top:0;z-index:2" width="1200" height="630"><path d="M0 476H1200" stroke="#f3e6b8" stroke-width="3"/>'; for(let x=6,k=0;x<1200;x+=40,k++) flags+='<path d="M'+x+' 477h30l-15 26z" fill="'+['#c8381c','#ffd166','#f7edcf','#2f8f86'][k%4]+'"/>'; flags+='</svg>';
const cloud='''),
):
    assert NEWYEAR.count(a) >= 1, a
    NEWYEAR = NEWYEAR.replace(a, b)


def shoot(name, body, colors):
    if len(sys.argv) > 1 and name not in sys.argv[1:]:
        return
    im = picture(FONTS + body).convert('RGB')
    out = ASSETS / f'musicmap-{name}.png'
    im.quantize(colors, dither=Image.Dither.NONE).save(out, optimize=True)
    print('saved', out.name, f'{out.stat().st_size:,} B')


shoot('traverse-biome-beats', BIOME.replace('__LETTERS__', json.dumps(LETTERS)), 128)
shoot('traverse-local-listening', LOCAL, 256)
shoot('christmas', XMAS.replace('__LETTERS__', json.dumps(LETTERS)), 128)
shoot('christmas-local', XMAS_LOCAL, 256)
shoot('newyear', NEWYEAR, 256)
