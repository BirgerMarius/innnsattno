# Utviklingsplan for innsatt.no 2027

Dette er den levende oppgavelisten. Rekkefølgen følger risiko og praktisk nytte. Bruk [prosjektgjennomgangen](prosjektgjennomgang-2026-12-30.md) for bakgrunn og [oppfølgingen](oppfolging-s1-f2-2026-12-30.md) for observerte produksjonsresultater. En ID som S3 refererer direkte til gjennomgangen. Bokstav etter tallet skiller deloppgaver.

Oppdater en rad ved ny beslutning, commit og produksjonskontroll. Behold ID-en. Bruk **planlagt**, **pågår**, **avventer avklaring**, **klar for deploy** og **ferdig/verifisert**. Registrer commit når koden er levert. Sett først driftsendringer til ferdig/verifisert når aktiv versjon og kontrollresultat er dokumentert. En ren undersøkelse kan lukkes når resultatene er kontrollert og dokumentert. Strek i commitkolonnen betyr ingen gjennomført endring.

## Først – tilgang, utdeling og driftsavklaringer

| ID | Oppgave | Prioritet | Nytte | Status | Avhengighet | Nødvendig verifikasjon | Commit |
| --- | --- | --- | --- | --- | --- | --- | --- |
| A–C · S1/F2 | Dokumenter prosjekteiers kontroller | Høy | Etterprøvbart grunnlag | ferdig/verifisert | Produksjon `8492e07` | A–C og summer avstemt mot mottatt rapport. E-postmottak følges separat | `199aa57` |
| S1 | Fjern bruker-API og TokenGuard | Kritisk | Fjerner kjent bruk av berørt guard | klar for deploy | Godkjent release, sjekk T1a | [Etterkontroll](server-changes.md#kontroll-av-s1-og-f2-etter-deploy), websesjon og admin, ingen gjenværende rute eller guard | `1175897` |
| T1a · S1/S2 | Avklar hvorfor installert Laravel 9.52.20 avviker fra låst 9.34.0 | Høy | Unngår utilsiktet nedgradering | avventer avklaring | Bygglogg, deploy-skript og pakkeopphav | Sammenlign aktiv vendor, lås og godkjent bygg i isolert kopi. Dokumenter beslutning før eventuell samkjøring | — |
| F2a | Avklar tom januar, riktig endepunkt, lisens og publiseringshorisont | Høy | Får godkjente tider til ansatte | avventer avklaring | [Svar fra IRN](bonnetider-kilder-og-reserve.md#utkast-til-henvendelse-til-irn) | Bekreft alle datoer og fem tider på riktig sted mot godkjent tabell | — |
| F2b | Bruk Stange (199, NO3413) for Ilseng og utelat tidligere Oslo-ID 181 fra varsling | Høy | Riktige lokale tider og uavhengig reserve | klar for deploy | [Sted bekreftet av prosjekteier](bonnetider-kilder-og-reserve.md#korrigering-for-ilseng) | [Kontroller ordinær henting av 199](server-changes.md#etterkontroll-av-f2b), admin, desemberark, tom januar og fravær av nye kontroller for 181 | `5ffd85a` |
| F2c · F3/F9 | Valider bønnetider, vern reserve og styr utskrift etter dekning | Høy | Hindrer utdeling av mangelfulle ark | klar for deploy | Eksisterende cache. F2a og F2b før utdeling | Kontroller begge måneder i admin og riktig A4, retur og feilmelding per sted | `bfa341f` |
| F2d · D4 | Skill feiltyper og korriger nye forsøk ved datoskifte | Høy | Mindre unødig trafikk og bedre feilsøking | klar for deploy | F2c | Kontroller kildestatus, aktive datoer, femminuttersbehov og bedring | `8431f27` |
| D3a · F2 | Bekreft at varsel og gjenoppretting når mottaker | Høy | Hindrer at feil forblir ubemerket | avventer avklaring | Mottaker og leveringsstatus | Avstem lagret varsling med faktisk mottak uten å dele meldingsinnhold | — |
| F2e | Vurder godkjent manuelt reserveark og eventuell import | Høy | Sikrer utdeling ved bortfall | avventer avklaring | F2a, F2b og faglig godkjenning | Kontroller rettigheter, dobbeltsjekk, utløp og tilbaketrekking uten å skjule kildefeil | — |
| F2f | Vurder tidlig kontroll av neste måned | Middels | Mer tid til å skaffe ark | avventer avklaring | F2a, måling av feil og kvote | Simuler månedsskifte og bekreft at antall kall og varsler er forsvarlig | — |
| F2g | [Undersøk Mihrab Methods og bevar resultatene](undersokelse-mihrab-methods-2026-12-30.md#11-permanent-arkiv-og-januarkandidater) | Middels | 465/465 treff i januar. Listen endret ingen av 5 475 tider. Privat arkiv verifisert på docker01 | avventer avklaring | IRN-referanser for februar–desember (5 010 tider) og bekreftet sikkerhetskopi | Gjenta kontrollen mot IRN for resten av året. Prøv gjenoppretting fra sikkerhetskopi | `cc4fe66`, `b893429` |
| F2h | [Klargjør separat januarreserve](server-changes.md#januarreserve-2027) | Høy | Tre inaktive filer. IRN først. Sperre ved avvik | avventer avklaring | Svar fra IRN, rettigheter, faglig godkjenning og egen beslutning om deploy og aktivering | [Kontroller](automatic-data-status.md#januarreserve-2027) sted, markører, kilde, papir, varsel, tilbaketrekking og retur til IRN | `962e66f` |

## Sikkerhet, personvern og drift

| ID | Oppgave | Prioritet | Nytte | Status | Avhengighet | Nødvendig verifikasjon | Commit |
| --- | --- | --- | --- | --- | --- | --- | --- |
| S3 | Utelat kontaktfelt ved anonym innsending | Høy | Beskytter avsender | planlagt | Beslutning om eldre innhold | Test bytte, feil, lagring, duplikat og e-post med og uten JavaScript | — |
| S4 | Bevar fengselskontekst mellom skjematoken og innsending | Høy | Unngår avviste forslag | planlagt | S3, webskjema | Send fra direkteadresse og alle tre innganger i nettleser | — |
| S5 | Avgrens Clarity og dokumenter behandlingen | Høy | Unngår sporing av følsomme sider | avventer avklaring | Personvernansvarlig og tjenestevilkår | Kontroller faktisk nettverkstrafikk, avslag, tilbakekall og maskering | — |
| S6 | Avklar hvem som skal se visitasjonsutvalg | Høy | Hindrer utilsiktet innsyn | avventer avklaring | Systemeier og lokal praksis | Test godkjent tilgang og avvisning per fengsel | — |
| S7 | Vurder individuelle adminbrukere og flerfaktor | Høy | Bedre tilgangsstyring | planlagt | Kontoansvar og gjenoppretting | Test sperring, minste tilgang, utlogging og nødrutine | — |
| S8 | Begrens kontaktdata i e-post, logger og kopier | Høy | Reduserer spredning og lagring | planlagt | Oppbevaringsregler | Følg syntetisk innsending gjennom varsling og sletting | — |
| S2 · T1 | Prioriter avhengighetsvarsler og oppgrader Laravel/PHP trinnvis | Høy | Støttet plattform | planlagt | T1a, Q2, D5 | Reproduser bygg, kjør revisjon, tester, sesjons- og cacheprøver. Prøv databaseoppgradering separat | — |
| D5 | Dokumenter sikkerhetskopi og prøv gjenoppretting og tilbakeføring | Høy | Kortere nedetid ved feil | planlagt | Driftsansvarlig, isolert mål | Gjenopprett filer og database, mål tap og tid, kontroller tilgang | — |
| D3 | Varsle uavhengig ved stopp i scheduler | Høy | Oppdager bortfall av kontrollene selv | planlagt | Uavhengig observasjonspunkt | Simuler forsinkelse, stans og bedring i test | — |
| D4 | Skill kildealder, gyldighet og reserve i alle tjenester | Høy | Hindrer falsk friskmelding | planlagt | Avtalte aldersgrenser per kilde | Simuler delvis svar, gammel reserve og bedring | — |
| S9 | Kartlegg headere og informasjonskapsler i hele leveransen | Middels | Sikrere nettleserbruk | planlagt | Proxyoversikt og ressursliste | Prøv rapporterende policy, skjema og utskrift uten brudd | — |
| D6 | Følg opp `libgd3`, APT-pinning, tidssoner og tredjepartskilder | Middels | Mer forutsigbart vedlikehold | planlagt | [Driftsrutinen](server-maintenance.md) | Avstem pakkehistorikk, simuler oppgradering og kontroller timere | — |
| D7 | Rapporter refresh og warm separat og kontroller ukesrapportens cron | Middels | Synliggjør delvis feil | planlagt | Lokalt driftsverktøy | Simuler feilet refresh, vellykket warm og timegrense | — |

## Datakvalitet og daglig bruk

| ID | Oppgave | Prioritet | Nytte | Status | Avhengighet | Nødvendig verifikasjon | Commit |
| --- | --- | --- | --- | --- | --- | --- | --- |
| F1 | Bevar fengsel ved fanebytte i Dagens ord | Høy | Riktig returside og ark | planlagt | Felles URL-hjelper | Prøv tre faner og motstridende query | — |
| F3 · U5 | Stopp tom TV-utskrift og samordne utskriftsruter og indeksering | Høy | Sparer tid og papir | planlagt | Felles returkode | Prøv tomme, delvise og fulle ark, avbrudd og robots-headere | — |
| F4 · U1 | Knytt quiz og ordjakt til riktig fasit og gi tastaturstøtte | Høy | Brukbare oppgaver for flere | planlagt | Stabil oppgaveidentitet | Kontroller fasit etter ny åpning, tastatur og fokus | — |
| F5 | Gjenbruk validerte Sudoku-brett | Høy | Kortere ventetid og færre feil | planlagt | Kilderettigheter og reserve | Test løsning, unike brett og flere ark ved bortfall | — |
| F10 | Kontroller flaggdager mot offisiell oversikt | Høy | Riktige kalenderark | avventer avklaring | Fagansvarlig og gjeldende kilder | Sjekk 21. februar 2027, skjerm og papir | — |
| D1 | Rett feilklassifisering av Ilseng-forsiden | Høy | Pålitelig statistikk | planlagt | Samme rutegrunnlag i PHP og Python | Avstem dag, uke og admin med syntetiske logger | — |
| U2 · F2/F3 | Vis «Klart til utskrift» ved aktuelle snarveier | Høy | Færre bomturer for ansatte | planlagt | Felles dekningsregler | Sammenlign status og faktisk ark ved kildefeil | — |
| F6 | Presiser sendetype og utvalg i Fotball på TV | Middels | Færre misforståelser | planlagt | Redaksjonelt valg | Prøv direkte, reprise og ukjent i guide og på ark | — |
| F7 · F8 | Sikre sportsreserve og samordne sesongslutt med synlighet | Middels | Bedre tabeller og mesterskapsark | planlagt | SportsNext, sesongregler | Prøv manglende deldata, cup uten tabell og adminoversikt ved sesongskifte | — |
| F9 · F11 | Begrens kalenderlengde og forklar tomt oppskriftsvalg | Middels | Unngår store utskrifter og 404 | planlagt | Valg av praktisk sidegrense | Test yttergrenser, fokus og tastatur | — |
| F12 · F13 | Beskytt lokale nyheter, Fangenytt og fagstoff ved utfall | Middels | Bevarer korrekte lokale kilder | planlagt | Avklar publiseringsregler | Test endret HTML, forsinket nummer og manglende PDF | — |
| U3 · U4 | Prøv lesbar papirvariant og bedre små skjermer | Middels | Lettere å lese tider og lister | planlagt | Tilgang til vanlige skrivere | Prøv 320 piksler, zoom, kontrast, gråtoner og siste rad | — |
| U2a | Vurder utskriftspakke for vakten | Middels | Færre klikk uten unødvendige ark | avventer avklaring | U2 og tilbakemelding fra ansatte | Mål tidsbruk og ark, hold fasit separat | — |
| D2 · S5 | Bekreft automatisk Clarity-innhenting og sammenlign med lokal statistikk | Middels | Bedre prioritering | avventer avklaring | D1, S5 og [driftsloggen](clarity-statistikk-drift.md) | Bekreft automatisk kjøring, datavindu, kvote og aggregerte avvik | — |
| F14 | Kvalitetssikre spilltekst, teorihefter og forklaring av rombooking | Lav | Færre misforståelser | planlagt | Faglig gjennomlesing | Kontroller hefte, versjon og hva som forsvinner ved fanelukking | — |

## Testbarhet, kapasitet og overtakelse

| ID | Oppgave | Prioritet | Nytte | Status | Avhengighet | Nødvendig verifikasjon | Commit |
| --- | --- | --- | --- | --- | --- | --- | --- |
| Q1 | Fjern hardkodet port fra TV-testene | Høy | Reproduserbare tester | planlagt | Testens basisadresse | Kjør med og uten port 8086 | — |
| Q2 | Automatiser kvalitetssikring før deploy | Høy | Oppdager regresjoner | planlagt | Isolerte testdata | Kjør PHP, Python, JS, rutecache, nettleser og A4. Bekreft stopp ved feil | — |
| T2 · T3 | Fjern gjentatte sesongoppslag og unødige kall ved sidelasting | Høy | Raskere forsider og fotball | planlagt | SQL-måling og godkjent reserve | Mål oppslag og kald og varm responstid per fengsel | — |
| T9 | Forhåndskontroll for nye fengsler | Høy | Tryggere innføring | planlagt | Register, egne kanaler, steds-ID-er, lokale kilder | Prøv fiktivt fengsel uten data, alle lenker, cacheisolasjon og statistikk | — |
| V1 · kap. 9 | Samordne prosjektinstruksjoner, README og driftsdokumentasjon | Høy | Enklere overtakelse | planlagt | T9 og godkjenning av regelendringer | La ny utvikler følge rent oppsett, register og testløp | — |
| T4 · T5 | Reduser overflødige reserveoppslag og mål TV-jobbene | Middels | Kapasitet for flere fengsler | planlagt | Representative lokale data | Tell kall per kanal og dato ved normal drift og feil | — |
| T6 | Kontroller trafikkgrenser på aktive lagruter | Middels | Stabil tjeneste bak delte adresser | planlagt | Rutekart | Prøv vanlig bruk og grenseverdier i isolasjon | — |
| T7 · T8 | Forenkle duplisert kode og mål CSS, bilde- og skriptbruk | Middels | Mindre vedlikehold og raskere lasting | planlagt | Q2 og bruksoversikt | Sammenlign ressursstørrelser og skjermbilder før og etter | — |

## Verifikasjon av F2g og F2h

30. desember 2026 på docker01. Alle 73 kopierte originalfiler var identiske. Manifestet dekker 83 filer i arkivet. Ny kjøring uten nett ga identiske CSV-resultater. De tre januarfilene ga 155 av 155 eksakte treff hver. Ingen tidsdata eller markører i Git.

Hele PHP-pakken i isolert Docker-kopi med SQLite i minnet besto med 853 tester og 7 237 påstander. Fengselsregister, fem Python-tester og seks nye regresjonstester besto. Med kompilert konfigurasjon og rutecache besto også kontrollen med de faktiske filene og simulerte IRN-svar. Chromium bekreftet alle 465 tider på skjerm og utskrift, én dialog, én A4-side, riktig retur og sperre ved avvik. Tekstkontroll av seks PDF-er bekreftet kilde og alle 31 datoer. Aktivering og tilbaketrekking ble prøvd i midlertidige mapper.

Ingen produksjonsdeploy, filoverføring til produksjon eller aktivering. Faktiske IRN-svar ved gjenoppretting og fysisk utskrift gjenstår. Ingen senere måneder kan åpnes med denne løsningen.

## Verifikasjon av F2b

Prosjekteier meldte at den foregående leveransen var deployet. F2b venter på separat deploy og etterkontroll. Byttet til 199 gir ingen friskmelding av F2a. Januaroppslaget mot 199 ga fortsatt en tom liste.

- Lokalt besto 847 PHP-tester med 7 134 påstander. Avgrenset ny kjøring med kompilert konfigurasjon ga 45 beståtte tester. Fengselsregisteret besto kontrollen.
- Isolert schedulerprøve viste at 199 ble hentet og vist uten ny kildehenting ved sidebesøk. Egne prøver dekker feil stedsnavn, kommune, kommunekode, ID, tidligere cachenøkler og hendelser med aktive og utgåtte steder.
- Chromium med isolert filcache og syntetiske data ga ett A4-ark og riktig retur for komplett desember ved alle tre fengsler. Delvis måned og tom januar åpnet ingen dialog. Fysisk skriver og produksjonens ordinære oppdatering må kontrolleres etter deploy.

## Verifikasjon av den opprinnelige S1- og F2-leveransen

- Lokalt Docker-miljø med Laravel 9.34.0, nettverk av, SQLite i minnet, syntetiske svar og `APP_URL=http://localhost:8086`. Hele den ordinære pakken besto med 842 tester og 7 066 påstander. Fengselsregisteret besto kontrollen. I tillegg besto 26 tester for S1 og F2 med kompilert konfigurasjon og rutecache. De oppdaterte kontrollblokkene ble syntakssjekket uten bruk av produksjonsnøkkel.
- Python besto 46 tester og Node besto begge JavaScript-testfilene. Midlertidig Chromium-prøve med isolert filcache dekket tom, delvis og full måned ved hvert fengsel. Bare komplett måned ga dialog, én A4-side og retur til riktig måned. Prøven simulerte dialogen og brukte nettleserens PDF-utskrift.
- Produksjon på Laravel 9.52.20, fysisk skriver, autentiserte svar etter kodeendringen og faktisk mottak av e-post står igjen. Se [driftssjekklisten](server-changes.md#kontroll-av-s1-og-f2-etter-deploy).
