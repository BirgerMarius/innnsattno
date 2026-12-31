"""Lag inaktive januarark eller hele 2027 fra den låste F2g-kjøringen uten nettverk."""
from calendar import monthrange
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


def prepare(root, out, annual=False):
    if annual:
        manifest = (root / "SHA256SUMS").read_bytes()
        if hashlib.sha256(manifest).hexdigest() != "3d6635ff2b3ab725472c655978dd04b673741c42bac3ca3deb92b8138a196ddf":
            raise ValueError("Ukjent arkiv")
        for line in manifest.decode().splitlines():
            checksum, path = line.split(maxsplit=1)
            if hashlib.sha256((root / path).read_bytes()).hexdigest() != checksum:
                raise ValueError(f"Endret arkivfil {path}")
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
    files, hashes = {}, {}
    checked = datetime.now(timezone.utc).isoformat(timespec="microseconds")
    for slug, (location, code, name, expected) in PLACES.items():
        place = meta["places"][slug]
        if (place["id"], place["name"], place["tz"]) != (code, name, "Europe/Oslo"):
            raise ValueError(f"Feil sted {slug}")
        for month in range(1, 13 if annual else 2):
            days, lines = [], []
            for n in range(1, monthrange(2027, month)[1] + 1):
                day = date(2027, month, n)
                key = day.isoformat()
                values = []
                for prayer in PRAYERS:
                    local = datetime.fromisoformat(times[slug, code, key, prayer])
                    value = local.strftime("%H:%M")
                    if (local.date() != day or local.utcoffset() != local.astimezone(ZoneInfo("Europe/Oslo")).utcoffset()
                            or (month == 1 and value != reference[code, key][prayer])):
                        raise ValueError(f"Avvik for {slug} {key} {prayer}")
                    values.append(value)
                lines.append("|".join([day.strftime("%d"), *values]))
                days.append(dict(date=day.strftime("%d-%m-%Y"), location_id=location, district_code=code,
                                 kommune=name, **dict(zip(("fajr", "duhr", "asr", "maghrib", "isha"), values))))
            checksum = hashlib.sha256("\n".join(lines).encode()).hexdigest()
            filename = f"{slug}-2027-{month:02}.json"
            if month == 1:
                if checksum != expected:
                    raise ValueError(f"Avvik fra kontroll C for {slug}")
                proof = dict(reference=f"https://bonnetid.no/loc/{code}", compared=155, exact=155)
            else:
                proof = dict(reference="Mihrab Methods 2026-12-31", compared=0, exact=0,
                             coordinates=[place["lat"], place["lon"]],
                             corrections_sha256=meta["corrections"]["sha256"])
            payload = dict(prison=slug, municipality=name, location_id=location, district_code=code,
                           year=2027, month=month, timezone="Europe/Oslo", method="Mihrab Methods",
                           version=meta["package"], authority="norway", revision=meta["revision"],
                           corrections=True, generated_at=meta["generated_utc"], checked_at=checked,
                           **proof, minutes_sha256=checksum, approval="pending", days=days)
            if annual and month == 1:
                raw = (root / "candidates" / filename).read_bytes()
                january = json.loads(raw)
                if january != dict(payload, checked_at=january["checked_at"]):
                    raise ValueError(f"Avvik fra januarfil for {slug}")
            else:
                raw = (json.dumps(payload, ensure_ascii=False, indent=2) + "\n").encode()
            files[filename] = raw
            hashes[filename] = dict(file=hashlib.sha256(raw).hexdigest(), minutes=checksum)

    out.mkdir(mode=0o700, exist_ok=False)
    for filename, raw in files.items():
        (out / filename).write_bytes(raw)
        print(hashes[filename]["file"], filename)
    if annual:
        (out / "manifest.json").write_text(json.dumps(hashes, indent=2) + "\n", encoding="utf-8")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("archive", type=Path)
    parser.add_argument("out", type=Path)
    parser.add_argument("--annual", action="store_true")
    args = parser.parse_args()
    prepare(args.archive, args.out, args.annual)
