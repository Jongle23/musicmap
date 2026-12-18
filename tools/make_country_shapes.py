#!/usr/bin/env python3
"""Draws the little country outlines on MusicMap's passport stamps.

Source: Natural Earth, 1:50m countries (public domain, naturalearthdata.com).
Get ne_50m_admin_0_countries.geojson from github.com/nvkelso/natural-earth-vector, then:
    python tools/make_country_shapes.py path/to/ne_50m_admin_0_countries.geojson
It rewrites the COUNTRY_SHAPES line in musicmap.html. Each entry is "cc path", drawn in a 48 x 48 square.
"""
import json, math, pathlib, re, sys

SIZE, POINTS = 46, 70          # drawing size (1 unit margin) and the most points a country gets
HTML = pathlib.Path(__file__).resolve().parent.parent / 'musicmap.html'

def area(r):
    return abs(sum(a[0]*b[1]-b[0]*a[1] for a, b in zip(r, r[1:]+r[:1]))) / 2

def project(ring, lon0, lat0):  # Lambert azimuthal equal-area around the country, so it keeps its shape
    out, p0 = [], math.radians(lat0)
    for lon, lat in ring:
        l, p = math.radians(lon-lon0), math.radians(lat)
        k = math.sqrt(2/max(1e-6, 1+math.sin(p0)*math.sin(p)+math.cos(p0)*math.cos(p)*math.cos(l)))
        out.append((k*math.cos(p)*math.sin(l), -k*(math.cos(p0)*math.sin(p)-math.sin(p0)*math.cos(p)*math.cos(l))))
    return out

def simplify(rings, most):  # Visvalingam: keep dropping the point that matters least
    rings = [r[:] for r in rings]
    tri = lambda r, i: abs((r[i-1][0]-r[i][0])*(r[(i+1) % len(r)][1]-r[i][1])-(r[(i+1) % len(r)][0]-r[i][0])*(r[i-1][1]-r[i][1]))/2
    while True:
        best = min(((tri(r, i), k, i) for k, r in enumerate(rings) if len(r) > 4 for i in range(len(r))), default=None)
        if not best or (sum(map(len, rings)) <= most and best[0] > .35): return rings
        rings[best[1]].pop(best[2])

def box(r): return min(p[0] for p in r), min(p[1] for p in r), max(p[0] for p in r), max(p[1] for p in r)

def outline(cc, polys):
    if cc == 'us': polys = [p for p in polys if min(q[0] for q in p) > -130 and max(q[1] for q in p) < 50]  # the familiar lower 48
    if cc == 'no': polys = [p for p in polys if max(q[1] for q in p) < 73]  # without Svalbard, far to the north
    main = max(polys, key=lambda r: area(r)*math.cos(math.radians(sum(p[1] for p in r)/len(r))))
    b = box(main); lon0, lat0 = (b[0]+b[2])/2, (b[1]+b[3])/2
    flat = sorted((project(r, lon0, lat0) for r in polys), key=area, reverse=True)
    m = box(flat[0]); reach = .6*max(m[2]-m[0], m[3]-m[1]); big = area(flat[0]); keep = []
    for r in flat:  # the mainland and sizable islands near it, not territories across the world
        c = box(r); x, y = (c[0]+c[2])/2, (c[1]+c[3])/2
        if area(r) >= .012*big and m[0]-reach < x < m[2]+reach and m[1]-reach < y < m[3]+reach: keep.append(r)
    keep = keep[:9]; bs = [box(r) for r in keep]
    x0, y0, x1, y1 = min(b[0] for b in bs), min(b[1] for b in bs), max(b[2] for b in bs), max(b[3] for b in bs)
    s = SIZE/max(x1-x0, y1-y0); dx, dy = 24-s*(x0+x1)/2, 24-s*(y0+y1)/2
    rings = [[(x*s+dx, y*s+dy) for x, y in r] for r in keep]
    for k, r in enumerate(rings):  # thin very detailed coasts first, so the slow part stays quick
        out = [r[0]]
        for p in r[1:]:
            if math.dist(p, out[-1]) > .25: out.append(p)
        rings[k] = out if len(out) > 3 else r
    path = ''
    for r in simplify(rings, POINTS):  # tenths of a unit, as whole relative steps
        pts = [(round(x*10), round(y*10)) for x, y in r]; path += 'M%d %dl' % pts[0]
        path += ' '.join('%d %d' % (b[0]-a[0], b[1]-a[1]) for a, b in zip(pts, pts[1:])).replace(' -', '-')+'z'
    return path

best = {}
for f in json.load(open(sys.argv[1], encoding='utf-8'))['features']:
    p, g = f['properties'], f['geometry']
    cc = str(p.get('ISO_A2_EH') or '').lower()
    if cc == '-99': cc = 'xk' if p.get('ADM0_A3') == 'KOS' else ''
    if not re.fullmatch('[a-z]{2}', cc) or not g: continue
    polys = [x[0][:-1] for x in (g['coordinates'] if g['type'] == 'MultiPolygon' else [g['coordinates']])]
    size = sum(map(area, polys))
    if cc not in best or size > best[cc][0]: best[cc] = (size, polys)
data = '|'.join(cc+' '+outline(cc, best[cc][1]) for cc in sorted(best))
assert re.fullmatch(r'[a-zMl0-9 |\-]+', data)
raw = HTML.read_bytes().decode(); line = "const COUNTRY_SHAPES='"+data+"';"
raw, n = re.subn(r"const COUNTRY_SHAPES='[^']*';", lambda _: line, raw); assert n == 1, 'COUNTRY_SHAPES not found'
HTML.write_bytes(raw.encode())
print(len(best), 'countries,', len(data), 'bytes')
