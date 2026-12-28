# Drift av separat Clarity-statistikk

Innsamleren `scripts/collect_clarity_statistics.py` bruker bare Pythons standardbibliotek. Den gjør normalt to HTTPS-kall per kjøring: prosjekt og `dimension1=URL`, begge med `numOfDays=1`. Timeren går 00:05 Europe/Oslo. `Persistent=true` innhenter et nytt vindu etter nedetid, ikke historiske døgn. Systemets tidssoneregister må inneholde Europe/Oslo, og klokken må være riktig stilt.

Databasen `/root/innsatt-clarity/history.sqlite3` er separat fra eksisterende statistikk. `snapshots` har én rad per lokal kjøringsdato og scope (`project`/`url`), innhentingstid, kilde og kvalitetsstatus. Vinduets start/slutt er **anslått** til 24 timer før/ved forespørselens start, ikke garanterte grenser fra API-et. Tidene lagres i UTC, mens datoen bestemmes i Europe/Oslo; sommertid kan gi avvik mellom et lokalt døgn og 24 timer. Ulike kall har ulike tidsvinduer. Disse er ikke eksakte kalenderdøgn, kan overlappe eller ha hull og bør ikke summeres ukritisk. Ved overgang til sommertid starter vanlige kjøringer 23 timer etter hverandre, ved vintertid 25 timer.

`metrics` inneholder bare samlede økter, botøkter, sider per økt, gjennomsnittlig rulledybde, rapporterte `totalTime` og `activeTime`, samt tilgjengelige hendelsesverdier (`subTotal`) for de seks friksjonsmålene. Tidene lagres som API-et oppgir dem; kontroller definisjon og enhet før tolkning. Manglende valgfrie friksjonsmål har ingen rad. Mangler obligatoriske felt, lagres ingen prosjektrad. Ingen fradrag gjøres for bots. `distinctUserCount` og identifikatorer lagres ikke. URL-responsen bidrar bare med summerte `Traffic.totalSessionCount` per fast gruppe; URL, query, fragment og øvrige felt lagres aldri. Bare `innsatt.no` og `www.innsatt.no` på standardporter godtas; `/adm` og `/admin` ekskluderes fra URL-gruppene. Eksakte fengselsprefikser grupperes separat; øvrige lokale stier regnes som felles. Ukjente vertsnavn ekskluderes. Gruppene er summer av URL-økter, **ikke unike brukere eller unike økter**, og kan overlappe. Prosjektets totaltall kan fortsatt inkludere test-, admin- eller ekstern vertstrafikk som Clarity registrerer.

En gruppe uten rad er ukjent, ikke automatisk null. 1000 eller flere URL-trafikkrader avvises som mulig trunkering; ugyldig respons og manglende nødvendige felter avvises. Sist gyldige snapshot overskrives ikke. `attempts` viser status, også avbrutte kall som `started`. Kallene for prosjekt og URL behandles separat: én kan lykkes når den andre feiler. En ny kjøring samme lokale dag forsøker bare scopes som mangler gyldige data. Ingen automatisk retry; lås hindrer samtidige kjøringer. Maks ti registrerte forsøk per rullerende 24 timer håndheves lokalt før nettverkskall. Andre klienter kan bruke samme prosjektkvote, så Microsoft kan svare 429 tidligere; respekter dette og stopp andre kall. HTTP 401, 403 og 429 stanser også resten av kjøringen. Status og feilmeldinger inneholder ikke API-svar eller nøkler. Feil er synlig i systemd/journal; overvåk selv tjenestefeil og vedvarende manglende data.

## Installasjon på produksjonsserveren

Kommandoene nedenfor utføres manuelt av administrator etter separat beslutning om produksjonsinstallasjon. De installerer kun denne innsamleren og endrer ikke eksisterende statistikkjobb. Sjekk først at korrekt, godkjent revisjon finnes på serveren; `git pull` er ikke inkludert. Opprett katalog og tokenfil:

```bash
sudo install -d -o root -g root -m 0700 /root/innsatt-clarity
sudo install -o root -g root -m 0600 /dev/null /root/innsatt-clarity/api-token
sudoedit /root/innsatt-clarity/api-token
sudo chown root:root /root/innsatt-clarity/api-token
sudo chmod 0600 /root/innsatt-clarity/api-token
```

Lim token inn i editoren, lagre og lukk. Ikke legg token i shellhistorikk, kommandoargumenter, logger eller Git. Kjør installasjonen bare første gang: `install /dev/null` ovenfor vil ellers tømme et eksisterende token. Ved rotasjon redigeres eksisterende fil direkte.

```bash
sudo install -o root -g root -m 0644 /home/forge/innsatt.no/innnsattno/deploy/systemd/innsatt-clarity.service /etc/systemd/system/innsatt-clarity.service
sudo install -o root -g root -m 0644 /home/forge/innsatt.no/innnsattno/deploy/systemd/innsatt-clarity.timer /etc/systemd/system/innsatt-clarity.timer
sudo systemd-analyze verify /etc/systemd/system/innsatt-clarity.service /etc/systemd/system/innsatt-clarity.timer
sudo systemctl daemon-reload
sudo systemctl start innsatt-clarity.service
sudo systemctl status --no-pager innsatt-clarity.service
sudo journalctl -u innsatt-clarity.service -n 30 --no-pager
sudo systemctl enable --now innsatt-clarity.timer
sudo systemctl list-timers --all innsatt-clarity.timer
```

Manuell test bruker faktiske API-kall og kvote. Ved første installasjon vil eventuell timerkjøring samme lokale dato gjenbruke eksisterende snapshots, og neste automatiske innhenting skjer neste lokale dag. Se etter `status=0/SUCCESS` og begge scopes i databasen før timeren aktiveres. I tilfelle feil, rett årsaken og start tjenesten manuelt på nytt; vellykket scope beholdes. Merk at en vellykket manuell test senere på dagen forskyver det dagens vindu og kan gi stor overlapp med neste vindu. Den lokale kvoten kjenner ikke kall utført utenfor innsamleren.

## Driftskontroll og sikkerhetskopi

```bash
sudo systemctl status --no-pager innsatt-clarity.timer innsatt-clarity.service
sudo journalctl -u innsatt-clarity.service --since '7 days ago' --no-pager
sudo sqlite3 -readonly /root/innsatt-clarity/history.sqlite3 'SELECT local_run_date, scope, collected_at_utc, window_start_estimate_utc, window_end_estimate_utc, quality FROM snapshots ORDER BY id DESC LIMIT 20;'
sudo sqlite3 -readonly /root/innsatt-clarity/history.sqlite3 'SELECT local_run_date, scope, started_at_utc, status FROM attempts ORDER BY id DESC LIMIT 20;'
```

Sjekk hull, ukjente grupper og intervallgrenser. `valid_window_estimated` bekrefter at lokal validering lyktes, ikke at API-ets tidsgrenser eller måltall er uavhengig verifisert. En tom dag eller mislykket scope er ikke null. Etter en utilgjengelig periode kan API-et ikke hente et enkelt, gammelt 24-timersvindu; ikke fyll hull med oppdiktede tall.

Konsistent sikkerhetskopi med SQLite, i root-beskyttet katalog:

```bash
sudo install -d -o root -g root -m 0700 /root/innsatt-clarity/backups
sudo sqlite3 /root/innsatt-clarity/history.sqlite3 '.backup /root/innsatt-clarity/backups/history.sqlite3'
sudo chmod 0600 /root/innsatt-clarity/backups/history.sqlite3
sudo sqlite3 -readonly /root/innsatt-clarity/backups/history.sqlite3 'PRAGMA integrity_check;'
```

Kopier lagres separat med avtalt oppbevaringstid og tilgangsstyring. Ikke inkluder token i sikkerhetskopien av statistikkdatabasen. Deaktiver timeren med `sudo systemctl disable --now innsatt-clarity.timer`; det sletter verken data, enhetsfiler eller token. En allerede startet tjeneste kan om nødvendig stoppes separat med `sudo systemctl stop innsatt-clarity.service`.

## Sammenligning etter 14 og 30 dager

Etter 14 innsamlinger: kontroller begge scopes, feil, hull, mulige overlapp og vinduenes avstand; undersøk domenefordeling og om API-feltene stemmer med dashboardet uten å arkivere rå URL-er. Sammenlign tidsserier og nivåer side om side med Nginx for best mulig samsvarende perioder, oppgi dato, tidssone, datadekning, Nginx-klassifiserer, samtykke og ulik sporingsdekning. Etter 30 dager: gjenta kontrollen, se etter stabile mønstre og effekt av avbrudd og sommertid, og vurder om et admin-sammendrag har tilstrekkelig kvalitet. Kontroller botfeltets faktiske definisjon, fordeling av testtrafikk og klokkeglidning før konklusjoner. Ikke summer Clarity og Nginx, ikke tolk URL-summer som personer, og ikke endre klassifiseringsregler basert på differansen alene.
