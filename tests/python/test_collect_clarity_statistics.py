import contextlib
import datetime as dt
import io
import json
import os
from pathlib import Path
import sqlite3
import tempfile
import unittest
from unittest.mock import patch
import urllib.error

from scripts import collect_clarity_statistics as clarity


def block(name, *rows):
    return {'metricName': name, 'information': list(rows)}


def project():
    return [block('Traffic', {'totalSessionCount': '116', 'totalBotSessionCount': '1',
                              'distinctUserCount': '116', 'pagesPerSessionPercentage': 1}),
            block('ScrollDepth', {'averageScrollDepth': 63.02}),
            block('EngagementTime', {'totalTime': '69', 'activeTime': '42'}),
            block('DeadClickCount', {'subTotal': '2'})]


def urls():
    return [block('Traffic',
                  {'Url': 'https://innsatt.no/ringerike/vaer?private=discard', 'totalSessionCount': '34'},
                  {'Url': 'https://www.innsatt.no/ilseng#discard', 'totalSessionCount': '37'},
                  {'Url': 'https://innsatt.no/kongsvinger', 'totalSessionCount': '10'},
                  {'Url': 'https://innsatt.no/tv', 'totalSessionCount': '35'},
                  {'Url': 'https://localhost/ringerike', 'totalSessionCount': '500'},
                  {'Url': 'https://innsatt.no/admin/login', 'totalSessionCount': '100'})]


class ClarityTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.path = Path(self.temp.name) / 'history.sqlite3'
        self.db = clarity.connect(self.path)
        self.addCleanup(self.db.close)
        self.now = lambda: dt.datetime(2026, 12, 28, 23, 5, tzinfo=dt.timezone.utc)
        self.calls = []

    def fetch(self, token, scope):
        self.calls.append(scope)
        return project() if scope == 'project' else urls()

    def test_store_and_idempotency_without_private_values(self):
        self.assertTrue(clarity.collect(self.db, 'opaque', self.now, self.fetch))
        self.assertTrue(clarity.collect(self.db, 'opaque', self.now, self.fetch))
        self.assertEqual(self.calls, ['project', 'url'])
        self.assertEqual(dict(self.db.execute('SELECT prison_group, url_session_sum FROM url_groups')),
                         {'ringerike': 34, 'ilseng': 37, 'kongsvinger': 10, 'felles': 35})
        self.assertEqual(self.db.execute('SELECT local_run_date FROM snapshots LIMIT 1').fetchone()[0], '2026-12-29')
        self.assertEqual(self.db.execute('SELECT count(*) FROM snapshots').fetchone()[0], 2)
        self.assertNotIn('distinctUserCount', dict(self.db.execute('SELECT metric, value FROM metrics')))
        self.db.commit()
        data = self.path.read_bytes()
        self.assertNotIn(b'private=discard', data)
        self.assertNotIn(b'opaque', data)
        self.assertNotIn(b'localhost', data)

    def test_url_host_and_exact_prefix(self):
        self.assertEqual(clarity.url_group('https://innsatt.no/ilseng/x?a=secret'), 'ilseng')
        self.assertEqual(clarity.url_group('https://innsatt.no/ilseng-other'), 'felles')
        for url in ('https://innsatt.no.evil/ringerike', 'https://localhost/ilseng',
                    'https://innsatt.no/adm', 'https://innsatt.no:8443/ilseng'):
            self.assertIsNone(clarity.url_group(url))
        with self.assertRaises(clarity.CollectionError):
            clarity.url_group('https://evil@innsatt.no/ringerike')

    def test_missing_invalid_and_limit_are_not_zero(self):
        for payload in ([], [block('Traffic', {})], project()[:-2],
                        [block('Traffic', {'totalSessionCount': 'nan'})]):
            with self.assertRaises(clarity.CollectionError):
                clarity.project_metrics(payload)
        with self.assertRaises(clarity.CollectionError):
            clarity.url_metrics([block('Traffic', *([{'Url': 'https://innsatt.no/', 'totalSessionCount': 1}] * 1000))])
        with self.assertRaises(clarity.CollectionError):
            clarity.url_metrics([block('Traffic', {'Url': 'https://innsatt.no/'})])

    def test_partial_failure_retry_keeps_good_data(self):
        def partial(token, scope):
            if scope == 'url':
                raise clarity.CollectionError('http_429')
            return project()
        with contextlib.redirect_stderr(io.StringIO()):
            self.assertFalse(clarity.collect(self.db, 'opaque', self.now, partial))
        self.assertEqual(self.db.execute('SELECT scope FROM snapshots').fetchall(), [('project',)])
        self.assertTrue(clarity.collect(self.db, 'opaque', self.now, self.fetch))
        self.assertEqual(self.calls, ['url'])
        self.assertEqual(self.db.execute('SELECT count(*) FROM snapshots').fetchone()[0], 2)

    def test_failure_status_and_quota(self):
        def fail(token, scope):
            raise clarity.CollectionError('http_401')
        with contextlib.redirect_stderr(io.StringIO()):
            for _ in range(10):
                self.assertFalse(clarity.collect(self.db, 'opaque', self.now, fail))
            self.assertFalse(clarity.collect(self.db, 'opaque', self.now, fail))
        self.assertEqual(self.db.execute('SELECT count(*) FROM attempts').fetchone()[0], 10)
        self.assertEqual(self.db.execute('SELECT count(*) FROM snapshots').fetchone()[0], 0)

    def test_http_errors_network_and_invalid_json(self):
        for status in (401, 403, 429, 500):
            error = urllib.error.HTTPError('https://example.invalid', status, 'private', {}, None)
            with patch('urllib.request.build_opener') as opener:
                opener.return_value.open.side_effect = error
                with self.assertRaisesRegex(clarity.CollectionError, '^http_' + str(status) + '$'):
                    clarity.fetch('opaque', 'project')
        with patch('urllib.request.build_opener') as opener:
            opener.return_value.open.side_effect = urllib.error.URLError('private')
            with self.assertRaisesRegex(clarity.CollectionError, '^network_error$'):
                clarity.fetch('opaque', 'url')
        with patch('urllib.request.build_opener') as opener:
            opener.return_value.open.return_value.__enter__.return_value.read.return_value = b'not json'
            with self.assertRaisesRegex(clarity.CollectionError, '^invalid_json$'):
                clarity.fetch('opaque', 'project')

    def test_credentials_are_read_only_from_credential_directory(self):
        with patch.dict(os.environ, {'CREDENTIALS_DIRECTORY': self.temp.name}):
            with self.assertRaises(clarity.CollectionError):
                clarity.read_token()
            path = Path(self.temp.name) / 'api-token'
            path.write_text('opaque\n')
            self.assertEqual(clarity.read_token(), 'opaque')
            path.write_text('bad\nheader')
            with self.assertRaises(clarity.CollectionError):
                clarity.read_token()

    def test_window_uses_utc_across_dst(self):
        for instant, expected in [(dt.datetime(2026, 3, 29, 0, 5, tzinfo=dt.timezone.utc), '2026-03-29'),
                                  (dt.datetime(2026, 10, 25, 23, 5, tzinfo=dt.timezone.utc), '2026-10-26')]:
            self.assertTrue(clarity.collect(self.db, 'opaque', lambda: instant, self.fetch))
            row = self.db.execute('SELECT local_run_date, window_start_estimate_utc, window_end_estimate_utc FROM snapshots WHERE local_run_date=? LIMIT 1', (expected,)).fetchone()
            self.assertEqual(row[0], expected)
            self.assertEqual(dt.datetime.fromisoformat(row[2]) - dt.datetime.fromisoformat(row[1]), dt.timedelta(hours=24))


if __name__ == '__main__':
    unittest.main()
