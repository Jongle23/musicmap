#!/usr/bin/env node
/* Draws the time zones for New Year's Eve in musicmap.html: everywhere that shares a midnight, as one shape.

   Source: timezone-boundary-builder (github.com/evansiroky/timezone-boundary-builder), from OpenStreetMap, ODbL 1.0.
   Unzip timezones-with-oceans-now.geojson.zip from its latest release, then:
       node --max-old-space-size=6000 tools/make_time_zones.mjs path/to/combined-with-oceans-now.json 2026 zones.txt

   The outlines it makes are a database derived from OpenStreetMap, so they're under the ODbL too.
   Borders are kept once and shared by the zones on both sides, so they still fit together once they're simplified.
   Out: a line of borders (steps of 1/100 degree), then a line per zone: minutes ahead of UTC:its rings, as border numbers (~n is backward) */
import {readFileSync,writeFileSync} from 'node:fs';
const [,,src,year,out]=process.argv, TOL=+(process.env.TOL||.045), MIN=+(process.env.MIN||.15), T=Date.UTC(+year,11,31,12);
const off=tz=>{ const p=Object.fromEntries(new Intl.DateTimeFormat('en-US',{timeZone:tz,hourCycle:'h23',year:'numeric',month:'numeric',day:'numeric',hour:'numeric',minute:'numeric'}).formatToParts(T).map(x=>[x.type,+x.value])); return Math.round((Date.UTC(p.year,p.month-1,p.day,p.hour,p.minute)-T)/6e4); };
const id=new Map(), xy=[]; const node=c=>{ const x=Math.round(c[0]*1e5), y=Math.round(c[1]*1e5), k=x+','+y; let n=id.get(k); if(n===undefined){ id.set(k,n=xy.length); xy.push([x/1e5,y/1e5]); } return n; };
// every stretch of border → the zones it belongs to (a zone that has it on both sides doesn't need it)
const edges=new Map(); let g=JSON.parse(readFileSync(src,'utf8'));
for(const f of g.features){ const o=off(f.properties.tzid), P=f.geometry.type==='Polygon'?[f.geometry.coordinates]:f.geometry.coordinates;
  for(const p of P) for(const r of p){ let a=node(r[0]); for(let i=1;i<r.length;i++){ const b=node(r[i]); if(a!==b){ const k=a<b?a*1e8+b:b*1e8+a; let s=edges.get(k); if(!s) edges.set(k,[o]); else { const j=s.indexOf(o); j<0?s.push(o):s.splice(j,1); } } a=b; } } }
g=null; const adj=new Map(), lab=new Map();
for(const [k,s] of edges){ if(!s.length) continue; const a=Math.floor(k/1e8), b=k%1e8, l=s.sort((x,y)=>x-y).join(); lab.set(k,l); (adj.get(a)||adj.set(a,[]).get(a)).push(b); (adj.get(b)||adj.set(b,[]).get(b)).push(a); }
edges.clear(); const key=(a,b)=>a<b?a*1e8+b:b*1e8+a, L=(a,b)=>lab.get(key(a,b));
const flat=n=>Math.abs(Math.abs(xy[n][0])-180)<1e-4||Math.abs(xy[n][1])>89.99;
const joint=n=>{ const v=adj.get(n); return v.length!==2||L(n,v[0])!==L(n,v[1])||flat(n); };
// chains between joints
const used=new Set(), raw=[]; const walk=(a,b)=>{ const c=[a,b], l=L(a,b); used.add(key(a,b)); let p=a, n=b; while(n!==a&&!joint(n)){ const v=adj.get(n), m=v[0]===p?v[1]:v[0]; if(used.has(key(n,m))) break; used.add(key(n,m)); c.push(m); p=n; n=m; } raw.push([l,c]); };
for(const n of adj.keys()) if(joint(n)) for(const m of adj.get(n)) if(!used.has(key(n,m))) walk(n,m);
for(const n of adj.keys()) for(const m of adj.get(n)) if(!used.has(key(n,m))) walk(n,m);
const merc=y=>Math.log(Math.tan(Math.PI/4+Math.max(-85,Math.min(85,y))*Math.PI/360))*180/Math.PI;
const pt=n=>[xy[n][0],merc(xy[n][1])];
function rdp(c){ const P=c.map(pt), keep=new Uint8Array(c.length); keep[0]=keep[c.length-1]=1; const st=[[0,c.length-1]]; if(c[0]===c[c.length-1]){ let f=0,d=-1; P.forEach((p,i)=>{ const e=Math.hypot(p[0]-P[0][0],p[1]-P[0][1]); if(e>d){ d=e; f=i; } }); keep[f]=1; st.length=0; st.push([0,f],[f,c.length-1]); }
  while(st.length){ const [a,b]=st.pop(); if(b-a<2) continue; const [x,y]=P[a], dx=P[b][0]-x, dy=P[b][1]-y, q=dx*dx+dy*dy; let w=-1, f=0; for(let i=a+1;i<b;i++){ const t=q?Math.max(0,Math.min(1,((P[i][0]-x)*dx+(P[i][1]-y)*dy)/q)):0, e=Math.hypot(P[i][0]-x-t*dx,P[i][1]-y-t*dy); if(e>w){ w=e; f=i; } } if(w>TOL){ keep[f]=1; st.push([a,f],[f,b]); } } return c.filter((_,i)=>keep[i]); }
const arcs=raw.map(([l,c])=>({z:l.split(',').map(Number),n:rdp(c),len:c.length}));
if(process.env.LOOK){ const tot={}; const one=[]; for(const a of arcs){ let d=0; for(let i=1;i<a.n.length;i++) d+=Math.hypot(xy[a.n[i]][0]-xy[a.n[i-1]][0],xy[a.n[i]][1]-xy[a.n[i-1]][1]); const f=a.n.every(flat); const k=f?'edge of map':a.z.length+' zones'; (tot[k]??=[0,0,0]); tot[k][0]++; tot[k][1]+=d; tot[k][2]+=a.n.length; if(!f&&a.z.length!==2) one.push([d,a.z.join(),xy[a.n[0]].map(v=>v.toFixed(1)).join(),xy[a.n.at(-1)].map(v=>v.toFixed(1)).join()]); } console.log(tot); one.sort((a,b)=>b[0]-a[0]); console.log(one.slice(0,40).map(o=>o[0].toFixed(1)+' '+o.slice(1).join(' | ')).join('\n')); }
// rings, zone by zone
const zones=new Map(); arcs.forEach((a,i)=>a.z.forEach(z=>(zones.get(z)||zones.set(z,[]).get(z)).push(i)));
const Z=[]; for(const [z,list] of [...zones].sort((a,b)=>b[0]-a[0])){ const at=new Map(); for(const i of list){ const n=arcs[i].n; for(const e of [n[0],n.at(-1)]) (at.get(e)||at.set(e,[]).get(e)).push(i); } const done=new Set(), rings=[];
  for(const i of list){ if(done.has(i)) continue; done.add(i); const r=[i], s=arcs[i].n[0]; let e=arcs[i].n.at(-1); while(e!==s){ const j=at.get(e).find(x=>!done.has(x)); if(j===undefined) break; done.add(j); const f=arcs[j].n[0]===e; r.push(f?j:~j); e=f?arcs[j].n.at(-1):arcs[j].n[0]; }
    let A=0; const P=r.flatMap(j=>j<0?[...arcs[~j].n].reverse():arcs[j].n).map(n=>xy[n]); P.forEach((p,k)=>{ const q=P[(k+1)%P.length]; A+=p[0]*q[1]-q[0]*p[1]; }); if(Math.abs(A/2)>=MIN) rings.push(r); } Z.push([z,rings]); }
const keep=[...new Set(Z.flatMap(([,R])=>R.flat().map(j=>j<0?~j:j)))].sort((a,b)=>a-b), to=new Map(keep.map((o,n)=>[o,n]));
const A=keep.map(i=>{ let x=0,y=0; return arcs[i].n.flatMap(n=>{ const X=Math.round(xy[n][0]*100), Y=Math.round(xy[n][1]*100), d=[X-x,Y-y]; x=X; y=Y; return d; }); });
// as text for musicmap.html: each number as base-32 digits in A-Za-z0-9-_ (the second half of the alphabet means more digits follow)
const ABC='ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_', enc=v=>{ v=v<0?~(v*2):v*2; let s=''; while(v>31){ s+=ABC[32+(v&31)]; v=Math.floor(v/32); } return s+ABC[v]; };
const txt=A.map(a=>a.map(enc).join('')).join('.')+'\n'+Z.map(([z,R])=>z+':'+R.map(r=>r.map(j=>enc(j<0?~to.get(~j):to.get(j))).join('')).join('.')).join('\n'); if(out) writeFileSync(out,txt);
console.log('zones',Z.length,'arcs',A.length,'points',A.reduce((s,a)=>s+a.length/2,0),'rings',Z.reduce((s,z)=>s+z[1].length,0),'bytes',txt.length);
