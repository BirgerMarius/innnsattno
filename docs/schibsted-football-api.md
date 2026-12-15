# Schibsted/VG SportsNext fotball-API

Sist oppdatert: 2026-07-14.

Dette dokumentet skiller mellom `bekreftet live`, `funnet i eksisterende kode`, `testet og avvist`, `hypotese` og `ukjent`. Bare 2xx-responser teller som bekreftet API-stotte.

## Datakilde

Base-URL:

```text
https://api.sportsnext.schibsted.io/v1/vg
```

En tidligere Codex-sandbox klarte ikke DNS-oppslag. Manuell curl og Laravel-kommandoer fra `docker01`/containeren bekreftet 2026-07-14 at API-et fungerer. Manglende Codex-nettverk var derfor en sandboxbegrensning, ikke bevis pa nedetid i API-et.

## Bekreftet Live

Bekreftet turnering og sesong:

| Felt | Verdi |
| --- | --- |
| Turnering | FIFA World Cup 2026 |
| tournamentId | 19 |
| seasonId | 7767 |
| Verifikasjon | `live_api_from_docker01` |
| Dato | 2026-07-14 |

Disse endepunktene returnerte HTTP 200:

```text
GET /tournaments/seasons/7767/schedule
GET /tournaments/seasons/7767/standings
GET /tournaments/seasons/7767
GET /tournaments/19
GET /tournaments/19/seasons
```

SportsNext-katalogen (`/tournaments?sport=football`) og sesongendepunktet
bekreftet 15. desember 2026 at engelsk EFL Cup har turnerings-ID 39 og
sesong-ID 9140 («Ligacupen 2026/2027»). Katalogen har også en skotsk
turnering kalt «League Cup»; navnet alene identifiserer derfor ikke den
engelske turneringen. Cupen oppdateres gjennom den felles SportsNext-tjenesten;
tom tabell er normal når kampoppsettet inneholder kamper. Automatisk
sesongbytte er aktivert for nye cupoppføringer og følger samme konservative
kontroller som øvrige turneringer. Manuell avstenging og tilbakeføring bevares.
Kjør `php artisan external-data:warm` for å hente
kampdata første gang etter deploy; ordinær scheduler oppdaterer deretter cachen.

VG TV-guide bekreftet 15. desember 2026 TV3+ sin direktesending Manchester City –
Bradford kl. 20.55 norsk tid (listing 508018977, sportsTitle 668402,
slug `carabao-cup`). SportsNext oppgir kampstart kl. 21.00. TV-oversikten
bruker sendestarten og krever ikke kampdata fra SportsNext.

Schedule-responsen inneholder 104 events og disse toppnivafeltene:

- `events`
- `participants`
- `tournament`
- `tournamentSeason`
- `countries`

Standings-responsen inneholder disse toppnivafeltene:

- `standings`
- `tournament`
- `tournamentSeason`
- `participants`
- `countries`

`participants`-data folger med i bade schedule og standings.

## Deltakerbilder

Ingen ekstra API-kall trengs for flagg og logoer: de ligger i `participants` i
de cachede schedule-/standings-responsene. Bruk alltid deltakerens type, ikke
turneringens land, for å velge bilde:

- Landslag (`type: team`, `subtype: national`): `images.countryFlag.url` med
  `?rule=clip-{size}x{size}`.
- Klubblag: `images.clubLogo.url` med samme regel. Den nakne SportsNext-
  ressursen er ikke en direkte bildefil.

`countryFlag` skal foretrekkes fremfor landslagets `clubLogo`, som er et
forbundsmerke. Når feltet mangler eller bildet ikke kan lastes, vises bare
lagnavnet. Dette gjelder også den cachebaserte, entydige TV-navnmatchingen.

For Champions League er ti verifiserte forkortelser fra VG TV-guide et
bevisst, snevert unntak: `Atlético` (1156), `Bayern` (4070), `PSG` (3419),
`Stuttgart` (32503), `Leipzig` (4087), `Fenerbahçe` (5710), `Aek` (6344) og
`Sabah` (360471), samt `Dortmund` (4072) og `Shakhtar` (58170). De kan bare
bruke logo når akkurat denne deltaker-ID-en med gyldig bilde finnes i den
eksisterende Champions League-cachen. Unntaket gjør ingen API-kall, gjelder
ikke andre turneringer og brukes ikke for kampstatus eller resultater.

## Testet Og Avvist

Disse eksplisitte kandidatstiene returnerte HTTP 404. De er avviste kandidater, ikke systemfeil:

```text
GET /tournaments/seasons/7767/participants
GET /tournaments/seasons/7767/teams
GET /tournaments/seasons/7767/statistics
GET /tournaments/seasons/7767/lineups
```

Separate participants- og teams-endepunkter finnes altsa ikke pa de testede sesongstiene, selv om participants-data finnes innebygd i schedule og standings.

## Funnet I Eksisterende Kode

- `app/Http/Controllers/FootballController.php` bruker World Cup-sesong `7767`.
- `app/Services/PremierLeagueService.php` bruker Schibsted-data med standard `SCHIBSTED_PREMIER_LEAGUE_TOURNAMENT_ID=3` og `SCHIBSTED_PREMIER_LEAGUE_SEASON_ID=9186`.
- `config/services.php` inneholder `schibsted_sports.base_url`, timeout, cache, retry, katalogsti og kjente sesong-ID-er.

## Premier League

Premier League 2026/27 er bekreftet live i Schibsted/VG SportsNext API-et.

| Felt | Verdi |
| --- | --- |
| Turnering | Premier League |
| tournamentId | 3 |
| seasonId | 9186 |
| Sesong | 2026/27 |
| Verifikasjon | `live_api_from_docker01` |
| Dato | 2026-07-14 |

Disse endepunktene returnerte HTTP 200 og gyldig JSON:

```text
GET /tournaments/seasons/9186
GET /tournaments/seasons/9186/schedule
GET /tournaments/seasons/9186/standings
GET /tournaments/3
GET /tournaments/3/seasons
```

Observerte data:

- Schedule inneholder 380 events.
- Standings inneholder 1 tabell med 20 lag.
- `/tournaments/3/seasons` inneholder 34 sesonger.
- `participants` folger med i bade schedule og standings.
- Schedule har toppnivafeltene `events`, `participants`, `tournament`, `tournamentSeason` og `countries`.
- Standings har toppnivafeltene `standings`, `tournament`, `tournamentSeason`, `participants` og `countries`.

Brukseksempler:

```bash
php artisan football:schibsted-explore \
  --path=/tournaments/seasons/9186 \
  --summary \
  --no-cache

php artisan football:schibsted-explore \
  --path=/tournaments/seasons/9186/schedule \
  --summary \
  --no-cache

php artisan football:schibsted-explore \
  --path=/tournaments/seasons/9186/standings \
  --summary \
  --no-cache

php artisan football:schibsted-explore \
  --path=/tournaments/3/seasons \
  --summary \
  --no-cache
```

## Eliteserien

Eliteserien 2026 er bekreftet live i Schibsted/VG SportsNext API-et.

| Felt | Verdi |
| --- | --- |
| Turnering | Eliteserien |
| tournamentId | 38 |
| seasonId | 8766 |
| Sesong | Eliteserien 2026 |
| Startdato | 14.03.2026 |
| Sluttdato | 13.12.2026 |
| Verifikasjon | `live_api_from_docker01` |
| Dato | 2026-07-14 |

Disse endepunktene returnerte HTTP 200 og gyldig JSON:

```text
GET /tournaments/38
GET /tournaments/38/seasons
GET /tournaments/seasons/8766
GET /tournaments/seasons/8766/schedule
GET /tournaments/seasons/8766/standings
```

Observerte data:

- Schedule inneholder 240 events.
- Standings inneholder 1 tabell med 16 lag.
- `/tournaments/38/seasons` inneholder 19 historiske sesonger.
- `participants` folger med i bade schedule og standings.
- Schedule har toppnivafeltene `events`, `participants`, `tournament`, `tournamentSeason` og `countries`.
- Standings har toppnivafeltene `standings`, `tournament`, `tournamentSeason`, `participants` og `countries`.

Brukseksempler:

```bash
php artisan football:schibsted-explore \
  --path=/tournaments/seasons/8766 \
  --summary \
  --no-cache

php artisan football:schibsted-explore \
  --path=/tournaments/seasons/8766/schedule \
  --summary \
  --no-cache

php artisan football:schibsted-explore \
  --path=/tournaments/seasons/8766/standings \
  --summary \
  --no-cache

php artisan football:schibsted-explore \
  --path=/tournaments/38/seasons \
  --summary \
  --no-cache
```

## OBOS-ligaen

OBOS-ligaen 2026 er verifisert live i Schibsted/VG SportsNext API-et 2026-11-01.

| Felt | Verdi |
| --- | --- |
| Turnering | OBOS-ligaen |
| tournamentId | 40 |
| seasonId | 8767 |
| Sesong | 1. divisjon 2026 |
| Verifikasjon | `live_api_from_innsatt-local` |

`/tournaments/40`, `/tournaments/40/seasons`, `/tournaments/seasons/8767`, samt
sesongens `schedule` og `standings` returnerte HTTP 200 og gyldig JSON. Schedule
inneholder 240 kamper. Standings inneholder hovedtabellen `1. divisjon 2026` med
16 lag, i tillegg til en separat regional Finnmark MiiMetVi-gruppe med 10 lag.
Begge er feilaktig knyttet til `tournamentId=40` og `seasonId=8767`, og API-et
gir ingen gruppe-ID. OBOS-visningen beholder derfor bare standings-grupper som
er knyttet til minst én deltaker-ID i sesongens faktiske kampoppsett. Finnmark-
lagene finnes ikke i noen av de 240 kampene og filtreres bort. Dette er ikke et
filter på spilte kamper, slik at den korrekte hovedtabellen beholdes før
sesongstart. Samme avgrensing gjelder lagoversikt og utskrift, også når en eldre
`last_good`-cache leses.

## La Liga

LaLiga 2026/27 er verifisert live i Schibsted/VG SportsNext API-et 2026-11-01.

| Felt | Verdi |
| --- | --- |
| Turnering | LaLiga |
| tournamentId | 2 |
| seasonId | 9227 |
| Sesong | LaLiga 2026/2027 |
| Verifikasjon | `live_api_from_innsatt-local` |

De fem endepunktene for turnering og sesong returnerte HTTP 200 og gyldig JSON.
Schedule inneholder 381 kamper og standings inneholder én tabell med 20 lag.

## Bundesliga

Bundesliga 2026/27 er verifisert live i Schibsted/VG SportsNext API-et 2026-11-01.

| Felt | Verdi |
| --- | --- |
| Turnering | Bundesliga |
| tournamentId | 6 |
| seasonId | 9237 |
| Sesong | Bundesliga 2026/2027 |
| Verifikasjon | `live_api_from_innsatt-local` |

De fem endepunktene for turnering og sesong returnerte HTTP 200 og gyldig JSON.
Schedule inneholder 306 kamper og standings inneholder én tabell med 18 lag.

## Tabellregler og plasseringer

SportsNext leverer en valgfri `rule` på den enkelte `teamStandings`-raden:
`code`, lesbar `name` og numerisk `effect`. `specialNotes` ligger på gruppenivå
og forklarer avvik eller generell turneringsinformasjon, men brukes ikke for å
utlede plassgrenser. Innsatt.no viser bare `rule.name` når den finnes; det er
ikke en egen beregning og betyr «plassen gir …», ikke at laget har sikret utfallet.

Live-svaret 2026-11-01 inneholdt disse eksplisitte reglene:

| Liga | Eksempler på `code` → `name` |
| --- | --- |
| Eliteserien | `champions_league_qualification` → Champions League-kvalifisering; `conference_league_qualification` → Conference League-kvalifisering; `relegation_playoffs` → Nedrykkskvalifisering; `relegation` → Nedrykk |
| OBOS-ligaen | `promotion` → Opprykk; `promotion_playoffs` → Opprykkskvalifisering; `relegation_playoffs` → Nedrykkskvalifisering; `relegation` → Nedrykk |
| Premier League | `champions_league` → Champions League; `uefa_europa_league` → Europaliga; `relegation` → Nedrykk |
| La Liga | `champions_league` → Champions League; `uefa_europa_league` → Europaliga; `conference_league_qualification` → Conference League-kvalifisering; `relegation` → Nedrykk |
| Bundesliga | `champions_league` → Champions League; `uefa_europa_league` → Europaliga; `conference_league_qualification` → Conference League-kvalifisering; `relegation_playoffs` → Nedrykkskvalifisering; `relegation` → Nedrykk |

Eldre cacheoppføringer uten `rule` vises uten merking. Sider leser fortsatt kun
lokal cache og gjør ingen nye API-kall ved visning.

## UEFA Nations League

UEFA Nations League 2026/28 er bekreftet live i Schibsted/VG SportsNext API-et 2026-09-21.

| Felt | Verdi |
| --- | --- |
| Turnering | UEFA Nations League (menn) |
| tournamentId | 187 |
| seasonId | 8889 |
| Sesong | UEFA Nations League 2026/2028 |
| Sesongtype | `mixed` |
| Periode | 24.09.2026–28.03.2028 |

Disse endepunktene returnerte HTTP 200 og gyldig JSON:

```text
GET /tournaments/187
GET /tournaments/187/seasons
GET /tournaments/seasons/8889/schedule
GET /tournaments/seasons/8889/standings
```

Observerte data:

- Schedule inneholder 156 kamper og 54 deltakere, med gruppe, fase og runde per kamp.
- Standings inneholder 14 separate tabeller: League A (A1–A4), B (B1–B4), C (C1–C4) og D (D1–D2).
- Norge er participant-ID `11667` og ligger i League A, gruppe 4 sammen med Danmark, Portugal og Wales.
- Hver tabellrad kan ha en regel med kode og norsk navn, blant annet `playoffs`, `promotion`, `promotion_playoffs`, `relegation_playoffs` og `relegation`.
- Sesongens publiserte kamper er gruppekamper; sluttspill/finaler er ikke oppført som kamper ennå.

## Turneringskatalog

Maskinlesbar katalog ligger her:

```text
storage/app/reference/schibsted-football-tournaments.json
```

World Cup 2026-oppforingen bruker:

- `provider: Schibsted SportsNext`
- `sport: football`
- `tournament_id: 19`
- `current_season_name: World Cup 2026`
- `current_season_id: 7767`
- `verification_method: live_api_from_docker01`
- `verified_at: 2026-07-14`
- `source: live_verification`

Capability-/endpoint-status skiller mellom `confirmed`, `rejected_404` og ukjente/null-verdier. Premier League skal ha `verification_status: confirmed`, `tournament_id: 3` og `current_season_id: 9186`.

## Explorer

Explorer brukes til ett kontrollert kall mot en eksplisitt relativ sti:

```bash
php artisan football:schibsted-explore \
  --path=/tournaments/seasons/7767 \
  --summary

php artisan football:schibsted-explore \
  --path=/tournaments/19/seasons \
  --summary
```

Nyttige valg:

- `--method=GET` eller `--method=HEAD`
- `--show-body --max-body=4000` for avkortet body
- `--save --output=world-cup-2026-schedule.json` for rarrespons og metadata
- `--timeout=10`
- `--no-cache`

Standardoppsummeringen skriver struktur, felt og antall. Repetitive lister og ID-felt komprimeres med totalantall, et lite antall eksempler og markering nar flere treff finnes.

## Probe

Probe brukes til et lite, eksplisitt sett kandidatstier:

```bash
php artisan football:schibsted-probe \
  --season=7767 \
  --tournament=19 \
  --profile=season \
  --delay=500 \
  --timeout=10
```

Profiler:

- `season`: tester kjente og naerliggende sesongkandidater rundt World Cup 2026.
- `event`: tester et lite sett kamp-/eventkandidater. Krever `--event`.
- `participant`: tester et lite sett deltaker-/lagkandidater. Krever `--participant`.
- `all-safe`: kombinerer de sma listene. Krever alle relevante ID-er.

Probe genererer ikke numeriske ID-er, bruteforcer ikke og har forsinkelse mellom kall.

Resultattolkning:

- `2xx`: bekreftet kandidat.
- `3xx`: redirect, registreres separat og teller ikke som bekreftet API-stotte.
- `401`, `403`, `404`: avvist kandidat, ikke systemfeil.
- `5xx`: ukjent/API-feil.
- Nettverksfeil eller timeout: ukjent fra kjoremiljoet, ikke bevis pa at API-et er nede.

Lagrede probe-rapporter havner under:

```text
storage/app/reference/schibsted/probes/
```

## Hypoteser

Mulige katalogendepunkter som `/tournaments`, `/tournaments?sport=football` og `/sports` er hypoteser til de er testet med explorer-klienten. De skal ikke brukes til a fylle Premier League-ID-er uten 2xx-respons som faktisk inneholder korrekt turnerings-/sesongdata.

## Forbehold

Schibsted/VG-data, turneringsnavn, lagnavn, logoer og relaterte medier kan vaere underlagt vilkar, opphavsrett, varemerker eller lisensavtaler. Offentlig bruk av storre mengder data eller grafiske assets bor avklares for publisering.

### Pågående kamper

De ti ligiene og cupene bruker felles normalisering av `inProgress` og `live`. Tilgjengelig `runningScore` vises som løpende stilling, mens manglende målverdier forblir ukjente. Pågående kamper regnes ikke med i sluttresultater eller lagstatistikk og beholdes etter midnatt. Avbrutte, utsatte og avlyste kamper skilles fra kommende kamper. Utskrifter viser tilgjengelig stilling og siste oppdateringstid; TV-plakatene er uendret. Datagrunnlaget oppdateres fortsatt av eksisterende scheduler og cache. Kampminutt og uverifiserte periodestatuser beregnes ikke.
