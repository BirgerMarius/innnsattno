"""Syntetiske kontroller, kjøres med samme isolerte Python som undersøkelsen."""
import unittest
from datetime import date

import investigate as lab


def reference(rows):
    data = "code,date,fajr,dhuhr,asr,maghrib,isha\n" + rows
    return lab.read_reference(data.encode(), 2027, {"NO3413"})


class InvestigationTest(unittest.TestCase):
    def test_missing_and_signed_minutes(self):
        report = lab.stats([0, -1, 1, -4, 2, None])
        self.assertEqual(report, dict(expected=6, compared=5, missing=1, exact=1,
                                      percent=20, one=2, larger=2, negative=-4,
                                      positive=2, mae=1.6))
        self.assertIsNone(lab.stats([None])["percent"])
        self.assertIsNone(lab.stats([None])["mae"])

    def test_identity_and_missing_fields(self):
        row = "NO3413,2027-01-01,05:01,,,,\n"
        refs = reference(row)
        base = dict(prison="ilseng", code="NO3413", date="2027-01-01", prayer="fajr",
                    local="2027-01-01T05:00+01:00")
        corrected = dict(base, local="2027-01-01T05:01+01:00")
        missing = dict(base, prayer="asr", local="2027-01-01T14:00+01:00")
        details, groups = lab.compare([base, missing], [corrected, missing], refs)
        self.assertEqual(details[0]["raw"], -1)
        self.assertEqual(details[0]["adjusted"], 0)
        self.assertEqual(details[0]["adjusted_minus_raw"], 1)
        self.assertIsNone(details[1]["raw"])
        self.assertEqual(next(g for g in groups if g["prison"] == "ilseng" and g["month"] == 1
                              and g["mode"] == "raw" and g["prayer"] == "*")["missing"], 1)
        with self.assertRaises(ValueError):
            reference(row * 2)
        with self.assertRaises(ValueError):
            lab.compare([base], [missing], refs)

    def test_reject_invalid_reference(self):
        for row in ("NO3305,2027-01-01,05:00,,,,", "NO3413,2026-01-01,05:00,,,,",
                    "NO3413,2027-02-29,05:00,,,,", "NO3413,2027-01-01,25:00,,,,",
                    "NO3413,2027-03-28,02:15,,,,", "NO3413,2027-10-31,02:15,,,,",
                    "NO3413,2027-01-01,,,,,00:01", "NO3413,2027-01-01,05:00+1,,,,",
                    "NO3413,2027-01-01,05:00,16:00,15:00,,", "NO3413,2027-01-01,05:00"):
            with self.subTest(row=row), self.assertRaises(ValueError):
                reference(row)

    def test_midnight_across_year(self):
        refs = reference("NO3413,2027-12-31,,,,23:01,00:01+1")
        target = refs["NO3413", date(2027, 12, 31)]["isha"]
        self.assertEqual(target.date(), date(2028, 1, 1))
        self.assertEqual(lab.delta("2027-12-31T23:59+01:00", target), -2)

    def test_leap_year_and_offsets(self):
        place = dict(id="synthetic", lat=60, lon=11, tz="Europe/Oslo", authority="norway")
        rows = list(lab.generate(2028, {"test": place}, None))
        self.assertEqual(len(rows), 366 * 5)
        self.assertEqual(sum(r["date"] == "2028-02-29" for r in rows), 5)
        self.assertEqual({r["local"][-6:] for r in rows}, {"+01:00", "+02:00"})
