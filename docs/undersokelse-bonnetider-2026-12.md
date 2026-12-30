# Undersøkelse av bønnetider ved årsskiftet 2026–2027

Undersøkt 26. desember 2026, med påfølgende resultater fra produksjonsserveren samme dag. Dette er en undersøkelse, ikke en endring av kilde, metode eller varsling. Observasjonene er øyeblikksbilder.

## Oppfølging 30. desember 2026

[Den nye kontrollen](oppfolging-s1-f2-2026-12-30.md) fant 31 januardager med fem bønnetider per dag i IRNs offentlige kalender for Ringerike, Stange (Ilseng) og Kongsvinger. Kalenderen bruker en annen tjeneste enn applikasjonen. [Produksjonskontroll C 30. desember](oppfolging-s1-f2-2026-12-30.md#produksjonsresultater-30-desember-2026) bekreftet fortsatt tomme januarlister og manglende lesbar januarcache alle tre steder. Kontrollen bekreftet at ID 181 fantes, men kommunen avvek fra Stange.

## F2b etter produksjonsdeployen

[Prosjekteiers oppslag](bonnetider-kilder-og-reserve.md#korrigering-for-ilseng) bekreftet at 181 er Oslo (NO0301) og 199 er Stange (NO3413). Historiske målinger for «Ilseng (181)» nedenfor gjelder derfor Oslo. Riktig desemberoppslag for 199 ga 31 komplette dager og samsvar med Stange på alle fem tider 15. desember. Januaroppslaget for 199 ga fortsatt HTTP 200 og tom liste. [Utkastet til IRN](bonnetider-kilder-og-reserve.md#utkast-til-henvendelse-til-irn) gjelder nå januarpublisering.

[Validering, cache og overvåking](automatic-data-status.md) ble innført etter undersøkelsen. Byttet til 199 ble deployet med `fa65fea` og bekreftet i aktiv konfigurasjon. Etter deploy til `aaefc61` ble [januarreserven aktivert for alle tre fengsler](server-changes.md#produksjon-2026-12-30). Resten av dokumentet beskriver situasjonen 26. desember.

## Konklusjon og konsekvens 26. desember

Januar 2027 var utilgjengelig på de offentlige bønnetidssidene for alle tre fengslene: hver side viste «Bønnetider kunne ikke hentes akkurat nå» og ingen januardatoer. Desembersidene svarte HTTP 200 og inneholdt 31 datoer og fem klokkeslett per dato for hvert fengsel. Dette bekrefter visning, ikke at alle tidene er riktige, eller at dataene kom direkte fra kilden fremfor cache. Når januar blir inneværende måned, vil mangel på januarcache innebære at også dagens bønnetider og utskrift mangler. Manglende tilgang til neste måned rammer allerede planlegging og utskrift.

**Produksjonskontrollen bekrefter at API-autentiseringen fungerer og at leverandøren returnerer tomme lister for januar 2027 for alle tre steds-ID-er. Årsaken til de tomme listene er ikke bekreftet.** Manglende publisering er en mulig forklaring, men kan ikke fastslås uten bekreftelse fra leverandøren. 84 feilkontroller er antall kontroller per dato, ikke nødvendigvis 84 separate hendelser eller e-poster. «Siste vellykkede kildehenting: ukjent» gjelder den aktuelle dekningsraden, ikke nødvendigvis hele måneden eller tjenesten.

## Produksjonskontroll 26. desember 2026

Alle seks autentiserte API-kall fra produksjonsserveren returnerte HTTP 200. Følgende resultater er rapportert fra kontrollen:

| Fengsel og steds-ID | Desember 2026 | Januar 2027 |
|---|---|---|
| Ringerike (146) | Alle 31 datoer, fem utfylte bønnefelt per dato | Tom liste |
| Ilseng (181) | Alle 31 datoer, fem utfylte bønnefelt per dato | Tom liste |
| Kongsvinger (153) | Alle 31 datoer, fem utfylte bønnefelt per dato | Tom liste |

Både fresh- og stale-cache inneholdt komplette desemberdata for alle tre. Det fantes ingen cacheoppføringer for januar, og overvåkingsdatabasen bekreftet den manglende datadekningen. HTTP 200 og de komplette desemberresultatene bekrefter at autentisering og tilgang fungerte ved kontrollen. En tom liste er gyldig JSON, men avvises av den eksisterende tjenesten som manglende bønnetider. Kontrollen fastslår ikke hvorfor leverandøren returnerer tomme lister, eller om og når januar blir publisert.

De tidligere, uautentiserte kallene fra undersøkelsesmiljøet returnerte HTTP 403 fordi token manglet der; disse svarene beskriver ikke produksjonens tilgang. Vi avventer foreløpig publisering og vurderer kontakt med leverandøren 28. desember dersom situasjonen fortsatt er uavklart.

## Eksisterende løsning

- `config/prisons.php` kobler 146 til Ringerike fengsel, 181 til Ilseng fengsel og 153 til Kongsvinger fengsel. Dette er applikasjonens kobling; leverandørens egne geografiske navn og koordinater er ikke verifisert i denne undersøkelsen.
- `PrayerController` bruker URL-ens fengsel og Europe/Oslo, tillater forrige, gjeldende og neste måned og bruker samme tjeneste for side og utskrift. Ugyldig periode omdirigeres til gjeldende måned. Tomt resultat gir en synlig feilmelding.
- `PrayerTimeService` henter `/{id}/{år}/{måned}/` fra Bønnetid med `Api-Token`, tre sekunders tilkoblingstid og ti sekunders total tidsgrense, med maksimalt to forsøk på forbindelsesfeil eller 5xx. Tom liste, ugyldig JSON, datoformat annet enn `dd-mm-yyyy` og ugyldige tidsstrenger avvises. Manglende eller null bønnefelt godtas og vises som tomme celler. Datoenes tilhørighet til forespurt måned, fullstendighet og klokkens faktiske verdiområde valideres ikke fullt ut.
- Fresh cache er seks timer; `Cache::forever` lagrer siste aksepterte data per ID og måned. En delvis respons flettes med gammel cache per dato. Ved feil returneres samme måneds og steds stale-cache, ellers tom liste. Cache-backendens egen eviksjon eller tømming kan likevel fjerne «forever»-data. Konstanten for sju dagers stale-TTL brukes ikke. Det er ingen alternativ kilde. Låsen gjelder `refreshMonth`, ikke alle samtidige sideforespørsler.
- Scheduler kjører `external-data:check-others` hvert femte minutt. Den sjekker gjeldende måned og fra sju dager før månedsskiftet også neste måned. 25. desember er dermed forventet første dag for kontroll av 1. januar; klokkeslettets tidssone må kontrolleres mot lagrede tidsstempler. Ved feil er oppdateringsintervallet normalt 15 minutter, fem minutter når dagens nødvendige data mangler; ellers 60 minutter. En månedshenting oppdaterer dekningsrader for i dag og de neste sju dagene samt tidligere varslede datoer.
- `ExternalDataMonitor` holder feilantall, første feil og siste suksess per tjeneste og dato. Manglende dekning er kritisk etter eksisterende antalls- og varighetskrav, med egne krav for dagens nødvendige data. Brukbar dato-korrekt cache hindrer kritisk tilgjengelighetsvarsel, men kildefeil registreres fortsatt. Hendelser grupperes per tjeneste og påminnes normalt daglig. Kontrollen 30. desember viser at `ExternalDataFailureNotifier` logger og lagrer kildehendelser. E-post om kritiske hendelser håndteres av `external-data:evaluate` og `ExternalDataMonitor`.
- Samme mønster kan oppstå hvert månedsskifte og årsskifte. Første sjekk av ny måned skjer ikke nødvendigvis før sju dager gjenstår, og en feil som oppstår når det ikke finnes lagret data har ingen reserve. En tilsynelatende gyldig, men ufullstendig eller feil datert respons kan lagres som fresh og gi feil dekning. En vellykket respons for én lokasjon må heller ikke tolkes som at alle lokasjoner er friske.

## Faktisk sammenligning

Offentlig side 15. desember 2026 sammenlignet med AlAdhan samme dato. Rekkefølge er fajr / dhuhr / asr / maghrib / isha, lokal klokketid. AlAdhan ble kalt med prosjektets standard **værkoordinater for fengslene**, `method=3` (Muslim World League), `school=0`, `latitudeAdjustmentMethod=1` og `timezonestring=Europe/Oslo`. Disse koordinatene er ikke dokumentert som identiske med IRNs koordinater for steds-ID-ene. Tallene illustrerer forskjeller, ikke hvilken metode som er religiøst riktig.

| Fengsel | Innsatt.no 15.12.2026 | AlAdhan 15.12.2026 | AlAdhan 15.07.2026 |
|---|---|---|---|
| Ringerike | 06:49 / 12:20 / 13:23 / 15:14 / 17:32 | 06:31 / 12:15 / 13:08 / 15:12 / 17:50 | 01:26 / 13:26 / 18:01 / 22:28 / 01:25 |
| Ilseng | 06:45 / 12:17 / 13:23 / 15:15 / 17:30 | 06:28 / 12:10 / 12:59 / 15:00 / 17:43 | 01:21 / 13:21 / 17:58 / 22:30 / 01:21 |
| Kongsvinger | 06:40 / 12:11 / 13:16 / 15:07 / 17:23 | 06:24 / 12:07 / 13:00 / 15:03 / 17:42 | 01:18 / 13:18 / 17:54 / 22:21 / 01:18 |

Isha etter midnatt må håndteres med riktig dato, ikke sorteres blindt som en tidligere bønn. Historiske julisider var utenfor sidens tillatte periode og autentisert IRN-grunnlag var utilgjengelig; derfor finnes ingen verifisert sommersammenligning mot eksisterende data. Teste både dato og UTC-offset rundt sommer- og vintertid før en eventuell integrasjon.

## Alternative kilder

| Alternativ | Vurdering |
|---|---|
| [IRN/Bønnetid](https://bonnetid.no/) | Nåværende norske kilde med lokasjoner og API-nøkkel; [IRNs erklæring](https://irn.no/wp-content/uploads/2022/08/Felles-Bonnetid_Erklaering.pdf) omtaler samarbeid med ICC og Rabita og API for hele landet. Norske høybreddebeslutninger er relevante. Best kontinuitet som primærkilde dersom tilgang og publisering avklares. Kontraktsvilkår, SLA, publiseringshorisont, lokasjonskoordinater og cachetillatelse må bekreftes. |
| [ICC](https://islamic.no/bonnetider) og [WIM](https://wim.no/) | Moskeer er relevante faglige referanser, men ICC oppgir selv Bønnetid/IRN for Oslo og er dermed ingen uavhengig teknisk reserve. Moskeenes fellestider kan avvike fra bønnens starttid; Oslo er heller ikke en presis erstatning for de tre fengslene. Maskinell tilgang, historikk, lokale tider og vilkår må avklares. |
| [Masjid.no](https://masjid.no/kommune/ringerike) | Viser norske kommunetabeller og lokal tid; Ringerike finnes. Kildeuavhengighet, metode, sommertid, dekning for alle tre, API og bruksvilkår er ikke tilstrekkelig verifisert. Nettsideskraping er skjør og er ikke anbefalt som automatisk reserve uten avtale og validering. |
| [AlAdhan API](https://aladhan.com/prayer-times-api) | Koordinatbasert dag/måned/år, eksplisitt tidssone, metoder, skole og tre høybreddejusteringer; lett å mellomlagre. [Vilkårene](https://aladhan.com/credits-and-terms) sier gratis uten konto og uten garanti. Driftsnivå og konkrete grenser bør avtales/avklares. Vintermålingene viser betydelige forskjeller; standardmetoden kan ikke automatisk antas å samsvare med IRN, særlig om sommeren. Egnet til kontroll eller mulig reserve først etter faglig godkjenning og egne målinger. |
| [Mihrab Methods](https://mihrabhq.github.io/mihrab-methods/norway-prayer-times/) / [åpent API](https://github.com/MihrabHQ/mihrab-methods/blob/main/docs/prayer-time-api.md) | Uavhengig implementasjon som oppgir å tilnærme IRNs metode, med norske høybredderegler og årstidsavhengig asr. [Egen rapport](https://mihrabhq.github.io/mihrab-methods/verification/) hevder sammenligning mot 2026–2027-tabeller, men er leverandørens egen validering og beviser ikke at dagens IRN-API publiserer januar 2027. API-forsøk her fikk HTTP 403 / 1010, så tjenesten er ikke bekreftet tilgjengelig fra dette miljøet. Åpen kildekode gir mulig lokal beregning; undersøk lisens, vedlikehold, drift og geografisk/metodisk samsvar selv. Ingen automatisk reserve før godkjenning. |
| [Adhan-bibliotekene](https://github.com/batoulapps/Adhan) og [AlAdhans PHP-bibliotek](https://packagist.org/packages/islamic-network/prayer-times) | Lokal astronomisk beregning kan gi lang horisont uten nettverksavhengighet. Velg og versjonslås bibliotek, undersøk lisens og vedlikehold, lagre koordinater, metode, høybredde- og asr-regler og bruk Europe/Oslo med oppdaterte tidssonedata. Generiske metoder er ikke automatisk IRNs metode; nødvendig avvikstesting og religiøs avklaring gjenstår. Ingen ekstra API-kostnad, men drift og oppdatering er eget ansvar. |

## Anbefaling og foreslåtte tester

Behold IRN som primærkilde inntil årsaken er fastslått. Sikre gyldige, datospesifikke resultater over en avklart lengre horisont, med kilde, hentetidspunkt, metode og lokasjonsidentitet. Opprett separat dekningsoversikt for kommende datoer; ikke slett sist verifiserte verdier ved tomme, delvise eller feilaktige svar. Valider riktig måned, unike datoer, tidsverdiområde og manglende felt før oppdatering; definer uttrykkelig hva som regnes som brukbar dekning. Kontroller dato og eventuell bønn etter midnatt. Kontroller om leverandørens vilkår tillater lagring før implementering.

Skill bekreftet fremtidig upublisert data fra teknisk feil bare dersom leverandøren gir et pålitelig signal eller en dokumentert publiseringsfrist. Vis operatør dekningshorisont, årsakskategori, siste faktiske kildesuksess per lokasjon/periode, siste forsøk og om cache er i bruk. Behold synlige tekniske feil og eksisterende kritikalitet for tilgjengelighet; grupper gjentatte kontroller og unngå doble varsler uten å skjule feilen. Vurder særskilt eskalering når manglende dato nærmer seg, og test varsling sammen med eksisterende notifier og monitor.

Undersøk Mihrab lokalt som mulig reserve etter en dokumentert måleserie mot autentiserte IRN-data for alle tre stedene, sommer og vinter, sommertidsskifter og høye breddegrader. Avklar akseptable avvik og metode med IRN/relevante moskeer og ansvarlig produkteier. Ikke aktiver beregnet reserve automatisk før dette er godkjent; merk alltid kilde og metode.

Ved implementering bør regresjonstester dekke årsskifte og sju-dagersgrense, alle tre steds-ID-er, 200 med komplett/tom/delvis/feil datert payload, 401/403/404/5xx, timeout og ugyldig JSON, intakt stale-cache ved feil og delvise svar, isolering mellom sted/måned/kilde, nullfelt, sommertid og tider etter midnatt, faktisk siste suksess, feilantall og gruppert varsling samt identisk datagrunnlag for side og utskrift. Verifiser at kildefeil fortsatt vises når brukbar cache finnes, og at ingen falsk gjenoppretting meldes for andre datoer eller steder.
