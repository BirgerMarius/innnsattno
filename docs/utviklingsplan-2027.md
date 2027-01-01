# Utviklingsplan for innsatt.no 2027

Dette er den levende oppgavelisten. Rekkefølgen følger risiko og praktisk nytte. Bruk [prosjektgjennomgangen](prosjektgjennomgang-2026-12-30.md) for bakgrunn og [oppfølgingen](oppfolging-s1-f2-2026-12-30.md) for observerte produksjonsresultater. En ID som S3 refererer direkte til gjennomgangen. Bokstav etter tallet skiller deloppgaver.

Oppdater en rad ved ny beslutning, commit og produksjonskontroll. Behold ID-en. Bruk **planlagt**, **pågår**, **avventer avklaring**, **klar for deploy** og **ferdig/verifisert**. Registrer commit når koden er levert. Sett først driftsendringer til ferdig/verifisert når aktiv versjon og kontrollresultat er dokumentert. En ren undersøkelse kan lukkes når resultatene er kontrollert og dokumentert. Strek i commitkolonnen betyr ingen gjennomført endring.

## Først – tilgang, utdeling og driftsavklaringer

| ID | Oppgave | Prioritet | Nytte | Status | Avhengighet | Nødvendig verifikasjon | Commit |
| --- | --- | --- | --- | --- | --- | --- | --- |
| A–C · S1/F2 | Dokumenter prosjekteiers kontroller | Høy | Etterprøvbart grunnlag | ferdig/verifisert | Produksjon `8492e07` | A–C og summer avstemt mot mottatt rapport. E-postmottak følges separat | `199aa57` |
| S1 | Fjern bruker-API og TokenGuard | Kritisk | Fjerner kjent bruk av berørt guard | ferdig/verifisert | Deploy `bc60ef6` | [Produksjonskontroll](oppfolging-s1-f2-2026-12-30.md#etter-deploy) bekreftet `web`, fjernet API-guard og TokenGuard, ingen `/api/user` og fungerende adminsesjon | `1175897` |
| T1a · S1/S2 | Avklar hvorfor installert Laravel 9.52.20 avviker fra låst 9.34.0 | Høy | Unngår utilsiktet nedgradering | avventer avklaring | Bygglogg og pakkeopphav | 9.52.20 bekreftet etter `bc60ef6`. Deploy-skriptet oppdaterer ikke Composer-pakker. Sammenlign aktiv vendor, lås og godkjent bygg i isolert kopi | — |
| F2a | Avklar tom januar, riktig endepunkt, lisens og publiseringshorisont | Høy | Tilgang til komplette IRN-tider | avventer avklaring | [Svar fra IRN](bonnetider-kilder-og-reserve.md#utkast-til-henvendelse-til-irn) | API-et ga fortsatt tom januar for 199. Bekreft alle datoer og fem tider per dag og sted ved publisering | — |
| F2l | [Undersøk nytt IRN-API og planlegg varig årslager](undersokelse-bonnetid-api-v3-2027.md) | Høy | Full årsdekning og kontroll av rettelser | pågår | IRN-avklaring om metode, vilkår og rettelser | 72 filer kontrollert; sammenlign full reserve, avklar metode og rettigheter før separat implementering | — |
| F2b | Bruk Stange for Ilseng og utelat Oslo fra varsling | Høy | Riktig sted og overvåking | pågår | Deploy `fa65fea` | ID 199 (NO3413) verifisert i aktiv konfigurasjon. [Kontroller](server-changes.md#etterkontroll-av-f2b) ordinær desemberhenting for 199, admin, desemberark og fravær av nye kildehendelser og varsler for 181 | `5ffd85a` |
| F2c · F3/F9 | Valider bønnetider, vern reserve og styr utskrift etter dekning | Høy | Hindrer utdeling av mangelfulle ark | ferdig/verifisert | Deploy `bc60ef6` | I produksjon fungerte komplette desemberark for Ringerike og Kongsvinger. Manglende januar ga feilmelding uten automatisk utskrift før aktivering | `bfa341f` |
| F2d · D4 | Skill feiltyper og korriger nye forsøk ved datoskifte | Høy | Mindre unødig trafikk og bedre feilsøking | pågår | Deploy `bc60ef6` | IRN-feil vises fortsatt med aktiv reserve. Kontroller aktive kildehendelser, datoer, femminuttersintervall, faktisk varsling (D3a) og gjenoppretting | `8431f27` |
| D3a · F2 | Bekreft at varsel og gjenoppretting når mottaker | Høy | Hindrer at feil forblir ubemerket | avventer avklaring | Mottaker og leveringsstatus | Registrert varsling er ikke bekreftet mottatt. Avstem med mottaker uten å dele meldingsinnhold | — |
| F2e | Vurder godkjent manuelt reserveark og eventuell import | Høy | Sikrer utdeling ved bortfall | avventer avklaring | F2a, F2b og faglig godkjenning | Kontroller rettigheter, dobbeltsjekk, utløp og tilbaketrekking uten å skjule kildefeil | — |
| F2f | Vurder tidlig kontroll av neste måned | Middels | Mer tid til å skaffe ark | avventer avklaring | F2a, måling av feil og kvote | Simuler månedsskifte og bekreft at antall kall og varsler er forsvarlig | — |
| F2g | [Undersøk Mihrab Methods og bevar resultatene](undersokelse-mihrab-methods-2026-12-30.md#11-permanent-arkiv-og-januarkandidater) | Middels | 465 av 465 januartider stemte | ferdig/verifisert | Permanent arkiv på docker01 | Arkiv og beregning uten nett verifisert. Korreksjonslisten endret ingen av 5 475 tider. Full referansekontroll for februar–desember og separat sikkerhetskopi følges opp nedenfor | `cc4fe66`, `b893429` |
| F2h | [Aktiver januarreserve for alle tre fengsler](server-changes.md#produksjon-2026-12-30) | Høy | Komplette januarark ved kildefeil | ferdig/verifisert | Deploy `aaefc61` og prosjekteiers lokale godkjenning | Aktivert og teknisk verifisert i produksjon. [15 av 15 på skjerm og i utskriftsvisning](oppfolging-s1-f2-2026-12-30.md#etter-aktivering) og [5 av 5 i admin og Automatikk](automatic-data-status.md#produksjonskontroll-30-desember-2026) | `962e66f` |
| F2i | [Aktiver Mihrab-reserve for hele 2027](server-changes.md#produksjon-2026-12-31) | Høy | 36 komplette månedsark ved bortfall av IRN | ferdig/verifisert | Deploy `b565afc` | Aktivert 31.12.2026 kl. 11.07.06 CET og teknisk verifisert i produksjon. Faktisk e-postlevering og automatisk retur til IRN følges opp i drift | `7fa9316` |
| F2j | [Fri månedsnavigasjon og samlet utskrift](bonnetider-kilder-og-reserve.md#månedsvalg-og-samlet-utskrift) | Høy | Ett ark per måned i én utskriftsdialog | Ferdig og verifisert i produksjon | Deploy `02870a6` | [Produksjonskontroller bestått](server-changes.md#produksjon-f2j-2026-12-31) for alle tre fengsler, inkludert årsutskrift på 12 A4-sider | `ee93d43` |
| F2m | [Permanent v3-lager, synkronisering og overgang](bonnetid-v3-drift.md) | Høy | Lokalt tilgjengelige og oppdaterte årstabeller | pågår | IRNs metodeavklaring og egen deploybeslutning | Automatiserte tester, lokal visning/utskrift og sammenligning før aktivering | — |
| F2k | Vurder januar i årsreservens ordinære gyldighetsperiode | Middels | Mulig komplett årsutskrift etter 1. februar ved manglende IRN-data | planlagt | Faglig vurdering og beslutning om godkjenning | Vurder gyldighet, kildegrunnlag, markører, overvåking og utløp før eventuell endring | — |

### Åpne avklaringer og driftsoppfølging for F2g–F2i

[Hassan El Ghamri bekreftet 31.12.2026](undersokelse-mihrab-methods-2026-12-30.md#12-svar-og-etterkontroll-31-desember-2026) samsvar for alle tre kommuner i hele 2027, inkludert soloppgang. Han opplyste at beregnede tider kan publiseres og skrives ut. IRN er primærkilden. Årsreserven er aktivert i produksjon. Januar har fortsatt egne markører og eget utløp.

- [ ] Følg opp [IRNs nye API og bekreftede forhåndslagring](undersokelse-bonnetid-api-v3-2027.md); avklar viderebruk, rettelser og sletting. Avklar særskilt faglig godkjenning. Det foreligger ingen formell IRN-godkjenning.
- [ ] Informer Hassan ved avvik eller tilbakemelding fra IRN, også om årsaken til manglende API-data.
- [ ] Fortsett uavhengig sammenligning mot IRN når data blir tilgjengelige. [5 010 bønnetider for februar–desember](undersokelse-mihrab-methods-2026-12-30.md#nøyaktig-gjenstående-omfang) gjenstår. Kontroller automatisk retur ved fullstendig samsvar for hver måned og hvert sted.
- [ ] Avklar separat sikkerhetskopiering av begge private mapper på docker01 og prøv gjenoppretting med manifestkontroll.
- [ ] Følg med på markører og undertrykking av IRN-påminnelser i ordinær drift. Bekreft faktisk e-postmottak ved reelle feil og gjenoppretting (D3a). Kontroller lesbarhet på et fysisk A4-ark per fengsel.
- [ ] Kontroller at begge utløp slår gjennom på skjerm, i utskrift og i planlisten. Klargjør 2028 først når Mihrab har utvidet verifikasjonsperioden. Gjenta metode-, liste-, steds- og filkontroll og krev ny beslutning.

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
| D6 | Følg opp `libgd3`, APT-pinning, tidssoner og tredjepartskilder | Middels | Mer forutsigbart vedlikehold | pågår | [Driftsrutinen](server-maintenance.md) | [Vedlikehold 01.01.2027](server-changes.md#2027-01-01--produksjonsvedlikehold): 37 oppdateringer installert, `libgd3` oppdatert og pinning verifisert, timere og manuell pakkestatus kontrollert. Femminutters import i UTC, deduplisering og CET/CEST i admin er implementert. Åpne punkter er ordinær deploy, skriptoppdatering, produksjonskontroll av automatisk import, varsling og innhenting etter planlagt omstart, gjennomgang av `.dpkg-dist`-, `.dpkg-old`- og `.ucf-dist`-filer samt øvrige åpne driftskontroller | — |
| D7 | Rapporter refresh og warm separat og kontroller ukesrapportens cron | Middels | Synliggjør delvis feil | planlagt | Lokalt driftsverktøy | Simuler feilet refresh, vellykket warm og timegrense | — |

## Datakvalitet og daglig bruk

| ID | Oppgave | Prioritet | Nytte | Status | Avhengighet | Nødvendig verifikasjon | Commit |
| --- | --- | --- | --- | --- | --- | --- | --- |
| U6 | Samle sportsoversikter på egen side og vis lesbare sesongnavn | Middels | Enklere forside og vedlikehold | ferdig/verifisert | Deploy `814993e` | Prosjekteier har godkjent lokal visuell kontroll og bekreftet [produksjonskontroll av sportssiden](sportsside.md#produksjonskontroll) for alle tre fengsler. Utskrift og Automatikk er ikke særskilt bekreftet i denne kontrollen | `2930d3a`, `814993e` |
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

## Tidligere lokale tester og arkivkontroller

Se [driftsloggen](server-changes.md#produksjon-2026-12-30) for de tre deployene og [etterkontrollen](oppfolging-s1-f2-2026-12-30.md#etter-deploy) for prosjekteiers produksjonsresultater.

### Lokal verifikasjon av F2j

31. desember 2026 på docker01. Den ordinære PHP-pakken besto med 867 tester og 7 865 påstander. Med kompilert konfigurasjon og rutecache besto 89 bønnetidstester og [filtesten med de 36 arkivfilene](../tools/mihrab/ReserveFilesTest.php) med henholdsvis 1 219 og 562 påstander. Fengselsregisteret, 46 Python-tester, fem Mihrab-tester, begge JavaScript-testfilene og den isolerte vedlikeholdstesten besto.

- Alle tre fengslene ble kontrollert med tilgang til januar–desember 2027 allerede 31.12.2026. Testene dekker også Automatikk ved åpning og utløp, manglende eller skadde måneder, nytt valg av tilgjengelige ark, avvik på ett minutt og skuddåret 2028 med simulerte IRN-data. Ingen reserve ble tillatt for 2028. Samleutskriften brukte bare lokale data.
- Chromium ga 84 kontrollerte PDF-er med 186 A4-sider. Enkeltark, januar–mars, februar–desember og hele 2027 ga henholdsvis 1, 3, 11 og 12 sider. Årsutskriftene med Mihrab alene og med simulert samsvarende IRN for januar hadde riktig kilde på hvert ark. Alle datoer og fem klokkeslett ble kontrollert mot månedsfilene. Nettlesertesten kontrollerte ett utskriftskall og retur til riktig fengsel og måned, også ved årsskifte og simulert avbrudd.
- [Produksjonskontrollene besto 31. desember 2026](server-changes.md#produksjon-f2j-2026-12-31). Fysisk prøveutskrift følges fortsatt opp separat.

### Verifikasjon av F2i

31. desember 2026 på docker01. Full PHP-pakke med SQLite i minnet besto med 860 tester og 7 355 påstander. Fengselsregisteret, 46 Python-tester, fem Mihrab-tester, to JavaScript-testfiler og den isolerte vedlikeholdstesten besto. [Privat filtest](../tools/mihrab/ReserveFilesTest.php) ga 366 påstander, også med kompilert konfigurasjon og rutecache. Filkontroll, flytting, godkjenning, aktivering og deaktivering ble prøvd i isolert lager.

Alle 5 475 tider ble kontrollert mot beregningen. Chromium viste riktige rader i alle 36 måneder. Forhåndsutskrift, avvikssperre og retur ble prøvd. Alle 72 PDF-er med lokal reserve eller simulert samsvarende IRN hadde én A4-side, alle datoer og riktig kilde. E-post ble simulert med åpne hendelser, filskade, avvik, endret verifikasjon og utløp.

[Produksjonskontroll 31. desember 2026](server-changes.md#produksjon-2026-12-31). Prosjekteier bekreftet 36 validerte filer, 1 095 kalenderdager og 5 475 bønnetider. Administrasjon, Automatikk, nettsidevisning og utskrifter besto. Overvåkingsjobbene var registrert og administrasjonen viste undertrykte IRN-påminnelser.

### Verifikasjon av F2g og F2h

30. desember 2026 på docker01. Alle 73 kopierte originalfiler var identiske. Manifestet dekker 83 filer, totalt 84 med manifestet. Ny kjøring uten nett ga identiske CSV-resultater. De tre januarfilene ga 155 av 155 eksakte treff hver. Ingen tidsfiler eller markører i Git.

Hele PHP-pakken i isolert Docker-kopi med SQLite i minnet besto med 853 tester og 7 237 påstander. Fengselsregister, fem Python-tester og seks nye regresjonstester besto. Med kompilert konfigurasjon og rutecache besto også kontrollen med de faktiske filene og simulerte IRN-svar. Chromium bekreftet alle 465 tider på skjerm og utskrift, én dialog, én A4-side, riktig retur og sperre ved avvik. Tekstkontroll av seks PDF-er bekreftet kilde og alle 31 datoer. Aktivering og tilbaketrekking ble prøvd i midlertidige mapper.

Testene ble gjennomført før overføring og aktivering i produksjon.

### Verifikasjon av F2b

Følgende tester ble kjørt lokalt før deploy til `fa65fea`. Se [prosjekteiers direkte API-oppslag](bonnetider-kilder-og-reserve.md#korrigering-for-ilseng) for resultatene fra Stange.

- Lokalt besto 847 PHP-tester med 7 134 påstander. Avgrenset ny kjøring med kompilert konfigurasjon ga 45 beståtte tester. Fengselsregisteret besto kontrollen.
- Isolert schedulerprøve viste at 199 ble hentet og vist uten ny kildehenting ved sidebesøk. Egne prøver dekker feil stedsnavn, kommune, kommunekode, ID, tidligere cachenøkler og hendelser med aktive og utgåtte steder.
- Chromium med isolert filcache og syntetiske data ga ett A4-ark og riktig retur for komplett desember ved alle tre fengsler. Delvis måned og tom januar åpnet ingen dialog.

### Verifikasjon av den opprinnelige S1- og F2-leveransen

- Lokalt Docker-miljø med Laravel 9.34.0, nettverk av, SQLite i minnet, syntetiske svar og `APP_URL=http://localhost:8086`. Hele den ordinære pakken besto med 842 tester og 7 066 påstander. Fengselsregisteret besto kontrollen. I tillegg besto 26 tester for S1 og F2 med kompilert konfigurasjon og rutecache. De oppdaterte kontrollblokkene ble syntakssjekket uten bruk av produksjonsnøkkel.
- Python besto 46 tester og Node besto begge JavaScript-testfilene. Midlertidig Chromium-prøve med isolert filcache dekket tom, delvis og full måned ved hvert fengsel. Bare komplett måned ga dialog, én A4-side og retur til riktig måned. Prøven simulerte dialogen og brukte nettleserens PDF-utskrift.
