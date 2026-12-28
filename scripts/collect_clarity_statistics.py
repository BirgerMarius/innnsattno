#!/usr/bin/env python3
"""Collect privacy-limited, rolling Microsoft Clarity aggregates."""
import datetime as dt
import fcntl
import json
import math
import os
from pathlib import Path
import sqlite3
import sys
import urllib.error
import urllib.parse
import urllib.request
from zoneinfo import ZoneInfo

ENDPOINT = 'https://www.clarity.ms/export-data/api/v1/project-live-insights'
DATABASE = '/root/innsatt-clarity/history.sqlite3'
OSLO = ZoneInfo('Europe/Oslo')
UTC = dt.timezone.utc
MAX_BYTES = 8 * 1024 * 1024
GROUPS = ('ringerike', 'ilseng', 'kongsvinger')
FRICTION = ('DeadClickCount', 'ExcessiveScroll', 'RageClickCount',
            'QuickbackClick', 'ScriptErrorCount', 'ErrorClickCount')


class CollectionError(Exception):
    pass


def stamp(value):
    return value.astimezone(UTC).isoformat(timespec='microseconds')


def number(value, integer=False, maximum=None):
    if isinstance(value, bool) or not isinstance(value, (str, int, float)):
        raise CollectionError('invalid_data')
    try:
        n = float(value)
    except (ValueError, OverflowError):
        raise CollectionError('invalid_data') from None
    if not math.isfinite(n) or n < 0 or (maximum is not None and n > maximum) or (integer and (not n.is_integer() or n > 2**53)):
        raise CollectionError('invalid_data')
    return int(n) if integer else n


def blocks(payload):
    if not isinstance(payload, list):
        raise CollectionError('invalid_data')
    result = {}
    for block in payload:
        if not isinstance(block, dict) or not isinstance(block.get('metricName'), str) or not isinstance(block.get('information'), list):
            raise CollectionError('invalid_data')
        name = block['metricName']
        if name in result:
            raise CollectionError('invalid_data')
        result[name] = block['information']
    return result


def single(data, name):
    rows = data.get(name)
    if not isinstance(rows, list) or len(rows) != 1 or not isinstance(rows[0], dict):
        raise CollectionError('incomplete_data')
    return rows[0]


def required(row, key, **kwargs):
    if key not in row or row[key] is None:
        raise CollectionError('incomplete_data')
    return number(row[key], **kwargs)


def project_metrics(payload):
    data = blocks(payload)
    traffic, scroll, engagement = (single(data, key) for key in ('Traffic', 'ScrollDepth', 'EngagementTime'))
    pages = traffic.get('pagesPerSessionPercentage', traffic.get('PagesPerSessionPercentage'))
    if pages is None:
        raise CollectionError('incomplete_data')
    values = {
        'totalSessionCount': required(traffic, 'totalSessionCount', integer=True),
        'totalBotSessionCount': required(traffic, 'totalBotSessionCount', integer=True),
        'pagesPerSessionPercentage': number(pages),
        'averageScrollDepth': required(scroll, 'averageScrollDepth', maximum=100),
        'totalTime': required(engagement, 'totalTime'),
        'activeTime': required(engagement, 'activeTime'),
    }
    # A distinct-user count is deliberately not retained. Optional interaction
    # metrics remain absent, never zero, if the API does not supply them.
    for metric in FRICTION:
        if metric in data:
            row = single(data, metric)
            values[metric] = required(row, 'subTotal', integer=True)
    return values


def url_group(raw):
    if not isinstance(raw, str):
        raise CollectionError('invalid_data')
    try:
        url = urllib.parse.urlsplit(raw)
        host = url.hostname
        port = url.port
    except ValueError:
        raise CollectionError('invalid_data') from None
    if url.scheme.lower() not in ('http', 'https') or not host or url.username is not None or url.password is not None:
        raise CollectionError('invalid_data')
    if host.lower().rstrip('.') not in ('innsatt.no', 'www.innsatt.no') or port not in (None, 80, 443):
        return None
    first = url.path.split('/')[1].lower() if url.path.startswith('/') else ''
    if first in ('adm', 'admin'):
        return None
    return first if first in GROUPS else 'felles'


def url_metrics(payload):
    data = blocks(payload)
    rows = data.get('Traffic')
    if not isinstance(rows, list) or not rows:
        raise CollectionError('incomplete_data')
    # 1000 is the documented unpageable limit, possibly truncated.
    if len(rows) >= 1000:
        raise CollectionError('row_limit')
    counts = {}
    for row in rows:
        if not isinstance(row, dict) or 'Url' not in row:
            raise CollectionError('incomplete_data')
        group = url_group(row['Url'])
        count = required(row, 'totalSessionCount', integer=True)
        if group is not None:
            counts[group] = counts.get(group, 0) + count
    if not counts:
        raise CollectionError('no_public_urls')
    return counts


def connect(path):
    db = sqlite3.connect(path, timeout=10)
    db.executescript('''
    CREATE TABLE IF NOT EXISTS snapshots (
        id INTEGER PRIMARY KEY, local_run_date TEXT NOT NULL, scope TEXT NOT NULL,
        collected_at_utc TEXT NOT NULL, request_started_utc TEXT NOT NULL,
        window_start_estimate_utc TEXT NOT NULL, window_end_estimate_utc TEXT NOT NULL,
        source TEXT NOT NULL, quality TEXT NOT NULL, UNIQUE(local_run_date, scope));
    CREATE TABLE IF NOT EXISTS metrics (
        snapshot_id INTEGER NOT NULL REFERENCES snapshots(id), metric TEXT NOT NULL,
        value REAL NOT NULL, PRIMARY KEY(snapshot_id, metric));
    CREATE TABLE IF NOT EXISTS url_groups (
        snapshot_id INTEGER NOT NULL REFERENCES snapshots(id), prison_group TEXT NOT NULL,
        url_session_sum INTEGER NOT NULL, PRIMARY KEY(snapshot_id, prison_group));
    CREATE TABLE IF NOT EXISTS attempts (
        id INTEGER PRIMARY KEY, local_run_date TEXT NOT NULL, scope TEXT NOT NULL,
        started_at_utc TEXT NOT NULL, finished_at_utc TEXT, status TEXT NOT NULL);
    ''')
    db.execute('PRAGMA foreign_keys = ON')
    db.commit()
    return db


def fetch(token, scope):
    params = {'numOfDays': 1}
    if scope == 'url':
        params['dimension1'] = 'URL'
    req = urllib.request.Request(ENDPOINT + '?' + urllib.parse.urlencode(params),
                                 headers={'Authorization': 'Bearer ' + token, 'Accept': 'application/json'})
    try:
        # Do not send credentials through HTTP redirects.
        opener = urllib.request.build_opener(NoRedirect())
        with opener.open(req, timeout=20) as response:
            raw = response.read(MAX_BYTES + 1)
            if len(raw) > MAX_BYTES:
                raise CollectionError('response_too_large')
        return json.loads(raw)
    except urllib.error.HTTPError as exc:
        raise CollectionError('http_' + str(exc.code)) from None
    except (urllib.error.URLError, TimeoutError, OSError):
        raise CollectionError('network_error') from None
    except (ValueError, UnicodeError, RecursionError):
        raise CollectionError('invalid_json') from None


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


def read_token():
    directory = os.environ.get('CREDENTIALS_DIRECTORY')
    if not directory:
        raise CollectionError('credential_missing')
    try:
        token = (Path(directory) / 'api-token').read_text(encoding='utf-8').strip()
    except (OSError, UnicodeError):
        raise CollectionError('credential_unreadable') from None
    if not token or len(token) > 8192 or any(c.isspace() or ord(c) < 33 or ord(c) > 126 for c in token):
        raise CollectionError('credential_invalid')
    return token


def collect(db, token, now=lambda: dt.datetime.now(UTC), fetcher=fetch):
    local_day = now().astimezone(OSLO).date().isoformat()
    failed = False
    for scope in ('project', 'url'):
        if db.execute('SELECT 1 FROM snapshots WHERE local_run_date=? AND scope=?', (local_day, scope)).fetchone():
            continue
        started = now().astimezone(UTC)
        # Conservatively enforce a rolling 24-hour budget for this collector.
        used = db.execute('SELECT count(*) FROM attempts WHERE started_at_utc > ?',
                          (stamp(started - dt.timedelta(hours=24)),)).fetchone()[0]
        if used >= 10:
            print('clarity: local request budget exhausted', file=sys.stderr)
            return False
        cursor = db.execute('INSERT INTO attempts(local_run_date, scope, started_at_utc, status) VALUES (?, ?, ?, ?)',
                            (local_day, scope, stamp(started), 'started'))
        attempt = cursor.lastrowid
        db.commit()  # Persist the budget before any network request.
        try:
            payload = fetcher(token, scope)
            values = project_metrics(payload) if scope == 'project' else url_metrics(payload)
            finished = now().astimezone(UTC)
            with db:
                snapshot = db.execute('''INSERT INTO snapshots(local_run_date, scope, collected_at_utc,
                    request_started_utc, window_start_estimate_utc, window_end_estimate_utc, source, quality)
                    VALUES (?, ?, ?, ?, ?, ?, 'microsoft_clarity_data_export_api', 'valid_window_estimated')''',
                    (local_day, scope, stamp(finished), stamp(started),
                     stamp(started - dt.timedelta(hours=24)), stamp(started))).lastrowid
                table = 'metrics' if scope == 'project' else 'url_groups'
                db.executemany('INSERT INTO ' + table + ' VALUES (?, ?, ?)',
                               [(snapshot, key, value) for key, value in values.items()])
                db.execute('UPDATE attempts SET finished_at_utc=?, status=? WHERE id=?', (stamp(finished), 'ok', attempt))
        except CollectionError as exc:
            with db:
                db.execute('UPDATE attempts SET finished_at_utc=?, status=? WHERE id=?', (stamp(now()), str(exc), attempt))
            print('clarity: ' + scope + ': ' + str(exc), file=sys.stderr)
            failed = True
            # A quota or credential failure also applies to the other request.
            if str(exc) in ('http_401', 'http_403', 'http_429'):
                break
    return not failed


def main():
    os.umask(0o077)
    try:
        token = read_token()
        path = Path(DATABASE)
        # Prevent overlapping manual and timer executions, including budget races.
        with (path.parent / 'collector.lock').open('a') as lock:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
            with connect(path) as db:
                return 0 if collect(db, token) else 1
    except (CollectionError, OSError, sqlite3.Error):
        print('clarity: credential, lock, or database error', file=sys.stderr)
        return 1


if __name__ == '__main__':
    sys.exit(main())
