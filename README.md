# innsatt.no

innsatt.no er en norsk Laravel-nettside med informasjon og praktiske verktøy rettet mot innsatte og ansatte i kriminalomsorgen.

## Teknologi

- Laravel 9
- PHP 8
- Blade og Livewire
- Laravel Mix
- PHPUnit

## Lokal utvikling

Prosjektet har lokal Docker-konfigurasjon i:

- `Dockerfile.local`
- `compose.local.yaml`

Start lokalmiljøet med prosjektets vanlige Docker Compose-kommando. Kontroller gjeldende konfigurasjon og `.env` før oppstart.

## Testing

Kjør relevante målrettede tester under utvikling. Hele testpakken kjøres når endringen kan påvirke flere deler av løsningen eller før større leveranser.

Vanlig testkommando:

```bash
php artisan test
```

PHPUnit bruker en separat SQLite-database i minnet (`phpunit.xml`). Laravel-tester
som trenger databasen må bruke `RefreshDatabase`; da kjøres migreringene på nytt
for den enkelte testen. Testoppsettet avviser andre databasetilkoblinger for å
unngå at testene endrer lokale eller produksjonsdata. I den lokale containeren
kan hele pakken kjøres uten nettverk med PHP-minnegrense på minst 1 GB.

## Fengselsuavhengige startsider

Forsidene er `/ringerike`, `/ilseng` og `/kongsvinger`; `/` videresender til
Ringerike. Én felles forsidevisning (`resources/views/tv/guide.blade.php`) og
samme kontrollere brukes for alle. Fengselsspesifikke navn, offisielle lenker,
TV-status, værnøkkel og Bønnetid-ID ligger sentralt i `config/prisons.php`.
Værkoordinater og separate cache-nøkler ligger i `config/services.php`.

Oppdater en felles komponent eller controller én gang, og åpne alle tre
startsider for å verifisere endringen. Ved nytt fengsel: legg først en post i
`config/prisons.php`, en separat værkonfigurasjon/cache-nøkkel i
`config/services.php`, verifiser Bønnetid.no-steds-ID og kanalutvalg, og bruk
deretter `/{slug}/...` i lenker og utskrifter. Fengsel velges alltid fra URL-en;
lokale lenker og utskrifter skal beholde samme prefix, og cache-/monitorerings-
nøkler skal inneholde sluggen. `AGENTS.md` er den korte føringen for fremtidige
endringer.

## Aktivitetsrom – test

Den midlertidige koordinatoroversikten åpnes fra klokken i den delte headeren
og ligger på `/{fengsel}/aktivitetsrom`. Rom og bookinger er bare JavaScript-
tilstand i den åpne fanen: de lagres eller sendes ikke til serveren, og Clarity
lastes ikke på denne siden. Starttid velges mellom 07:00 og 20:00 i 15-minutters-
intervaller, eller skrives manuelt innenfor samme tidsrom. Tilbakemeldingsskjemaet
nederst lagres i den eksisterende tilbakemeldingsløsningen og varsler
`innsatt@innsatt.no` (kan overstyres med `ACTIVITY_ROOM_FEEDBACK_NOTIFICATION_EMAIL`).
Vanlig deploy via «innsatt»-menyen er tilstrekkelig; funksjonen har ingen
migreringer, cacheoppvarming eller andre driftssteg.

### Fengselskontekst på felles sider

Felles adresser beholdes av hensyn til bokmerker. Når en lenke fra en
fengselsforside går til en slik side, skal den derfor bære konteksten eksplisitt
som `?prison={slug}`, for eksempel `/tidsfordriv?prison=ilseng`. Bruk den delte
`PrisonContext`-tjenesten: `homeUrl()` bygger alltid hjemlenken, og
`contextUrl()` legger konteksten på en felles intern lenke. Alle vanlige
layouter viderefører også den URL-baserte konteksten for interne lenker og
skjemaer. Dette er nødvendig for at flere fengsler kan brukes i separate faner.

En `/{prison}/...`-rute er alltid autoritativ over en eventuell `prison`-query.
Ved direktebesøk uten kontekst brukes Ringerike. Ikke erstatt denne mekanismen
med cookie, sesjon eller Referer, og ikke cache HTML for en felles URL uten å
la hele URL-en, inkludert querystringen, inngå i cache-nøkkelen.

Visitasjonsrulletten er tilgjengelig på `/ringerike/visitasjon` og
`/kongsvinger/visitasjon`. Tilgjengeligheten styres av
`visitation_available` i `config/prisons.php`; Kongsvingers avdelinger og
cellelister ligger der også under `visitation_departments`. Resultatet viser
alltid både avdeling og celle, siden cellenumre kan forekomme i flere
avdelinger. Andre fengselsprefikser svarer med 404. Den eldre
`/visitasjon`-adressen videresender alltid til Ringerike.

Bønnetider bruker de kanoniske adressene `/{fengsel}/bonnetider` og
`/{fengsel}/bonnetider/utskrift`. Månedvalg, utskrift og returen etter utskrift
skal alltid bygges med de navngitte rutene; de skal ikke arve en rå request-sti
eller en `prison`-query. De eldre bønnetidsadressene fungerer fortsatt, men
lenker og valideringsvideresendinger peker videre til den kanoniske,
prefiksede adressen.

Kongsvingers offisielle avdelinger har samme besøksadresse, Vardåsveien 190,
2214 Kongsvinger. Værstedet bruker adressepunktet 60.2102457, 11.9851459.
Kongsvingers TV-guide bruker fengselets verifiserte kanalutvalg i
`config/prisons.php`; både TV-guide, utskrift, fotballoversikter,
cacheoppvarming og driftskontroller bruker samme utvalg. «5HD» og «Eurosport 2»
er ikke lagt til ennå, fordi de ikke har en verifisert VG-kanalidentitet.
Utvalget er NRK1, NRK2, NRK3, TV 2 Direkte, TV 2 Zebra, TV 2 Livsstil,
TV 2 Nyheter, TVNorge, BBC Nordic, Viasat Explore, History, Discovery Channel,
Investigation Discovery, REX, MTV, SVT1, SVT2, Eurosport 1 og Al Jazeera English.
Bønnetider bruker ID-ene 146 for Ringerike, 199 for Ilseng (Stange) og 153 for Kongsvinger.
I `config/prisons.php` må `prayer_location_id` stemme med fengselet i `prayer_locations`.
[Stedet for Ilseng er bekreftet som Stange, NO3413](docs/bonnetider-kilder-og-reserve.md#korrigering-for-ilseng).
IRN er primærkilde. [Mihrab-reserven for 2027](docs/server-changes.md#årsreserve-2027) krever private filer og eksplisitte markører.
Scheduler kjører `prayer:reserve monitor` hvert kvarter. GitHub kontrolleres normalt ukentlig.
Se [dekning og utskrift](docs/automatic-data-status.md) og [utviklingsplanen](docs/utviklingsplan-2027.md).

## Felles header

Den delte headeren har en dekorativ analog klokke med digital visning. Den bruker
nettleserens innebygde tidssonehåndtering for `Europe/Oslo`, oppdateres fra
faktisk klokkeslett og veksler mellom fire lokale design omtrent hvert 30. sekund.
Den er skjult på smale skjermer og ved utskrift; redusert bevegelse bruker ett
designbytte uten overgang, mens sekundviseren er skjult.

### Temaminiatyrer i admin

`public/img/theme-previews/` inneholder statiske, beskårne bilder av den øvre delen av hver temaforhåndsvisning. De brukes på adminoversikten og blir ikke laget når siden åpnes. Oppdater dem etter endringer i forsiden eller temadesignet ved å starte lokalappen og kjøre `scripts/generate_theme_previews.cjs` med Playwright i en midlertidig container. Eksempel med den lokale Compose-nettverksnavnet:

```bash
docker compose -f compose.local.yaml up -d innsatt-local
docker run --rm --network innsatt-test_default -v "$PWD:/work" -w /work mcr.microsoft.com/playwright:v1.57.0-noble sh -lc 'npm install --no-save --prefix /tmp/playwright playwright@1.57.0 && NODE_PATH=/tmp/playwright/node_modules node scripts/generate_theme_previews.cjs'
```

Dette er kun et utviklingssteg og legger ikke til noen produksjonsavhengighet.

Codex har generell tillatelse til å kjøre nødvendige tester, kontrollkommandoer, byggesteg og lokale restarter uten å be om godkjenning for hver enkelt kommando.

## Tidsfordriv

/tidsfordriv samler ordjakt, sudoku, lokale papir-/skjermoppgaver og spillforslag.
Binærpuslespill, nonogram, tallpyramider og minikryssord er merket Test på
nettsidene. Forsidens Nyhet-merke styres av den faste Oslo-tiden i
config/tidsfordriv.php og varer i 14 dager.
De nye oppgavene ligger i app/Services/TidsfordrivPuzzleBank.php. Hver oppgave
har stabil ID og fasit i samme post, slik at URL-en med ?oppgave=ID alltid gir
identisk skjerm, utskrift og fasit. Legg nye kvalitetssikrede oppgaver til i
den aktuelle typen med unik ID, vanskelighetsgrad, oppgavetilstand og løsning.
Ikke bruk eksterne kryssord eller API-er. Utskrift er
/tidsfordriv/{type}/utskrift?oppgave=ID; fasit velges med &fasit=1.

## Arbeidsregler

Gjeldende prosjektinstruksjoner finnes i:

- `PROJECT.md`
- `context/project-rules.md`

Disse filene er autoritative for arbeidsflyt, testing, Git og deploy.

Viktige regler:

- Gjør minste nødvendige endring.
- Bevar eksisterende arkitektur og urelaterte lokale endringer.
- Work packages er valgfrie og brukes bare for store, risikofylte eller langvarige oppgaver.
- Commit og push utføres bare etter uttrykkelig beskjed.
- Alle Git-commitmeldinger skal være på norsk.
- Produksjonsdeploy utføres separat og bare etter uttrykkelig beskjed.

## Deploy

Produksjonsdeploy skjer med prosjektets separate deployverktøy og er ikke en del av vanlig Codex-implementering. Commit og push innebærer aldri automatisk deploy.

Gjeldende produksjonsmiljø og manuelle serverendringer er dokumentert i
`docs/server-changes.md`. Produksjonsserveren kjører Laravel med debug
deaktivert. Schedulerens registrerte cronjobb kjører hvert minutt som brukeren
`forge`; se driftsloggen for gjeldende kommando og prosjektsti.

### Eksterne datakilder

Kildekontroller for VG TV-guide og SportsNext kjøres av Laravels scheduler;
sidene leser lokal cache og venter ikke på disse kildene. TV-data for begge
fengsler og datovinduet åtte dager tilbake til fjorten dager frem hentes omtrent hver time i avgrensede
puljer. SportsNext hentes hvert 30. minutt, og hvert femte minutt rundt kamper.
Ved feil prøves manglende, sentrale data på nytt hvert femte minutt; andre
feilkontroller normalt hvert kvarter. DW-programmet hentes omtrent hver time.
Et opphold på mer enn én time mellom kontroller starter feilserien på nytt;
manglende kontroller er ikke bevis på vedvarende nedetid.

Den gamle døgnrapporten er erstattet av kildevise kritiske varsler. Minst fem
mislykkede kildekontroller over en time kreves normalt, sammen med manglende
eller for gamle data. Helt manglende sentrale data varsles etter tre feil over
minst ti minutter. Standardgrensene for TV/fotball er seks timer, vær tre timer
og nyheter ett døgn; de konfigureres i `config/external_data.php`. Bønnetider og
kalenderdata vurderes etter datodekning: eldre data er brukbare for dagene de
dekker. Bønnetider kontrolleres for i dag og sju dager frem for alle aktive fengsler.
VG, SportsNext, DW, MET, Bønnetid.no, lokale nyhetskilder, navnedager, Wikipedia/Wikimedia,
Wikidata og aktive nyhetskilder kontrolleres uavhengig av sidebesøk. Et varslet utfall
følges opp høyst én gang i døgnet og avsluttes først etter vellykket kontroll av
alle berørte data. Ingen e-post sendes for kortvarige feil.

Scheduleren må startes av serveren hvert minutt. Den registrerte
produksjonsjobben er:

```bash
* * * * * cd /home/forge/innsatt.no/innnsattno && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

Kjør migreringene før de nye jobbene starter. Cache og låser må være felles for
web- og schedulerprosessene, og begge må kunne skrive til cachelagringen. Ved
flere servere må cache og låser deles mellom dem. Jobbene kjører direkte i
scheduleren og krever ingen ny køarbeider. Ved tom cache bygges dataene gradvis
opp; sider kan vise manglende data inntil første vellykkede henting. Overvåk
selve scheduler/cron separat: manglende kontroller kan ikke bevise kildeutfall.
Kontroller alltid gjeldende crontab på serveren før manuelle endringer.

### Fotball på TV

«Fotball på TV» leser bare lokalt forhåndshentede TV- og SportsNext-data ved
sidevisning. Hele kamper klassifiseres
fra verifiserte VG `sportsTitle`-identifikatorer (ID/slug før dokumenterte
tittelaliaser), og studio, magasin, oppsummering og høydepunkter tas ikke med.
`isRerun=true` vises som «Reprise», ellers vises `isLive=true` som «Vises
direkte»; andre tilfeller er «Sendetype ikke oppgitt». En eksplisitt reprise
eller direktesending vises foran kampstatus og resultat. Dermed røper ikke en
reprise et lagret sluttresultat. Når VG ikke har oppgitt sendetype, kan en
entydig SportsNext-kamp med samme lag og turnering inntil sju dager tidligere
gi den konservative merkingen «Reprise» etter minst tre timer; flere mulige
kamper lar sendetypen stå som ukjent. `startsAt` fra TV-guiden er alltid
sendestarten i Europe/Oslo og erstattes aldri av SportsNext-kampstart.

Når VG mangler kampnavn for en direktesendt fotballoppføring, kan den planlagte
TV-oppdateringen supplere kampidentiteten fra Strim for kanaler med verifisert
kanal-ID i `config/tv_guide.php`. Samme lokale dato og høyst fem minutters avvik
i sendestart kreves, samt ett entydig Strim-program og nøyaktig ett treff på
begge lagnavn i samme SportsNext-turnering. Kampstart må ligge fra 30 minutter
før til 90 minutter etter VG-sendestart. Motstrid, flere treff eller manglende
data gir ingen bekreftelse. VG beholder sendetid, sendetype og øvrige felt;
`matchIdentity` lagrer Strim som kilde og Strims sending-ID. VG med identifisert
kamp suppleres ikke. Strims kanal- og datorespons deles i 15 minutters cache
(feil caches i fem minutter); side og utskrift gjør ingen kildekall.
Scheduler kontrollerer TV hvert femte minutt og henter normalt per dato hver
time. Eksisterende TV-cache behandles ved neste vellykkede TV-oppdatering;
for å oppdatere dagens sendinger umiddelbart etter deploy kan operatøren kjøre
`php artisan external-data:refresh tv --force`. Dette henter dagens TV-data for
alle aktive fengsler uten å slette cache. SportsNext må allerede ha brukbare
lokale kampdata; ellers forsøkes identifikasjonen igjen ved neste TV-oppdatering.

Ukeoversikten har valgene «Standard» og «Utvidet» for Ringerike og Ilseng.
Kongsvinger viser alltid én samlet oversikt med samme kampgrunnlag som
«Utvidet», filtrert til fengselets egne tilgjengelige TV-kanaler. Eldre
Kongsvinger-lenker med `utvalg=standard` eller `utvalg=utvidet` støttes fortsatt,
men viser den samme samlede oversikten.

Kalenderuken går mandag–søndag og har i tillegg «Natt til mandag» for sendinger
som starter 00.00–05.59 neste mandag. Den samme lokale datastrukturen brukes av
nettsiden og plakaten. En konkret sending avdupliseres på VG `listing.id`, med
kanal + sendestart + programidentitet som fallback; samme kamp kan derfor vises
flere ganger når den faktisk sendes flere ganger. Kanalutvalget kommer fra
`config/prisons.php`; bare fengsler med aktivt kanalutvalg tas med i
cacheoppvarming og datakontroller.
TV-boksene på ligesidene leser også bare lokal VG-cache, fra nå til og med
neste ukes natt til mandag kl. 05.59. De viser både direkte og eksplisitt
merkede repriser. SportsNext brukes bare som lokal, valgfri kampkobling når
turnering, begge lag, lokal dato og sendestart passer entydig; den erstatter
aldri VG-sendestarten. Manglende lokal cache og upublisert TV-program vises
som ulike tilstander.
Etter siste cachetømming fylles TV-data, også den ekstra mandagsdatoen, med:

```bash
php artisan external-data:warm
php artisan external-data:warm --prison=kongsvinger
```

Etter deploy og migrering kan TV- og fotballdata fylles med
`php artisan external-data:warm`. Kommandoen viser resultat per dato og turnering,
beholder reservedata ved feil og avslutter med status 1 ved feil eller manglende
nødvendige data for i dag/tidligere. Fremtidige TV-programmer kan være upubliserte.
Scheduleren fortsetter med nye forsøk.
Med `--prison=<fengsel>` forhåndshentes bare TV-guiden for valgt fengsel i samme
vindu (åtte dager tilbake og fjorten dager frem); felles fotball- og andre data
berøres ikke.

### Manuell oppdatering av eksterne data

Driftskommandoen oppdaterer uten å tømme cache og lar tjenestenes egne låser,
reservecacher og driftskontroller håndtere kildene:

```bash
php artisan external-data:refresh --all
php artisan external-data:refresh --prison=ringerike
php artisan external-data:refresh --prison=ilseng
php artisan external-data:refresh --prison=kongsvinger
```

`--all` oppdaterer dagens TV-guide, lokale nyheter, vær og eventuelle bønnetider
for alle fengsler. Deretter oppdateres felles fotball- og VM-data én gang, samt
navnedager, «Dagen i dag», kriminalomsorgsnyheter og aktive nyhetsfeeder.
`--prison` oppdaterer bare dagens TV-guide, lokale nyheter, vær og eventuelle
bønnetider for valgt fengsel. Felles data oppdateres da ikke, og kommandoen sier
tydelig fra om dette. Hver del rapporteres som oppdatert, hoppet over eller feilet;
uavhengige deler fortsetter, men kommandoen avslutter med feilkode ved delvis feil.

PowerShell-menyen ligger lokalt på PC-en i `$HOME\PowerShellScripts\innsatt.ps1`
og startes med funksjonen `innsatt`. Den bruker SSH-aliasene `docker01` og
`innsatt-prod`. På en ny PC kopieres det versjonerte meny-skriptet til denne
mappen, PowerShell-profilen får funksjonen `innsatt`, og SSH-aliasene konfigureres
med brukerens egne nøkler. Ingen private nøkler eller passord skal legges i
repositoryet. Den versjonerte kopien ligger i `tools/windows/innsatt.ps1`.

Se også [driftsdokumentasjonen](docs/server-changes.md#drift--målrettet-oppdatering-av-eksterne-data)
for produksjonskommandoer og oppsett av den lokale PowerShell-menyen.

For en målrettet, manuell kontroll av dagens TV-data brukes
`php artisan external-data:refresh tv --force`. Den omgår bare schedulerens
intervallkontroll for dagens Ringerike- og Ilseng-utvalg, og skriver ut resultat
per utvalg. Den tømmer ikke cache og berører ikke andre datoer.

Datakopiene ligger i standard-cachelageret, ikke i databasens kontrolltabeller.
`cache:clear` og `optimize:clear` sletter siste brukbare data og kan fjerne låser.
Bruk heller målrettet `config:clear`, `route:clear` eller `view:clear` når det er
disse cachene som må fornyes. Hvis deployverktøyet likevel tømmer datacachen,
kjør `external-data:warm` etter siste tømming. Ved `CACHE_DRIVER=file` må web og
scheduler bruke samme vedvarende `storage/framework/cache/data`, samme
cacheprefiks og ha skrivetilgang. Flere servere trenger felles cache og atomiske
låser. Repositoryet dokumenterer ikke deployverktøyets script eller produksjonens
faktiske cacheoppsett; dette må kontrolleres på serveren.

## Søkemotorer og utskrift

Månedskalenderen skriver ut inneværende måned, resten av året eller en valgfri
periode fra og med startmåneden til og med sluttmåneden. Valgfri periode kan
gå over årsskiftet og omfatter år fra 1970 til 2099. Hver måned får egen side.
Søndager og norske hellig- og høytidsdager er røde; bevegelige dager beregnes
for hvert år, og sammenfallende merkedager vises begge to.
Utskriftsdialogen åpnes automatisk, og når den lukkes etter utskrift eller
avbrytelse, går brukeren tilbake til valgsiden med fengsel og periode bevart.

HTML-utskriftsruter svarer med `X-Robots-Tag: noindex, follow`. De står ikke i
`robots.txt`, fordi søkemotorer må kunne hente en side for å oppdage `noindex`.
Dette påvirker ikke Fangenytt-PDF-er eller vanlige innholdssider.

## Nasjonale nyheter på forsiden

KDI- og Sivilombudet-feeder hentes og caches separat, men vises bare når en fersk
sak oppfyller de eksplisitte relevans- og nasjonalitetskriteriene. Forsidens
lokalnyhetsblokk beskriver derfor kun lokale nyheter; fagforeningsnyheter og den
separate `/nyheter`-siden er uavhengige av dette utvalget.

## Lokale nyheter på fengselsforsidene

Lokale nyheter hentes av én felles `LocalNewsService`, med kilde per fengsel i
`config/prisons.php`. Ringerike bruker Ringerikes Blads emneside, Ilseng bruker
Hamar Arbeiderblads emneside og Kongsvinger bruker Glåmdalens emnesider. For
Kongsvinger er disse `https://www.glomdalen.no/tag/fengsel` og
`https://www.glomdalen.no/tag/kriminalomsorgen-innlandet`. Tjenesten
henter bare offentlig tilgjengelige teasere: tittel, dato, abonnementsmerking,
original artikkellenke og eventuelt teaserbilde. Artikkeltekst og sammendrag
hentes aldri.

Når en kilde vedlikeholdes eller et fengsel legges til, oppdater
`local_news.source_name` og `local_news.sources`. Hver inngang skal ha `url`
og en eksplisitt `article_hosts`-liste. Emnesiden skal være en relevant,
redaksjonelt vedlikeholdt emneinngang; ikke bruk brede fritekstsøk. Flere innganger for samme fengsel
slås sammen, avdupliseres på normalisert artikkellenke og sorteres etter
offentlig publiseringsdato uten å bruke hentetidspunktet som dato. Hvert
fengsel har egen cache, reservecache og lås med fengselssluggen, mens hver
inngang har egen driftskontroll. Scheduleren oppdaterer alle konfigurerte
fengselskilder omtrent hver time.

På forsiden betyr «Ingen lokale nyheter funnet akkurat nå» at minst én
konfigurert kilde svarte, men uten offentlige teasere. «Lokale nyheter er ikke
tilgjengelige akkurat nå» vises bare når verken et nytt svar eller en brukbar
lokal reserve finnes. Reserveinnhold vises ellers på vanlig måte. Det finnes
ingen fast offentlig aldersgrense for lokale saker: artikkeldatoen er ikke et
mål på når kildeutvalget sist var gyldig.

Værsiden vurderer et varsel som utdatert når det ikke dekker dagens dato i
Europe/Oslo. Da vises fortsatt brukbare data med METs oppdateringstidspunkt;
tidspunktet brukes ikke som påstand om når værinformasjonen gjelder.

### Sesjonscookie i produksjon

Sesjonscookien er `Secure` som standard når `APP_ENV=production`; sett likevel
`SESSION_SECURE_COOKIE=true` eksplisitt i produksjonens `.env`. Lokale miljøer
som kjøres over HTTP kan beholde `SESSION_SECURE_COOKIE=false`. Etter endring
av `.env` eller konfigurasjon må Laravels konfigurasjonscache tømmes med
`php artisan config:clear` før responsheadere kontrolleres.

## Fangenytt-arkiv

Fangenytt-metadata lagres varig i tabellen `fangenytt_issues`; `config/fangenytt.php`
er kun historisk seed-kilde for nr. 1–18. PDF-er ligger utenfor Git i
`storage/app/fangenytt/`, og forsider i `storage/app/fangenytt/covers/`. Laravel-rutene
`/fangenytt/{nummer}/pdf` og `/fangenytt/{nummer}/cover` leverer kun utgaver med
status `published`. Arkivet påvirkes ikke av `git pull`, deployer eller
`php artisan optimize:clear`, forutsatt at `storage/` er en vedvarende katalog.

Ved første deploy av databaseendringen kjøres følgende, i denne rekkefølgen:

```bash
sudo -u forge composer dump-autoload --no-scripts --no-dev --optimize
sudo -u forge php artisan migrate --force
sudo -u forge php artisan db:seed --class='Database\Seeders\FangenyttIssueSeeder' --force
```

Seedingen er idempotent og registrerer nr. 1–18 uten å flytte, laste ned eller
endre eksisterende lokale PDF-er og covers.

`database/seeds/` inneholder både eldre globale seedere og namespacede
`Database\Seeders`-klasser. Composer har derfor både historisk classmap og en
eksplisitt PSR-4-mapping for den namespacede strukturen. Autoloaderen må
regenereres etter deploy når en ny seederklasse er lagt til.

Importer en ny utgave manuelt uten kodeendring:

```bash
sudo -u forge php artisan fangenytt:import 19 "https://www.fangeforeningen.no/...pdf" --edition="1/2027" --published-at="2027-01-15" --source=manual
```

Kommandoen godtar bare HTTPS-lenker fra de eksplisitt godkjente
Fangeforeningen-vertsnavnene i konfigurasjonen. Den oppretter utgaven som `pending`,
validerer HTTP-respons og PDF-signatur, lagrer den lokale PDF-en, genererer cover med
`pdftoppm`, og setter først deretter status til `published`. Feil gir `failed`, rydder
opp lokale mellomfiler og gjør aldri utgaven offentlig. `poppler-utils` må være
installert på produksjonsserveren.

`php artisan fangenytt:sync` og `php artisan fangenytt:covers` fungerer fortsatt for
publiserte databaseutgaver. Den siste brukes for å opprette manglende covers uten ny
nedlasting; `--force` regenererer eksisterende covers.

Ved rollback av denne migrasjonen fjernes bare metadata-tabellen; lokale PDF-er og
covers slettes ikke. En ny `migrate` etterfulgt av seed-kommandoen registrerer nr.
1–18 på nytt. Metadata for senere dynamisk importerte utgaver må ved behov gjenopprettes
fra databasebackup.

## Historisk dokumentasjon

`PROJECT_ANALYSIS.md` er et historisk øyeblikksbilde og kan inneholde utdaterte opplysninger. Kontroller alltid gjeldende kode, tester og konfigurasjon.

## Adminstatistikk fra tilgangslogger

`scripts/collect_page_visitors.py` klassifiserer komplette aktive og roterte
access-logger og lagrer bare aggregerte sider, datoer og nettverksidentiteter i
SQLite. Klassifiserer v8 holder Fangenytt-cover-ruten
`/fangenytt/{nummer}/cover` utenfor HTML-sidevisninger, også når URL-en har
query-parametere. Den undersøker dessuten ethvert glidende to-minuttersvindu i
en IP+User-Agent-økt for raske, brede siderunder; det er ikke en
cookie-bekreftet brukerøkt.

Kjør begge trinnene med alle relevante, overlappfrie aktive og roterte logger:

```bash
sudo -u forge python3 scripts/collect_page_visitors.py storage/app/statistikk/historikk.sqlite3 /var/log/nginx/innsatt-access.log /var/log/nginx/innsatt-access.log.1.gz
sudo -u forge python3 scripts/generate_admin_statistics.py storage/app/statistikk/historikk.sqlite3 storage/app/statistikk/admin-summary.json
```

## Ukentlig statistikkrapport

Laravel leser bare `admin-summary.json`; den åpner aldri Nginx-loggene eller den
root-eide SQLite-filen. Loggjobben og JSON-generatoren må derfor fortsatt kjøres
hvert kvarter, også rett etter midnatt. Scheduleren forsøker rapporten hver mandag
fra 00:05 (Europe/Oslo) og venter til JSON-en er regenerert etter ukeslutt med
komplett søndagsdekning. Den tar ikke igjen gamle uker ved første deploy.

Konfigurer uten hemmeligheter i driftsmiljøet:

```dotenv
WEEKLY_STATISTICS_REPORT_ENABLED=true
WEEKLY_STATISTICS_REPORT_RECIPIENT=innsatt@innsatt.no
```

Eksisterende `MAIL_*`/Brevo-oppsett brukes uendret. Rapporten registreres per
kalenderuke og låses under sending. Ved transportfeil prøves den igjen neste femte
minutt, og den markeres først sendt når transporten svarer uten feil. Et uklart
nettverkssvar fra Brevo kan i sjeldne tilfeller ha akseptert e-posten før klienten
ser feilen; da finnes en gjenværende risiko for dobbeltutsending ved retry.

Forhåndsvisning sender aldri e-post:

```bash
php artisan statistics:weekly-report:preview 2026-10-12 --output=/tmp/ukesrapport.html
```

Kontrollert, uttrykkelig testsending (påvirker ikke ordinær sendestatus):

```bash
php artisan statistics:weekly-report:test-send 2026-10-12 --to=innsatt@innsatt.no
```

Sjekk alltid hvilke faktiske `access_log`-filer nettstedet bruker før kjøring,
for eksempel med `sudo nginx -T`. Ikke kopier rålogger til repositoryet.

### Automatisk Fangenytt-kontroll

Scheduleren kjører `fangenytt:check` daglig kl. 05.30 Oslo-tid. Etter en
vellykket kontroll ventes to dager; ved feil prøves det igjen neste dag. Kontroll
kan startes fra /adm eller med `php artisan fangenytt:check --force`. Det sendes
ikke e-post. Nye nummer verifiseres mot første side av PDF-en, og hele PDF-en
kontrolleres med `pdfinfo` før den publiseres. Kildeendringer som ikke kan
tolkes sikkert vises som feil i /adm. `poppler-utils` må inneholde `pdfinfo`,
`pdftotext` og `pdftoppm`. Status lagres i databasen; cachetømming påvirker den
ikke. Nye PDF-er og forsider lagres i samme vedvarende `storage/app/fangenytt/`
som det eksisterende arkivet. Web- og schedulerbrukeren må ha skrivetilgang og
dele denne katalogen, inkludert låsefilen. Vanlig deploy må bevare hele
`storage/` mellom releaser og ha database og filarkiv på samme vedvarende lagring;
kontroller dette i deployverktøyet før deploy. Kjør migreringene ved deploy.
Ta sikkerhetskopi av både database og filarkiv. Eldre utgaver får ikke nytt
publiseringstidspunkt. Siste automatiske publisering vises i /adm, og merkes på
forsiden i sju dager.

## Forslag og spam

Forslagsskjemaet og tilbakemeldingen fra aktivitetsrommet har en skjult
felle for automatiske innsendinger og en grense på fem forespørsler per minutt
per IP-adresse. Fellen stopper ikke all spam, og det gjøres ingen filtrering på
språk, lenker eller tekstmønstre. Skjematoken er knyttet til sesjon, skjema og eventuell fengselskontekst, og gjelder i inntil 24 timer. Ved tokenfeil beholdes teksten og brukeren kan prøve igjen. Identiske innsendinger fra samme sesjon og kontekst lagres og varsles bare én gang i fem minutter. Sesjonen kan utløpe før tokenet. Vernet stopper ikke roboter som henter skjemaet eller varierer innholdet.

Duplikatvernet krever et felles cachelager med atomiske låser på alle webinstanser. Cachetømming fjerner duplikatkvitteringene. Sesjonslager og APP_KEY må også være felles ved flere instanser. Kontroller dette og at skjema-HTML ikke mellomlagres på tvers av sesjoner. Ingen migreringer eller nye miljøvariabler trengs; vanlig deploy via «innsatt»-menyen er tilstrekkelig når disse forutsetningene er oppfylt.

Etter deploy kan administrator finne aktuelle innspill under «Henvendelser»,
kontrollere tittel, dato og innhold, og velge «Slett permanent» etter å ha
krysset av bekreftelsen. Sletting kan ikke angres; arkivering er fortsatt et
alternativ. Finn eksemplene «Question about your Google visibility» (25.11.2026)
og «QSyXWwjFHDaWWWebdRN» (24.11.2026) og kontroller detaljene før sletting.
Ingen eksisterende poster slettes automatisk. Endringen krever ingen migrering
eller nye miljøvariabler; vanlig deploy via «innsatt»-menyen er tilstrekkelig.

### Midlertidig plassering av kalenderknappen

Månedskalenderen ligger øverst i den felles funksjonsoversikten fra 19. desember 2026 til 1. januar 2027 kl. 00.00 norsk tid. Deretter går den automatisk tilbake til sin vanlige plass. Tidsvinduet er definert i `config/calendar_promotion.php` og bruker `TimedVisibilityService`; tilbakeflyttingen vises også blant planlagte endringer i administrasjonen.
