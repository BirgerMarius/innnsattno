# Oppfølging av S1 og F2 den 30. desember 2026

Grunnlaget er [prosjektgjennomgangen](prosjektgjennomgang-2026-12-30.md) ved `fedf400`. Etter den opprinnelige kontrollen på `8492e07` fulgte [tre produksjonsdeployer og separat aktivering av januarreserven](server-changes.md#produksjon-2026-12-30). Aktiv commit `aaefc61` ble kontrollert direkte på serveren. Se [utviklingsplanen](utviklingsplan-2027.md) for videre oppfølging.

| Prioritet | Status etter deploy | Kontroll for drift |
| --- | --- | --- |
| S1 · Kritisk | [Tilgang og ruteregister verifisert](#etter-deploy). Versjonsavviket følges separat i T1a. | [A – installasjon, ruter og skjema](#kontroll-a) og [B – trafikk](#kontroll-b). |
| F2 · Høy | [Lokal januarreserve aktiv og teknisk verifisert](#etter-aktivering). Svar fra IRN avventes. | [A – driftsstatus](#kontroll-a) og [C – cache, sted og måned](#kontroll-c). |

## Produksjonsresultater 30. desember 2026

### Før første deploy

Prosjekteier gjennomførte A, B og C på produksjonscommit `8492e07`. Resultatene nedenfor erstatter åpne spørsmål om produksjonsstatus i den opprinnelige analysen. De beskriver tilstanden før endringer i applikasjonen.

**A · Installasjon.** PHP CLI 8.3.37. Både Laravel og installert Composer-pakke viste 9.52.20. Kravet var `^9.0`, mens `composer.lock` viste v9.34.0. Ingen kompilert konfigurasjon eller rutecache. Standardguard var `web`. Guarden `api` brukte TokenGuard og `users`. Eneste treff på `auth:api` var i `routes/api.php`. Tabellen `users` hadde åtte kolonner, ingen `api_token` og ingen rader. Avviket mellom installasjon og låsefil må håndteres separat. Ikke installer på nytt fra gjeldende låsefil for å løse S1.

**B · Bruk.** Alle 15 loggfiler fra 16.–30. desember kunne leses. Av 618 180 tolkede linjer gjaldt ingen `/api/user` eller `/index.php/api/user`. Seks linjer falt utenfor parseren. Sammen med A og kodesøket gir dette grunnlag for å avvikle standardruten og guarden. Utvalget utelukker ikke all tidligere eller sporadisk bruk.

**C · Bønnetider.** Aktiv driver var `file`. Både steds- og månedsendepunktene svarte HTTP 200 for alle tre ID-er. ID-ene ble bekreftet. Hver januarliste var `[]`. Ingen lesbar fresh- eller stale-cache for perioden. IRNs offentlige kalender hadde 465 gyldige klokkeslett ved den separate kontrollen.

| Fengsel og ID | Kommune i stedskontroll | Datoer i API for januar | Mislykkede kildehendelser for januar siste sju dager |
| --- | --- | --- | --- |
| Ringerike 146 | Ringerike | 0 av 31 | 481 |
| Ilseng 181 (historisk) | Avvik fra Stange, senere bekreftet Oslo | 0 av 31 | 475 |
| Kongsvinger 153 | Kongsvinger | 0 av 31 | 468 |

**Overvåking.** Alle 1 424 feilene var klassifisert som `invalid-payload`. De 485 vellykkede kildehendelsene i samme tidsrom gjelder alle måneder samlet. Ingen brukbare data var registrert for 1.–6. januar. Én åpen hendelse omfattet 18 nøkler, seks datoer per sted. Siste registrerte varsling var 30. desember 2026 kl. 01:40:19. Mottak av e-post er ikke bekreftet. Den opprinnelige anbefalingen var å avklare leveransen i e-postsystemet og manglende januar med IRN før utdeling.

### Etter deploy

Prosjekteier bekreftet følgende i produksjon etter første deploy til `bc60ef6`.

- **S1.** PHP 8.3.37 og Laravel 9.52.20 ble bekreftet ved denne kontrollen. Standardguard var `web`. API-guarden og bruken av TokenGuard var fjernet, og Laravel-ruteregisteret inneholdt ikke lenger `/api/user`. Innlogging og tilgang til `/adm` fungerte. Etter utlogging krevde admin ny innlogging.
- **Forsider og TV.** Alle tre fengselsforsidene, TV-guiden, TV-utskriftene og Fotball på TV fungerte.
- **F2c.** Ringerike og Kongsvinger hadde komplette, fungerende desemberutskrifter. Før reserveaktivering ga manglende januardata riktig feilmelding uten automatisk utskrift.

### F2b etter første deploy

[Oppslagene fra prosjekteier](bonnetider-kilder-og-reserve.md#korrigering-for-ilseng) fastslår at 181 er Oslo og 199 er Stange. For 199 svarte desember med 31 komplette dager og januar med tom liste. De 475 tidligere januarfeilene for 181 tilhører Oslo. De skal ikke tilskrives Stange. Kontrollene A og C nedenfor er oppdatert for [etterkontroll av F2b](server-changes.md#etterkontroll-av-f2b).

Alle fem tidene fra ID 199 for 15. desember stemte med IRNs offentlige Stange-kalender. Etter deploy til `fa65fea` bekreftet prosjekteier ID 199 (Stange, NO3413) i aktiv produksjonskonfigurasjon. Det direkte API-oppslaget dokumenterer ikke at scheduler hentet desember for 199.

### Etter aktivering

Etter deploy til `aaefc61` og lokal godkjenning og aktivering av alle tre januarfilene bekreftet prosjekteier **15 av 15 kontrollpunkter** i produksjon. Hver rad viser fem kontroller for januar 2027.

| Fengsel | Komplette dager | Kilde på skjerm | 15. januar mot IRN | Utskriftsvisning | Kilde på arket |
| --- | --- | --- | --- | --- | --- |
| Ringerike | 31 av 31 | Mihrab Methods | 5 av 5 stemte | 31 datoer på én A4-side | Synlig |
| Ilseng | 31 av 31 | Mihrab Methods | 5 av 5 stemte | 31 datoer på én A4-side | Synlig |
| Kongsvinger | 31 av 31 | Mihrab Methods | 5 av 5 stemte | 31 datoer på én A4-side | Synlig |

Stikkprøven gjaldt Fajr, Dhuhr, Asr, Maghrib og Isha i kolonnen [15. januar i referansetabellen](#hva-er-publisert). Den [tidligere lokale sammenligningen](undersokelse-mihrab-methods-2026-12-30.md#5-januar-2027) ga 465 av 465 treff mot IRNs offentlige kalender. Produksjonskontrollen omfattet filsummer, månedsdekning og stikkprøver på skjerm og i utskriftsvisning. En ny manuell kontroll av alle 465 klokkeslett i produksjon og fysisk utskrift er ikke dokumentert.

I [admin og Automatikk](automatic-data-status.md#produksjonskontroll-30-desember-2026) bekreftet prosjekteier **5 av 5 kontrollpunkter**. Alle reserver var lokalt godkjent og aktive. IRN-feilen var fortsatt synlig, og hvert fengsel hadde registrert automatisk utløp 1. februar 2027 kl. 00.00 norsk tid.

### Åpne produksjonskontroller

- Bekreft ordinær desemberhenting for 199, aktive kildehendelser og fravær av nye hendelser for 181. Kontroller faktisk mottak av varsel og melding om gjenoppretting hos mottaker.
- IRN er primærkilden. Automatisk retur ved komplett samsvar er implementert og testet lokalt med simulerte svar. Bekreft byttet når produksjons-API-et faktisk leverer en komplett, samsvarende måned. Følg også opp utløpet.

## Gjennomførte tiltak i repositoryet

- `1175897` fjerner bare brukerendepunktet og den ubrukte guarden. Generell API-gruppe, websesjon, admin og utgående integrasjoner består. Sårbar kode finnes fortsatt i installert rammeverk. Se T1a om versjonsavviket i utviklingsplanen.
- `bfa341f` validerer dato, periode, stedsbinding, klokkeslett og full måned. Kun komplett, godkjent måned eller en slik reserve åpner automatisk utskrift.
- `8431f27` skiller tom måned, delvis måned og avvist tilgang i hendelsene og knytter femminutterskontrollen til dagens dato. Se [cache, administrasjon og hendelsestall](automatic-data-status.md).
- `5ffd85a` bytter Ilseng til Stange og utelater utgåtte steder fra varsling.
- `962e66f` innfører separat januarreserve, kildevalg og sperre ved avvik fra IRN.

## S1 · Laravel og TokenGuard før tiltaket

### Bekreftede versjoner og risikovurdering

[Laravel publiserte GHSA-f9x3-7vq9-cph6 / CVE-2026-114509](https://github.com/laravel/framework/security/advisories/GHSA-f9x3-7vq9-cph6) 19. oktober 2026 med alvorlighetsgrad kritisk (9,2). Ved enkelte MySQL- og MariaDB-oppsett kan standard TokenGuard godta feil eksisterende bruker. Første rettede utgaver i hver gren er 10.50.4, 11.56.1, 12.68.0 og 13.29.0. Hele 9.x omfattes. [Sikkerhetsstøtten for 9.x](https://laravel.com/docs/9.x/releases#support-policy) sluttet 6. februar 2024.

| Kontrollpunkt | Observert | Konsekvens |
| --- | --- | --- |
| `composer.json` og `composer.lock` | `^9.0` og `v9.34.0` | Ingen rettet utgave innenfor kravet. Ny installasjon fra låsefilen kan gi eldre versjon enn dokumentert drift. |
| Lokal `vendor/composer/installed.json` og `Illuminate\Foundation\Application::VERSION` | 9.34.0 | Samsvarer med låsefilen. |
| Kjørende lokal testcontainer `innsatt-local` | PHP 8.1.34, Laravel 9.34.0 via app og Composer. Ingen kompilert konfigurasjon eller rutecache. | Kontrollert via PHP CLI uten å sende en forespørsel. |
| [Driftslogg](server-changes.md) 24. oktober og 20. november | Laravel 9.52.20, MySQL 8.0.46 og PHP 8.3.36 i oktober. PHP 8.3.37 i november. | Også 9.52.20 er berørt. Dagens aktive release, eventuelle lokale rettelser og årsaken til versjonsavviket må bekreftes. |

### Avhengigheter og faktisk bruk

1. `app/Providers/RouteServiceProvider.php::mapApiRoutes` monterer `routes/api.php` under `api`. Eneste rute i filen er `GET /api/user` (og implisitt `HEAD`) på linje 17–19. Den har `auth:api` og returnerer `$request->user()`. Gruppen `api` i `app/Http/Kernel.php` gir trafikkbegrensning og bindinger. Det er `auth:api` som velger autentisering.
2. `config/auth.php` bruker normalt `web` med sesjon. `api` bruker `token` med `hash=false` og `users` via Eloquent. Laravel oppretter `Illuminate\Auth\TokenGuard` med standard lagringsfelt `api_token`. `app/User.php` skjuler passord og husketoken. Dersom ekstra felt finnes i produksjon, kan hele modellsvaret avsløre mer enn ønsket.
3. Prosjektets migreringer oppretter ingen `users.api_token`. Lokal MySQL hadde åtte kolonner i `users`, ingen slik kolonne og ingen brukerrader. Det taler mot at denne autentiseringen virker som tiltenkt lokalt. Manglende kolonne kan gi oppslagsfeil. Vi har ikke bekreftet at noen kan logge inn som en annen bruker i produksjon.
4. Søk i rutefiler, app, konfigurasjon, visninger, JavaScript, skript og tester fant ingen andre valg av denne guarden, direkte bruk av TokenGuard, utstedelse av slike brukertoken eller klientkall til ruten. `routes/api.php` er uendret siden første commit `bd7975a`. `AdminAuthController`, `AdminAuthenticated` og `admin.auth` kontrollerer en egen adminsesjon (`admin_authenticated`). Utgående nøkler til Bønnetid og andre tjenester er uavhengige av innkommende brukerautentisering.
5. Fire lokale loggutdrag hadde 42 928 linjer. Med samme parser som i B og lokale filnavn kunne 39 901 linjer tolkes, med ytterdatoene 30. september og 21. oktober 2026. Ingen treff. Utdrag kan overlappe, og 3 027 linjer falt utenfor parseren. Ingen rådata er lagt ved.

**Vurdering.** Ruten ser ut som en gjenstående Laravel-standardrute. Ingen kjent intern funksjon trenger den. Eksterne klienter, ad hoc-integrasjoner, trafikk utenfor loggperioden og andre aktive releaser kan fortsatt finnes. Det er ingen dokumentasjon her på innbrudd eller tilgang til `/adm` gjennom denne ruten.

### Opprinnelig vurdering før produksjonskontrollen

- **Straks, etter godkjenning av drift.** Begrens eksponeringen ved å returnere 404 i Nginx eller foranliggende gateway før PHP for den normaliserte brukerbanen på alle relevante verter og metoder. Dekk også eventuell `index.php`-variant, avsluttende skråstrek og lokale omskrivinger. Avgrens regelen til denne ruten. Test konfigurasjon og ruting i isolert miljø først. Ved nødvendig klient, avtal stans eller midlertidig isolert tilgang for bekreftet klient med egen tilgangskontroll. Ikke la logginnsamling forsinke sikring i flere uker.
- **Etter A og B samt avklaring med systemeier.** Uten avhengigheter, fjern ruten og `api`-guarden sammen i en liten endring. Behold websesjon, admin, brukerdata og API-gruppens øvrige infrastruktur. Oppdater eventuell kompilert rute- og konfigurasjonscache som del av en separat godkjent utrulling. Behold sperren gjennom verifisering og eventuell tilbakeføring. Hvis klienten er nødvendig, prioriter støttet, rettet autentisering og begrens svaret til avtalte felt før gjenåpning.
- **Regresjon og oppgradering.** Kontroller lokalt med og uten kompilert konfigurasjon og rutecache at ruten er borte, at GET og HEAD gir 404, og at admininnlogging, avvisning, utlogging, fengselsforsider og eksterne integrasjoner virker. Avstem installert pakke mot låsefil og godkjent bygg. Planlegg trinnvis overgang til støttet, oppdatert Laravel, eksempelvis siste vedlikeholdte 13.x med kompatibel PHP. Fjerning av ruten løser bare den identifiserte bruken. Følg også opp S2.

## F2 · Januar 2027

### Hva er publisert?

**Bekreftet offentlig 30. desember.** I [IRNs kalender på Bønnetid](https://bonnetid.no/) ble riktig kommune og januar 2027 valgt. For hver kommune ble 31 unike datoer, riktige ukedager og 155 gyldige bønnetider kontrollert, totalt 465 klokkeslett. Soloppgang er utelatt. Tabellen viser lokal tid i rekkefølgen Fajr, Dhuhr, Asr, Maghrib og Isha. C sammenligner samtlige minutter mot dette øyeblikksbildet.

| Fengsel · ID i `config/prisons.php` | Offentlig kommune | 1. januar | 15. januar | 31. januar |
| --- | --- | --- | --- | --- |
| Ringerike · 146 | Ringerike · NO3305 | 06:55 12:28 13:34 15:26 17:42 | 06:48 12:34 13:57 15:53 18:02 | 06:25 12:38 14:32 16:33 18:33 |
| Ilseng · 199 | Stange · NO3413 | 06:51 12:22 13:26 15:18 17:36 | 06:43 12:28 13:49 15:45 17:56 | 06:20 12:32 14:25 16:26 18:27 |
| Kongsvinger · 153 | Kongsvinger · NO3401 | 06:46 12:19 13:26 15:18 17:34 | 06:39 12:25 13:49 15:45 17:54 | 06:17 12:29 14:25 16:25 18:24 |

[Kriminalomsorgen plasserer Ilseng i Stange kommune](https://www.kriminalomsorgen.no/fengsel/innlandet-kriminalomsorgen-innlandet-avd-lavere-sikkerhet-ilseng). [Korrigert sammenligning](bonnetider-kilder-og-reserve.md#korrigering-for-ilseng) viser at Ringerike og Kongsvinger stemte 15. desember. De tidligere Ilseng-tidene sammenfalt med Oslo og avvek fra Stange. Alle tre offentlige januarreferanser er kontrollert på nytt. Den offentlige visningen bruker `disp-api.bonnetider.eu` og andre stedsidentifikatorer. Samme tider i desember bekrefter ikke alene navn, koordinater eller tilgang for de tre numeriske ID-ene i `api.bonnetid.no`.

**Tidligere lokal kontroll før prosjekteiers kontroll C.** 26. desember svarte produksjonens autentiserte forespørsler HTTP 200 med tom januarliste for alle tre og full desember. Begge lag av januarcachen manglet da. Ved ny kontroll her manglet lokal nøkkel. Ordinære forespørsler uten nøkkel mot `/locations/{id}/`, `/prayertimes/{id}/2027/1/` og `/meta/prayertimes/{id}/2027/1/` ga 403 for alle tre. Svarene sier ingenting om innholdet bak autentisering. Den lokale kontrollen ga derfor ikke grunnlag for å friskmelde utskriftene eller konkludere med fortsatt tomt API.

### Cache og feilsignaler før endringen

- **Lokalt.** Ingen lesbare fresh- eller stale-oppføringer for desember og januar i filcachen for disse ID-ene. Ingen januarregistreringer i `external_data_checks`, åpen hendelse eller kildehendelser siste sju dager for `bonnetid-no`. Den lokale Laravel-loggen var sist oppdatert 19. desember og ga ingen aktuell januarfeil. Se produksjonsresultatene over for A og C.
- **Lagring.** `app/Services/PrayerTimeService.php` lagrer fresh i seks timer og stale med `Cache::forever` per steds-ID og måned. Konstanten for sju dager brukes ikke. En tom liste gir «Bønnetid.no mangler nødvendige bønnetider.» og forsøk på reserve for samme nøkkel. `PrayerController` viser «Bønnetider kunne ikke hentes akkurat nå» ved tomt resultat. En ikke-tom liste kan fortsatt ha hull. `resources/views/prayer/print.blade.php` kan åpne dialog også ved feil.
- **Kontroll.** `app/Console/Kernel.php` kjører `external-data:check-others` hvert femte minutt. `CheckOtherExternalData` bruker normalt 60 minutter mellom oppslag, 15 ved feil og fem når nødvendige data for i dag mangler. `recordCoverage` ser etter dagens dato og de neste sju lokale dagene samt tidligere varslede datoer. Den 30. desember forventes normalt 1.–6. januar per sted, ikke 31 kontrollrader. `AdminExternalDataStatusService` kan også telle utløpte rader. Les `active_until` og tidspunkt per nøkkel.
- **Varsling.** `ExternalDataFailureNotifier` logger og registrerer kildehendelser. Parametere for e-post og ventetid i tjenesten utløser ikke i seg selv e-post. `external-data:evaluate` og `ExternalDataMonitor` behandler hendelser per tjeneste. Standardgrenser i `config/external_data.php` er minst tre feil over minst ti minutter for manglende nødvendige data, ellers fem over minst 60 minutter. Gyldighetstid og opphold i kontrollene spiller inn. `usable` stanser kritisk varsel, også når bare datoen er kontrollert.

### Opprinnelig forslag før implementering

1. **Valider før lagring.** Krev liste med ekte kalenderdatoer i forespurt måned, uten duplikater. Sorter på dato, sammenlign mot hele måneden og rapporter hver manglende dag. Kontroller konfigurert sted mot godkjent ID og leverandørens metadata. Avvis motstridende sted. Manglende metadata krever separat verifikasjon. Ingen reserve fra annen periode eller annet fengsel.
2. **Kontroller tidene.** Dagens mønster slipper gjennom `28:76`. Krev time 0–23, minutt og eventuelt sekund 0–59. Skill manglende felt, `null` og ugyldig verdi. [API-skjemaet](https://api.bonnetid.no/?format=openapi) tillater tomme verdier. Avtal hvilke som har en faglig forklaring. For disse januartabellene forventes fem tider per dag. Håndter eventuell isha etter midnatt og sommertid eksplisitt i Europe/Oslo.
3. **Beskytt sist godkjente data.** I dag vinner siste rad per dato, også ved manglende felt, og nye datoer kan havne sist. Lag ny kandidat før publisering. Behold hele tidligere verifiserte dager ved svakere svar, med kilde og alder. Skill kildesuksess fra brukbar reserve. Beregn dekning fra de validerte dataene som faktisk vises. Vis hull, siste vellykkede henting og siste sammenhengende dato per sted i admin. Avtal publiseringsfrist og tidligere forhåndskontroll med IRN.
4. **Sikre utdeling.** Bruk samme kvalitetsstatus på skjerm og papir. Stopp automatisk utskrift ved feil eller uavklart dekning. Merk eventuelle godkjente delutskrifter med sted, periode og mangler. Utvid `PrayerTimeServiceTest`, `PrayerControllerTest` og `OtherExternalDataMonitoringTest` med årsskifte, skuddår, feil sted, manglende dag, duplikat, ugyldig tid, nullfelt, utløp, delvis svar, bedring og varsel. Sammenlign ark og skjerm for alle tre i isolert miljø.

**Hvis API-et fortsatt er tomt eller avviker.** Kontakt IRN straks med steds-ID, måned, tidspunkt, HTTP-status og antall rader. Be om bekreftelse på støttet endepunkt, stedskobling, publiseringsfrist og rett til utskrift og mellomlagring. Avklar manuelt kontrollert utskrift av IRNs egen kommunetabell med ansvarlig før utdeling. Ikke importer automatisk fra nettsiden. [Desembermålingen](undersokelse-bonnetider-2026-12.md) brukte tidligere Oslo-tider for Ilseng. [Korrigert sammenligning](bonnetider-kilder-og-reserve.md#sommer-og-vinter) viser asr 13:15 for Stange mot 12:59 med AlAdhan, et avvik på 16 minutter. Vurder Mihrab eller lokal beregning bare i en separat sammenligning mot godkjente IRN-data gjennom vinter, sommer og tidsskifter. Krev faglig godkjenning, avklart lisens og driftsansvar før metode- eller leverandørbytte.

## Skrivebeskyttede produksjonskontroller

Kjør blokkene i Bash på serveren fra den aktive releasen. Sti og bruker følger [driftsloggen](server-changes.md). Kontroller først at dokumentroten og PHP-FPM faktisk peker dit, og at CLI har samme miljø. Ingen blokk trenger innlimt nøkkel, rålogg eller visning av `.env`. Ikke bruk shell-sporing eller HTTP-debug. Del bare aggregerte resultater.

PHP-blokkene bruker autolaster, applikasjonsobjekt og konfigurasjon uten full oppstart av Laravel, HTTP-kjernen eller Artisan. Unngå `getMonth`, `refreshMonth`, sjekkjobber og sidebesøk i denne undersøkelsen. De kan endre cache og kontrollhistorikk. Selv `Cache::get` med fillager kan slette utløpte filer.

<a id="kontroll-a"></a>

### A. Installasjon, ruter, brukerskjema og driftsstatus

Git-søket viser bare filnavn og utelater regresjonstestene som nå omtaler den fjernede ruten. Ingen treff gir normalt returverdi 1. PHP leser konfigurasjon, ruteindikatorer og MySQL med en skrivebeskyttet transaksjon. Ved annen database, URL-oppsett eller tabellprefiks stopper databasekontrollen. Bruk i så fall de samme SELECT-spørringene via godkjent lesetilgang med riktig skjema.

```bash
cd /home/forge/innsatt.no/innnsattno || exit 1
sudo -u forge git rev-parse --short HEAD
sudo -u forge git grep -l -E 'auth:api|guest:api|TokenGuard|/api/user' -- app routes config resources public/js scripts
sudo -u forge /usr/bin/php -d display_errors=0 -d log_errors=0 <<'PHP'
<?php
ini_set('display_errors', '0');
ini_set('log_errors', '0');
set_exception_handler(function (Throwable $e) {
    echo "Stoppet uten å vise feildetaljer: ", get_class($e), PHP_EOL;
    exit(1);
});
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
if (!$app->configurationIsCached()) {
    Dotenv\Dotenv::create(Illuminate\Support\Env::getRepository(),
        $app->environmentPath(), $app->environmentFile())->safeLoad();
}
(new Illuminate\Foundation\Bootstrap\LoadConfiguration)->bootstrap($app);
echo 'PHP ', PHP_VERSION, ' Laravel ', $app->version(), PHP_EOL;
echo 'Composer ', Composer\InstalledVersions::getPrettyVersion('laravel/framework'), PHP_EOL;
$manifest = json_decode(file_get_contents('composer.json'), true);
echo 'Krav ', $manifest['require']['laravel/framework'] ?? 'ukjent', PHP_EOL;
foreach (json_decode(file_get_contents('composer.lock'), true)['packages'] as $p) {
    if ($p['name'] === 'laravel/framework') echo 'Lås ', $p['version'], PHP_EOL;
}
echo 'Kompilert konfigurasjon ', (int)$app->configurationIsCached(), PHP_EOL;
echo 'Stange aktiv for Ilseng ', (int)(
    (string)config('prisons.all.ilseng.prayer_location_id') === '199'
    && config('prisons.all.ilseng.features.prayer')
    && config('prisons.prayer_locations.199.prison') === 'ilseng'
    && config('prisons.prayer_locations.199.names') === ['stange']
    && config('prisons.prayer_locations.199.district_code') === 'NO3413'
    && config('prisons.prayer_locations.181') === null
), PHP_EOL;
echo 'Standard web ', (int)(config('auth.defaults.guard') === 'web'), PHP_EOL;
foreach (config('auth.guards', []) as $name => $guard) {
    if (($guard['driver'] ?? '') === 'token') {
        echo 'Token-guard ', $name, ' med users-provider ',
            (int)(($guard['provider'] ?? '') === 'users'), PHP_EOL;
    }
}
echo 'Ruter i cache ', (int)is_file($app->getCachedRoutesPath()), PHP_EOL;
$routes = is_file($app->getCachedRoutesPath()) ? $app->getCachedRoutesPath() : 'routes/api.php';
if (!is_readable($routes)) exit("Kan ikke lese rutene\n");
$data = file_get_contents($routes);
echo 'auth:api-treff ', substr_count($data, 'auth:api'),
    ' brukersti ', (int)str_contains($data, is_file($app->getCachedRoutesPath()) ? 'api/user' : '/user'), PHP_EOL;
$db = config('database.connections.'.config('database.default'));
if (($db['driver'] ?? '') !== 'mysql' || !empty($db['url']) || !empty($db['prefix'])) {
    exit("Kontroller databaseskjema manuelt med lesebruker\n");
}
$pdo = (new Illuminate\Database\Connectors\MySqlConnector)->connect($db);
$pdo->exec('START TRANSACTION READ ONLY');
try {
    $q = $pdo->query("SELECT COUNT(*) AS kolonner,
        COALESCE(SUM(column_name='api_token'),0) AS tokenkolonne
        FROM information_schema.columns
        WHERE table_schema=DATABASE() AND table_name='users'");
    $schema = $q->fetch(PDO::FETCH_ASSOC);
    echo json_encode($schema), PHP_EOL;
    if ($schema['kolonner']) {
        echo 'Har brukerrader ', $pdo->query('SELECT EXISTS(SELECT 1 FROM users)')->fetchColumn(), PHP_EOL;
    }
    $queries = [
        "SELECT coverage_key, usable, essential, failure_count, last_check_at,
          last_success_at, active_until,
          CASE WHEN last_error IS NULL THEN 'ingen'
               WHEN last_error LIKE 'Dato mangler%' THEN 'datohull'
               ELSE 'kontroller kilde' END AS feil
          FROM external_data_checks WHERE service='bonnetid-no'
          AND coverage_key REGEXP '^(146|199|153)-(2026-12|2027-01)-[0-9]{2}$'
          ORDER BY coverage_key",
        "SELECT i.last_notified_at, JSON_LENGTH(i.affected_keys) AS antall_lagret,
          (SELECT COUNT(*) FROM JSON_TABLE(i.affected_keys, '\$[*]'
              COLUMNS (k VARCHAR(190) PATH '\$')) AS keys_old
              WHERE keys_old.k LIKE '181-%') AS historiske_oslo
          FROM external_data_incidents i WHERE i.service='bonnetid-no'",
        "SELECT SUBSTRING_INDEX(coverage_key,'-',1) AS sted, COUNT(*) AS antall,
          MAX(last_check_at) AS siste_forsok, MAX(last_success_at) AS siste_suksess
          FROM external_data_checks WHERE service='bonnetid-no'
          AND coverage_key REGEXP '^(181|199)-'
          GROUP BY sted",
        "SELECT JSON_UNQUOTE(JSON_EXTRACT(diagnostics,'$.location_id')) AS sted,
          failure_kind, status, COUNT(*) AS antall, MAX(occurred_at) AS siste
          FROM external_data_source_events WHERE service='bonnetid-no'
          AND JSON_UNQUOTE(JSON_EXTRACT(diagnostics,'$.location_id')) IN ('146','199','153')
          AND JSON_UNQUOTE(JSON_EXTRACT(diagnostics,'$.year'))='2027'
          AND JSON_UNQUOTE(JSON_EXTRACT(diagnostics,'$.month'))='1'
          AND occurred_at >= NOW() - INTERVAL 7 DAY
          GROUP BY sted, failure_kind, status",
        "SELECT outcome, failure_kind, status, COUNT(*) AS antall,
          MAX(occurred_at) AS siste FROM external_data_source_events
          WHERE service='bonnetid-no' AND occurred_at >= NOW() - INTERVAL 7 DAY
          GROUP BY outcome, failure_kind, status"
    ];
    foreach ($queries as $i => $sql) {
        echo ['Dekning desember og januar','Lagret hendelse','Historisk Oslo og aktiv Stange','Januardiagnostikk siste sju dager','Kilde siste sju dager'][$i], PHP_EOL;
        foreach ($pdo->query($sql, PDO::FETCH_ASSOC) as $row) echo json_encode($row), PHP_EOL;
    }
} finally {
    $pdo->exec('ROLLBACK');
}
PHP
```

- **S1.** Sammenlign krav, lås, installert Composer-versjon og Laravel. `1` betyr ja. Teksttreff i rutecache eller kildefil er indikasjoner. Kontroller også aktiv `RouteServiceProvider`, Nginx-regler, eventuelle proxyer og bygglogg for særskilte rettelser. Fravær av treff eller null synlige kolonner må avklares mot release, tabellnavn og leserettigheter. Hvis både tokenkolonne og brukerrader finnes, prioriter avgrensning straks. Ingen brukerverdier trengs. Kjør per aktiv instans ved flere releaser.
- **F2.** Sammenhold `last_check_at`, `last_success_at`, `failure_count`, `usable` og `active_until` per dato med gjeldende tid og serverens tidssone. Hendelsen gjelder tjenesten samlet. Januardiagnostikk krever at hendelsen faktisk inneholder sted og periode. Kontroll av historiske 181-nøkler bruker MySQL 8 og skiller lagrede nøkler fra aktive. Siste kildeoppsummering inkluderer alle måneder og historiske steder. Ingen rader betyr manglende belegg. Ved gamle eller uteblitte forsøk, kontroller eksisterende scheduler- og driftslogger uten å starte nye jobber.

<a id="kontroll-b"></a>

### B. Er brukerbanen i bruk?

Kontroller rotasjon og faktisk loggsti mot [statistikkdokumentasjonen](admin-statistics.md). Kjør med lesetilgang. Ved annen sti eller navngivning, tilpass både `glob` og filfilteret. Velg om mulig 30–90 dager med eksisterende logger, inkludert eventuelle andre innganger. Blokken leser tilgjengelige filer og skriver bare aggregater. Den utelater adresser, spørringsstrenger, klientopplysninger og rålinjer.

```bash
sudo env LC_ALL=C python3 -B - <<'PY'
from pathlib import Path
from collections import Counter
from urllib.parse import urlsplit, unquote
from datetime import datetime
import re, gzip
counts, dates = Counter(), []
seen = parsed = failed = total = 0
for f in Path('/var/log/nginx').glob('innsatt.no-access.log*'):
    if not re.fullmatch(r'innsatt\.no-access\.log(?:\.\d+)?(?:\.gz)?', f.name):
        continue
    seen += 1
    try:
        with (gzip.open if f.suffix == '.gz' else open)(f, 'rt', errors='replace') as src:
            for line in src:
                total += 1
                m = re.search(r'\[(\d\d/\w+/\d{4}):[^]]+\] "([A-Z]+) (\S+) HTTP/[^"]+" (\d{3})', line)
                if not m: continue
                day, method, target, status = m.groups()
                try:
                    path = re.sub('/+', '/', unquote(urlsplit(target).path)).rstrip('/')
                    date = datetime.strptime(day,'%d/%b/%Y').date()
                except ValueError: continue
                parsed += 1
                if not dates: dates = [date,date]
                dates = [min(dates[0],date), max(dates[1],date)]
                if path in ('/api/user','/index.php/api/user'):
                    counts[method, status] += 1
    except (OSError, EOFError):
        failed += 1
print('filer, lesefeil, tolkede linjer, ytterdatoer', seen, failed, parsed, *dates)
print('linjer utenfor parseren', total - parsed)
print('metode og status', dict(counts))
PY
```

Kontroller antall filer, lesefeil, loggformat, hull og faktisk tidsrom før tolkning. En tom treffliste utelukker ikke sjeldne klienter. 2xx krever oppfølging med systemeier, også ved få treff. 3xx, 4xx og 5xx kan skyldes automatiske forsøk eller en klient som feiler. Ingen status alene bekrefter legitim bruk eller misbruk. Be systemeier bekrefte integrasjonsavtaler og klientbehov før permanent fjerning.

<a id="kontroll-c"></a>

### C. Januarcache og leverandørens autentiserte API

`CHECK_IRN=1` gjør inntil seks GET-kall til den konfigurerte leverandøren med eksisterende tilgang. Kallene kan telle mot leverandørens kvote. Sett `CHECK_IRN=0` for bare å lese cache. Skriptet godtar bare den dokumenterte HTTPS-adressen, følger ingen omdirigeringer og stanser videre API-kall ved 401, 403 eller 429. Det bruker rå fillesing eller Redis GET. Etter F2 leses den nye månedsoppføringen i tillegg til de tidligere nøklene. Gamle nøkler blir ikke oppdatert av den nye koden. Ingen fornying, sletting, lagring eller varsling.

```bash
cd /home/forge/innsatt.no/innnsattno || exit 1
sudo -u forge env CHECK_IRN=1 /usr/bin/php -d display_errors=0 -d log_errors=0 <<'PHP'
<?php
ini_set('display_errors', '0');
ini_set('log_errors', '0');
set_exception_handler(function (Throwable $e) {
    echo "Stoppet uten å vise feildetaljer: ", get_class($e), PHP_EOL;
    exit(1);
});
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
if (!$app->configurationIsCached()) {
    Dotenv\Dotenv::create(Illuminate\Support\Env::getRepository(),
        $app->environmentPath(), $app->environmentFile())->safeLoad();
}
(new Illuminate\Foundation\Bootstrap\LoadConfiguration)->bootstrap($app);
$refs = [
    'ringerike' => [146, 'Ringerike', '6c31359ed830281d1eda37f782bfa37ae5a82910b9c3f1de3c6c114ad4446bda'],
    'ilseng' => [199, 'Stange', '9641ba255524563fbb0a70d1421de8adf438cc8518b08eb291a5f26e23c6a4ed'],
    'kongsvinger' => [153, 'Kongsvinger', 'c5380812bd93594bc9e040cc29313993eb765a859551314ea5745a5ca3ce05cb'],
];
function checkMonth($rows, $ref) {
    if (!is_array($rows) || !array_is_list($rows)) return 'ugyldig liste';
    $dates = $lines = [];
    $bad = $dupes = $nulls = $invalid = $unknown = $conflicts = 0;
    foreach ($rows as $row) {
        $d = is_array($row) ? ($row['date'] ?? null) : null;
        if (!is_string($d) || !preg_match('/^(0[1-9]|[12][0-9]|3[01])-01-2027$/D', $d)) {
            $bad++;
            continue;
        }
        if (isset($dates[$d])) $dupes++;
        $dates[$d] = true;
        $tags = array_filter([$row['location'] ?? null, $row['kommune'] ?? null],
            fn($v) => is_string($v) && trim($v) !== '');
        if (!$tags) $unknown++;
        elseif (trim($row['kommune'] ?? '') !== '' ?
            trim($row['kommune']) !== $ref[1] : !in_array($ref[1], $tags, true)) $conflicts++;
        $parts = [substr($d, 0, 2)];
        foreach (['fajr','duhr','asr','maghrib','isha'] as $key) {
            $t = $row[$key] ?? null;
            if ($t === null || $t === '') $nulls++;
            elseif (!is_string($t) || !preg_match('/^([01]?[0-9]|2[0-3]):([0-5][0-9])(?::[0-5][0-9](?:\.[0-9]+)?)?$/D', $t, $m)) $invalid++;
            else $parts[] = sprintf('%02d:%s', (int)$m[1], $m[2]);
        }
        if (count($parts) === 6) $lines[$d] = implode('|', $parts);
    }
    $order = array_keys($dates);
    sort($order);
    ksort($lines);
    $missing = array_values(array_diff(range(1,31), array_map('intval', array_keys($dates))));
    $match = count($lines) === 31 && !$dupes && !$bad &&
        hash('sha256', implode("\n", $lines)) === $ref[2];
    return json_encode(['rader'=>count($rows), 'dager'=>count($dates), 'hull'=>$missing,
        'sortert'=>$order===array_keys($dates), 'feil_dato'=>$bad, 'duplikat'=>$dupes, 'mangler_tid'=>$nulls, 'ugyldig_tid'=>$invalid,
        'uten_sted'=>$unknown, 'uten_kommunetreff'=>$conflicts, 'lik_IRN_minutt'=>$match]);
}
function readCopy($store, $key, $app) {
    static $redis;
    if ($store['driver'] === 'file') {
        $h = sha1($key);
        $file = $store['path'].'/'.substr($h,0,2).'/'.substr($h,2,2).'/'.$h;
        if (!is_readable($file)) return 'mangler eller uleselig';
        $data = file_get_contents($file);
        if (!ctype_digit(substr($data,0,10))) return 'ukjent filformat';
        if ((int)substr($data,0,10) <= time()) return 'utløpt';
        $raw = substr($data,10);
    } elseif ($store['driver'] === 'redis') {
        $redis ??= (new Illuminate\Redis\RedisManager($app, config('database.redis.client'),
            config('database.redis')))->connection($store['connection']);
        $raw = $redis->get(($store['prefix'] ?? config('cache.prefix')).$key);
        if ($raw === false || $raw === null) return 'mangler';
    } else return 'lager må kontrolleres separat';
    if (is_array($raw)) return $raw;
    return is_string($raw) ? unserialize($raw, ['allowed_classes'=>false]) : null;
}
$token = config('services.prayer_times.api_token');
$base = 'https://api.bonnetid.no';
$call = getenv('CHECK_IRN') === '1' && is_string($token) && trim($token) !== '' &&
    rtrim((string)config('services.prayer_times.base_url'), '/') === $base.'/prayertimes';
$store = config('cache.stores.'.config('cache.default'));
echo 'Cache ', $store['driver'] ?? 'ukjent', PHP_EOL;
$client = new GuzzleHttp\Client(['allow_redirects'=>false, 'http_errors'=>false,
    'connect_timeout'=>3, 'timeout'=>10, 'verify'=>true]);
foreach ($refs as $slug => $ref) {
    [$id, $place] = $ref;
    echo "$slug $id\n";
    if ((string)config("prisons.all.$slug.prayer_location_id") !== (string)$id) {
        echo "Avvik i konfigurert ID, hopper over\n";
        continue;
    }
    try {
        $state = readCopy($store, "prayer-times.irn.$slug.$id.2027-01", $app);
        if (is_array($state)) {
            echo 'Måned ', checkMonth($state['days'] ?? null, $ref),
                ' godkjent ', (int)($state['approved'] ?? false),
                ' sist komplett ', isset($state['success']) ? gmdate('c', $state['success']) : 'ukjent',
                ' siste forsøk feilet ', (int)isset($state['error']), PHP_EOL;
        } else echo "Ny månedsoppføring mangler eller er uleselig\n";
    } catch (Throwable $e) { echo "Lesefeil for måned\n"; }
    foreach (['fresh','stale'] as $kind) {
        try {
            $rows = readCopy($store, "prayer-times.$kind.2027-01.location-$id", $app);
            echo $kind, ' ', is_string($rows) ? $rows : checkMonth($rows, $ref), PHP_EOL;
        } catch (Throwable $e) { echo "$kind lesefeil\n"; }
    }
    if (!$call) { echo "Ingen API-kall, sjekk CHECK_IRN, nøkkeltilgang, baseadresse eller tidligere stopp\n"; continue; }
    foreach (['sted'=>"/locations/$id/", 'måned'=>"/prayertimes/$id/2027/1/"] as $type=>$path) {
        try {
            $r = $client->get($base.$path, ['headers'=>['Accept'=>'application/json','api-token'=>$token]]);
            $code = $r->getStatusCode();
            echo "$type HTTP $code ";
            if ($code !== 200) {
                echo PHP_EOL;
                if (in_array($code, [401,403,429], true)) { $call = false; break; }
                continue;
            }
            $body = (string)$r->getBody();
            $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
            if ($type === 'måned' && !str_starts_with(ltrim($body), '[')) {
                echo "Forventet JSON-liste\n";
                continue;
            }
            if ($type === 'sted') {
                echo json_encode(['pk_ok'=>(string)($data['pk'] ?? '') === (string)$id,
                    'kommune_ok'=>($data['kommune'] ?? null) === $place,
                    'navn_lik_kommune'=>($data['name'] ?? null) === $place,
                    'stange_kode_ok'=>$id === 199 ? ($data['district_code'] ?? null) === 'NO3413' : null]), PHP_EOL;
            } else echo checkMonth($data, $ref), PHP_EOL;
        } catch (JsonException $e) { echo "Ugyldig JSON\n"; }
        catch (Throwable $e) { echo "Kall eller kontroll feilet\n"; }
    }
}
PHP
```

### Tolkning før utdeling

| Resultat per fengsel | Beslutning |
| --- | --- |
| Sted svarer 200, `pk_ok` og `kommune_ok` er sanne | For Ilseng skal også `navn_lik_kommune` og `stange_kode_ok` være sanne. Kontroller mot kommunetabellen. Stedsnavn kan avvike fra kommunenavn. Ved manglende kommune, annet navn eller avvikende sted i radene, få ID, navn og geografisk tilknytning bekreftet av IRN. En tekstsammenligning alene avgjør ikke geografien. |
| Måned svarer 200, 31 rader og dager, ingen hull, dato- eller tidsfeil, duplikater eller manglende tider | Kontroller også `sortert`, `lik_IRN_minutt` og stedsfeltene. Ved `uten_sted` eller `uten_kommunetreff` må tilknytningen avklares separat. Sammenlign API-et med den godkjente måneden i admin og cache. Bruk fresh og stale bare som historikk når ny oppføring finnes. Bekreft riktig fengsel, måned og rekkefølge på et prøveark i testmiljø før utdeling. |
| API komplett, men avvikende eller manglende cache | Vent på ordinær kontroll og les A og C på nytt. Ved vedvarende avvik undersøk scheduler, cachetilgang, nøkkel og feilkategori. Unngå manuell tømming. En manglende fresh med gyldig reserve er forskjellig fra manglende data i begge lag. |
| Tom liste, avvikende tider, delvis måned eller feil sted | Stans utdeling fra usikkert grunnlag for dette fengselet. Avklar med IRN. Et avvik kan også være en legitim rettelse av kalenderen etter 30. desember. |
| 401/403, 429, 5xx eller ugyldig svar | Kontroller henholdsvis tilgang, kvote/ventetid eller leverandørfeil. Ingen av disse svarene bekrefter manglende publisering. Unngå gjentatte manuelle forsøk. |

`lik_IRN_minutt` sammenligner SHA-256 av 31 datosorterte linjer på formen `DD|HH:MM|HH:MM|HH:MM|HH:MM|HH:MM` med LF mellom linjene og ingen avsluttende LF. Rekkefølgen er som i tabellen over. Referansene gjelder offentlige klokkeslett. Sekunder valideres, men utelates fra sammenligningen. Feltet sier ingenting om rekkefølgen i selve utskriften eller om stedsmetadata.

### Hva ble prøvd lokalt i den opprinnelige undersøkelsen?

A ga versjoner, ruteindikatorer og gyldige lesespørringer. Separat registrering av `routes/api.php` i en lokal Laravel-ruter med API-prefikset ga bare `api/user GET,HEAD api,auth:api`. B ble prøvd mot de fire lokale loggutdragene. C ble prøvd med lokalt fillager uten API-kall. En syntetisk komplett måned ga samsvar mot egen referanse. En endret måned ga to hull, fremmed dato, duplikat, sorteringsfeil, manglende tid, ugyldig klokkeslett, stedsavvik og avvist samsvar. Produksjonens konfigurasjon, Redis, autentiserte leverandørsvar og fysiske ark er ikke testet her. Ingen applikasjonstester som kan skrive cache eller database ble kjørt i oppfølgingen.
