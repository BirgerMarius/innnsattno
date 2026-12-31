# Automatiske dataoppdateringer i admin

Adminoversikten på `/adm` leser lagrede rader i `external_data_checks` og lokal månedscache og eventuelle lokale reservefiler for bønnetider. Den starter aldri planlagte jobber, kildehentinger eller nettverkskall. TV-programavvik er fortsatt i den eksisterende, detaljerte TV-seksjonen og gjentas ikke i tabellen.

«Siste kildeforsøk» er tidspunktet for den sist registrerte kontrollen. «Siste vellykkede kildehenting» oppdateres bare når den eksterne kilden svarte med et gyldig, brukbart resultat. Dette bekrefter ikke at innholdet er endret siden forrige henting.

Statusen «Brukbare reservedata» betyr at siste kildeforsøk feilet, men at validert cache eller en tillatt reserve fortsatt dekker dataene. «Data mangler» betyr at minst én kontroll ikke har brukbare data. «Ikke registrert» er ukjent historikk, ikke en feil. Deaktiverte funksjoner fra `config/prisons.php` vises som «Deaktivert».

Rytmen leses fra Laravel-schedulerens plan for `external-data:check-others`; den viser når scheduler kontrollerer om en kilde er klar for henting. Den er ikke et løfte om at innholdet endrer seg ved hver kjøring.

## Bønnetider per fengsel

Admin viser inneværende og neste måned i Europe/Oslo. Hver måned har en egen opptelling av komplette dager og tidspunkt for siste komplette kildeoppdatering. De generelle kolonnene gjelder schedulerens aktive datokontroller. Ett vellykket datooppslag i perioden betyr ikke at hele måneden er klar. Utløpte datokontroller påvirker ikke den samlede statusen for bønnetider.

| Status | Tolkning og utskrift |
| --- | --- |
| Oppdatert | Full måned fra ett gyldig svar eller revalidert gammel fresh-cache. Vanlig utskrift. |
| Eldre reserve | Samme måneds godkjente data ved kildefeil eller etter seks timer. Utskrift viser at reserve brukes. Kontroller dato og sted. |
| Ufullstendig | Enkeltdager kan leses. Manglende felt merkes. Ingen automatisk utskrift, selv om flere delvise svar til sammen har fylt alle datoer. |
| Mangler | Ingen validerte rader lokalt. Før første sjekk kan neste måned stå slik uten kildefeil. Les siste forsøk og feilmelding før konklusjon. Ingen automatisk utskrift. |

`PrayerMonth` krever unike gyldige datoer i etterspurt periode og sorterer dagene. Fem tider per dato kreves for komplett dekning. Formatet er én eller to timesifre, to minuttsifre og eventuelt to sekundsifre med mulig desimaldel. Klokken må holde seg innen 00–23 og 00–59 for minutter og sekunder. Isha etter midnatt kan være gyldig. Fraværende eller null felt beholdes som hull, i tråd med leverandørens nullable felter. Ikke fyll inn null med midnatt. Dersom faglig godkjente unntak avklares, dokumenter dem eksplisitt før utskriftsregelen justeres.

Steds-ID må passe med både fengselsregisteret og `prayer_locations`. Eventuell `location_id` i raden må stemme. Oppgitte navn og kommuner sammenlignes uten hensyn til store bokstaver og omkringliggende mellomrom. Navnevarianter utenfor listen krever avklaring før utvidelse. Ringerike og Kongsvinger kan bruke svar uten navn fra sitt bekreftede ID-endepunkt. Ilseng bruker ID 199. Minst ett av feltene `location` og `kommune` må angi Stange. Begge må stemme hvis begge er oppgitt. Eventuell `district_code` må være NO3413. Se [stedsavklaringen](bonnetider-kilder-og-reserve.md#korrigering-for-ilseng).

`PrayerMonth::activeLocations()` sammenholder aktive funksjoner, fengselets valgte ID og godkjent stedsregister. Planlagte oppslag, admin og vurdering av kritisk hendelse, påminnelse og gjenoppretting bruker samme utvalg. Historiske 181-nøkler kan fortsatt være synlige i lagrede data. De teller ikke som aktiv mangel eller reserve. [Etterkontroll og historikk](server-changes.md#etterkontroll-av-f2b) beskriver også blandede hendelser.

`prayer-times.irn.{fengsel}.{id}.{YYYY-MM}` inneholder dager, godkjenningsstatus, siste forsøk, siste komplette oppdatering og kontrollert feiltekst. Oppføringen lagres uten fast utløp som tidligere reserve. Ferskhet vurderes separat. Ved første lesing uten ny oppføring prøves de eksisterende fresh- og stale-nøklene for nøyaktig samme ID og periode. De valideres på nytt uten generell tømming. Ukjent hentetid vises som ukjent. Gamle versjoner av appen leser ikke nye nøkler ved tilbakeføring. Oppdateringer bruker en felles lås for siden og bakgrunnsjobben. En delvis liste kan supplere andre delvise lister, men aldri erstatte en godkjent måned.

## Årsreserve 2027

Under `/adm` → Kildekontroller og brukbare data viser hver fengselsrad IRNs kontrolltider og tilgjengelighet. Månedene viser valgt kilde, datoer, siste komplette IRN-henting, feil og lokal status. Utvid «Mihrab Methods» for å se alle tolv måneder, versjon, revisjon, kontrollsum for korreksjoner, siste forsøk, siste samsvar og utløp. Årsprosenten teller komplette og validerte filer, også før aktivering. En mangelfull fil gir null brukbare reservedager i måneden. Aktivering og valgt kilde vises separat. Kontroll av alle filene kan gjentas med `php artisan prayer:reserve check`.

- **IRN** velges ved komplett godkjent måned, også fra tidligere vellykket henting. Minuttsummen sammenlignes med godkjent reserve for samme måned. Sekunder utelates. Nytt samsvar gir automatisk retur til IRN.
- **Lokal, kontrollert reserve** krever gyldig fil, begge markører og riktig tidsvindu. Skjerm og utskrift krediterer Mihrab og viser kontrolltid. En hel måned erstatter alle eventuelle delrader i visningen. IRN-cache og kildestatistikk beholder bare IRN-data.
- **Sperret** betyr at en komplett IRN-måned avviker fra godkjente minutter. Begge ark holdes tilbake. Administrator ser differanser per dato og bønn når reservefilen kan leses. Den godkjente minuttsummen beskytter også ved filskade og etter deaktivering. Avvik logges ved nye eller endrede komplette svar. Teknisk vellykket IRN-henting betyr ikke at et ark er klart. [Vurdering og tilbakeføring](server-changes.md#deaktivering-og-tilbakeføring-av-årsreserven).
- **Planlagte endringer** viser tidsvindu per sted fra samme tjeneste som styrer bruk. Velg både «Vis alle planlagte endringer» og «Vis flere planlagte endringer» for å se hendelser utenfor de første 100 dagene og ti oppføringene. Etter oppdateringen av månedsvelgeren åpner godkjente og aktiverte årsmarkører februar–desember fra 31.12.2026 kl. 00.00, med utløp 01.01.2028 kl. 00.00 i Oslo. [Den faktiske aktiveringen](server-changes.md#produksjon-2026-12-31) skjedde 31.12.2026 kl. 11.07.06 CET. Januar beholder eget utløp 01.02.2027. Ingen reserve gjelder for 2028.
- **Månedsvelger og samleutskrift** leser lokal IRN-cache og reservefiler. De utløser ingen kildekontroll og registrerer ingen IRN-oppdatering. Ordinær visning og enkeltutskrift kan fortsatt hente IRN for forrige, inneværende og neste måned. [Kildevalg og sperrer for utskriftssett](bonnetider-kilder-og-reserve.md#månedsvalg-og-samlet-utskrift).

### E-post og åpne hendelser

Den omtalte «Påminnelse om - bonnetid.no» har i koden emnet **innsatt.no: Påminnelse – bonnetid-no**. `ExternalDataIncidentMail` velger emne. `external-data:check-others` kontrollerer dagens dato og sju dager frem samt åpne hendelser. `external-data:evaluate` vurderer hvert femte minutt om `ExternalDataMonitor` skal sende kritisk varsel, påminnelse eller gjenoppretting. Påminnelsesintervallet er normalt 1 440 minutter. Den eldre `external-data:send-failure-digest` bruker samme vurdering. `ExternalDataFailureNotifier` logger kildeforsøk og sender ikke disse e-postene.

Ved hver vurdering leses den aktuelle reservemåneden på nytt for manglende IRN-datoer. Bare datoer med full lokal dekning for riktig sted regnes som brukbare i vurderingen. Kontrollradens beskrivelse angir «Påminnelse undertrykt, komplett Mihrab-reserve». Lagret `usable`, feiltellere og `last_success_at` for IRN endres ikke av reserven. Dermed fortsetter forsøkene. Admin teller undertrykte datokontroller. Fullt dekkede hendelser gir verken nytt varsel, påminnelse eller falsk melding om gjenoppretting. Mangler i en annen måned eller ved et annet fengsel kan fortsatt utløse e-post. Filskade eller tilbaketrekking fjerner undertrykkingen ved neste vurdering.

### Egne Mihrab-kontroller

`prayer:reserve monitor` kjører hvert kvarter. Den bruker samme hendelsesregister, mottaker og påminnelsesmekanisme. Feil som krever vurdering blir varslingsklare ved første kontroll. `mihrab-{fengsel}` gjelder blant annet avvik, filskade, ugyldige markører og avvist API-tilgang eller ugyldig svar i en godkjent periode. `mihrab-utlop` varsler 60, 30 og 7 dager før utløp og ved utløp, med ny vurdering hvis sending feiler.

`mihrab-methods` gjelder [verifikasjonen](https://github.com/MihrabHQ/mihrab-methods/blob/main/certification.json). Rå JSON hentes normalt hver sjuende dag, etter feil tidligst neste døgn, og alltid ved eksplisitt kontroll, godkjenning og aktivering. `norway` sammenlignes mot [låste felt](../config/prayer_reserve.php), inkludert metoderevisjon, status, steder, antall tider, avvik med og uten liste, perioder, antall rettelser og SHA-256. Endret kontrolldato alene er normalt. Ingen GitHub-kall ved besøk, admin eller utskrift. Feil bevarer siste gode kontrolltid, varsles og blokkerer ny godkjenning og aktivering. De endrer ingen eksisterende markører eller filer. Vurder om relevant endring krever deaktivering, ny kontroll og ny leveranse. Ingen automatisk oppgradering.

## Januarreserve 2027

Januar beholder de opprinnelige godkjennings- og aktiveringsmarkørene og bruksperioden 01.12.2026–01.02.2027 med eksklusiv slutt. Den nye e-postvurderingen omfatter også januar. [Tidligere produksjonskontroll](#produksjonskontroll-30-desember-2026) gjelder før denne endringen.

### Produksjonskontroll 30. desember 2026

Prosjekteier bekreftet **5 av 5 kontrollpunkter** etter [aktivering på `aaefc61`](server-changes.md#produksjon-2026-12-30).

1. Januarreserven var godkjent og aktiv for alle tre fengsler.
2. Manglende IRN-data ble fortsatt vist som kildefeil.
3. Automatisk utløp var registrert for Ringerike under `/adm` → Automatikk → Planlagte endringer.
4. Automatisk utløp var registrert for Ilseng i samme oversikt.
5. Automatisk utløp var registrert for Kongsvinger i samme oversikt.

«Godkjent» viser prosjekteiers lokale beslutning. Svar fra IRN, faglig godkjenning og avklaring av viderebruk gjenstår. Alle tre reserver utløper automatisk **1. februar 2027 kl. 00.00 norsk tid**. Kontroller da at reservevisningen er borte for alle tre, og at utløpene ikke lenger står som kommende.

Automatisk retur til IRN ved komplett samsvar er implementert og testet lokalt med simulerte svar. Faktisk gjenoppretting i produksjon gjenstår å verifisere. Kontroller også ordinær desemberhenting for 199, aktive kildehendelser, fravær av nye hendelser for 181 og faktisk e-postmottak.

## Hvorfor 1 424 feil?

[Produksjonsmålingen](oppfolging-s1-f2-2026-12-30.md#produksjonsresultater-30-desember-2026) teller **mislykkede henteoperasjoner** med registrerte kildehendelser. En tom HTTP 200-liste ble avvist som `invalid-payload`. Disse svarene prøves ikke om igjen i samme operasjon. Tilkoblingsfeil og 5xx kan gi to HTTP-forsøk i én operasjon. Detaljene i hver av de 1 424 historiske hendelsene er ikke kjent. Tomme lister er en bekreftet feil ved stikkprøvene.

- En månedsoperasjon gir normalt én kildehendelse. En bakgrunnskontroll oppdaterer i tillegg én rad per aktuell dato. Den 30. desember var seks januardatoer aktuelle per sted. Tre månedsoperasjoner kan da oppdatere 18 nøkler i én felles hendelse. Statustellere og e-post har egne enheter.
- `external-data:check-others` vurderer behovet hvert femte minutt. Ved vedvarende feil for fremtidig måned er intervallet 15 minutter. Fire forsøk i timen i fem døgn gir 480 per sted eller 1 440 til sammen. Fra 25. desember er januar innenfor horisonten. Dette forklarer størrelsesordenen. Sidebesøk, manuelle forsøk, nøyaktige klokkeslett og eventuelle avbrudd er ikke skilt i det oppgitte materialet.
- Behold 60 minutter normalt, 15 ved feil og fem ved manglende nødvendige data i dag. Nå avgjøres «i dag» av datoen i Oslo. Utløpte feil uten åpen hendelse skal ikke gi ekstra forsøk. Tidligere varslede datoer følges fortsatt til gjenoppretting. I én kort periode på 60 sekunder etter et mislykket forsøk gjenbruker sidevisninger resultatet for å hindre repeterte oppslag. Planlagte kontroller går utenom denne pausen.
- Tom liste registreres som `empty-month`, delvis liste som `incomplete-month`, 401/403 som `access-denied` og øvrige ugyldige data som `invalid-payload` eller `invalid-json`. Månedssuksess krever et komplett svar. Datokontroller kan fortsatt melde vellykkede enkeltdager. En brukbar reserve per dag hindrer kritisk tilgjengelighetsvarsel for den dagen.
- `external-data:evaluate`, tersklene på 3 feil over 10 minutter eller 5 over 60 minutter og normal daglig påminnelse er beholdt. Bekreft faktisk mottak hos tiltenkt mottaker. En registrert utsending alene er utilstrekkelig.

**Videre vurdering.** Avklar publiseringsfrist med IRN. Vurder én tidlig orienterende kontroll eksempelvis 14 dager før månedsskiftet, med egen status uten gjentatte feilvarsler før avtalt frist. Behold dagens sjudagerskontroll. Ikke bare flytt første oppslag tidligere uten å utvide datohorisonten eller registrere neste forsøk. Uten datokontrollrader kan scheduler ellers forsøke på hvert femminutterstreff. Skill planlagte og brukerutløste forsøk ved videre måling. Vurder aggregering av gjentatte identiske feil i rapporten, samtidig som første feil, varighet, antall og gjenoppretting beholdes.
