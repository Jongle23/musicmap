#!/usr/bin/env python3
"""Finds midnight in the recordings of the New Year's Eve livestreams, for the replay in musicmap.html.

    python tools/ny_highlights.py            show what it finds
    python tools/ny_highlights.py --write    also add them to NY_REPLAYS

Cities already in NY_REPLAYS were checked by eye, and are left as they are.
YouTube says when each stream really began, so midnight is (midnight there - that start) seconds in. A recording that was
trimmed afterward is skipped, because that sum no longer works: find its midnight by eye and put it in EXTRA.
Each entry starts 30 seconds before midnight. Run it once the streams are over and YouTube has the recordings.
Replacements for streams with no recording go in EXTRA: city|video|who runs it|seconds in (checked by eye), or leave
the seconds blank for the recording of a live broadcast, and they're worked out.
"""
import json
import re
import sys
import urllib.request
from datetime import datetime, timezone
from pathlib import Path

SRC = Path(__file__).resolve().parent.parent / 'musicmap.html'
YEAR = 2026
LEAD = 30
EXTRA = """
""".strip()


def watch(video):
    req = urllib.request.Request('https://www.youtube.com/watch?v=' + video, headers={'User-Agent': 'Mozilla/5.0', 'Accept-Language': 'en-US', 'Cookie': 'CONSENT=YES+1'})
    page = urllib.request.urlopen(req, timeout=20).read().decode('utf8', 'replace')

    def find(pattern):
        m = re.search(pattern, page)
        return m[1] if m else ''
    start, end = find(r'"startTimestamp":"([^"]+)"'), find(r'"endTimestamp":"([^"]+)"')
    return {
        'title': json.loads('"' + find(r'"videoDetails":\{"videoId":"[^"]+","title":"((?:[^"\\]|\\.)*)"') + '"'),
        'start': datetime.fromisoformat(start.replace('Z', '+00:00')) if start else None,
        'end': datetime.fromisoformat(end.replace('Z', '+00:00')) if end else None,
        'live': bool(re.search(r'"isLiveNow":true', page)),
        'length': int(find(r'"lengthSeconds":"(\d+)"') or 0),
        'status': find(r'"playabilityStatus":\{"status":"([A-Z_]+)"'),
        'embed': '"playableInEmbed":true' in page,
    }


def main():
    sys.stdout.reconfigure(encoding='utf-8')
    src = SRC.read_bytes().decode('utf-8')
    text = src.replace('\r\n', '\n')
    route = re.search(r'const NY_ROUTE=`(.*?)`', text, re.S)[1]
    mid = {l.split('|')[1]: int(l.split('|')[0].lstrip('*')) for l in route.split('\n')}
    streams = [l.split('|') for l in re.search(r'const NY_STREAMS=\{%d:`(.*?)`' % YEAR, text, re.S)[1].split('\n')]
    todo = [l.split('|') for l in EXTRA.split('\n') if l] + [[c, v, by, ''] for c, v, _, by in streams]
    zero = datetime(YEAR, 12, 31, 10, tzinfo=timezone.utc).timestamp()
    have = [l for l in re.search(r'const NY_REPLAYS=\{%d:`([^`]*)`' % YEAR, text)[1].split('\n') if l]
    out, done = [], {l.split('|')[0] for l in have}
    for city, video, by, secs in todo:
        if city in done:
            continue
        try:
            w = watch(video)
        except Exception as e:  # noqa: BLE001 -- say so and carry on with the rest
            print(f'{city:16} {video}  could not be read: {e}')
            continue
        at = int(secs) if secs else int(zero + mid[city] * 60 - w['start'].timestamp()) - LEAD if w['start'] else -1
        why = 'still live' if w['live'] else 'not playable: ' + w['status'] if w['status'] != 'OK' else 'not embeddable' if not w['embed'] else 'trimmed since' if not secs and w['end'] and abs((w['end'] - w['start']).total_seconds() - w['length']) > 45 else 'midnight is not in the recording' if not 0 <= at < w['length'] - LEAD else ''
        print(f"{city:16} {video}  {'SKIP, ' + why if why else 'midnight at %d:%02d:%02d' % ((at + LEAD) // 3600, (at + LEAD) % 3600 // 60, (at + LEAD) % 60)}  [{w['title'][:60]}, {w['length']} s, began {w['start']}]")
        if not why:
            done.add(city)
            out.append(f'{city}|{video}|{by}|{max(1, at)}')
    print(f'\n{len(out)} recordings. Without one: ' + ', '.join(sorted({c for c, *_ in streams} - done)))
    if '--write' in sys.argv and out:
        new, n = re.subn(r'(const NY_REPLAYS=\{%d:`)[^`]*`' % YEAR, lambda m: m[1] + '\n'.join(have + out) + '`', text)
        assert n == 1
        SRC.write_bytes((new.replace('\n', '\r\n') if '\r\n' in src else new).encode('utf-8'))
        print('Wrote NY_REPLAYS in musicmap.html. Now bump the version and build the plugin.')


if __name__ == '__main__':
    main()
