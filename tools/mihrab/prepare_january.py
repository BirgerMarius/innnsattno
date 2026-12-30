"""Lag inaktive januarark fra den låste F2g-kjøringen uten nettverk eller Mihrab."""
import argparse
import csv
import hashlib
import io
import json
from datetime import date, datetime, timezone
from pathlib import Path
from zoneinfo import ZoneInfo

# Uavhengige kommunesummer fra kontroll C (30.12.2026).
PLACES = {
    "ringerike": (146, "NO3305", "Ringerike", "6c31359ed830281d1eda37f782bfa37ae5a82910b9c3f1de3c6c114ad4446bda"),
    "ilseng": (199, "NO3413", "Stange", "9641ba255524563fbb0a70d1421de8adf438cc8518b08eb291a5f26e23c6a4ed"),
    "kongsvinger": (153, "NO3401", "Kongsvinger", "c5380812bd93594bc9e040cc29313993eb765a859551314ea5745a5ca3ce05cb"),
}
PRAYERS = ("fajr", "dhuhr", "asr", "maghrib", "isha")


def checked_csv(path, expected):
    data = path.read_bytes()
    if hashlib.sha256(data).hexdigest() != expected:
        raise ValueError(f"Endret grunnlag i {path.name}")
    return list(csv.DictReader(io.StringIO(data.decode("utf-8"))))


def prepare(root, out):
    meta = json.loads((root / "verified/metadata.json").read_bytes())
    if (meta["year"], meta["package"], meta["revision"]) != (2027, "1.40.1", 1):
        raise ValueError("Uventet år, versjon eller metode")
    rows = checked_csv(root / "verified/adjusted.csv",
                       "b6e4ec8c7f47617de94db303b273efb0348dbdcda5c37d628dd64f17c87bd772")
    refs = checked_csv(root / "references/january.csv",
                       "e3966d20a833c4e3bf4853a6a85a5bf11aaf6da147cb433a9a10fdaa61e83408")
    reference = {(r["code"], r["date"]): r for r in refs}
    times = {(r["prison"], r["code"], r["date"], r["prayer"]): r["local"] for r in rows}
    if len(times) != 5475 or len(reference) != 93:
        raise ValueError("Ufullstendig grunnlag")
    files = {}
    for slug, (location, code, name, expected) in PLACES.items():
        days, lines = [], []
        for n in range(1, 32):
            day = date(2027, 1, n)
            key = day.isoformat()
            values = []
            for prayer in PRAYERS:
                local = datetime.fromisoformat(times[slug, code, key, prayer])
                value = local.strftime("%H:%M")
                if (local.date() != day or local.utcoffset() != local.astimezone(ZoneInfo("Europe/Oslo")).utcoffset()
                        or value != reference[code, key][prayer]):
                    raise ValueError(f"Avvik for {slug} {key} {prayer}")
                values.append(value)
            lines.append("|".join([day.strftime("%d"), *values]))
            days.append(dict(date=day.strftime("%d-%m-%Y"), location_id=location, district_code=code,
                             kommune=name, **dict(zip(("fajr", "duhr", "asr", "maghrib", "isha"), values))))
        checksum = hashlib.sha256("\n".join(lines).encode()).hexdigest()
        if checksum != expected:
            raise ValueError(f"Avvik fra kontroll C for {slug}")
        files[slug] = dict(prison=slug, municipality=name, location_id=location, district_code=code,
                           year=2027, month=1, timezone="Europe/Oslo", method="Mihrab Methods",
                           version=meta["package"], authority="norway", revision=meta["revision"],
                           corrections=True, generated_at=meta["generated_utc"],
                           checked_at=datetime.now(timezone.utc).isoformat(),
                           reference=f"https://bonnetid.no/loc/{code}", compared=155, exact=155,
                           minutes_sha256=checksum, approval="pending", days=days)
    out.mkdir(mode=0o700, exist_ok=False)
    for slug, payload in files.items():
        path = out / f"{slug}-2027-01.json"
        path.write_text(json.dumps(payload, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
        print(hashlib.sha256(path.read_bytes()).hexdigest(), path.name)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("archive", type=Path)
    parser.add_argument("out", type=Path)
    args = parser.parse_args()
    prepare(args.archive, args.out)
