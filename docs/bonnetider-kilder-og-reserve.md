# Bønnetider, stedsavklaring og reserve for 2027

Undersøkelse 30. desember 2026. Se [produksjonskontrollene](oppfolging-s1-f2-2026-12-30.md#produksjonsresultater-30-desember-2026) og [metodebeskrivelsen fra desember](undersokelse-bonnetider-2026-12.md#faktisk-sammenligning).

**Oppfølging 1. januar 2027:** IRN har anbefalt et nytt API og bekreftet at hele året kan forhåndslagres. [Undersøkelse av v3, årsdekning og metodeforskjeller](undersokelse-bonnetid-api-v3-2027.md) dokumenterer funn og åpne avklaringer. Historiske formuleringer nedenfor om at svar avventes gjelder situasjonen da de ble skrevet. Ingen ny metode er valgt.

## Beslutning før utdeling

**Ilseng bruker Stange, ID 199 (NO3413).** Prosjekteier bekreftet byttet fra Oslo (181) i aktiv produksjonskonfigurasjon etter deploy til `fa65fea`. Ta tidligere Oslo-ark ut av bruk. [Ordinær desemberhenting for 199](server-changes.md#etterkontroll-av-f2b) og kontroll av desemberarket for Ilseng gjenstår. Januar manglet i siste autentiserte API-kontroll, også for 199. Alle tre fengslene har nå en [aktiv lokal januarreserve](#kontrollert-lokal-januarreserve).

| Tjeneste | Hva er bekreftet | Hva gjenstår |
| --- | --- | --- |
| [Bønnetid/Zebra v1](https://api.bonnetid.no/) | Dokumenterte GET-endepunkter for sted og måned med numerisk ID. På produksjonsserveren svarte tjenesten 200 med tom liste for januar både 26. og 30. desember. | Er tjenesten fortsatt støttet, og når blir januar tilgjengelig for denne tilgangen? |
| [Offentlig IRN-kalender](https://bonnetid.no/) | Nettleseren bruker `disp-api.bonnetider.eu` og kommunevalg som NO3413. Ved ny kontroll ga alle tre januartabeller samme 31 datoer og samme 155 klokkeslett per kommune som i referansegrunnlaget for kontroll C. | Ingen offentlig integrasjonsavtale, dokumentert alternativt API for tredjepart eller garanti for samme publiseringsløp funnet i de undersøkte kildene. At kalenderen kan vises og lastes ned gir ikke tilstrekkelig grunnlag for automatisk innhenting. |

[IRNs erklæring om felles bønnetider](https://irn.no/kontrakt/) omtaler API-nøkler og lisens for moskeer som har sluttet seg til avtalen. Den avklarer ikke vilkårene for Innsatt.no. MIT-henvisningen i API-dokumentasjonen avklarer heller ikke alene retten til videreformidling av tabellene. Finn eventuell eksisterende avtale og be IRN bekrefte tillatt bruk på offentlig web, papir til innsatte, varighet på lokal reserve, kildeangivelse, korreksjoner, forespørselsgrenser og manuell import.

## Korrigering for Ilseng

[Kriminalomsorgen](https://www.kriminalomsorgen.no/fengsel/innlandet-kriminalomsorgen-innlandet-avd-lavere-sikkerhet-ilseng) plasserer fengselet i Stange. Ved ny kontroll ble både valgt kommunekode og datolinjen i IRNs nettlesertabell kontrollert. **Det tidligere utsagnet om samsvar for alle 15 tidene 15. desember var feil.** Ringerike og Kongsvinger stemte. De fem tidene for Ilseng på Innsatt.no sammenfalt med Oslo (NO0301). Ingen av de fem stemte med Stange (NO3413).

| Referanse 15.12.2026 | Fajr | Dhuhr | Asr | Maghrib | Isha |
| --- | --- | --- | --- | --- | --- |
| Innsatt.no Ilseng og offentlig IRN Oslo | 06:45 | 12:17 | 13:23 | 15:15 | 17:30 |
| Offentlig IRN Stange | 06:44 | 12:14 | 13:15 | 15:06 | 17:25 |

**Bekreftet av prosjekteier etter første deploy til `bc60ef6`.** Det autentiserte oppslaget mot `/locations/` returnerte 359 steder uten neste side. Søk etter Ilseng, Stange og NO3413 ga ett entydig treff. Tabellen viser både den tidligere feilkoblingen og den godkjente erstatningen.

| Bruk | pk | name | kommune | district_code |
| --- | --- | --- | --- | --- |
| Historisk feilkobling | 181 | Oslo | Oslo | NO0301 |
| Godkjent sted for Ilseng | 199 | Stange | Stange | NO3413 |

- `/prayertimes/199/2026/12/` svarte HTTP 200 med 31 rader, 31 datoer og fem gyldige klokkeslett hver dag. Alle fem tidene 15. desember stemte med Stange-raden over. Det er denne datoen som er sammenlignet direkte med den offentlige tabellen.
- `/prayertimes/199/2027/1/` svarte HTTP 200 med `[]`. Et nytt stedsvalg løser ikke dette leverandøravviket. [Kontroll C](oppfolging-s1-f2-2026-12-30.md#kontroll-c) sammenligner januar mot den allerede kontrollerte Stange-tabellen ved senere publisering.

## Sommer og vinter

Nedenfor står IRNs offentlige tider på nytt kontrollert i kalenderen, i samme rekkefølge som over. Siste to kolonner viser **AlAdhan minus IRN i minutter**, med prosjektets værkoordinater og metode 3 fra desemberundersøkelsen. Isha etter midnatt er regnet på neste dag. Sammenligningen er en stikkprøve. Stange er referanse for Ilseng. En full autentisert årsserie for 199 er ikke kontrollert.

| Kommune | IRN 15.12.2026 | IRN 15.07.2026 | Avvik desember | Avvik juli |
| --- | --- | --- | --- | --- |
| Ringerike | 06:49 12:20 13:23 15:14 17:32 | 03:20 13:35 18:01 22:35 23:15 | −18 −5 −15 −2 +18 | −114 −9 0 −7 +130 |
| Stange | 06:44 12:14 13:15 15:06 17:25 | 03:12 13:30 17:56 22:33 23:13 | −16 −4 −16 −6 +18 | −111 −9 +2 −3 +128 |
| Kongsvinger | 06:40 12:11 13:16 15:07 17:23 | 03:13 13:27 17:52 22:25 23:05 | −16 −4 −16 −4 +19 | −115 −9 +2 −4 +133 |

[AlAdhan](https://aladhan.com/prayer-times-api) med disse parameterne er uegnet som direkte reserve. Avvikene kan påvirkes av både koordinater og metode. [Mihrab](https://mihrabhq.github.io/mihrab-methods/norway-prayer-times/) beskriver en norsk metode. [Egen verifikasjon](https://mihrabhq.github.io/mihrab-methods/verification/) erstatter ikke kontroll mot godkjente tider for våre steder. En lokal beregning med eksempelvis [Adhan](https://github.com/batoulapps/Adhan) krever også valg av høybredderegler, asr, koordinater og tidssone. Mihrab er senere testet lokalt som beskrevet nedenfor. Faglig godkjenning gjenstår. Før eventuell utvidelse, avtal referanse og toleranse med fagansvarlig og IRN. Mål per bønn og dato over et helt år, inkludert begge klokkeomstillinger, skuddår og midnatt. Registrer mangler, største avvik, versjon og rettigheter.

## Kontrollert lokal januarreserve

**Prosjekteier besluttet 30. desember 2026 å bruke Mihrab Methods som midlertidig reserve for januar 2027 mens svar fra IRN avventes.** Den [lokale undersøkelsen](undersokelse-mihrab-methods-2026-12-30.md) viste eksakt samsvar med IRNs offentlige kalender for 155 av 155 klokkeslett per sted. Mihrab Methods er en uavhengig metode. Godkjenningen gjelder lokalt. Det foreligger verken formell godkjenning fra IRN eller særskilt faglig godkjenning. Avklar viderebruk, lagring, offentlig visning, papir og rettelser.

Etter deploy til `aaefc61` ble de tre kontrollerte januarfilene fra [arkivet på docker01](undersokelse-mihrab-methods-2026-12-30.md#11-permanent-arkiv-og-januarkandidater) [overført via SCP, lokalt godkjent og aktivert](server-changes.md#produksjon-2026-12-30). Prosjekteier bekreftet [full månedsdekning, kilde og utskriftsvisning](oppfolging-s1-f2-2026-12-30.md#etter-aktivering) ved alle tre fengsler. Reservene utløper automatisk 1. februar 2027 kl. 00.00 norsk tid.

**IRN er fortsatt primærkilden.** Ved komplett samsvar for alle 155 klokkeslett per sted velger løsningen automatisk IRN igjen. Dette er implementert og testet lokalt med simulerte svar. Retur ved faktisk gjenoppretting av produksjons-API-et gjenstår å verifisere. Avvik sperrer publisering og utskrift i påvente av vurdering. [Admin viser kilden og eventuelle avvik](automatic-data-status.md#januarreserve-2027).

## Årsreserve 2027

Mihrab Methods ble [aktivert som lokal reserve for 2027](server-changes.md#produksjon-2026-12-31) etter deploy til `b565afc` 31.12.2026. Januar fortsetter på eksisterende markører. [Driftsprosedyre](server-changes.md#årsreserve-2027) og [etterkontroll av metoden](undersokelse-mihrab-methods-2026-12-30.md#12-svar-og-etterkontroll-31-desember-2026).

| Grunnlag | Hva vi vet |
| --- | --- |
| Innsatt.no | Sammenlignet 465 av 465 januartider med IRNs offentlige kalender. Ingen avvik. Vi mangler fortsatt uavhengig kontroll av 5 010 tider. |
| Mihrab | Hassan El Ghamri bekreftet 31.12 at alle 6 570 klokkeslett med soloppgang for tre kommuner i 2027 stemte med deres IRN-referanser. Ifølge utvikleren kan vi vise og skrive ut beregnede tider. |
| IRN | Vi avventer fortsatt svar om API-et og vilkårene. Verken utviklerens bekreftelse eller vår aktivering er en formell godkjenning fra IRN. |

Årssettet inneholder 36 månedsfiler, 1 095 stedsdatoer og 5 475 beregnede bønnetider. De fem bønnene kommer fra Mihrab Methods 1.40.1 med norsk revisjon 1, kommuneregister og korreksjoner. Soloppgang inngår ikke i utdelingen. Ingen egen Ramadan-justering eller ny omregning av lokaltid.

Velg komplett IRN-måned for riktig sted, også når den er bevart fra en tidligere vellykket henting. Ved manglende komplett IRN-måned brukes ett helt godkjent reserveark. Ingen skjøting mot IRN. Ved gjenoppretting sammenlignes alle trykte minutter, også fra cache. Samsvar velger IRN automatisk. Avvik sperrer begge ark, registreres per dato og bønn og krever oppfølging. Ved manglende gyldig ark vises feilen og automatisk utskrift sperres. Bekreft avvik med IRN, stans utdeling og informer Hassan. Informer ham også når IRN gir tilbakemelding.

Årsreserven er begrenset til 2027 og utløper ved inngangen til 2028 i Oslo. En utvidet verifikasjon hos Mihrab åpner ingen nye perioder automatisk.

## Månedsvalg og samlet utskrift

Åpne `/{fengsel}/bonnetider`. Inneværende måned i Oslo er standard. Bruk forrige og neste måned eller velg måned og år og trykk «Vis måned». Under «Skriv ut flere måneder eller hele året» velges utskriftsår uavhengig av måneden som vises. Bare måneder med komplett, godkjent innhold kan krysses av.

- Velgeren ser etter lokale måneder i vist og inneværende år, tilgrensende år, reserveåret og år registrert ved vellykkede IRN-hentinger for fengselet og steds-ID-en. En direkte månedslenke kan også vise eldre godkjente cachedata. Hver måned valideres på nytt. Bare enkeltvisning og enkeltutskrift i det opprinnelige tremånedersvinduet kan utløse IRN-kall.
- `/{fengsel}/bonnetider/utskrift?year=2027&scope=selected&months[]=1&months[]=3` gir januar og mars. `?year=2027&scope=year` krever alle tolv måneder. Hver måned får ett A4-ark med egen kilde. Nye år med komplette IRN-data krever ingen ny reserve.
- Mangler eller avvik stopper hele utskriften før dialogen åpnes. Brukeren får en liste over berørte måneder og kan selv velge å skrive ut de gjenværende, som da kontrolleres på nytt. Ved utskrift eller avbrudd går nettleseren tilbake til samme fengsel og opprinnelig måned.
- Februar–desember 2027 kan forhåndsvises fra 31.12.2026 med aktive, godkjente årsmarkører. Januar beholder egne markører. Etter 01.02.2027 kl. 00.00 krever en komplett årsutskrift en godkjent IRN-måned for januar. Etter 01.01.2028 kl. 00.00 kan heller ikke årsreserven brukes. Begge grenser gjelder norsk tid.

## Mulig manuell reserve

1. Ved akutt behov, be IRN om godkjent månedsark til riktig sted. Avklar tillatelse, og kontroller sted, datoer, siste rad og klokkeslett med en ekstra leser. Merk arket med periode, kilde og versjon. Trekk tilbake utdaterte kopier ved rettelse.
2. Bare ved gjentatt behov og uttrykkelig godkjenning, vurder en administrativ import av strukturert fil fra IRN. Bruk samme validering som API-et, begrens størrelse og filtype, krev full måned, godkjent sted og eksplisitt forhåndsvisning. Avvis avvik helt. Registrer kildereferanse, kontrolltid og godkjenning. Hold reserven atskilt fra API-cache og vis opprinnelsen på arket.
3. En reserve må aldri registrere vellykket primærhenting. Ved gjenoppretting, vis differanser til godkjenning, avslutt bruken for utløpt periode og følg avtalte sletteregler. Ingen slik import er implementert.

## Utkast til henvendelse til IRN

**Emne – Manglende bønnetider for januar 2027 i API-et**

Hei!

Innsatt.no formidler bønnetider på papir til innsatte. Vi får HTTP 200 med tom liste fra `/prayertimes/{id}/2027/1/` for Ringerike (146), Stange (199, Ilseng fengsel) og Kongsvinger (153). Deres offentlige kalender viser hele januar for alle tre kommuner. For Stange gir desemberoppslaget alle 31 dager.

Når blir januartidene tilgjengelige via API-et? Er dette fortsatt anbefalt endepunkt, og hvor tidlig kan vi normalt hente neste måned og neste år? Hvis en annen integrasjon er nødvendig, kan dere vise oss til dokumentasjon og tilgangsvilkår?

Kan dere i mellomtiden tilby godkjente januartabeller og bekrefte vilkårene for visning, utskrift og lokal mellomlagring?

Vennlig hilsen

Innsatt.no
