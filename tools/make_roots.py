"""Build the Roots data: each country's own traditional and home-grown styles, and the artists known for them.

    python tools/make_roots.py            fetch what's missing (answers are kept in tools/data/cache) and write
                                          wordpress-plugin/musicmap/data/roots.json
Sources: Wikidata (CC0) for styles and artists, Wikipedia (CC BY-SA) for the one or two lines about each style.
The list of styles per country, tools/data/roots-styles.txt, is written by hand: edit it, then run this again.
Only public, read-only requests; nothing about MusicMap's visitors is involved.
"""
import json, math, os, re, subprocess, sys, time, urllib.parse
sys.stdout.reconfigure(encoding='utf-8')
HERE = os.path.dirname(os.path.abspath(__file__)); DATA = os.path.join(HERE, 'data'); CACHE = os.path.join(DATA, 'cache')
OUT = os.path.join(HERE, '..', 'wordpress-plugin', 'musicmap', 'data', 'roots.json')
UA = 'MusicMap/1.0 (music discovery web app; dataset builder)'
os.makedirs(CACHE, exist_ok=True); os.makedirs(os.path.dirname(OUT), exist_ok=True)

def curl(args, stdin=None, tries=5):
    for n in range(tries):
        p = subprocess.run(['curl', '-sS', '--fail', '-m', '70', '-A', UA, *args], input=stdin, capture_output=True)
        if p.returncode == 0:
            try: return json.loads(p.stdout)
            except ValueError: pass
        time.sleep(4 * (n + 1))
    return None

def sparql(q):
    d = curl(['-G', '--data-urlencode', 'query@-', 'https://query.wikidata.org/sparql?format=json'], q.encode())
    if d is None: return None
    return [{k: v['value'].rsplit('/', 1)[-1] if v['type'] == 'uri' and '/entity/' in v['value'] else v['value'] for k, v in r.items()} for r in d['results']['bindings']]

def kept(name, make):
    p = os.path.join(CACHE, name + '.json')
    if os.path.exists(p): return json.load(open(p, encoding='utf-8'))
    v = make()
    if v is not None: json.dump(v, open(p, 'w', encoding='utf-8'), ensure_ascii=False)
    return v

# roots-styles.txt: "cc Q1=Name|Q2=Name". A cc ending in * has no citizens of its own in Wikidata (Puerto Rico…): the style alone decides
styles, own = {}, {}
for line in open(os.path.join(DATA, 'roots-styles.txt'), encoding='utf-8'):
    line = line.split('#')[0].strip()
    if not line: continue
    cc, rest = line.split(' ', 1); alone = cc.endswith('*'); cc = cc.strip('*')
    styles[cc] = dict(x.split('=') for x in rest.split('|')); own[cc] = not alone
skip = {l.split('#')[0].strip() for l in open(os.path.join(DATA, 'roots-skip.txt'), encoding='utf-8')} - {''}

keep = {}
for l in open(os.path.join(DATA, 'roots-keep.txt'), encoding='utf-8'):
    if l.strip() and l[0] != '#': keep[l[:2]] = set(l[3:].strip().split('|'))

# ── the styles: name, UNESCO, what it is ──
ids = sorted({q for s in styles.values() for q in s})
def about():
    out = {}
    for i in range(0, len(ids), 60):
        rows = sparql('SELECT ?g ?w ?u WHERE { VALUES ?g { %s } OPTIONAL { ?w schema:about ?g ; schema:isPartOf <https://en.wikipedia.org/> } OPTIONAL { ?g wdt:P3259 ?u } }' % ' '.join('wd:' + q for q in ids[i:i + 60]))
        if rows is None: return None
        for r in rows:
            e = out.setdefault(r['g'], {'wiki': '', 'ich': []})
            if 'w' in r: e['wiki'] = urllib.parse.unquote(r['w'].split('/wiki/')[-1])
            if 'u' in r and r['u'] not in e['ich']: e['ich'].append(r['u'])
    return out
facts = kept('styles', about)
def batch(t):
    d = curl(['https://en.wikipedia.org/w/api.php?action=query&format=json&formatversion=2&redirects=1&prop=extracts&exintro=1&explaintext=1&exlimit=20&titles=' + urllib.parse.quote('|'.join(t))], tries=8)
    if d is None: return None
    time.sleep(2); out = {}; back = {x['to']: x['from'] for x in d['query'].get('normalized', [])}
    for x in d['query'].get('redirects', []): back[x['to']] = back.get(x['from'], x['from'])
    for p in d['query']['pages']: out[back.get(p['title'], p['title']).replace(' ', '_')] = p.get('extract', '')
    return out
titles, texts = sorted({f['wiki'] for f in facts.values() if f['wiki']}), {}
for i in range(0, len(titles), 20):
    part = kept('extracts-%d' % (i // 20), lambda: batch(titles[i:i + 20]))
    if part is None: sys.exit('Wikipedia is busy: run this again in a few minutes (what it has so far is kept).')
    texts.update(part)
def short(t):  # the first sentence or two, without the brackets full of pronunciations
    t = re.sub(r'\s+', ' ', t)
    for _ in range(4): t = re.sub(r'\s*\([^()]*\)', '', t)
    t = re.sub(r'\s+([,.;])', r'\1', t).strip(); out = ''
    if '(' not in t: t = t.replace(')', '')
    for s in re.split(r'(?<=[a-z0-9"”)]{2}[.!?]) (?=[A-Z"“])', t):
        if out and len(out) + len(s) > 230: break
        out = (out + ' ' + s).strip()
        if len(out) > 130: break
    if len(out) > 300: out = out[:297].rsplit(' ', 1)[0].rstrip(',;') + '…'
    return out

# ── the artists ──
def artists(cc):  # written in the order it should run: Wikidata's own planner takes a minute over this
    genres = ' '.join('wd:' + x for x in [*styles[cc], *(['Q235858', 'Q43343'] if own[cc] else [])])
    rows = sparql('''SELECT ?a ?n ?links ?g (COUNT(DISTINCT ?all) AS ?total) (SAMPLE(?sp) AS ?spotify) (SAMPLE(?yt) AS ?ytc) (SAMPLE(?img) AS ?image) (SAMPLE(?pn) AS ?place) (SAMPLE(?m) AS ?music) WHERE {
  hint:Query hint:optimizer "None" .
  %s VALUES ?g { %s } ?a wdt:P136 ?g . %s
  ?a wikibase:sitelinks ?links . ?a rdfs:label ?n . FILTER(LANG(?n)="en") ?a wdt:P136 ?all .
  OPTIONAL { ?a wdt:P106 ?j . VALUES ?j { wd:Q639669 wd:Q177220 wd:Q488205 wd:Q753110 wd:Q36834 wd:Q855091 wd:Q1259917 wd:Q386854 wd:Q806349 wd:Q158852 wd:Q2252262 } BIND(1 AS ?m) }
  OPTIONAL { ?a wdt:P31 ?k . VALUES ?k { wd:Q215380 wd:Q5741069 wd:Q2088357 wd:Q9212979 wd:Q56816954 wd:Q281643 } BIND(1 AS ?m) }
  OPTIONAL { ?a wdt:P1902 ?sp } OPTIONAL { ?a wdt:P2397 ?yt } OPTIONAL { ?a wdt:P18 ?img }
  OPTIONAL { ?a wdt:P19|wdt:P740 ?p . ?p rdfs:label ?pn . FILTER(LANG(?pn)="en") }
} GROUP BY ?a ?n ?links ?g LIMIT 4000''' % (('?c wdt:P297 "%s" .' % cc.upper(), genres, '?a wdt:P27|wdt:P495 ?c .') if own[cc] else ('', genres, '')))
    if rows is None: return None
    return [r for r in rows if 'music' in r and ('spotify' in r or 'ytc' in r or int(r['links']) > 2)]
out = {'styles': {}, 'countries': {}}; thin = []
for cc in sorted(styles):
    rows = kept('artists-' + cc, lambda: artists(cc)); sys.stdout.flush()
    if rows is None: print(cc, 'FAILED'); continue
    by = {}
    for r in rows:
        if r['a'] in skip or re.fullmatch(r'Q\d+', r['n']): continue
        a = by.setdefault(r['a'], {'r': r, 'g': []}); a['g'].append(r['g'])
    ranked = []
    for q, a in by.items():
        r = a['r']; mine = [g for g in styles[cc] if g in a['g']]; folk = len(a['g']) - len(mine)
        share = (len(mine) + folk * .5) / max(1, int(r['total']))  # known for this, not someone who once tried it
        if share < .34 or (folk and not mine and (share < .5 or r['n'] not in keep.get(cc, {r['n']}))): continue
        ranked.append((share ** .8 * math.log2(int(r['links']) + 2) * (1 if mine else .55) * (1 if 'spotify' in r or 'ytc' in r else .8), q, r, mine))
    ranked.sort(key=lambda x: (-x[0], x[1])); pick, left = [], list(ranked)
    while left and len(pick) < 40:  # the best of each style first, so one style doesn't crowd out the rest
        seen = {}
        for x in pick: seen[(x[3] or [''])[0]] = seen.get((x[3] or [''])[0], 0) + 1
        best = max(left, key=lambda x: x[0] / (1 + .35 * seen.get((x[3] or [''])[0], 0))); left.remove(best); pick.append(best)
    L = [{k: v for k, v in {'n': r['n'][:120], 'q': q, 'g': mine[:4], 'p': r.get('place', '')[:80], 'f': int(r['links']),
        's': r.get('spotify', '') if re.fullmatch(r'[A-Za-z0-9]{22}', r.get('spotify', '')) else '', 'y': r.get('ytc', '') if re.fullmatch(r'UC[\w-]{22}', r.get('ytc', '')) else '',
        'i': urllib.parse.unquote(r.get('image', '').split('Special:FilePath/')[-1])[:240]}.items() if v not in ('', [])} for _, q, r, mine in pick]
    if len(L) < 3: thin.append(cc + str(len(L))); continue
    use = [q for q in styles[cc] if any(q in a.get('g', []) for a in L) or short(texts.get(facts.get(q, {}).get('wiki', ''), ''))]
    out['countries'][cc] = {'g': use, 'a': L}
    for q in use:
        f = facts.get(q, {'wiki': '', 'ich': []})
        out['styles'].setdefault(q, {k: v for k, v in {'n': styles[cc][q], 't': short(texts.get(f['wiki'], '')), 'w': f['wiki'], 'u': 1 if 'Q110319947' in f['ich'] else 0}.items() if v})
json.dump(out, open(OUT, 'w', encoding='utf-8'), ensure_ascii=False, separators=(',', ':'))
print(len(out['countries']), 'countries', len(out['styles']), 'styles', sum(len(c['a']) for c in out['countries'].values()), 'artists', os.path.getsize(OUT), 'bytes; too few:', ' '.join(thin))
if '-v' in sys.argv:
    for cc, c in out['countries'].items(): print(cc, '|', ', '.join(a['n'] + ('' if a.get('g') else '*') for a in c['a'][:14]), '| no artist:', sum(not any(q in a.get('g', []) for a in c['a']) for q in c['g']))
