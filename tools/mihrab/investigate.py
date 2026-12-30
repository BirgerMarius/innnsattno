"""Lokal F2g-kontroll. Ingen nedlasting, Laravel-tilgang eller publisering."""
import argparse
import csv
import hashlib
import io
import json
import re
from collections import defaultdict
from datetime import date, datetime, time, timedelta, timezone
from importlib.metadata import version
from itertools import product
from pathlib import Path
from zoneinfo import ZoneInfo

import mihrab_methods as mihrab

OSLO = ZoneInfo("Europe/Oslo")
PRAYERS = ("fajr", "dhuhr", "asr", "maghrib", "isha")
PLACES = {
    "ringerike": ("NO3305", "Ringerike"),
    "ilseng": ("NO3413", "Stange"),
    "kongsvinger": ("NO3401", "Kongsvinger"),
}


def digest(data):
    return hashlib.sha256(data).hexdigest()


def inputs(root, slugs):
    """Bruk utgivelsens register og kontroller at pakken har riktig liste."""
    release = version("mihrab-methods")
    cert = json.loads((root / "certification.json").read_bytes())["norway"]
    registry = (root / "data/places/norwayPlaces.json").read_bytes()
    corrections = Path(mihrab.__file__).parent / "data/corrections/norway.json"
    if (json.loads((root / "package.json").read_bytes())["version"] != release
            or cert["revision"] != mihrab.REVISIONS["norway"]
            or digest(corrections.read_bytes()) != cert["corrections"]["sha256"]):
        raise ValueError("Pakke, metoderevisjon og korreksjonsliste må samsvare")
    entries = json.loads(registry)
    places = {}
    for slug in slugs:
        code, name = PLACES[slug]
        matches = [p for p in entries if p["id"] == code]
        if len(matches) != 1 or matches[0]["name"] != name:
            raise ValueError(f"Uavklart sted for {slug}")
        places[slug] = dict(matches[0], authority="norway", tz=OSLO.key)
    metadata = dict(package=release, revision=cert["revision"], places=places,
                    registry_sha256=digest(registry), corrections=cert["corrections"])
    return places, mihrab.CorrectionList.load(corrections), metadata


def read_reference(data, year, codes):
    reader = csv.DictReader(io.StringIO(data.decode("utf-8-sig")), strict=True)
    if reader.fieldnames != ["code", "date", *PRAYERS]:
        raise ValueError("Forventet code,date,fajr,dhuhr,asr,maghrib,isha")
    result = {}
    for row in reader:
        if None in row or None in row.values():
            raise ValueError(f"Feil antall kolonner på linje {reader.line_num}")
        day = date.fromisoformat(row["date"])
        key = row["code"], day
        if key in result or key[0] not in codes or day.year != year or day.isoformat() != row["date"]:
            raise ValueError(f"Feil sted, dato eller duplikat på linje {reader.line_num}")
        result[key] = {}
        previous = None
        for prayer in PRAYERS:
            value = row[prayer]
            if not value:
                continue
            if not re.fullmatch(r"(?:[01][0-9]|2[0-3]):[0-5][0-9](?:\+1)?", value):
                raise ValueError(f"Ugyldig klokkeslett på linje {reader.line_num}")
            clock = time.fromisoformat(value[:5])
            tomorrow = value.endswith("+1")
            if tomorrow and (prayer != "isha" or clock.hour >= 12):
                raise ValueError("Bare Isha etter midnatt kan merkes med +1")
            if prayer == "isha" and clock.hour < 12 and not tomorrow:
                raise ValueError("Avklar dato for Isha etter midnatt og merk med +1")
            local = datetime.combine(day + timedelta(days=tomorrow), clock, OSLO)
            if local.utcoffset() != local.replace(fold=1).utcoffset():
                raise ValueError("Tvetydig eller ugyldig lokal tid ved klokkeomstilling")
            if previous and local <= previous:
                raise ValueError(f"Feil bønnerekkefølge på linje {reader.line_num}")
            result[key][prayer] = local
            previous = local
    return result


def generate(year, places, corrections):
    start = date(year, 1, 1)
    count = (date(year + 1, 1, 1) - start).days
    for slug, place in places.items():
        previous = None
        for i in range(count):
            day = start + timedelta(days=i)
            result = mihrab.times_for(place, day.isoformat(), corrections)
            if result is None:
                raise ValueError(f"Ingen beregning for {slug} {day}")
            for prayer in PRAYERS:
                instant = result["instants"][prayer]
                local = instant.astimezone(OSLO)
                offset = (local.date() - day).days
                if (local.strftime("%H:%M") != result["printed"][prayer]
                        or local.utcoffset() != timedelta(minutes=result["clock"])
                        or instant.second or instant.microsecond
                        or (offset != 0 and not (prayer == "isha" and offset == 1))
                        or (previous is not None and instant <= previous)):
                    raise ValueError(f"Kontroller dato, rekkefølge og tidssone for {slug} {day} {prayer}")
                previous = instant
                yield dict(prison=slug, code=place["id"], date=day.isoformat(),
                           prayer=prayer, local=local.isoformat(timespec="minutes"))


def delta(local, reference):
    if reference is None:
        return None
    elapsed = datetime.fromisoformat(local) - reference.astimezone(timezone.utc)
    return int(elapsed.total_seconds() / 60)


def stats(deltas):
    values = [n for n in deltas if n is not None]
    count = len(values)
    exact = values.count(0)
    return dict(expected=len(deltas), compared=count, missing=len(deltas) - count,
                exact=exact, percent=round(100 * exact / count, 5) if count else None,
                one=sum(abs(n) == 1 for n in values), larger=sum(abs(n) > 1 for n in values),
                negative=min((n for n in values if n < 0), default=None),
                positive=max((n for n in values if n > 0), default=None),
                mae=sum(map(abs, values)) / count if count else None)


def compare(raw, adjusted, reference):
    groups = defaultdict(list)
    details = []
    for first, second in zip(raw, adjusted, strict=True):
        if any(first[k] != second[k] for k in ("code", "prison", "date", "prayer")):
            raise ValueError("Ulike steder, datoer eller bønner i de to seriene")
        slug, day, prayer = first["prison"], date.fromisoformat(first["date"]), first["prayer"]
        target = reference.get((first["code"], day), {}).get(prayer)
        changes = {
            "raw": delta(first["local"], target),
            "adjusted": delta(second["local"], target),
            "adjusted_minus_raw": delta(second["local"], datetime.fromisoformat(first["local"])),
        }
        details.append(dict(prison=slug, code=first["code"], date=first["date"], prayer=prayer,
                            reference=target.isoformat(timespec="minutes") if target else None, **changes))
        for mode, value in changes.items():
            for key in product((slug, "*"), (day.month, "*"), (prayer, "*")):
                groups[(mode, *key)].append(value)
    summary = [dict(mode=m, prison=s, month=month, prayer=p, **stats(values))
               for (m, s, month, p), values in groups.items()]
    return details, summary


def write_json(path, obj):
    path.write_text(json.dumps(obj, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")


def write_csv(path, rows):
    with path.open("w", encoding="utf-8", newline="") as output:
        writer = csv.DictWriter(output, fieldnames=list(rows[0]), lineterminator="\n")
        writer.writeheader()
        writer.writerows(rows)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--year", type=int, required=True)
    parser.add_argument("--place", choices=PLACES, help="Utelat for alle tre fengsler")
    parser.add_argument("--upstream", type=Path, required=True, help="Lokal Mihrab-utgivelse")
    parser.add_argument("--reference", type=Path, help="Kontrollert lokal CSV")
    parser.add_argument("--out", type=Path, required=True, help="Ny mappe utenfor prosjektet")
    args = parser.parse_args()
    places, corrections, metadata = inputs(args.upstream, [args.place] if args.place else PLACES)
    reference = {}
    if args.reference:
        data = args.reference.read_bytes()
        reference = read_reference(data, args.year, {p["id"] for p in places.values()})
        metadata["reference_sha256"] = digest(data)
    limits = metadata["corrections"]
    metadata["within_list_span"] = (limits["from"] <= f"{args.year}-01-01"
                                    and f"{args.year}-12-31" <= limits["to"])
    metadata.update(year=args.year, generated_utc=datetime.now(timezone.utc).isoformat())
    raw = list(generate(args.year, places, None))
    adjusted = list(generate(args.year, places, corrections))
    details, summary = compare(raw, adjusted, reference)
    args.out.mkdir(mode=0o700, parents=True, exist_ok=False)
    write_json(args.out / "metadata.json", metadata)
    for name, rows in (("raw", raw), ("adjusted", adjusted), ("summary", summary)):
        write_json(args.out / f"{name}.json", rows)
        write_csv(args.out / f"{name}.csv", rows)
    write_csv(args.out / "comparison.csv", details)
    if not metadata["within_list_span"]:
        print("Utenfor korreksjonslistens periode. Ingen bekreftet årsdekning.")
    for row in summary:
        if row["prison"] == row["month"] == row["prayer"] == "*":
            print(json.dumps(row))


if __name__ == "__main__":
    main()
