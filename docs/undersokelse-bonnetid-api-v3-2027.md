# Undersøkelse av nytt Bønnetid-API

Undersøkt 1. januar 2027. Dette er et øyeblikksbilde, ikke en metodebeslutning eller en produksjonsendring. Prosjekteier opplyser at IRN har anbefalt endepunktet, bekreftet forhåndslagring av hele året og anbefalt regelmessig oppdatering. Sitat eller skriftlige vilkår er ikke kontrollert her. [Tidligere undersøkelser og godkjent midlertidig reserve](bonnetider-kilder-og-reserve.md) gjelder fortsatt.

## Tilgang, format og steder

GET `https://open-api.bonnetid.no/api/v3/bonnetid/{yyyy}/{metode}/{lokasjonskode}-{yyyymm}.json`, med `nord` eller `sor`, ga HTTP 200 uten `Api-Token`, Authorization eller annen innlogging for alle 72 undersøkte 2027-filer. Dette viser offentlig lesetilgang ved kontrollen, ikke et løfte om evig nøkkelfri tilgang, kvote, SLA eller bruksvilkår. Eksempel: [Ringerike, sør, juli](https://open-api.bonnetid.no/api/v3/bonnetid/2027/sor/NO3305-202707.json). Svar var JSON-liste med én rad per dato; juli-svaret hadde `Content-Type: application/json`, `ETag`, `Last-Modified` og `Cache-Control: max-age=600`. Betingede forespørsler og 304 er ikke testet.

Radene har `date` som `YYYY-MM-DD`, `district_code` som kommunekode, `kommune` som navn og `location` som **numerisk streng**, ikke navn. De fem bønnefeltene er `fajr`, `duhr`, `asr`, `maghrib`, `isha`, observert som `HH:MM`. For eksempel er `duhr` ikke `dhuhr`. Øvrige felt omfatter soloppgang, solnedgang, andre tider og beregningsverdier; noen høydefelt er `null`. Ingen tidssone følger med i hver rad; avklar med IRN at klokkeslettene alltid er lokale Europe/Oslo og hvordan tider etter midnatt skal forstås. Ikke trekk en generell skjemagaranti fra én årgang.

[Lokasjonsregisteret](https://open-api.bonnetid.no/api/v3/locations/location_t.json) returnerte et objekt med listen `location_t`. Der finnes følgende entydige koder og navn. Koordinatene er de samme som i prosjektets Mihrab-konfigurasjon. `prayer_method: 3` og `asr_method: "0"` finnes i registeret, men deres betydning og kobling til URL-metodene er ikke dokumentert her.

| Fengsel | Kommune | Kode | Tidligere ID | Bredde, lengde |
| --- | --- | --- | --- | --- |
| Ringerike | Ringerike | NO3305 | 146 | 60.327406, 10.021763 |
| Ilseng | Stange | NO3413 | 199 | 60.625323, 11.382748 |
| Kongsvinger | Kongsvinger | NO3401 | 153 | 60.189910, 12.216036 |

## Datadekning 2027

72 uavhengige GET: tre steder × to metoder × tolv måneder. Alle svarte 200 med liste; hver av de seks steds-/metodeseriene hadde følgende antall rader og unike forventede datoer. Alle 2 190 rader hadde riktig kommunekode og alle 10 950 bønneverdier var strenger innenfor `00:00`–`23:59`. Kontrollene fastslår format og dekning, ikke faglig riktighet. De gir heller ingen garanti for fremtidig publisering eller senere rettelser.

| Måned | Jan | Feb | Mar | Apr | Mai | Jun | Jul | Aug | Sep | Okt | Nov | Des |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| Rader/unike datoer per sted og metode | 31 | 28 | 31 | 30 | 31 | 30 | 31 | 31 | 30 | 31 | 30 | 31 |

Kontrollen krevde forventede datoer uten duplikater, men validerte ikke alle øvrige metadata eller innholdets faglige plausibilitet. Et helt år for én metode og alle tre steder er 36 månedsfiler, 1 095 stedsdatoer og 5 475 bønnetider.

## Nord mot sør

Tabellen viser nord og sør 15. juli 2027, i rekkefølgen fajr, duhr, asr, maghrib og isha. Sammenligningen bruker samme dato og felt, uten å anta at forskjellen uttrykker en faglig feil.

| Kommune | Nord | Sør |
| --- | --- | --- |
| Ringerike | 05:22 13:35 16:45 20:10 21:28 | 03:20 13:35 18:01 22:36 23:16 |
| Stange | 05:17 13:30 16:40 20:04 21:23 | 03:12 13:30 17:56 22:33 23:13 |
| Kongsvinger | 05:13 13:27 16:36 20:01 21:20 | 03:12 13:27 17:52 22:26 23:06 |

I juni og juli avviker fajr, asr, maghrib og isha alle dager for alle tre; duhr er lik. Største absolutte forskjell i juni per sted er henholdsvis 167, 171 og 165 minutter, alle for maghrib. I august er alle fajr- og asr-dager ulike, maghrib avviker 11, 12 og 11 dager, og isha 30, 31 og 31 dager. I januar er asr ulik 30 av 31 dager per sted og i desember 31 av 31; øvrige fire tider er like i disse månedene. Minuttavvik er beregnet som korteste differanse modulo 24 timer; det er ikke en tolkning av hvilken kalenderdag en nattbønn tilhører.

## Sammenligning med tidligere referanser

For 15. juli og 15. desember 2026 gir nye `sor`-filer eksakt samsvar med alle 30 tidligere dokumenterte offentlige IRN-tider for tre steder, inkludert de fem tidene fra det autentiserte gamle API-et for Stange 15. desember. Se [referansetabellen og begrensningene](bonnetider-kilder-og-reserve.md#sommer-og-vinter) og [Stange-kontrollen](bonnetider-kilder-og-reserve.md#korrigering-for-ilseng). Tilsvarende seks `nord`-filer for 2026 svarte 404; de kan derfor ikke sammenlignes direkte for disse datoene.

For 1., 15. og 31. januar 2027 stemmer `sor` med alle 45 publiserte minutter i [tidligere kalenderstikkprøver](oppfolging-s1-f2-2026-12-30.md#hva-er-publisert). `nord` avviker på asr for alle ni stedsdatoene. Dette er sterke indikasjoner på at `sor` best viderefører disse referansene, men januarreferansen er offentlig kalender, ikke gammelt API, som var tomt. Vi har ikke sammenlignet alle 465 januartider eller den private årsreserven med nye API-data her. Ikke kall dette en full årsverifikasjon eller faglig godkjenning. Be IRN forklare metodene og bekrefte hvilken som gjelder for hvert fengsel og for eksisterende distribusjon før noen konfigurasjon endres.

## Forslag til implementering, ikke utført

1. **Konfigurasjon og adapter.** Utvid `config/prisons.php` med eksplisitt kode og senere faglig godkjent metode per fengsel; behold koblingen til 146/199/153 for eksisterende cache og historikk. Oppdater `prisons:validate`, `PrayerMonth`, reservekoblingen og alle kallere som forutsetter heltalls-ID. Ingen implisitt nord/sør-standard eller stedsfallback. Lag en separat v3-adapter i servicelaget med begrenset HTTP-timeout og retry bare ved forbindelsesfeil/5xx. Normaliser `YYYY-MM-DD` til eksisterende `DD-MM-YYYY`, `location` som ID til riktig intern representasjon og bevar `duhr`. Eksisterende `checkLocation` tolker ellers `location` som navn og avviser svaret. Valider kode og kommune mot konfigurasjonen; avklar om numerisk ID i v3 er stabil før den brukes som autoritativ identitet.
2. **Varig lager.** Bruk database med unike nøkler for fengsel, kode, metode, år og måned, versjonerte hele månedssett og en atomisk aktivpeker. Lagre normaliserte dager, kildereferanse, hentetid, siste vellykkede kontroll, innholdshash, eventuell ETag/Last-Modified, godkjenningsstatus og avvikshistorikk. Ta sikkerhetskopi og prøv gjenoppretting. `Cache::forever` er ikke i seg selv varig backup. Sikre lås per komplett identitet og transaksjoner mot samtidige jobber. Ikke bland metoder, steder eller delvise måneder.
3. **Valider før bytte.** Krev HTTP-suksess, gyldig JSON-liste, eksakt alle kalenderdatoer én gang, riktig sted og fem gyldige tider for hver dato. Avvis feil, null og hull for et utskriftsklart sett. Lagre kandidat separat og bytt først når hele måneden er validert; behold forrige godkjente versjon ved feil, timeout, tomt, delvis eller feil sted. Avklar unntak med IRN fremfor å gjette på tidsrekkefølge eller midnattsregler. Sammenlign endringer per dato og bønn; verifiser hvordan legitime IRN-rettelser godkjennes og publiseres, inkludert tidligere utdelte ark. En gyldig syntaks alene er ikke faglig godkjenning.
4. **Daglig oppdatering.** En schedulerjobb henter årets 36 filer for valgt metode, med begrenset parallellitet, låser, tidsgrenser og fornuftig retry. Kontroller neste år når det er publisert, etter avtale med IRN, uten å slette gjeldende år. Bruk eventuelt ETag/Last-Modified bare etter test og med sikker fallback; 304 krever at komplett lokal versjon allerede finnes. Spesifiser Europe/Oslo for dagsgrenser. La sidevisning og alle utskrifter lese samme lokale godkjente datasett uten kildekall. Månedsvis atomisitet tillater en korrigert måned uten å sette resten av året i fare.
5. **Drift.** Utvid `external-data:check-others`, `ExternalDataMonitor`, adminstatus og `ExternalDataFailureNotifier`: siste forsøk, siste vellykkede kildekontroll, lagret versjon, dekning, alder, metode, korrigeringer og feil per fengsel/måned; lokalt brukbar reserve må ikke skjule kildefeil. Skill gjentatte mangler og autentiserings-/HTTP-/schemafeil. Bruk eksisterende cooldown, uten hemmeligheter eller rå payload i varsler. Overvåk scheduler, sikkerhetskopi og neste års dekning. Fastslå kallgrenser med IRN.
6. **Skjerm, utskrift og overgang.** `PrayerController`, `PrayerTimeService`, `PrayerReserve`, adminvisning og `resources/views/prayer/*` må dele samme status, kilde og komplette månedssett. Behold fengsel, måned, retur etter utskrift og sperre for ufullstendige samleutskrifter. Last først v3 som kandidater ved siden av eksisterende IRN-cache og Mihrab-filer/markører; sammenlign hvert minutt per sted og måned, dokumenter differanser og la ansvarlig vurdere dem. Dagens kode sperrer begge kilder ved avvik; definer uttrykkelig hvordan en godkjent IRN-korreksjon erstatter en eldre reserve uten å omgå sperren. Aktiver først etter metode- og rettighetsavklaring, fullstendig validering, backup og test av tilbakerulling. Behold tidligere godkjente data og markører under overgang; slett ingenting automatisk. Januarreservens separate utløp 1. februar og årsreservens utløp 1. januar 2028 må respekteres.

### Akseptansetester før eventuell leveranse

- Test alle tre stedskoblinger, feil kommune/kode/ID, `location` som numerisk streng, ISO-dato, feltmapping, ugyldig JSON, 4xx/5xx/timeout, duplikat, feil måned, manglende dag/felt, ugyldig klokke, skuddår og begge klokkeomstillinger. Bruk syntetiske fixtures og test 304 både med og uten gyldig lokal versjon.
- Test 36 måneders innlasting, oppdatering med og uten endringer, ufullstendig respons, parallelle jobber, atomisk bytte, sikkerhetskopi/gjenoppretting, metodeisolasjon og bevaring av siste godkjente versjon. En feil i én måned skal ikke skade andre.
- Sammenlign eksisterende godkjent måneds- og årsreserve på alle fem minutter per dag mot v3-kandidater, med separat rapport over mangler og avvik. Test faglig godkjent korreksjon, sperre ved uavklart avvik, tilbakeføring og reservens utløpsgrenser.
- Test side, enkeltutskrift og valgt/hel årsutskrift mot samme lagrede versjon, kilde og fengsel; ugyldig måned stopper relevant utskrift og bevarer retur. Kontroller admin, varsel/cooldown, gjenoppretting, daglig scheduler og neste år uten ekte produksjonskall. Hvis en fremtidig implementering innfører datostyrt synlig kildeendring, registrer den etter `docs/planned-site-changes.md` og test oversikt og grenser.

Åpne avklaringer med IRN: metode per kommune, definisjoner, tidssone og midnatt, datalisens for offentlig visning og papirutdeling, kildeangivelse, lagringstid og sikkerhetskopi, rettelser/tilbaketrekking, kvoter, publiseringshorisont og kontakt ved avvik. Bekreftet forhåndslagring alene avgjør ikke alle disse forholdene.
