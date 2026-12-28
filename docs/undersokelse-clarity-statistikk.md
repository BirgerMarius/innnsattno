# Undersøkelse: Clarity og menneskelig aktivitet

Undersøkt 28.12.2026 mot repositoryet og Microsofts offentlige dokumentasjon. Ingen konto- eller produksjonsdata er undersøkt. «Bekreftet» nedenfor betyr bekreftet i kildekode eller dokumentasjon, ikke nødvendigvis i den installerte produksjonsversjonen.

## Anbefaling

**Bruk Clarity som en separat kontrollkilde**, med tydelig datakvalitet og forbehold, ikke som fasit eller et tillegg som summeres med Nginx-økter. Aggregert Clarity kan belyse utvikling og bruk av sider, men kan ikke knyttes sikkert til en bestemt loggøkt eller avgjøre hvilke `single_page_candidates` som er mennesker. Vent med endring av klassifiseringsregler og automatisk innhenting til konto, personvern, API-respons og tidsgrenser er avklart. Lavere Nginx-tall er en plausibel, men ikke bevist, undervurdering.

## Eksisterende Clarity-integrasjon

**Bekreftet i repositoryet:** `resources/views/layouts/app.blade.php` laster prosjekt `xf2dio3725` asynkront, med mindre visningen har seksjonen `disable-analytics`. `/ringerike`, `/ilseng` og `/kongsvinger` samt `/tv` bruker samme `FrontPageController` og `tv.guide`, som arver layouten. Vanlige undersider som arver layouten omfattes også, blant annet fengselsprefiksete bønnetider. `/` er en redirect til `/ringerike`; redirecten selv er ikke en HTML-side med tag.

| Visning for alle tre fengsler | Clarity ifølge kildekoden |
| --- | --- |
| Forside `/{fengsel}` og ordinære undersider som bruker felles layout | Ja, med mindre analyse eksplisitt er slått av |
| `/{fengsel}/aktivitetsrom` | Nei: `disable-analytics`; uttrykkelig testet i `ActivityRoomPageTest` |
| `/{fengsel}/tv-utskrift` | Nei: `pdf`/`pdf-ilseng` bruker eget utskriftshode, ikke layouten |
| `/{fengsel}/bonnetider/utskrift` | Nei: selvstendig `prayer.print` |
| `/{fengsel}/ukens-fotball-pa-tv/utskrift` | Nei: selvstendig utskriftsvisning |

Andre selvstendige utskrifter, blant annet kalender, oppskrifter, Sudoku og ordjakt, laster heller ikke felles layout; `football.print` er et moteksempel som arver layouten. Man kan ikke anta at alle utskrifter er ekskludert. Gamle `/print` og `/print-ilseng` videresender til prefikserte utskrifter. `resources/views/tv/ilseng.blade.php` og arkivfilen inneholder en annen, eldre prosjekt-ID; treff i en fil viser ikke at den brukes av dagens ruter. Undersøk faktisk deploy og eventuell annen tag-innlasting før en trekker konklusjoner om historisk dekning.

Aktivitetsrommet er en uttrykkelig ekskludering; for selvstendige utskriftsmaler er fraværet påvist, men hensikten er ikke dokumentert. Clarity kan bare registrere der HTML og JavaScript faktisk lastes og leveres til tjenesten. Blokkering, nettverk, automatisk utskriftsdialog og cache påvirker resultatet. Innhold som bare tegnes i Canvas eller finnes i tredjeparts iframe, fanges ikke som ordinært DOM-innhold ifølge [Microsoft](https://learn.microsoft.com/clarity/setup-and-installation/clarity-setup).

**Administrator/test:** Admin-login og dashboard arver felles layout og får taggen. Det finnes ingen synlig generell Clarity-ekskludering basert på administratorstatus eller IP i repositoryet. Kontoens filtre, oppsett og historikk kan likevel ekskludere trafikk; dette er uavklart. Nginx-oppsettet dokumenterer derimot `ADMIN_IP` og `STATISTICS_EXCLUDED_IPS` for eksplisitte ekskluderinger. Om produksjonsjobben og adressene faktisk er korrekte må kontrolleres uten å dele verdiene.

## Samtykke og personvern

**Bekreftet:** Ingen Clarity `consentv2`-integrasjon eller samtykkebanner er funnet i repositoryets Clarity-kode. Det utelukker ikke en ekstern CMP eller kontoinnstilling. Microsoft oppgir at samtykke er avslått som standard i EØS, at Clarity kan samle begrensede data uten cookies, og at uten samtykke hver sidevisning blir en egen økt og sider per økt blir 1. Se [Consent Management](https://learn.microsoft.com/en-us/clarity/setup-and-installation/consent-management) og [Changes to reporting without cookie consent](https://learn.microsoft.com/en-us/clarity/setup-and-installation/clarity-without-cookie-consent).

**Hypotese:** De oppgitte rundt 1,00 sider per økt kan skyldes denne mekanismen, og 351/318/383/348 kan da i betydelig grad være sidevisningsbaserte Clarity-økter snarere enn sammenhengende besøk. Tallene alene viser verken faktisk samtykkestatus eller hvor mange mennesker som besøkte nettstedet.

**Avklaring:** Kontroller gyldige signaler i nettleser og konto, cookie- og opptaksinnstillinger, historiske endringer, databehandlerforhold, behandlingsgrunnlag, informasjon til brukere, lagringstid, tilgangsstyring og eventuell overføring. Et fengselsprefiks eller en konkret URL kan være følsom kontekst, selv uten navn. Microsoft beskriver maskering av inndata og konfigurerbar maskering av innhold og URL-parametere, men ikke vilkårlige URL-stier: [Mask content](https://learn.microsoft.com/en-us/clarity/setup-and-installation/clarity-masking). Kontroller faktisk maskeringsoppsett og eksponering av admin, URL-er og fritekst; ikke kopier rå URL-er eller opptak til statistikken. Personvernfaglig og juridisk vurdering kreves før en eventuell ny integrasjon. Microsofts [oppsettsdokumentasjon](https://learn.microsoft.com/clarity/setup-and-installation/clarity-setup) sier også at Clarity ikke skal brukes på nettsteder som retter seg mot personer under 18; målgruppen må avklares.

## Eksisterende statistikk og enkeltbesøk

**Bekreftet:** `docs/admin-statistics.md` beskriver schema 6 og klassifiserer 9. `collect_page_visitors.py` grupperer logghendelser etter IP og User-Agent, maksimalt 30 minutters inaktivitet, med deling ved midnatt i Europe/Oslo. En økt kvalifiserer til `human` ved vellykkede GET mot minst to forskjellige offentlige HTML-sider, etter eksplisitte ekskluderinger og scannerregler. Delte nett og samme User-Agent kan slå sammen personer; en person kan også deles opp. En sakte bot kan ligne et menneske. En reell leser av bare én side, også gjentatte åpninger av samme side, kan bli oversett. Cachede ressurser er ikke tilstrekkelig bevis. Dette er et konservativt estimat, ikke en faktisk identifikasjon av mennesker.

`single_page_candidates` økes per kandidatforespørsel som ender i `other`, ikke nødvendigvis én gang per person eller økt; gjentakelser og enkelte særskilt omklassifiserte Sudoku-løkker kan inngå. Telleren er en delmengde av uklassifiserte forespørsler, ikke et antall ekstra mennesker eller en sikker øvre grense på manglende økter. `generate_admin_statistics.py` summerer disse for perioden og genererer aggregert JSON med dekning, daglige tall og fire avsluttede kalenderuker; `AdminStatisticsSummary` validerer og leverer sammendraget til admin. `WeeklyStatisticsReport` bruker ferdig beregnede kalenderuker og krever fullstendige, ferske data for utsending. Ingen av dem klassifiserer Clarity-økter.

**Anbefaling:** Undersøk separat fordelinger av antatte menneskeøkter, `other` og kandidatforespørsler per dag og sidegruppe. Eventuelle fremtidige regler må først evalueres mot representative, personvernmessig godkjente testdata og måle både falske positive og falske negative. Aktivitetsmønstre i logger kan være hypoteser, ikke bevis; eksisterende aggregater mangler rekkefølge, User-Agent og tidspunkt som trengs for full omklassifisering. Det krever komplette rålogger og separat godkjenning før eventuell behandling. Endre ikke nåværende regler på grunnlag av differansen mellom to aggregater.

## Data Export API

**Bekreftet:** [Microsofts API-dokumentasjon](https://learn.microsoft.com/en-us/clarity/setup-and-installation/clarity-data-export-api) beskriver `GET /export-data/api/v1/project-live-insights` med prosjekttoken som JWT i `Authorization: Bearer`; bare prosjektadministrator kan opprette token. `numOfDays` er 1, 2 eller 3, dokumentert som siste 24, 48 eller 72 timer fra kallet; svar bruker UTC. Maksimalt ti forespørsler per prosjekt per dag, tre dimensjoner per forespørsel og 1000 rader uten paginering. Det finnes ikke dokumentert vilkårlig historisk datointervall i dette endepunktet. Tallene for november/desember kan derfor ikke forventes hentet fra API-et i etterkant. Kontrollér om dashboardets historiske aggregater eller allerede lagrede eksportfiler fortsatt er tilgjengelige.

Dokumenterte dimensjoner inkluderer URL, nettleser, enhet, land, OS, kilde og kampanje. Måltall inkluderer trafikk, sider per økt, rulledybde, engagement time, populære sider og ulike typer klikk- og skriptfeil. Eksempelsvaret har `totalSessionCount` og `totalBotSessionCount`, men dokumentasjonen spesifiserer ikke tilstrekkelig entydig forholdet mellom disse API-feltene. [Microsofts oppsett](https://learn.microsoft.com/clarity/setup-and-installation/clarity-setup) sier at dashboardets totale økter som standard allerede utelater oppdagede bots når botdeteksjon er på. **Ikke trekk botøkter fra en gang til.** Kontroller prosjektets innstilling og sammenlign API-feltene med dashboardet og eventuelt Microsoft før feltene tolkes; slått av deteksjon eller uoppdagede bots gir andre resultater.

URL-dimensjonen kan i prinsippet gruppere eksplisitte `/{fengsel}/...`-stier og kjente funksjonsstier. Mange eldre/felles URL-er mangler prefiks og kan ikke sikkert tilordnes fengsel; ikke bruk IP, referer eller antatt kontekst som erstatning. Kontroller faktisk URL-granularitet, query-parametere, dimensjonssemantikk, trunkering og svar per måltall før løsningen velges. En økt kan besøke flere sider/fengsler: summer ikke økttall per URL til et unikt totalantall uten dokumentert disjunkt definisjon. Fjern query, fragment og identifikatorer og behold bare godkjente, faste grupper; ukjente stier blir «annet». Ikke lagre rå URL-er som kan inneholde persondata.

Aktiv tid, rulling og interaksjon kan gi **aggregerte indikasjoner** på engasjement, ikke bevis for en identifisert person: automatisering kan etterligne dem og legitim lesing trenger ikke klikk eller rulling. Gjennomsnitt skjuler fordeling og kan ikke tilordnes Nginx-kandidater. Bekreft enheter, nevner og om 3,31–4,11 er minutter og sekunder eller desimalminutter samt om det gjelder aktiv tid eller total varighet. Ikke lag terskler ut fra de oppgitte gjennomsnittene.

## Sammenligning av de fire ukene

| Oppgitt periode, inklusiv | Oppgitt Clarity-økter | Nginx |
| --- | ---: | --- |
| 29.11–05.12.2026 | 351 | Ikke innhentet |
| 06.12–12.12.2026 | 318 | Ikke innhentet |
| 13.12–19.12.2026 | 383 | Ikke innhentet |
| 20.12–26.12.2026 | 348 | Ikke innhentet |

Disse ukene er søndag–lørdag, mens `calendar_weeks` og ukesrapporten er mandag–søndag. Hent de syv daglige Nginx-aggregatene for hvert intervall, med dekningsstatus og klassifiseringsversjon; summer daglig estimerte økter og kandidatforespørsler kun innen Nginx-serien. Summer ikke daglige unike nettverk som ukentlige unike nettverk. Be om Clarity-dashboardets samme periode, eksakte tidssone, filtre, prosjekt, botinnstilling og konsentsituasjon. Noter rapporttidspunkt og eventuelle etterjusteringer. For desember er Oslo UTC+1: lokalt 29.11 kl. 00 til 06.12 kl. 00 svarer til 28.11 kl. 23 til 05.12 kl. 23 UTC; tilsvarende for de øvrige ukene. Dashboardets faktiske periodegrenser må verifiseres. API-ets rullerende UTC-vindu kan ikke uten videre brukes som lokale kalenderdøgn; sommertid gjør forskjellen variabel. Ikke merk et 24-timers API-vindu som et Oslo-døgn uten verifisert avgrensning.

Sammenlign sidevisninger og økter side om side, med dekning og avvik, ikke som summer eller forventet én-til-én-forhold. Nginx registrerer serverforespørsler også uten JS, mens Clarity kan miste blokkerte eller ikke-sporede sider; cache kan gi motsatt forskjell. Begge har ulike botfiltre, Clarity kan splitte ved manglende samtykke, og Nginx slår sammen brukere bak delt IP/User-Agent. Admin-/testtrafikk og utskriftssider har ulik dekning. Hver kilde har også egne øktgrenser. Et avvik er ikke automatisk antall oversette mennesker.

**Produksjonstilgang som trengs:** skrivebeskyttet eksport av daglige schema 6-aggregater for alle 28 datoer, antatte økter/sidevisninger, `other`, kandidatforespørsler, bot/monitorering/skanner/ekskludert, dekningsdager og klassifiseringsversjoner; kontroll av loggrotasjon, tidsstempler, jobbrevisjon, IP-ekskluderingsregler og cache/proxy. Dersom data mangler, undersøk om komplette roterte logger finnes, uten å regenerere produksjonsdatabasen. En begrenset, aggregert eksport fra Clarity-kontoen med periode, tidssone, filtre, prosjekt og dokumenterte innstillinger er nødvendig. Ikke hent individuelle opptak, IP-er eller brukernøkler. Data kan allerede være borte på grunn av dokumentert 60 dagers retention.

## Forslag til senere løsning

1. Avklar personvern og eksperimenter med et begrenset antall kall i et kontrollert prosjekt. Verifiser faktiske tidsgrenser, datalatens, nullverdier, schema, botfelter, URL-dimensjon og om responsen når 1000-radersgrensen. Planlegg faste kall daglig med UTC-tidspunkter og reserver kvote for feil; API-vinduet er rullerende, ikke nødvendigvis et avsluttet kalenderdøgn. Beregn ikke Oslo-døgn fra aggregerte UTC-døgn. Bruk presist merkede observasjonsvinduer dersom ønskede lokale grenser ikke kan oppnås, og ikke summer overlappende vinduer. Verifiser om uketall kan summeres uten dobbeltelling av økter over grenser. Lengre avbrudd enn tre døgn kan gi permanente hull.
2. Oppbevar token kun i tilgangsbegrenset produksjonshemmelighet, aldri i repo, JSON, logger, e-post eller kommandoargumenter; bruk separat minste privilegium der tjenesten tillater det, og rotasjon ved tilgangsendring. Eksisterende root-eide statistikkjobb kan være et mulig integrasjonspunkt, men krever egen implementasjons- og driftsbeslutning.
3. Lagre bare nødvendige, aggregerte måltall og forhåndsgodkjente grupper med kilde, prosjektidentifikasjon, eksakte UTC-start/sluttider, hentetid, definisjonsversjon, filterstatus, kvalitet og dekningsstatus. Oppdater idempotent og atomisk. Unngå rå payload, små eller sensitive grupper og individuelle identifikatorer. Behold et sist gyldig sammendrag med tydelig alder, aldri merk foreldede data som dagens. Ingen personopplysninger skal utvides og ingen sesjonsopptak importeres.
4. Valider HTTP-status og schema, sett tidsfrister, begrens retry ved forbigående feil innen kvoten, og håndter 401/403, 400 og 429 eksplisitt. Manglende eller trunkerte data er «ukjent/ufullstendig», aldri null. Vis hull og varsle sanitert ved vedvarende feil med eksisterende `ExternalDataFailureNotifier` der relevant. Ingen eksterne kall ved sidevisning.
5. Utvid eventuelt det lokale, validerte sammendraget eller lag et separat sammendrag; vis Clarity under Statistikk på `/adm` ved siden av Nginx med kilde, tidsvindu, ferskhet, forbehold og dekning. I ukentlig e-post inkluderes tall bare når deres tidsvinduer faktisk samsvarer med rapportuken og alle relevante data er komplette; ellers vis «mangler» eller utelat med forklaring. Kontroller også vektede gjennomsnitt og nevnere fremfor å snitte dagsprosenter.

Dette er et løsningsforslag, ikke en godkjenning av endret datainnsamling eller en implementering.

## Bekreftet produksjonstest og oppfølging

Brukeren opplyser at begge forespørsler `numOfDays=1` og `numOfDays=1&dimension1=URL` ga HTTP 200 på produksjonsserveren 28.12.2026. Oppgitte verdier var `totalSessionCount=116`, `totalBotSessionCount=1`, `distinctUserCount=116`, `pagesPerSessionPercentage=1`, `averageScrollDepth=63.02`, `totalTime=69` og `activeTime=42`. Ved URL-gruppering ble felles/øvrige sider 35, Ilseng 37, Kongsvinger 10 og Ringerike 34; dimensjonsfeltet heter `Url`. Dette bekrefter ikke at gruppene er unike personer eller at botfeltet skal trekkes fra totalen. Kallene kan dekke forskjellige rullerende vinduer. Verdiene er oppgitt av brukeren; rårespons og kontoinnstillinger er ikke undersøkt her.

Det er nå laget en separat innsamler for prosjektaggregater og personvernbegrensede URL-grupper. Se [driftsbeskrivelsen](clarity-statistikk-drift.md) for faktisk lagring, grenseverdier, installasjon og sammenligning etter 14 og 30 dager. Tidligere forslag over er undersøkelsens anbefalinger og må leses i lys av denne implementeringen. Samtykke, presis API-tidsavgrensning og botdefinisjon er fortsatt uavklart.
