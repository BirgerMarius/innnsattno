# Drift av separat Clarity-statistikk

Innsamleren `scripts/collect_clarity_statistics.py` bruker bare Pythons standardbibliotek. Den gjør normalt to HTTPS-kall per kjøring: prosjekt og `dimension1=URL`, begge med `numOfDays=1`. Timeren går 00:05 Europe/Oslo. `Persistent=true` innhenter et nytt vindu etter nedetid, ikke historiske døgn. Systemets tidssoneregister må inneholde Europe/Oslo, og klokken må være riktig stilt.

Databasen `/root/innsatt-clarity/history.sqlite3` er separat fra eksisterende statistikk. `snapshots` har én rad per lokal kjøringsdato og scope (`project`/`url`), innhentingstid, kilde og kvalitetsstatus. Vinduets start/slutt er **anslått** til 24 timer før/ved forespørselens start, ikke garanterte grenser fra API-et. Tidene lagres i UTC, mens datoen bestemmes i Europe/Oslo; sommertid kan gi avvik mellom et lokalt døgn og 24 timer. Ulike kall har ulike tidsvinduer. Disse er ikke eksakte kalenderdøgn, kan overlappe eller ha hull og bør ikke summeres ukritisk. Ved overgang til sommertid starter vanlige kjøringer 23 timer etter hverandre, ved vintertid 25 timer.

`metrics` inneholder bare samlede økter, botøkter, sider per økt, gjennomsnittlig rulledybde, rapporterte `totalTime` og `activeTime`, samt tilgjengelige hendelsesverdier (`subTotal`) for de seks friksjonsmålene. Tidene lagres som API-et oppgir dem; kontroller definisjon og enhet før tolkning. Manglende valgfrie friksjonsmål har ingen rad. Mangler obligatoriske felt, lagres ingen prosjektrad. Ingen fradrag gjøres for bots. `distinctUserCount` og identifikatorer lagres ikke. URL-responsen bidrar bare med summerte `Traffic.totalSessionCount` per fast gruppe; URL, query, fragment og øvrige felt lagres aldri. Bare `innsatt.no` og `www.innsatt.no` på standardporter godtas; `/adm` og `/admin` ekskluderes fra URL-gruppene. Eksakte fengselsprefikser grupperes separat; øvrige lokale stier regnes som felles. Ukjente vertsnavn ekskluderes. Gruppene er summer av URL-økter, **ikke unike brukere eller unike økter**, og kan overlappe. Prosjektets totaltall kan fortsatt inkludere test-, admin- eller ekstern vertstrafikk som Clarity registrerer.

En gruppe uten rad er ukjent, ikke automatisk null. 1000 eller flere URL-trafikkrader avvises som mulig trunkering; ugyldig respons og manglende nødvendige felter avvises. Sist gyldige snapshot overskrives ikke. `attempts` viser status, også avbrutte kall som `started`. Kallene for prosjekt og URL behandles separat: én kan lykkes når den andre feiler. En ny kjøring samme lokale dag forsøker bare scopes som mangler gyldige data. Ingen automatisk retry; lås hindrer samtidige kjøringer. Maks ti registrerte forsøk per rullerende 24 timer håndheves lokalt før nettverkskall. Andre klienter kan bruke samme prosjektkvote, så Microsoft kan svare 429 tidligere; respekter dette og stopp andre kall. HTTP 401, 403 og 429 stanser også resten av kjøringen. Status og feilmeldinger inneholder ikke API-svar eller nøkler. Feil er synlig i systemd/journal; overvåk selv tjenestefeil og vedvarende manglende data.

## Bekreftet produksjonsinstallasjon 28.12.2026

Ifølge bekreftet produksjonskontroll er commit `7f0bc0e` deployet via ordinær deployprosedyre. API-tokenet ligger i `/root/innsatt-clarity/api-token` med eier `root:root` og modus `0600`. Scriptet kjøres fra den root-eide kopien `/usr/local/libexec/innsatt-clarity.py`; overstyringen `/etc/systemd/system/innsatt-clarity.service.d/10-exec.conf` setter `ExecStart` til `/usr/bin/python3 -I` med denne kopien.

Manuell innhenting ble gjennomført med `0/SUCCESS`. Begge scopes, `project` og `url`, ble lagret med `valid_window_estimated`, og SQLite-databasen ble opprettet med modus `0600`. Timeren er bekreftet `enabled` og `active`. Første planlagte automatiske kjøring er 29.12.2026 kl. 00.05 Europe/Oslo; **den automatiske kjøringen er ennå ikke verifisert**. Evaluering planlegges etter 14 og 30 dager som beskrevet nedenfor.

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
sudo install -d -o root -g root -m 0755 /usr/local/libexec /etc/systemd/system/innsatt-clarity.service.d
sudo install -o root -g root -m 0644 /home/forge/innsatt.no/innnsattno/scripts/collect_clarity_statistics.py /usr/local/libexec/innsatt-clarity.py
sudo tee /etc/systemd/system/innsatt-clarity.service.d/10-exec.conf >/dev/null <<'SYSTEMD'
[Service]
ExecStart=
ExecStart=/usr/bin/python3 -I /usr/local/libexec/innsatt-clarity.py
SYSTEMD
sudo chown root:root /etc/systemd/system/innsatt-clarity.service.d/10-exec.conf
sudo chmod 0644 /etc/systemd/system/innsatt-clarity.service.d/10-exec.conf
sudo systemd-analyze verify /etc/systemd/system/innsatt-clarity.service /etc/systemd/system/innsatt-clarity.timer
sudo systemctl daemon-reload
sudo systemctl cat innsatt-clarity.service
sudo systemctl start innsatt-clarity.service
sudo systemctl status --no-pager innsatt-clarity.service
sudo journalctl -u innsatt-clarity.service -n 30 --no-pager
```

Kontroller `0/SUCCESS` og at begge scopes er lagret før timeren aktiveres:

```bash
sudo sqlite3 -readonly /root/innsatt-clarity/history.sqlite3 'SELECT local_run_date, scope, collected_at_utc, quality FROM snapshots ORDER BY id DESC LIMIT 10;'
sudo systemctl enable --now innsatt-clarity.timer
sudo systemctl list-timers --all innsatt-clarity.timer
```

Manuell test bruker faktiske API-kall og kvote. Ved første installasjon vil eventuell timerkjøring samme lokale dato gjenbruke eksisterende snapshots, og neste automatiske innhenting skjer neste lokale dag. Se etter `status=0/SUCCESS` og begge scopes i databasen før timeren aktiveres. I tilfelle feil, rett årsaken og start tjenesten manuelt på nytt; vellykket scope beholdes. Merk at en vellykket manuell test senere på dagen forskyver det dagens vindu og kan gi stor overlapp med neste vindu. Den lokale kvoten kjenner ikke kall utført utenfor innsamleren.

## Oppdatering av innsamleren

Tjenestens `ExecStart` bruker den root-eide kopien, ikke scriptet direkte fra repositoryet. **Ved hver fremtidig endring i innsamleren må scriptkopien oppdateres separat** etter ordinær deploy av den godkjente revisjonen; en vanlig deploy eller `git pull` oppdaterer ikke kopien automatisk. Kontroller først endringene og at ingen innsamling kjører. Oppdater deretter kopien atomisk:

```bash
sudo systemctl stop innsatt-clarity.timer
sudo systemctl is-active innsatt-clarity.service
sudo install -o root -g root -m 0644 /home/forge/innsatt.no/innnsattno/scripts/collect_clarity_statistics.py /usr/local/libexec/innsatt-clarity.py.new
sudo mv -f /usr/local/libexec/innsatt-clarity.py.new /usr/local/libexec/innsatt-clarity.py
sudo systemctl cat innsatt-clarity.service
sudo systemctl start innsatt-clarity.timer
sudo systemctl list-timers --all innsatt-clarity.timer
```

Fortsett ikke med kopieringen hvis `is-active` viser `active` eller `activating`; vent til tjenesten er ferdig og kontroller på nytt. `is-active` gir normalt en ikke-null avslutningskode når tjenesten er inaktiv. Manuell tjenestestart etter oppdatering er valgfri og bruker API-kvote hvis dagens scope mangler; eksisterende snapshots for samme lokale dato blir ikke hentet på nytt. Ved endring av systemd-enhetene eller overstyringen må disse også installeres separat, kontrolleres med `systemd-analyze verify` og lastes inn med `systemctl daemon-reload`. Kontroller at overstyringen fortsatt peker på kopien med `-I`.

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
