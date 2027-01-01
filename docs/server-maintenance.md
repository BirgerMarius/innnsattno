# Rutine for servervedlikehold

Denne rutinen gjelder operativsystemet og pakkene på produksjonsserveren. Den
erstatter ikke [vanlig applikasjonsdeploy](server-changes.md#vanlig-deploy), og
applikasjonsdeploy erstatter ikke denne rutinen.

## Frekvens og prioritering

- Ukentlig: kontroller sikkerhetsvarsler, tilgjengelige oppdateringer, feilede
  tjenester, diskplass og behov for omstart.
- Månedlig: gjennomfør planlagt vedlikehold med manuell installasjon og
  etterkontroll.
- Kritiske sikkerhetsoppdateringer: vurder dem straks, uten å vente på neste
  planlagte vedlikeholdsvindu.

Automatisk oppgradering, automatisk omstart, `autoremove`, pakkekildebytte og
fjerning av pakkelåser skal ikke legges inn som del av denne rutinen. Slike
endringer må vurderes og gjennomføres manuelt og kontrollert.

## Før vedlikehold

1. Registrer tidspunkt, vedlikeholdsomfang, nåværende versjoner og relevante
   sikkerhetsvarsler.
2. Kontroller aktive APT-kilder, prioriteringer/pinning og pakkelåser. Vurder
   konsekvensene av tredjepartskilder og behold eksplisitte låser til de er
   vurdert.
3. Kontroller feilede tjenester, diskplass og om serveren krever omstart før
   arbeidet starter.
4. Ta en tidsstemplet sikkerhetskopi av berørt konfigurasjon, inkludert ved
   behov `/etc/nginx`, `/etc/php` og `/etc/apt`.
5. Oppdater pakkelister og simuler de aktuelle oppdateringene. Gjennomgå hvilke
   pakker som skal installeres, oppgraderes eller fjernes, og stopp dersom
   simuleringen viser uventede endringer.

Et konfigurasjonsarkiv kan gjenopprette konfigurasjon, men tilbakefører ikke
pakker. Rollback krever tilgjengelige tidligere pakker eller en verifisert
serverbackup eller snapshot.

## Kontrollert gjennomføring

1. Installer bare de vurderte oppdateringene manuelt.
2. Ved pakkekildebytte, fjerning av pakker eller endring av en pakkelås skal
   årsak, forventet pakkeutfall og tilbakeføringsmulighet dokumenteres før
   endringen.
3. Test konfigurasjonen før berørte tjenester restartes, for eksempel NGINX og
   PHP-FPM.
4. Restart bare tjenestene som må restartes, og bekreft at de er aktive etterpå.

Servervedlikehold skal ikke omfatte Laravel-deploy, migreringer,
applikasjonsoptimalisering eller cachetømming. Eksterne datacacher skal særlig
ikke tømmes som del av vedlikeholdsrutinen; de bevarer siste brukbare data ved
forbigående kildefeil.

## Etterkontroll

1. Kontroller pakkestatus og versjoner, samt at APT ikke har uferdige eller
   ødelagte avhengigheter.
2. Kontroller at berørte tjenester er aktive og at konfigurasjonstestene besto.
3. Kontroller at alle tre inngangsider svarer normalt:
   `https://innsatt.no/ringerike`, `https://innsatt.no/ilseng` og
   `https://innsatt.no/kongsvinger`.
4. Kontroller relevante funksjoner for de oppdaterte tjenestene, for eksempel
   TV-siden når NGINX eller PHP-FPM er berørt.
5. Vurder på nytt behovet for serveromstart, og noter eventuelle åpne avvik.

## Dokumentasjon og åpne oppfølginger

Før inn en historikkoppføring i [driftsveiledningen](server-changes.md) med
tidspunkt, berørte versjoner og pakker, konfigurasjonsendringer,
sikkerhetskopier, tester, tjenestestatus, HTTP-kontroller og åpne punkter.

Følgende oppfølginger er aktive:

- Verifiser neste automatiske pakkestatusimport i produksjon etter ordinær
  deploy og skriptoppdatering. Se kontrollpunktene nedenfor.
- Gjennomgå `.dpkg-dist`-, `.dpkg-old`- og `.ucf-dist`-filer.
- Kontroller faktisk dekning for automatiske sikkerhetsoppdateringer, inkludert
  tredjepartskilder.
- Oppgrader Laravel 9 til en støttet versjon.

## Automatisk kontroll av tilgjengelige oppdateringer

Kontrollen skiller privilegert APT-innhenting fra Laravel. Det root-eide
`scripts/server-maintenance-collect.sh` kjører `apt-get update` med tidsgrense,
simulerer oppgradering og publiserer bare et avgrenset JSON-resultat. Skriptet
installerer, fjerner eller endrer aldri pakker, kilder, låser eller omstart.

Laravel leser JSON via `server-maintenance:process-status`; kommandoen og HTTP
gjør ingen APT-kall. Siste gode pakkeliste beholdes ved innhentings- eller
JSON-feil, så feil vises aldri som «ingen oppdateringer». Statusen klassifiserer
heller ikke pakker som sikkerhetsoppdateringer uten separat kildegrunnlag.

### Manuell installasjon på produksjonsserveren

Stegene gjennomføres av serveransvarlig etter godkjent applikasjonsdeploy og
migrering; repositoryet aktiverer ikke jobben. Miljøvariablene i steg 3 må
legges inn før første Laravel-kommando eller scheduler-kjøring.

1. Fra `/home/forge/innsatt.no/innnsattno`, kjør som root:

   ```bash
   install -o root -g root -m 0750 scripts/server-maintenance-collect.sh /usr/local/sbin/innsatt-server-maintenance-collect
   install -o root -g root -m 0644 deploy/systemd/innsatt-server-maintenance.service /etc/systemd/system/innsatt-server-maintenance.service
   install -o root -g root -m 0644 deploy/systemd/innsatt-server-maintenance.timer /etc/systemd/system/innsatt-server-maintenance.timer
   install -d -o root -g forge -m 0750 /var/lib/innsatt-server-maintenance
   ```

2. Status- og feilstatusfilen opprettes atomisk som `root:forge`, modus `0640`.
   Sett
   `SERVER_MAINTENANCE_STATUS_PATH=/var/lib/innsatt-server-maintenance/status.json`.
   Sett også `SERVER_MAINTENANCE_ERROR_PATH=/var/lib/innsatt-server-maintenance/status.error.json`.
   `forge` skal ikke få sudo.
3. Angi `SERVER_MAINTENANCE_EMAIL_RECIPIENT=<driftsmottaker>`. La
   `SERVER_MAINTENANCE_EMAIL_ENABLED=false` stå til status og mottaker er
   verifisert.
   De nøyaktige miljøvariablene er:

   ```dotenv
   SERVER_MAINTENANCE_STATUS_PATH=/var/lib/innsatt-server-maintenance/status.json
   SERVER_MAINTENANCE_ERROR_PATH=/var/lib/innsatt-server-maintenance/status.error.json
   SERVER_MAINTENANCE_EMAIL_ENABLED=false
   SERVER_MAINTENANCE_EMAIL_RECIPIENT=<driftsmottaker>
   SERVER_MAINTENANCE_STALE_AFTER_HOURS=30
   ```

   Kjør deretter, som `forge` fra prosjektet, `php artisan migrate --force`.
4. Kjør `systemctl daemon-reload` og
   `systemctl start innsatt-server-maintenance.service`. Kontroller med:

   ```bash
   systemctl status innsatt-server-maintenance.service --no-pager
   cat /var/lib/innsatt-server-maintenance/status.json
   sudo -u forge test -r /var/lib/innsatt-server-maintenance/status.json
   ```
5. Kjør `php artisan server-maintenance:process-status` som `forge`, kontroller
   `/adm`, og aktiver deretter mail og
   `systemctl enable --now innsatt-server-maintenance.timer`.

### Oppdatering etter ordinær deploy

Produksjonsserveren bruker `Etc/UTC`. Den daglige timeren starter kl. 04.45
UTC med inntil ti minutters tilfeldig forsinkelse. `Persistent=true` tar igjen
en forfalt innsamling etter nedetid. Laravel Scheduler leser statusfilene
hvert femte minutt i UTC, uavhengig av når innsamlingen avsluttes. Når cron og
Scheduler er aktive, importeres filen normalt ved første kjøring etter
publisering, også etter forsinkelser og omstart. Kontrollen beholder forrige
gyldige pakkeliste og omstartskrav ved APT-feil. En gyldig tom liste vises som
0 tilgjengelige oppdateringer. Admin viser kontrolltidspunktene i norsk tid med
CET eller CEST. En uendret, vellykket pakkeliste fra en ny kontroll oppdaterer
datoen, mens gjentatt lesing av den samme filen lar statusraden stå.

Etter ordinær deploy installerer serveransvarlig det gjennomgåtte skriptet fra
den deployede revisjonen. Kjør fra produksjonsserveren med administratortilgang.

```bash
cd /home/forge/innsatt.no/innnsattno
sudo install -o root -g root -m 0750 scripts/server-maintenance-collect.sh /usr/local/sbin/innsatt-server-maintenance-collect
sudo cmp scripts/server-maintenance-collect.sh /usr/local/sbin/innsatt-server-maintenance-collect
sudo stat -c '%U:%G %a %n' /usr/local/sbin/innsatt-server-maintenance-collect
```

Forvent `root:root 750`. Den aktive tjenesten og timeren bruker de samme
systemd-enhetene som før. Oppdateringen krever verken `daemon-reload`,
timerrestart eller ny databasemigrering.

### Varsling, kontroll og deaktivering

Det sendes maksimalt én samlet e-post om ventende pakker per kalenderuke i
Europe/Oslo. Første forsøk skjer når Laravel har en fersk, gyldig pakkeliste
fra inneværende uke. Ved sendefeil kan jobben prøve igjen på en senere dag
samme uke etter en nyere vellykket kontroll. Tomme, foreldede og tidligere
ukers pakkelister gir ingen pakke-e-post. En sammenhengende kontrollfeil gir
ett feilvarsel og én friskmelding etter vellykket kontroll hvis feilvarselet
ble sendt. Det gjøres høyst ett leveringsforsøk per varsel per norsk kalenderdag.

Kontroller oppsettet etter deploy.

```bash
cd /home/forge/innsatt.no/innnsattno
sudo -u forge php artisan schedule:list
systemctl is-active cron
systemctl is-enabled innsatt-server-maintenance.timer
systemctl list-timers --all innsatt-server-maintenance.timer
systemctl cat innsatt-server-maintenance.timer
sudo -u forge test -r /var/lib/innsatt-server-maintenance/status.json
sudo -u forge test ! -w /var/lib/innsatt-server-maintenance
sudo -u forge test ! -w /var/lib/innsatt-server-maintenance/status.json
```

1. Bekreft at `schedule:list` viser `*/5 * * * *` for
   `server-maintenance:process-status`, og at den daglige timeren har
   `Persistent=true` og `RandomizedDelaySec=10min`.
2. La neste automatiske innsamling og import kjøre. Kommandoene under viser
   journalen, publiseringstidspunktet og innholdet i statusfilen.

   ```bash
   sudo journalctl -u innsatt-server-maintenance.service --since today --no-pager
   stat -c '%U:%G %a %y %n' /var/lib/innsatt-server-maintenance/status.json
   sudo -u forge python3 -c 'import json; d=json.load(open("/var/lib/innsatt-server-maintenance/status.json")); print(d["checked_at"], len(d["packages"]), d["reboot_required"])'
   ```

3. Kontroller `/adm` etter første femminutterskjøring etter publisering.
   «Sist vellykket» skal svare til JSON-feltet `checked_at` konvertert til
   Europe/Oslo, normalt UTC+1 om vinteren og UTC+2 om sommeren. Sammenlign
   også pakketallet og omstartskravet. Ved en naturlig feil, kontroller
   at siste gyldige pakkeliste og tidspunkt fortsatt vises.
4. Etter en ny poll av samme fil, bekreft at statusradens `updated_at` og
   ukens `sent_at` og `attempts` er uendret. Sammenlign leveringshistorikken
   med mottatt e-post når uken har ventende pakker. Etter neste planlagte
   serveromstart, bekreft at både timeren og cron er aktive og at en eventuell
   forfalt innsamling blir importert automatisk.

Kontroller `/adm`, Laravel-logg og tabellene `server_maintenance_statuses` og
`server_maintenance_mail_deliveries`. For å deaktivere root-jobben, kjør
`systemctl disable --now innsatt-server-maintenance.timer`; behold statusfil og
historikk for feilsøking. Sett `SERVER_MAINTENANCE_EMAIL_ENABLED=false` for å
stanse e-post. Ikke bruk `autoremove` eller endre pakkelåser ved deaktivering.
