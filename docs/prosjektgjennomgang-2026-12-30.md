# Prosjektgjennomgang av innsatt.no for 2027

**30. desember 2026 · Grunnlag `main` ved `8492e07` · Beslutningsgrunnlag for første kvartal**

[Utviklingsplanen for 2027](utviklingsplan-2027.md) viser gjeldende prioritering og status. Denne gjennomgangen beskriver utgangspunktet før tiltakene.

## 1. Sammendrag

Innsatt.no har et godt utgangspunkt for å betjene flere fengsler. En ansatt kan skrive ut dagens TV-guide med ett klikk fra riktig forside. Tjenesten har lokal reserve for flere eksterne kilder, en felles administrasjon og omfattende regresjonstester. Den største praktiske svakheten er at en tilsynelatende vellykket handling kan gi feil resultat. Utskriftsdialogen åpnes også for manglende data, Dagens ord kan bytte fengsel ved fanebytte, og statistikken kan telle et besøk på Ilseng-forsiden som en TV-utskrift.

**Avklar to forhold straks.** Kartlegg den tokenbaserte API-ruten og versjonen som faktisk kjører, på grunn av et kritisk sikkerhetsvarsel. Kontroller også at januar har bønnetider for alle tre stedene før utdeling. [Oppfølgingen av S1 og F2](oppfolging-s1-f2-2026-12-30.md) dokumenterer rutebruk, offentlige januartider og skrivebeskyttede kontroller for drift.

**Bruk deretter januar på tillit til tjenesten.** Sørg for at anonym innsending utelater kontaktfelt, avgrens analyse på følsomme sider, stopp utskrift av rene feilmeldinger og korriger målegrunnlaget. Forbered oppgradering og gjenoppretting samtidig. En større utvidelse bør vente til de viktigste utskriftsløpene er prøvd på utstyret ansatte bruker.

### Grunnlag og lesemåte

Gjennomgangen omfatter prosjektregler, README, fag- og driftsdokumentasjonen i `docs/`, historisk analyse, `project.yaml`, den avsluttede værplanen `work-packages/INNSATT-002.md`, Git-historikk, ruter, applikasjonskode, visninger, konfigurasjon, migreringer, skript, låsefiler og tester. Jeg fant ingen samlet, aktiv utviklingsplan for 2027 i de versjonerte filene. Historikken viser blant annet utvidelse til Kongsvinger (`48fd688`, `93b1c39`, `a7862a8`), kontekstnavigasjon (`9ff3878`), testisolasjon (`2d19da4`), sesongbytte (`d61e9a4`), automatikk (`38d7010`) og Clarity (`7f0bc0e`, `abb26bc`). Dagens kode og kjørte kontroller veier tyngst.

- **Feil** betyr reprodusert feil eller en entydig konflikt i aktiv kode. **Observasjon** er bekreftet oppførsel eller måling. **Risiko** beskriver en mulig konsekvens som krever flere opplysninger. **Forslag** angir ønsket utvikling.
- **Kritisk** krever avklaring straks, **Høy** bør tas tidlig i kvartalet, **Middels** planlegges etter nytte og **Lav** kan tas med beslektet vedlikehold. Sikkerhetsdatabasenes alvorlighetsgrader er egne vurderinger.
- Anslagene er omtrentlige persondager for én kjent utvikler inklusive lokale tester. Én dag er om lag 7,5 timer. Venting på leverandør, godkjenning, drift og utrulling kommer i tillegg. Flere tiltak deler arbeid. Estimatene skal ikke summeres ukritisk.
- Filnavn uten katalog viser normalt til `app/Services/`, `app/Http/Controllers/` eller `resources/views/`. Målinger er lokale. Ingen produksjonstilgang, reelle skjemaer, rålogger, kontoer, databasekopier eller aktive sikkerhetstester inngår.

## 2. Det som fungerer godt og bør beholdes

| Område | Hvorfor det har verdi |
| --- | --- |
| Fengsel i URL | `PrisonContext`, rutemønsteret i `routes/web.php` og `config/prisons.php` lar ansatte arbeide i ulike faner. Prefiks går foran query. Behold felles kontrollere, uavhengige lokale datasett, funksjonsbrytere og `prisons:validate`. |
| TV og fotball | `TvGuideService`, `WeeklyFootballTvController` og testene for VG, Strim og Kongsvinger skiller konkrete sendinger fra kamper. Behold VG-start i Oslo, reprise foran direkte, ukjent ved usikkerhet, filtrering av studio og natt til mandag før 06.00. Side og plakat bygger på samme lokale data. |
| Utskrift som arbeidsflyt | `partials/print-redirect.blade.php` håndterer dialog, engangsretur og avbrytelse. Kalenderen har periodevalg på tvers av år. Oppgavebanken og Dagens ord bruker stabile ID-er. Flere oppskrifter kan skrives ut sammen. |
| Datakvalitet og drift | Separate kildekontroller, låser, reservecacher og `ExternalDataMonitor` reduserer støy ved kortvarige feil. Fangenytt verifiserer dokumenter før publisering. Serverkontroll skiller privilegert innhenting fra Laravel. |
| Innhold og automatikk | Lokale nyheter bruker offentlige teasere og eksplisitte verter. Kuraterte nyheter har godkjenning. Sesongbytter har historikk og tilbakeføring. `TimedVisibilityService` og `PlannedSiteChangesService` knytter synlighet til adminoversikten. |
| Testbarhet | Testmiljøet avviser andre databaser enn SQLite i minnet. Det finnes tester for fiktivt fengsel, feilsvar, datooverganger, duplikater, livekamper, utskrift og varsling. Behold disse som sikkerhetsnett gjennom oppgradering. |

## 3. Sikkerhet, personvern og avhengigheter

### S1 · Kritisk · Risiko · Avklar API og låst rammeverk straks

`composer.lock` og lokal `vendor/composer/installed.json` viser Laravel **9.34.0**. Driftsloggen 24. oktober oppgir **9.52.20**. Begge omfattes av [Laravels varsel om TokenGuard, CVE-2026-114509](https://github.com/laravel/framework/security/advisories/GHSA-f9x3-7vq9-cph6). `routes/api.php:17` registrerer `/api/user` med `auth:api` og `config/auth.php:44–48` velger token. Jeg fant ingen tilsvarende tokenkolonne i prosjektets migreringer. Senere produksjonskontroll bekreftet 9.52.20, ingen tokenkolonne eller brukerrader og ingen observerte kall til ruten 16.–30. desember. Admin bruker egen sesjonskontroll. Det er ingen påvisning av innbrudd eller omgåelse av admin.

**Tiltak og gevinst** (0,5–1 dag for avklaring, deretter 1–3 dager for avgrensning). Sammenhold installert versjon, publiserte ruter, avhengige klienter og eventuelle leverandørrettelser med godkjent release. Fjern eller steng ubenyttet API etter avklaring. Er det i bruk, prioriter støttet, rettet autentisering, eksplisitt tillatte svarfelt og tester for avvist og godkjent tilgang. Reduserer risiko for uautorisert tilgang og for å gjeninnføre eldre kode ved neste installasjon.

### S2 · Høy · Observasjon og risiko · Låsefilene har omfattende etterslep

Begge låsefiler har siste Git-endring i `bd7975a` fra juni 2025. Kontroll 30. desember uten installasjon ga følgende.

| Kontroll | Resultat | Tolkning |
| --- | --- | --- |
| `composer audit --locked` | 136 varsler i 22 pakker. 1 kritisk, 32 høye, 84 middels, 19 lave. | 133 treff i 20 pakker i låsefilens ordinære `packages`-del, inkludert det kritiske. Resten i utviklingsdelen. `fzaninotto/faker` er forlatt. |
| `npm audit --package-lock-only --ignore-scripts` | 79 berørte pakkeoppføringer. 10 kritiske, 43 høye, 20 moderate, 6 lave. | Blant annet byggkjeden rundt webpack. Direkte treff omfatter Axios, BrowserSync, Mix og Lodash. Kartlegg hvilke filer som faktisk bygges og sendes til nettleseren. |

Tallene har ulike enheter og er ingen opptelling av utnyttbare feil i produksjon. Eksempelvis gjelder [CVE-2024-52301](https://github.com/laravel/framework/security/advisories/GHSA-gv7v-rgg6-548h) den låste Laravel-versjonen under en bestemt PHP-innstilling, mens 9.52.20 ligger etter rettelsen i 9.x. [Livewire-varselet CVE-2024-47823](https://github.com/livewire/livewire/security/advisories/GHSA-f3cx-396f-7jqp) omfatter låst 2.10.7. Lokal ruteliste viste fem Livewire-ruter. Jeg fant ingen aktiv opplastingskomponent som bekrefter praktisk eksponering.

**Tiltak** (1–3 dager til sortering, se T1 for migrering). Lag en liste over berørt kjøretid, bygg og test med ansvarlig og frist. Prioriter tilgjengelige funksjoner og fjern overflødige pakker etter brukskontroll. Kjør nye revisjoner med hver låsefilendring. Unngå ukritisk automatisk retting. Uten dette vokser både eksponeringen og kostnaden ved neste oppgradering.

### S3 · Høy · Feil · Anonym innsending kan lagre kontaktopplysninger

`feedback/create.blade.php:166–185` endrer bare om kontaktfeltene er obligatoriske. `StoreFeedbackSubmissionRequest` tillater verdier også ved anonymt valg, og `FeedbackSubmissionController::store` lagrer dem. En isolert test med fiktive felt ga samtidig anonymmarkering, navn og e-post i testposten. Adminlisten og e-postmalen skjuler feltene ved anonymt valg. Dette er en lagringsfeil selv når visningen skjuler dem. Antall eventuelt berørte virkelige innspill er ukjent.

**Tiltak** (0,5–1 dag). Utelat feltene på serveren før duplikatkontroll og lagring. Deaktiver dem i nettleseren ved anonymt valg. Test bytte fra kontakt til anonym, forhåndsutfylling, valideringsfeil og innsendt skjema uten JavaScript. Kontroller at lagrede kontaktfelt er tomme. La ansvarlig vurdere eldre data etter en særskilt prosedyre. Det beskytter avsenderens valg og reduserer behov for etterarbeid.

### S4 · Høy · Feil · Direkte åpnet forslagsskjema kan avvise gyldig innsending

Ved åpning uten fengselsparameter lager `FeedbackSubmissionController::feedbackPrison` og `FeedbackProtection` et skjematoken uten fengsel. I Chromium endret `layouts/app.blade.php` deretter skjemamålet til standardfengselet. En tilsvarende lokal innsending ga feil på `form_token`. Når ny visning fortsatt mangler kontekst, kan forsøket gjenta seg. Rene HTTP-tester som lager token selv ser ikke JavaScript-endringen.

**Tiltak** (0,5–1 dag). Bruk samme eksplisitte kontekst ved visning, signering, POST og retur. La serveren bygge endelig skjemamål. Behold avvisning av reelle kontekstbytter. Test bokmerke og alle tre innganger i nettleser. Gevinsten er at brukere slipper å gi opp eller sende teksten flere ganger.

### S5 · Høy · Risiko · Avgrens Clarity og gjennomgå dataløpet

Felleslayouten laster Clarity med mindre `disable-analytics` er satt. Lokal HTML inneholdt taggen på innlogging, `/adm`, forslag og visitasjon. Aktivitetsrom var unntatt. Nettverkskallene var blokkert under nettleserkontrollen. Dette bekrefter innlasting i malen, ikke hvilke data Microsoft mottar. Jeg fant ingen generell samtykkestyring i koden. Ekstern løsning, maskering og kontoinnstillinger må avklares.

**Tiltak** (1–2 dager for avgrensning, 2–5 dager for gjennomgang). Bruk en kort tillatelsesliste over vurderte offentlige sider. Utelat admin, skjemaer, visitasjon, aktivitetsrom og utskrifter. Avklar egen behandling av nettadresser som røper fengsel eller interesse for bønnetider. Kontroller informasjon, gyldig forhåndssamtykke der det kreves, tilbaketrekking, formål, behandlingsgrunnlag, databehandleravtaler, overføringer, lagringstid og behov for personvernkonsekvensvurdering. Prøv avslag og tilbakekall med syntetisk trafikk. Vurder å pause sporingen til forholdene er avklart. Det begrenser unødvendig registrering på delte maskiner.

Se [Datatilsynets veiledning](https://www.datatilsynet.no/personvern-pa-ulike-omrader/internett-og-apper/bruk-av-informasjonskapsler-og-andre-sporingsteknologier/innledning/), [Microsofts samtykkegrensesnitt](https://learn.microsoft.com/en-us/clarity/clarity-consent-api-v2) og [begrensninger ved URL-maskering](https://learn.microsoft.com/en-us/clarity/setup-and-installation/clarity-masking). Rapporten er ingen juridisk samsvarserklæring.

### S6–S9 · Andre sikkerhets- og personverntiltak

| ID og vurdering | Belegg og konsekvens | Anbefalt tiltak og nytte |
| --- | --- | --- |
| S6 · Høy · Risiko · 0,5–2 dager til avklaring | `VisitationController`, `routes/web.php` og `visitation/index.blade.php` leverer hele det konfigurerte utvalget til nettleseren på en offentlig web-rute. Funksjonsbryteren velger fengsel, den autoriserer ingen bruker. | Avklar med fengslene om informasjonen skal være offentlig. Ved behov begrens til godkjent ansattflate. Unngå historikk over trekninger. Avklar også bruk av personnavn i oppdragshjulet. |
| S7 · Høy · Risiko · 2–5 dager, mer ved ny identitetsløsning | `AdminAuthController`, `AdminAuthenticated` og `config/admin.php` bruker én konfigurert identitet og et sesjonsflagg. Passordhash, sesjonsfornyelse, utlogging, CSRF og innloggingsgrense finnes. Ingen individuell rolle eller ekstra faktor er synlig i appen. | Bekreft eventuelt ytre vern og faktisk antall operatører. Prioriter flerfaktor, korte adminøkter, tilbakekalling og sporbarhet ved sletting, publisering og sesongbytte. Unngå fritekst i hendelsesloggen. |
| S8 · Høy · Risiko · 1–3 dager | `emails/feedback/new-submission.blade.php` sender hele meldingen i e-post. Sletting i admin fjerner ikke postkopier. `config/logging.php` peker normalt på én loggfil. Statistikksamleren har nettverksidentiteter i SQLite selv om JSON er aggregert. | Vurder bare type og beskyttet adminlenke i varsel. Oppgi hva «anonym» omfatter. Fastsett tilgang, sletting og rotasjon også for e-post, logger og backup. Kontroller rå feilmeldinger i `QuizController` og `FangenyttCheck`. |
| S9 · Middels · Risiko · 1–3 dager | `Http/Kernel.php` viser ingen samlet policy for CSP, innramming, HSTS og referanseinformasjon. Lokale Bootstrap-filer brukes sammen med ekstern Font Awesome, bilder og inline-skript. `config/session.php` har HttpOnly, Lax og produksjonsavhengig Secure. | Kontroller faktiske HTTPS-svar, proxy, sesjonsflagg, debug, tilgang til statistikk og nøkkelrutiner hos drift. Innfør CSP i rapportmodus først med begrenset datainnsamling. Avklar fontlisens og test uten eksterne ressurser. Forebygger både informasjonsdeling og ødelagt utskrift. |

Hemmeligheter skal fortsatt settes utenfor Git. Bønnetidsnøkkelen kommer nå fra `config/services.php`, i motsetning til den historiske analysen. Ingen verdier ble hentet fra privat miljøfil til rapporten. Det er ikke utført full historisk hemmelighetsskanning.

## 4. Praktiske funn, funksjoner og utskrift

### Hva ansatte faktisk må gjøre

Antall aktiveringer fra fengselsforsiden til utskriftsdialogen med vanlige standardvalg, basert på lenker og utskriftsmaler. Valg inne i skriverdialogen kommer i tillegg. Dette er en gjennomgang av grensesnittet, ingen tidsstudie med ansatte.

| Oppgave | Aktiveringer | Vurdering |
| --- | ---: | --- |
| Dagens TV-guide | 1 | Behold snarveien. På ordinær utskrift filtreres programmer som har startet. Admin kan velge dato og hele dagen. |
| Dagens ord | 1 | Selve teksten skriver ut. Overskriften åpner i stedet tekstlisten. |
| Bønnetider denne eller neste måned | 2 | Begge valgene finnes på månedsvisningen. Vis datadekning før utskrift. |
| Månedskalender for inneværende måned | 2 | Lett å få ett ark. Gjør omfanget tydelig ved egendefinert periode. |
| Fotball på TV, standarduke | 2 | Neste uke, utvidet utvalg eller repriser krever flere valg. Bevar valgene ved retur. |
| Én oppskrift via fellesvalget | 3 | Åpne, kryss av, skriv ut. Flere oppskrifter deler samme dialog. |

En innsatt som får et løst ark kan verken se en advarsel på forsiden eller følge en interaktiv lenke. Fengsel der det er relevant, dato eller periode, kilde, sidetall og eventuell usikkerhet må derfor være lesbare på selve arket. Bruk tekst og form i tillegg til farge. Et nytt utskriftsvalg bør ikke legges foran ettklikksvalget for TV.

### F1 · Høy · Feil · Fanebytte endrer fengsel for Dagens ord

`layouts/app.blade.php:98–149` henter `/header-message` uten fengsel ved ny synlighet og ved tidsstyrt oppdatering. `HeaderMessageController` gjengir `partials/daily-word.blade.php` med standardkontekst. I en lokal Chromium-prøve endret både tekstliste og utskriftslenke seg fra Ilseng og Kongsvinger til Ringerike etter simulert `visibilitychange`. Resten av siden ble stående på riktig fengsel.

**Tiltak** (0,5–1 dag). Send fengselet i URL-en til fragmentet, og generer lenker og retur på nytt fra samme kontekst. Test to faner, midnatt, klokkestilling og avbrutt utskrift. Da kan ansatte gjenoppta arbeidet uten utilsiktet bytte av forside. Behold den stabile tekst-ID-en.

### F2 · Høy · Feil og risiko · Tomme eller feilaktige bønnetider kan nå papir

[Kontrollen 26. desember](undersokelse-bonnetider-2026-12.md) dokumenterte gyldig tilgang, full desember og tom januar for alle tre steder. Den 30. desember hadde IRNs offentlige kalender full januar for de tre kommunene. [Produksjonskontrollen viste fortsatt tom januar og ingen lesbar reserve](oppfolging-s1-f2-2026-12-30.md#produksjonsresultater-30-desember-2026). `CheckOtherExternalData` tar med neste måned først innen sju dager før månedsskiftet. Det gir kort frist til å skaffe ark før helg og høytid.

`PrayerTimeService::normaliseDay` validerer datoformat og tegnmønster. En lokal simulering av januar godtok en desemberrad med klokkeslettet `28:76` og en januarrad uten tider. `recordCoverage` undersøker om datoen finnes. Ved fletting erstatter sist mottatte rad hele datoen, også når felt mangler. Nyankomne eldre datoer kan komme sist. `PrayerController` viser feil først når listen er tom. Dette er funn med konstruerte data, ingen påstand om at leverandøren har sendt slike tider.

**Tiltak** (kontroll straks, 2–4 dager til retting). Avklar dekning og publiseringsfrist med kildeansvarlig. Valider stedstilknytning, riktig måned, unike datoer og gyldige klokkeslett. Definer faglig hva som kan mangle. Sorter datoer, bevar tidligere bekreftede verdier og vis hull eksplisitt i admin, på siden og på arket. Skill ufullstendig fra komplett måned. Vis hvor langt frem hvert sted har brukbare tider. Avklar tidligere forhåndshenting og lagring med leverandøren. Unngå automatisk bytte til annen beregningsmetode uten faglig godkjenning.

### F3 · Høy · Observasjon · Automatisk utskrift starter også ved manglende data

`pdf.blade.php`, `pdf-ilseng.blade.php` og `prayer/print.blade.php` inkluderer utskriftskoden også når bare feilmelding og tomt oppsett vises. I test åpnet alle fire tomtilfellene dialog én gang. Hvert ga én side ved PDF-generering. En bruker kan avbryte. Faktisk papirforbruk er ukjent.

**Tiltak** (1–2 dager). Start automatisk bare med brukbart innhold. Gi «Prøv igjen» og «Tilbake» ved tomt svar, og vis manglende kanaler eller dager før eventuell eksplisitt utskrift av delvise data. Behold normal automatisk dialog og engangsretur. Test også siste program for dagen og reserve fra riktig dato. Rett kildefoten i bønnetidsmalen som viser samme gamle `/bonnetider` for alle fengsler.

### F4 · Høy · Risiko · Quiz og ordjakt kan gi feil ark eller fasit

`QuizController` skriver alle resultater til én sesjonsnøkkel, `generated_quiz`. To quizer i forskjellige faner kan dermed gi fasiten fra den sist genererte. `WordSearchController` gir oppgavene ID, men lager en ny hvis den valgte er borte. Listen i sesjonen vokser ved hvert nye spill. Skjerm, utdelt oppgave og senere fasit kan avvike.

**Tiltak** (2–3 dager). Bruk samme oppgave-ID på skjerm, ark, fasit og retur, med en kort lesbar kode på papiret. Begrens antall og levetid i sesjonen. Vis «Oppgaven er utløpt» ved ukjent ID. Test A og B i to faner, tilbake, utløp og ny utskrift. Bruk mønsteret i `TidsfordrivPuzzleBank` der det passer. Fengsel skal fortsatt følge URL-en.

### F5–F14 · Andre funksjonsfunn

| ID og vurdering | Belegg og risiko ved å la det stå | Tiltak og ønsket resultat |
| --- | --- | --- |
| F5 · Høy · Observasjon · 2–4 dager | `TidsfordrivController::printSudoku` tillater 1–6 sider à ni brett. `SudokuService::get` gjør ett sekvensielt eksternt kall per brett med åtte sekunders tidsgrense. Opptil 54 kall, og én feil kan avbryte alt. Tjenesten leser `env()` direkte, variabelen mangler i `.env.example`. | Flytt nøkkeloppslag til konfigurasjon. Avklar leverandørens vilkår for et lite forhåndsvalidert lager eller lokal oppgavebank. Behold kontroll av løsning. Valider sider og nivå før arbeid, sett samlet tidsbudsjett og test utfall sent i serien. [Laravel beskriver begrensningen ved konfigurasjonscache](https://laravel.com/docs/9.x/configuration#configuration-caching). |
| F6 · Middels · Observasjon · 1–2 dager | `WeeklyFootballTvController::render` filtrerer på kildeangitt direkte og eventuelt reprise. Beskrivelsen av utvidet utvalg lover alle identifiserbare kamper. Ukjent sendetype filtreres bort. `AdminTvPrintController` stopper ved +13 dager mens forhåndshenting går til +14. | Presiser filterteksten og hvorfor sendinger mangler. Avklar om +14 bare skal være nattdekning. Test ulikheten eksplisitt. Behold separate sendinger, avvis studio og unngå å røpe resultat ved reprise. |
| F7 · Middels · Risiko · 2–4 dager | `SchibstedCompetitionService:65–78` avviser tomme kamp- og tabellister når begge er tomme. En enkelt tom del kan passere denne kontrollen og erstatte en mer komplett reserve. Carabao Cup krever ikke tabell. | Prøv tom tabell med gyldige kamper og omvendt per turnering. Bevar siste gode del fra riktig sesong ved uventet bortfall. Merk separat alder og levende resultater. Unngå å fremstille manglende resultater som null. |
| F8 · Middels · Observasjon · 2–4 dager | `Console/Kernel.php` avslutter håndballoppdatering ved inngangen til 21. desember, mens knappen fortsatt vises i `tv/guide.blade.php:384`. `HandballEuroService` har årsspesifikke unntak. `RefreshExternalData::refreshFootball` fortsetter å sjekke to endepunkter for fotball-VM 2026 normalt hver halvtime. | Gi mesterskap start, slutt, sluttkontroll og tydelig arkivstatus. Bevar sluttdata før nedtrapping. Ved normal rytme kan VM alene utgjøre 96 endepunktoppdateringer i døgnet. Registrer alle synlige overganger i Automatikk. |
| F9 · Middels · Risiko · 0,5–1 dag | `MonthCalendarController::print` begrenser hvert år, men hele intervallet 1970–2099 kan gi 1 560 månedsark i samme forespørsel. Dette ble ikke kjørt. `PrayerController` tillater ±1 måned, mens `prayer/index` alltid tilbyr å gå videre. Ugyldig neste steg går til nåværende måned. | Vis antall sider før bestilling, foreslå håndterlige delperioder og sett grense etter behov. Skjul eller forklar månedsvalg utenfor tilgjengelig vindu. Reduser feilvalg og unødig rendering. |
| F10 · Høy · Avklaringsbehov · 0,5–1 dag | `FlagDayService::forYear`, `PrisonCalendarController` og `FlagDayTest` utelater 21. februar 2027. [UDs oversikt](https://www.regjeringen.no/no/dep/ud/dep/diplomatiske-forbindelser-og-protokoll/norges-flagg-forskrift/id449230/) og [høringen høsten 2026](https://www.regjeringen.no/no/dokumenter/horing-forslag-til-endringer-i-forskrift-om-bruk-av-statsflagget-og-handelsflagget/id3179055/) må ses i sammenheng. Et forslag er ikke et endelig vedtak. | Kontroller vedtatt tekst og ikrafttredelse før flaggdagsoversikten for 2027 distribueres. Lagre kilde og gyldighetsperiode. Samkjør «Dagen i dag», forside og kalender, også historiske datoer og eventuelle særskilte valgdager. Ingen korrigering av enkeltdato anbefales før avklaring. |
| F11 · Middels · Feil · 0,5 dag | `recipes/index.blade.php` tillater «Skriv ut valgte» uten avkrysning. `RecipeController::printSelected` gir da 404. Alle avkrysningsboksene har samme etikett. | Gi lokal valideringsmelding med fokus og inkluder oppskriftstittelen i tilgjengelig navn. Utnytt utstyrslisten ved valg av oppskrifter i avdelinger med begrenset kjøkken. |
| F12 · Middels · Risiko · 1–2 dager | `LocalNewsService:56–145` søker en bestemt versjon av teaser-elementet. Et nytt HTML-format kan gi null treff, bli registrert som suksess og erstatte reserve. Ved delvis utfall kan én fungerende inngang overskrive samlet reserve. | Test gyldig tom side, endret mal og én av to innganger nede. Vis avvik ved brått vedvarende bortfall. Bevar verifisert reserve per kilde og fengsel. Fortsett med eksplisitte verter, normaliserte lenker og offentlig dato. |
| F13 · Middels · Risiko · 1–2 dager | `FangenyttCheck:51–57` hopper over nummer opptil høyeste publiserte nummer. Forsinket lavere utgave kan mangle. `FangenyttController` gir 404 om lokal fil er borte. `ProfessionalResourceController` filtrerer status, kategori, medium og tagger, men eksterne mål kan forsvinne. | Vis hull og manglende filer i admin, med manuell vurdering før import. Registrer siste redaksjonelle lenkekontroll for fagstoff. Behold moderering i `NewsFeedService` og adskill den fra automatisk forsideutvalg. |
| F14 · Lav · Observasjon · 1–2 dager | Spillregler ligger i `ActivityController`, med blant annet skrivefeilen «Dambrettp». `LearningController` leser teoridata fra JSON og angir 6 og 10 sider for heftene. `activity-rooms/index` har midlertidige bookinger i fanen. | Flytt spilltekst til redigerbart katalogformat ved neste innholdsrunde. Dater og fagkontroller teoriheftene, forklar hva som forsvinner når en romfane lukkes, og behold lokal tilstand. Reduser risiko for utdatert papir og tap av oversikt ved vaktskifte. |

## 5. Brukervennlighet, universell utforming og papir

### U1 · Høy · Feil · Ordjakt krever peker

`wordsearch/index.blade.php:50,101–141` bruker tabellceller og pekerhendelser. En hel runde med Tab i Chromium nådde ni kontroller, ingen inne i rutenettet. Legg til navigasjon med piltastene, valg av start og slutt med Enter eller mellomrom, avbryt med Escape og lesbar status. Test uten mus. Anslag 1–3 dager. Dette åpner skjermoppgaven for flere uten å endre papirutgaven.

### U2 · Middels · Observasjon · Lang vei til hovedoppgaven

På Ilseng-forsiden med tom lokal innholdscache kom TV-utskrift ved **14. Tab**. De tre testede forsidene manglet både `main` og `h1`. Det var synlig fokusmarkering på flere kontroller. Aktivitetsrom har tilgjengelig lenkenavn, men inngangen ser ut som en klokke. Den var synlig også ved 320 og 375 piksler, i motsetning til README. I prøven ved 375 pikslers bredde startet TV-knappen omtrent 620 piksler ned på siden uten værkort.

Legg til «Hopp til tjenester», hovedområde, tydelig markering av valgt fengsel og en synlig tekstlenke til aktivitetsrom dersom testen skal fortsette. Grupper sport og øvrige valg etter oppgave. Bruk vanlige lenker for navigasjon fremfor `role="button"`. Behold knappestørrelse og plass for lokale snarveier. Anslag 1–2 dager. Mål hvor raskt en ny bruker finner dagens ark.

### U3 · Middels · Observasjon · Smal skjerm, kontrast og lesbarhet

Ved 320 CSS-piksler fikk bønnetidssiden en dokumentbredde på 352 piksler. `prayer/index.blade.php` har fast kroppsmarg og tabell. Behold alle klokkeslett og begrens eventuell sideveis rulling til en navngitt tabellregion. De tre forsidene hadde ingen horisontal dokumentrulling i samme prøve. Hvit tekst mot den blå standardknappen `#0d6efd` gir beregnet kontrast omtrent 4,50:1, nær terskelen for normal tekst. Kontroller små undertekster, fokus, temabakgrunner og valg i gråtoner. Anslag 1–3 dager.

Bruk [WCAG 2.2](https://www.w3.org/TR/WCAG22/) som testmål, særlig 1.3.1, 1.4.3, 1.4.10, 2.1.1, 2.4.1, 2.4.7 og 3.3.1. En datatabell kan kreve todimensjonal visning. Målingen alene avgjør ikke samsvar. Begge språkvariantene i quiz og tallformater på papir bør også prøves med skjermleser og forstørring.

### U4 · Middels · Observasjon og forslag · Prøveutskrift før komprimering

Chromium 143, A4, lokale filer, uten eksterne fonter og uten skriverdriver. Simulert 30. desember kl. 08 norsk tid, 15 fremtidige oppføringer med samme lange tittelformat per konfigurert VG-kanal. Ingen separat DW-data. `pdftotext` ble brukt til å telle programmarkører og datoer.

| Utskrift | Resultat | Videre kontroll |
| --- | --- | --- |
| Ringerike | 24 kanaler, 360 av 360 markører, 4 sider | Kontroller siste kolonne og kanaltittel over sideskift. |
| Ilseng | 30 kanaler, 450 av 450, 4 sider | Kontroller tett layout med fire kolonner på svart-hvitt-skriver. |
| Kongsvinger | 20 kanaler, 300 av 300, 3 sider | Kontroller at bare lokalt bekreftede tilleggskanaler er med. |
| Bønnetider, simulert desember | 31 datoer på 1 side | Prøv den lille skriften på papir og med svak toner. |
| Desember 2026 til februar 2027 | 3 sider med riktige månedsoverskrifter | Kontroller ukenummer ved årsskiftet, helligdager uten farge og tosidig utskrift. |
| Dagens ord | 1 side | Vurder valgfri flergangsutskrift av mindre kort hvis ansatte ønsker flere kopier. |

Tallene representerer konstruerte eksempler. Tekstuttrekk garanterer ikke at alle bokstaver er synlige. Anslag 1–2 dager for en papirprøve med ansatte. Prøv lange navn, mange kamper, manglende logoer, stor skrift, marger, nytt ark etter avbrudd og om en løs side kan identifiseres. Mål lesbarhet før eventuell reduksjon i sidetall.

### U5 · Middels · Feil · Utskriftsruter behandles ulikt

`NoIndexPrintPages` og JavaScript i `layouts/app.blade.php` gjenkjenner utskrifter med forskjellige stimønstre. Lokale svar for alle tre TV-utskriftene manglet den lovede `X-Robots-Tag`-headeren, men hadde robots-metataggen i `partials/tv-print-head`. Dagens ord med ID etter `/utskrift/` manglet begge. `PrintNoIndexTest` prøver bare ordjakt. Dette viser et avvik fra README, uten at faktisk søkeindeksering er bekreftet.

Merk utskrift på rutenivå og bruk en felles oversikt ved testing av retur, indeksering og statistikk (D1). Behold dokumenterte unntak for blant annet Fangenytt-PDF. Avklar også om manuell dialog i `quiz/print` og `quiz/answer-key` er ønsket. Anslag 1–2 dager. En forutsigbar retur gjør det lettere å skrive ut både oppgaven og fasiten fra samme valg.

## 6. Teknisk forbedring og skalerbarhet

### T1 · Høy · Risiko · Etabler en støttet plattform

- `composer.json` tillater PHP 8.0, men flere låste Symfony-komponenter krever minst 8.1. `Dockerfile.local` og testen bruker 8.1. [PHP 8.1 gikk ut av støtte i 2025](https://www.php.net/eol.php). Dokumentert PHP 8.3 i produksjon har [sikkerhetsstøtte ut 2027](https://www.php.net/supported-versions.php).
- [Laravel 9 mistet sikkerhetsstøtte 6. februar 2024](https://laravel.com/docs/9.x/releases#support-policy). [Laravel 12 og 13](https://laravel.com/docs/13.x/releases#support-policy) har oppgitt sluttdato 24. februar 2027 og 17. mars 2028. Bruk en oppdatert 13.x som planleggingsmål og verifiser støttestatus på beslutningsdatoen. Test på 8.3 og en nyere støttet PHP-gren.
- `compose.local.yaml` bruker MySQL 8.0. Driftsloggen oppgir 8.0.46 i oktober. [Oracle oppgir slutten på 8.0-serien i april 2026](https://docs.oracle.com/cd/E17952_01/mysql-8.0-relnotes-en). Avklar distribusjonens sikkerhetsvedlikehold og faktisk installasjon. Prøv en støttet LTS-serie som 8.4 i eget miljø.

**Rekkefølge** (2–4 dager til kartlegging, 12–25 dager til Laravel/PHP, 3–7 dager separat til databaseprøve). Sikre S1 først. Dokumenter faktisk avhengighetssett og bygg på nytt fra en godkjent låsefil i isolasjon. Avklar Livewire, erstatt forlatt Faker, gjennomgå Fruitcake CORS, PHPUnit, Carbon, HTTP-klient og feilverktøy. Følg oppgraderingsveiledningene hovedversjon for hovedversjon med grønne tester mellom trinnene. Test særlig datodifferanser, skjemaer, sesjoner, rutecache, serialiserte cacher, planlagte oppgaver og PDF-resultater. Prøv databaseendring separat med gjenopprettbar kopi, tegnsett, sortering, låser og transaksjoner. Unngå å kombinere alle endringene i ett produksjonsvindu.

### T2 · Høy · Målt observasjon · Fjern gjentatte oppslag

Spørringsloggen i isolert SQLite, med tomme forretningstabeller etter testoppsett og simulerte kilder, ga følgende per forespørsel. Skjemasjekker er inkludert. Tallene måler arbeid, ikke svartid i MySQL.

| Visning | SQL totalt | Konsentrert arbeid | Simulerte HTTP-kall |
| --- | ---: | --- | ---: |
| Ringerike / Ilseng, hver | 51 | 40 mot sesongvalg | 2 |
| Kongsvinger | 53 | 40 mot sesongvalg | 3 |
| Fotball på TV, Ilseng | 22 | 20 mot sesongvalg | 0 |
| Ordinær TV-utskrift for hvert fengsel | 0 | Lesing fra lokal cache | 0 |
| Admin, standardvisning | 909 | 797 knyttet til `daily_word_statuses` | Ikke målt separat |

`FrontPageController::frontPage` henter valgt sesong og etikett for ti turneringer. `SportsNextSeasonSelectionService` kontrollerer tabell og henter rad flere ganger per turnering. `AdminDashboardController` beregner planen før den begrenses til ti rader. `PlannedSiteChangesService::upcomingDailyWords` går gjennom 400 dager. `DailyWordService::disabledIds` kontrollerer og leser tabellen om igjen.

**Tiltak** (2–4 dager). Hent sesongvalg samlet og les aktive tekster én gang per planberegning. Del data innen samme forespørsel. Unngå langvarig cache som forsinker deaktivering eller sesongbytte. Mål igjen med identisk testgrunnlag. Foreslått aksept er maksimalt to oppslag per tabell for henholdsvis forsidesesonger og ordrotasjonen, og uendret innhold ved 10, 100 og 400 dager. Dette gir raskere admin og mindre trykk på databasen.

### T3–T8 · Tekniske tiltak

| ID og vurdering | Dagens løsning og konsekvens | Anbefaling og gevinst |
| --- | --- | --- |
| T3 · Høy · Risiko · 2–4 dager | Ved kald cache går `LocalNewsService::latestWithStatus` og `NamedayService::forDate` til nett. Kongsvinger kan vente på to sekvensielle nyhetsinnganger og navnedag. `WeatherForecastService::frontPageForecast` er lokal, detaljsiden kan hente. Standard fersk værdata varer 30 minutter mot normal timeskontroll. `TodayController` ga tre simulerte kall ved tom cache. | La forsiden lese gyldig lokal reserve straks. Forny i planlagt jobb med lås, kontrollert pause ved feil og mål for maksimal ventetid. Samordne værintervall med kildevilkår og behov. Mål kald/varm 50- og 95-persentil før og etter. |
| T4 · Middels · Risiko · 1–3 dager | `TvGuideService:111,785` evaluerer reserveoppslaget også ved ferskt treff. `:1282–1334` lagrer datospesifikke reserver og tidsstempel uten utløp. `config/cache.php` har fil som standard og støtte for Redis. Installert Redis sier lite om aktiv driver. | Hent reserve først ved behov. Mål antall nøkler, faktisk størrelse, treff, utkastelser, lagringsplass og låser. Lag selektiv opprydding etter aktivt vindu og åpne hendelser. Beskytt siste gode data og hold generell cachetømming utenfor deploy. |
| T5 · Middels · Risiko · 2–4 dager | `RefreshExternalData::refreshTv` vurderer 23 datoer per utvalg. Med tre fengsler gir det 69 kombinasjoner. Åtte per fem minutter gir teoretisk 96 per time. Fire gir 92, fem gir 115 før ekstra forsøk. `withoutOverlapping` og tunge kilder kan redusere kapasitet. | Mål kø av forfalte datoer, varighet og eldste nødvendige dato. Prioriter i dag, i morgen og natt til mandag. Fordel puljene rettferdig, avklar kildekvoter og vurder felles rådata med strengt separat filtrering. Regnestykket gjelder utvalg, ikke antall nettverkskall. |
| T6 · Middels · Risiko · 1–2 dager | `routes/web.php` knytter `football-team-pages` til eldre lagruter. Tilsvarende prefiksete ruter mangler denne koblingen. Sudoku på skjerm har begrensning, utskrifts-POST og quizgenerering har ingen tilsvarende eksplisitt rutegrense. Delte IP-adresser kan samtidig treffe samme skjema- eller innloggingsgrense. | Definer like regler for samme arbeid, mål 429 per funksjon uten identiteter og prøv samtidige legitime sesjoner. Behold CSRF, skjult felle, token og atomisk duplikatvern. Trafikkavvisning skal fortsatt holdes utenfor kildevarsler. |
| T7 · Middels · Observasjon · 3–6 dager i små trinn | 51 PHP-filer under kontrollere, 84 under tjenester og 122 Blade-maler inklusiv arkiv. Modellene ligger direkte i `app/`. `TvGuideService` har 1 382 linjer, `SchibstedCompetitionService` 1 044. Forsiden dupliserer flere lenker med og uten TV. To TV-maler har nesten lik stil. | Skill normalisering, kildeoppdatering og presentasjon langs eksisterende testgrenser. Gjenbruk `DomesticLeagueController` og `UefaCompetitionController` der reglene er felles. Flytt felles utskriftsstil til en delmal. La særregler være eksplisitte. Beskriv plassering av modeller før eventuell flytting. |
| T8 · Middels · Observasjon · 1–3 dager | `public/css/custom/app.css` er ca. 104 KiB og 2 450 linjer. Logoen er ca. 267 KiB, 1 718 piksler bred og ble vist ved 700 på PC. `layouts/app` går gjennom lenker og skjemaer flere ganger. Klokken oppdateres hvert sekund. | Bruk passende bildevarianter, dimensjoner og lokal reserve for dekor. Mål komprimering i HTTP før konklusjon. Flytt felles kontekst og utskriftsregler til testbare hjelpere. Stans unødig klokkeoppdatering i skjulte faner. Verifiser Mix/Tailwind-bygg separat. |

**Kandidater til opprydding** (Lav, 1–2 dager). `QuizController` bruker `OpenDataQuizGeneratorService`. Undersøk den eldre `QuizGeneratorService`, `Http/Livewire/Celle.php`, `views/tv/ilseng.blade.php`, arkivmaler, eldre logofiler og den kompilerte `public/js/app.js` før videre oppgradering. Ingen sikker konklusjon om all dynamisk bruk. Søk etter indirekte kall, kontroller ruteliste, bygg og tester før eventuell fjerning. Den gamle feildigesten har fortsatt en kommando og tjenesten brukes til rydding.

### T9 · Høy før utvidelse · Risiko · Et fjerde fengsel trenger mer enn én registerpost

`config/prisons.php` gir nå 24, 30 og 20 VG-kanaler for henholdsvis Ringerike, Ilseng og Kongsvinger. Vær, lokalnyheter, TV og bønnetider er aktivert for alle tre. Visitasjon er bare aktiv for Ringerike og Kongsvinger. `KongsvingerTvGuideTest` kontrollerer separat cache. Det er ingen grunn til å bruke et annet fengsels kanaler ved mangler.

- `TvPrintController` velger spesialmal for Ilseng og forsøker å legge til DW for alle andre hvis tilgjengelig. Gjør tilleggskanalen eksplisitt per fengsel, og bekreft lokalt før visning. `WeeklyFootballTvController` har eget Kongsvinger-valg. Tomt utvalg i `TvGuideService` bruker fortsatt en Kongsvinger-tekst.
- `TvGuideService::cacheSelection` godtar både eksakt navn og operasjonsnavn med prefiks i registerrekkefølge. Et nytt navn som begynner med eksisterende slug og bindestrek bør testes med identiske kanaler. Send helst alltid eksplisitt slug. Bønnetider bruker nå steds-ID og periode. Bevar kildeidentiteten og gjør lokale driftsnøkler entydige også ved delt sted.
- `scripts/collect_clarity_statistics.py`, `scripts/generate_admin_statistics.py`, `AdminStatisticsSummary` og PowerShell-menyen har faste fengselsvalg. Utvid med en generert liste over tillatte slugs uten celler, koordinater eller andre interne felt. Versjoner formatet og støtt gamle sammendrag.

Anslag 3–5 dager. Aksept er et fiktivt fjerde fengsel gjennom reell ruteregistrering med alle valg av, deretter på ett om gangen. Kontroller forside, direkte lenke, retur, identisk kanalutvalg, cache, lås, admin, manuell fornyelse og begge statistikkjobber. Eksisterende `PrisonConfigurationTest` setter selv opp en prøverute for det fiktive fengselet.

## 7. Statistikk, drift og gjenoppretting

### D1 · Høy · Feil · Ilseng-forsiden blir en utskrift i statistikken

Direkte kall til `canonical_public_path` i `scripts/collect_page_visitors.py:54–57,94–118` og deretter `function_name` og `is_print_path` i `scripts/generate_admin_statistics.py:42–76` ga følgende. Ingen trafikklogger var nødvendige.

| Inngang | Lagret eller normalisert sti | Kategori | Regnes som utskrift |
| --- | --- | --- | --- |
| `/ilseng` | `/print-ilseng` | TV-utskrifter | Ja |
| `/ringerike` og `/kongsvinger` | Uendret | Andre funksjoner | Nei |
| `/ilseng/bonnetider` | Uendret | Andre funksjoner | Nei |
| `/ilseng/champions-league/print` | Uendret | Andre funksjoner | Nei |
| `/quiz/fasit` | Uendret | Quiz | Nei |
| `/ilseng/dagens-ord/utskrift/id` | Uendret | Andre funksjoner | Nei |

Feilen gjelder forespørsler som kvalifiserer i innsamleren. Størrelsen i publiserte tall avhenger av versjon og loggdekning. I tillegg kan `/fangenytt/{nummer}/pdf` passere stifilteret som side. Innsamleren bruker normalt GET for menneskelige visninger, så Sudoku-POST er heller ingen direkte papirteller. `print_statistics` og daglige summer har egne SQL-regler.

**Tiltak** (2–4 dager). Fjern den foreldede omkodingen av Ilseng. Innfør én testet ruteoversikt for forside, utskriftsåpning, fasit, dokument og tekniske kall på tvers av PHP og Python. Skill HTTP-metode og normalisert prefiks. Versjoner klassifiseringen, merk brudd i tidsserien og avstem dag, uke og admin. Historiske aggregater som har slått sammen to stier kan ikke fordeles sikkert uten godkjente kildedata. Unngå å bruke disse tallene til papirbudsjett eller rangering av fengsler.

### D2 · Middels · Forslag · Bruk eksisterende statistikk til beslutninger

`docs/undersokelse-clarity-statistikk.md` oppgir 318–383 Clarity-økter per uke i fire perioder. De følger søndag–lørdag. Nginx-rapporten går mandag–søndag. Den separate innsamleren er dokumentert installert 28. desember. Den tar prosjekt- og URL-sammendrag kl. 00.05 Oslo, med estimerte rullerende vinduer. Gruppeverdier kan overlappe. Nginx krever normalt to distinkte sider i en antatt menneskeøkt og kan underrepresentere effektive ettklikksbesøk. Delte PC-er kan samle flere personer i samme estimat.

**Etter 14 og 30 gyldige innsamlinger** (1–2 dager). Følg [driftsplanen](clarity-statistikk-drift.md). Kontroller hull, begge uttrekk, tidssoner, klassifiseringsversjon og samtykkedekning. Sammenlign trender på samme perioder uten å legge sammen seriene. Etter D1 kan mange åpninger og lang tid til riktig ark begrunne en snarvei. Gjentatte klikk kan begrunne en brukertest. Valider med frivillig, anonym tilbakemelding fra ansatte før prioritering. Unngå enkeltopptak, brukersporing, små identifiserbare grupper og slutninger om fysiske utskrifter fra `afterprint`.

### D3–D7 · Driftstiltak

| ID og vurdering | Belegg og risiko | Tiltak og aksept |
| --- | --- | --- |
| D3 · Høy · Risiko · 1–3 dager | `Console/Kernel.php` kjører kildejobber og evaluering hvert femte minutt med overlappsvern. Jobbene kan vente på hverandre. `ExternalDataMonitor` ser bort fra gamle kontroller. Stopp i cron kan dermed også stoppe varsling. | Følg siste fullførte kjøring og varighet utenfor Laravel. Varsle ved flere uteblitte kjøringer, stans i statistikk, mislykket e-post eller utdatert APT-status. Test med isolert stanset prøvejobb. |
| D4 · Høy · Observasjon · 2–3 dager | `ExternalDataMonitor::isCritical` returnerer tidlig ved brukbare data. `SchibstedCompetitionService` kan markere enhver lagret tabellstruktur som brukbar etter feil. Seks timer er ingen garanti for e-post. `AdminExternalDataStatusService` tar med historiske bønnerader uten å filtrere på `active_until`. | Vis datadekning, alder og tidspunkt separat. Skill manglende, avvikende, utløpt og forsinket. Behold akuttvarsling for faktisk bortfall. Test gammel reserve, ny suksess ved annet sted og tidligere utløpt hull. |
| D5 · Høy · Risiko · 2–5 dager | [Driftsveiledningen](server-changes.md) beskriver manuell deploy og mangler verifisert tilbakeføringskommando. `tools/windows/innsatt.ps1` kaller et serververktøy. Konfigurasjonskopier og SQLite-rutiner er omtalt. Komplett, prøvd gjenoppretting er ikke dokumentert. | Avtal mål for akseptabelt datatap og nedetid. Øv på separat maskin med godkjent materiale, mål tid og dokumenter rekkefølge og kontrollpunkter. Se sjekklisten nedenfor. |
| D6 · Middels · Risiko · 1–2 dager | [Vedlikeholdsplanen](server-maintenance.md) har ukentlig kontroll, månedlig vedlikehold og åpne punkter om pakkelås og tredjepartskilder. Feil etter 16. desember ble rettet 28. desember. APT-timeren bruker systemtid, Laravel angir Oslo. | Kontroller tidssone og rekkefølge gjennom sommertid, siste mottatte status, loggrotasjon, disk og pakkehold. Sammenhold installert skriptversjon og systemd-enheter med Git, inkludert separat Clarity-kopi. |
| D7 · Middels · Risiko · 0,5–1 dag | `tools/windows/innsatt.ps1` kobler refresh og warm med `&&`. Delvis feil i første steg kan hindre planlagt oppvarming. Ukesrapportens cron `5-59/5` utelater minutt 00 hver time på mandager. | Vis utfallet av begge operasjoner og tilby målrettet nytt forsøk. Avstem rapportens faktiske intervall med dokumentasjon. Test kildefeil, ufullstendig søndag og ny levering uten duplikat. |

**Gjenoppretting og releasekontroll for D5**

1. Registrer godkjent Git-revisjon, installerte avhengigheter, migreringsnivå, rettigheter, tidssone og versjoner av eksternt installerte skript. Verifiser at serververktøyet ikke tømmer datacachen.
2. Dokumenter ansvar, separat kryptert lagring, intervall og oppbevaring for MySQL, vedvarende `storage/app/fangenytt/` med PDF-er og forsider, statistikkdatabaser, serverkonfigurasjon og sikker nøkkelgjenoppretting. Avgrens til data som faktisk skal bevares.
3. Gjenopprett uten utgående e-post eller aktive produksjonsjobber. Kontroller samsvar mellom publiserte utgaver og filer, moderering, deaktiverte ord, sesongvalg og leveringshistorikk.
4. Prøv tilbakeføring av applikasjonen med kompatibelt skjema. Dokumenter hva som krever egen datagjenoppretting. Kontroller alle tre forsider, én utskrift per sted og gjenoppbygging av manglende cache med testkilder. Ingen generell cachetømming.
5. Godkjenn driftshåndboken når en annen person har gjennomført prøve etter oppskriften. Commit, push og produksjonsdeploy skal fortsatt være separate beslutninger.

## 8. Testing og kvalitetssikring

### Utførte kontroller

| Kontroll | Resultat |
| --- | --- |
| Lokal testkopi fra `git archive HEAD` med eksisterende avhengigheter, ingen privat miljøfil | PHP 8.1.34, PHPUnit 9.5.25. Versjonene i lokal Composer-installasjon samsvarte med låsefilen. `composer validate --no-check-publish` og plattformkontroll på dette imaget besto. |
| `php -d memory_limit=1G vendor/bin/phpunit` uten nettverk og med midlertidig testnøkkel | Første kjøring med standard `http://localhost` ga 4 feil av 814. Alle forventet port 8086. Hele pakken med `APP_URL=http://localhost:8086` besto med **814 tester, 6 872 påstander**, 2 min 38 s og 90,5 MB rapportert minne. |
| `python3 -B -m unittest discover -s tests/python -q` | **46 besto**. Omfatter besøk, rapportgenerator og Clarity. |
| `node --test tests/js/*.test.js` | **2 testfiler besto** for teoripoeng og oppdragshjul. |
| `bash tests/scripts/server-maintenance-collector-test.sh` i isolert container | Bestått med simulerte APT-kommandoer, inkludert delvis feil, tidsavbrudd og lås. |
| `php artisan prisons:validate` | Tre gyldige fengsler. Dette bekrefter format og obligatoriske verdier. |
| Supplerende, midlertidige kontroller | Syntetiske bønnetider og tilbakemeldinger, SQL-telling, statistikkfunksjoner, Chromium 143, tastatur på åtte sider, 320/375/1280 piksler og A4-PDF. Resultater i S3–S5, F1–F3, U1–U4, T2 og D1. Ingen permanente testfiler lagt til. |
| Planlagte endringer | Ved simulert 30. desember viste tjenesten tilbakeflytting av kalenderknappen 1. januar, temaendring og anbefalingsstart 4. januar og skjuling 19. januar 2027, alle kl. 00.00 Oslo. Eksisterende grenseprøver besto med hele pakken. |
| Avhengighetsrevisjoner | Varsler som angitt i S2. Revisjonene brukte pakkeregistrene. Ingen oppgradering eller installasjon. |

**Q1 · Høy · Bekreftet testsvakhet · 0,5–1 dag.** `tests/Feature/KongsvingerTvGuideTest.php:87` og `WeeklyFootballTvTest.php:90,142,179` hardkoder lokal URL. `.env.example` og `config/app.php` bruker portløs standard. Bygg forventet adresse fra testens rot eller sammenlign sti og parametere. Kjør med begge adresser. Dette skiller navigasjonsfeil fra miljøavvik.

**Q2 · Høy · Forslag · 3–6 dager.** Det finnes 79 Feature- og 31 Unit-testfiler. Jeg fant StyleCI-konfigurasjon og et Playwright-skript for temabilder, ingen versjonert komplett testjobb for deploy. Ekstern CI er ukjent. Innfør følgende i en reproduserbar kontroll på en ren kopi.

1. Kontroller diff, avhengigheter, register, PHP-syntaks og konfigurasjon. Kjør PHPUnit med tom SQLite i minnet, Python, JavaScript og simulert vedlikehold. Sørg for at ekte nett, e-post og vedvarende databaser er utilgjengelige.
2. Bruk faste syntetiske datasett for tre fengsler og ett fiktivt. Test prefiks foran query, fanebytte, tom/partiell reserve, 05.59/06.00, 31. desember/1. januar, skuddår og begge klokkeomstillinger. Sammenlign synlig side med adminplanen rett før, på og etter hver ny tidsgrense.
3. Kjør nettleserprøver med og uten tredjepartsressurser. Kontroller lenker, tastatur, skjemamål, én dialog, simulert avbrudd og riktig returside. Sammenlign A4-sideantall, datoer, kanaler, siste rad, oppgave-ID og fasit. Lagre bare syntetiske avviksbilder.
4. Før plattformbytte, prøv også støttet PHP, isolert MySQL/Redis, parallelle låser, e-postfeil, Poppler og tilbakeføring. La testjobben stoppe ved feil uten å utløse automatisk deploy.

Det er ikke målt linje- eller grendekning. SQLite, array-cache og simulert HTTP dekker ikke reell låsing mellom prosesser, produksjonsvolum, TLS, kontoer, ytre tilgangskontroll eller faktisk utskriftsutstyr. Det er heller ikke gjennomført full WCAG-revisjon, frontendbygg eller belastningstest.

## 9. Dokumentasjon og overtakelse

**Dokumentasjonsavvik · Høy før neste fengsel · 1–2 dager.** En ny utvikler eller Codex kan i dag følge rimelige instrukser og likevel få motstridende svar.

| Kilde | Kontrollerbar forskjell og anbefaling |
| --- | --- |
| `AGENTS.md`, `docs/handball-em-2026.md`, README | De to første beskriver manglende kanalliste. Kongsvinger har eget utvalg. README mangler også Eurosport Norge i listen. Behold forbud mot andre fengslers reserve, og henvis til registeret for den faktiske listen. |
| README og `docs/server-changes.md` | README omtaler tidvis to fengsler, gammel bryter og værkoordinater i `config/services.php`. Aktiv implementasjon bruker `features` og værdata i `config/prisons.php`. Presiser også statistikkendringer ved nytt fengsel. |
| `docs/news.md`, `docs/correctional-front-page-news.md`, `context/project-rules.md` | Beskriver manglende scheduler, tidligere intervaller eller `RingbladNewsService`. `CheckOtherExternalData` inkluderer aktive nyhetskilder, med vanlig kontroll etter 60 minutter og ny prøve ved feil etter 15. Lokal tjeneste er `LocalNewsService`. |
| README, `docs/admin-statistics.md`, `docs/undersokelse-bonnetider-2026-12.md` | README omtaler klassifiserer 8, fagnotatet 9. Avklar produksjonsversjon. `ExternalDataFailureNotifier` logger og registrerer hendelser. Monitoren sender de planlagte kildevarslene. Dokumenter det skillet og hva «brukbar» betyr. |
| `PROJECT_ANALYSIS.md`, `project.yaml`, `work-packages/` | Historisk analyse og ferdig værpakke gir nyttig bakgrunn. Flere kataloghenvisninger i prosjektfilen har ingen aktiv versjonert plan. Merk historikk tydelig og lenk til én gjeldende prioriteringsliste. |

**Forslag for overtakelse** (Middels, 1–2 dager). Lag en kort utviklerstart med støttede versjoner, rent testoppsett, port, nødvendige variabelnavn, lokale eksterne svar og hvilke genererte filer som versjoneres. Utvid driftsstartsiden med ansvar per kilde, reservegrense, symptomer, kontaktvei og sist prøvde gjenoppretting. La AGENTS peke til disse og til [registrering av planlagte endringer](planned-site-changes.md). Dokumenter hvilke endringer som krever oppdatering av root-eide skript. Vurder ignoreringsregler for lokale loggvarianter og Python-mellomlagre, og hold trafikkmateriale utenfor prosjektmappen. Dette reduserer risiko for feil i både menneskelig og Codex-assistert arbeid.

## 10. Nye funksjoner, raske tiltak og langsiktige prosjekter

**Små grep først.** Rett kontaktfeltene og skjemakonteksten (S3–S4), bevar Dagens ord ved fanebytte (F1), stans tom utskrift (F3), rett oppskriftsvalget (F11) og løsne portbindingen (Q1). Hvert tiltak kan prøves separat. Avklaring av S1 og januardekningen i F2 har forrang.

| Forslag | Bruk og gevinst | Omfang, prioritet og risiko |
| --- | --- | --- |
| «Klart til utskrift» per fengsel | Vis TV-dekning i dag, neste bønnetidsmåned, kjent reserve og valgt periode ved eksisterende snarveier. Bruk samme vurdering som i admin og på selve arket. | 2–4 dager · Høy. Unngår gjentatte forsøk. Feil grønn status gir falsk trygghet, så prøv delvise svar først. |
| Valgfri utskriftspakke for vakten | Velg dagens TV, ukens fotball og ett aktivitetsark fra samme fengsel. Vis sidetall, dato og mangler før én dialog. Hold fasit separat og behold ettklikks-TV. | 5–10 dager til pilot · Middels. Kan spare navigasjon, men øke papirbruk. Ingen forhåndsvalgte ekstrasider. Prøv først samme papirretning. |
| Lesbar papirvariant | Test større tekst, tydelig svart-hvitt-markering, kort kilde og arknummer på bønnetider, TV og hefter. Velg mellom ordinær og stor skrift ved behov. | 2–4 dager · Middels. Bedre lesbarhet kan koste flere sider. Avgjør med reell papirprøve og ansatte. |
| Forhåndskontroll av nytt fengsel | Utvid `prisons:validate` med en rapport om funksjoner, manglende kilder, særregler, konflikt i URL-navn og statistikkstøtte. Generer prøvelenker for drift. | 2–4 dager · Middels, del av T9. Kortere innføring. Lokal kontroll kan ikke verifisere leverandøravtaler eller kanaler på stedet. |

**Større prosjekter** er støttet plattform (T1), testet gjenoppretting (D5), automatisert kvalitetssikring (Q2) og kapasitet for flere fengsler (T5/T9). Utsett varig lagring av rombookinger og brukerprofiler. Behovet er ikke dokumentert, og det vil gi nye tilgangs- og sletteoppgaver.

## 11. Prioritert utviklingsplan for første kvartal 2027

Forslag med én utvikler, tilgang til drift og korte avklaringer med ansatte. Planen prioriterer ferdige, verifiserbare delresultater. Ved høyere oppgraderingskostnad flyttes funksjonspiloten først.

| Tid | Arbeid og ansvar | Ferdig når |
| --- | --- | --- |
| Straks og før første januarutdeling | Drift avklarer S1 og kildeansvarlig kontrollerer F2 per sted. | Versjon, API-behov og tiltak har eier. Hvert fengsel har bekreftede tider eller tydelig beskjed om manglende dekning. |
| Januar, første halvdel | Utvikler retter S3–S4, F1–F3 og Q1. Produkteier avklarer S5–S6 og flaggdager. | Testinnspill er reelt anonyme i kontaktfeltene. To faner beholder fengsel. Rene feilark åpner ingen dialog. Januarhendelsene stemmer med Automatikk. |
| Januar, andre halvdel | Rett D1, etabler første CI-kontroll, avklar driftens versjoner og tilbakeføringsplan. Start T1. | Testtrafikk til alle tre forsider gir null TV-utskrifter. Korrekte TV-ruter gir én hver. Første sammenligning av målekilder har dokumentert dekning. |
| Februar | Prioriter T1, D3–D5 og nettleserprøvene i Q2. Gjør T2 som avgrenset forbedring hvis kapasitet. | Gjenoppretting er prøvd, uteblitt jobb oppdages og oppgraderingskandidat består avtalte tester. SQL-tall sammenlignes før og etter. |
| Mars | Fullfør plattformkontroll. Prøv utskrifter og tastatur med ansatte, rett F4–F5/U1 og vurder T9 før utvidelse. | Dokumentert beslutning om separat utrulling. Mål tid til riktig ark, antall feilark og lesbarhet. Start bare én ny pilot dersom den løser et observert behov. |

## 12. Det som fortsatt må undersøkes

- **Drift, straks.** Hvilke versjoner og låsefiler er faktisk i bruk, hvilke API-klienter finnes, og hvilke begrensninger ligger utenfor Laravel? Kontroller også cache- og sesjonsdriver, reservekapasitet, låser og utgående varsling.
- **Innholdsansvarlig, før neste utdeling.** Avklar publiseringshorisont for bønnetider, oppdatert flaggdagsgrunnlag, kanaler inkludert DW, vilkår for gjenbruk av sportsdata, logoer, Sudoku og PDF-er.
- **Personvernansvarlig, januar.** Avklar målgrupper, eventuelle mindreårige, sporingsinnstillinger og rettslig grunnlag. Kartlegg oppbevaring i alle kopier og rutiner for innsyn og sletting. Ingen persondata trengs i utviklingsoppgavene.
- **Drift og utvikler, januar–februar.** Bekreft backupintervall og siste vellykkede gjenoppretting. Avstem versjonen av loggklassifisering, Clarity-hull og om eldre aggregater i det hele tatt kan korrigeres.
- **Ansatte og representanter for mottakerne, februar–mars.** Prøv de samme oppgavene ved alle tre fengslene med vanlig arbeids-PC og standardskriver. Registrer bare anonymt tidsbruk, typer feil og sideantall. Prøv også synsforstørring, skjermleser, tastatur, skriver uten farge og bortfall av tredjepartsressurser.

## 13. Prioritert topp 10

1. **Avklar og sikre den tokenbaserte API-ruten straks** og verifiser faktisk Laravel-versjon (S1).
2. **Sikre bønnetider ved årsskiftet** og valider periode, klokkeslett og dekning før publisering (F2).
3. **Respekter anonymt valg og rett skjemakonteksten** ved direkte besøk (S3–S4).
4. **Begrens Clarity og avklar offentlig tilgang til interne opplysninger** sammen med ansvarlige ved fengslene (S5–S8).
5. **Bevar fengselet ved fanebytte og stopp tomme utskrifter** uten ekstra klikk på gyldige ark (F1, F3).
6. **Prøv gjenoppretting og dokumenter tilbakeføring** før større plattformendringer (D5).
7. **Oppgrader til en støttet, reproduserbar plattform** og prioriter sikkerhetsvarsler etter faktisk bruk (S2, T1).
8. **Rett statistikken før den brukes til prioritering**, særlig Ilseng-forsiden og de ulike utskriftsrutene (D1–D2).
9. **Automatiser nettleser-, utskrifts- og driftskontroller** for alle fengslene, inkludert tastatur, feilsvar og uteblitte jobber (Q1–Q2, U1–U4, D3–D4).
10. **Reduser gjentatte databaseoppslag og venting på eksterne kilder** før flere fengsler kobles til (T2–T5, T9, F5).
