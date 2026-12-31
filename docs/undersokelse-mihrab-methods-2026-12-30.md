# Mihrab Methods som lokal reserve for bønnetider

F2g · 30. desember 2026 · docker01 · Innsatt.no ved `fa65fea`

**Oppdatert 31.12.2026.** Se [svaret fra Hassan, kontroll av revisjon og årsfilene](#12-svar-og-etterkontroll-31-desember-2026).

**Status 30.12.2026.** Resultatene er [permanent lagret på docker01](#11-permanent-arkiv-og-januarkandidater). Etter deploy til `aaefc61` ble de tre januarfilene [lokalt godkjent og aktivert i produksjon](server-changes.md#produksjon-2026-12-30). Prosjekteier besluttet midlertidig bruk mens svar fra IRN avventes. Viderebruk og særskilt faglig godkjenning er fortsatt uavklart. Se [kildevalg i admin](automatic-data-status.md#januarreserve-2027).

Del 1–10 beskriver undersøkelsen og anbefalingene før denne beslutningen.

## 1. Sammendrag og anbefaling

**Januar er en aktuell kandidat for faglig kontroll.** Alle 465 klokkeslett stemte på minuttet med IRNs offentlige kommunekalendere, både med og uten korreksjonsliste. For februar–desember mangler 5 010 uavhengige referansetider. Årsdekningen mot IRN er dermed **465 av 5 475 (8,49 %)**. Vi har beregnet hele året, men kan ikke si hvor godt resten av året stemmer med IRN.

Behold IRN som primærkilde. Prioriter et godkjent månedsark direkte fra IRN ved akutt behov. Hvis det trengs en lokal reserve, anbefales separat Python-generering og forhåndskontroll av faste månedsfiler. Krev eksplisitt godkjenning og aktivering før automatisk reservebruk. Selv januar krever avklarte rettigheter, faglig godkjenning og en egen beslutning før bruk. Mihrab er uavhengig av IRN.

## 2. Bibliotek og beregningsmetode

[Mihrab Methods](https://mihrabhq.github.io/mihrab-methods/) har et [offisielt kodelager](https://github.com/MihrabHQ/mihrab-methods), en [norsk metodebeskrivelse](https://mihrabhq.github.io/mihrab-methods/norway-prayer-times/) og en [egen verifikasjonsrapport](https://mihrabhq.github.io/mihrab-methods/verification/). Prosjektet oppgir 358 steder og 1 568 040 kontroller for 2026–2027, inkludert soloppgang. De rapporterer 67 avvik uten listen og null med den. Disse tallene og prosjektets testvektorer inngår ikke i vår IRN-sammenligning.

### Hva koden gjør

Kontrollert i [TypeScript](https://github.com/MihrabHQ/mihrab-methods/blob/v1.40.1/src/methods/norway.ts), [Python](https://github.com/MihrabHQ/mihrab-methods/blob/v1.40.1/ports/python/mihrab_methods/methods.py) og [Python-grensesnittet](https://github.com/MihrabHQ/mihrab-methods/blob/v1.40.1/ports/python/mihrab_methods/api.py). Dette er Mihrabs tolkning av kommunekalenderen.

- Solposisjon og tidsjevning følger NOAA-beregninger. Grunnlaget er lokal kl. 12, med ny beregning av solens deklinasjon for skumring. Hendelser rundes til nærmeste sekund, deretter kuttes sekundene. Solnedgang bruker solhøyde −0,833°. Maghrib legges fem minutter senere i sør. Dhuhr er solpassasje pluss ti minutter 21. mars–20. september, ellers fem.
- Alle tre kommunene bruker sørmetoden (3, til og med 63,5° N). Fajr bygger på 16°. Ved manglende daggry eller endring over 300 sekunder holdes en verdi fra den aktuelle siden av sommersolverv, senest en time før soloppgang. Asr bruker én skyggelengde under sommertid og to ellers. Dette skiftet følger klokken, mens Dhuhr har egne datogrenser.
- Isha bygger på 15°. Når skumringen passerer kl. 20 UTC eller ikke kan beregnes, interpoleres det mot solnedgang pluss 45 minutter 21. juni og tilbake. Nedre grense i denne fasen er Maghrib pluss 40 minutter.
- Over 63,5° N brukes nordmetoden (2), med grenser rundt midnatt, Asr halvveis mellom solpassasje og justert solnedgang og overgang til intervaller fra Mekkas breddegrad på lokal meridian ved lyse netter og mørketid. Over 75° brukes slike intervaller hele året. Nordmetoden er lest i koden og inngår ikke i de tre årsseriene.
- Den norske metoden bruker ett avvik fra UTC per kalenderdag, fra siste søndag i mars til dagen før siste søndag i oktober +02, ellers +01. Ved omstilling kan nattens faktiske avvik være et annet. Derfor kontrollerer prototypen hvert absolutt UTC-tidspunkt mot `Europe/Oslo` og bibliotekets utskrift. Klokketeksten alene mister døgnskift ved modulo 1 440.

### Korreksjoner og år utenfor perioden

`times_for(place, date, None)` gir grunnmetoden. Med den medfølgende norske [korreksjonslisten](https://github.com/MihrabHQ/mihrab-methods/blob/v1.40.1/data/corrections/norway.json) slås koordinatparet opp med tre desimaler, deretter dato og bønn. De 67 oppføringene justerer ett minutt opp eller ned. Grunnmetoden inneholder også et særtilfelle for daggry ved ett annet punkt i 2026. Det forsvinner ikke ved å slå av listen.

Ingen av de tre punktene har listeoppføringer. Som positiv kontroll ga Klepp (`NO1120`, 58.732667 N, 5.354330 Ø) ett minutts reduksjon av Isha 23. mai 2027. Det bekrefter at listen ble brukt. Dette er en intern funksjonstest.

JavaScript ga `certified` i 2026 og 2027 og `method-only` i 2028. Statusen tilhører Mihrab. Python returnerer tider uten tilsvarende status. Den norske listen gjentas ikke årlig. Prototypen merker om hele året ligger i listeperioden og varsler ellers. Verken denne markeringen eller JavaScript-statusen gir godkjenning for utdeling.

## 3. Installasjon, isolasjon og gjentakelse

- docker01, Debian 13, Python 3.13.5 i egen `venv`, systemets tzdata 2026f, Node.js 22.24.0. Kalenderen ble åpnet i separat Playwright-container. Ingen global installasjon eller lasting av Laravel. Ingen endringer i produksjon, konfigurasjon, cache eller aktive ID-er.
- [PyPI](https://pypi.org/project/mihrab-methods/1.40.1/) og [npm](https://www.npmjs.com/package/mihrab-methods/v/1.40.1), begge **1.40.1**, norsk metoderevisjon **1**. [Utgivelsestaggen](https://github.com/MihrabHQ/mihrab-methods/tree/v1.40.1) peker på `89236b8532f006c5a0988e3ce53c10675513dd9c`. npm oppga `gitHead` `f5a7ba0897bb96ec1a43a4c2aa37aa3d0b2e40a6`. Undersøkt kilde og register ved [7d239d4c4916da43d4c3b8419396deaa0b147611](https://github.com/MihrabHQ/mihrab-methods/tree/7d239d4c4916da43d4c3b8419396deaa0b147611). Mellom tagg og denne revisjonen var metode, Python-kode, register og liste uendret. Norsk kontrolldato i `certification.json` gikk fra 26. til 30. desember.
- Python-pakken krever Python ≥3.9 og tidssonedata (egen `tzdata`-avhengighet på Windows). Prototypen bruker Python ≥3.10. Pakken inneholder listen, mens stedsregisteret leses fra samme utgivelses kildekode. JavaScript har ESM, CommonJS og TypeScript-typer, Node ≥18, ingen eksterne kjøretidsavhengigheter. `mihrab-methods/norway` inneholder også stedene. HTTP-tjenesten og valgfri oppdatering av korreksjoner er unødvendige her.
- Arbeidsfilene lå opprinnelig under `/tmp/innsatt-mihrab.TTU2lL` på docker01. `verified/` inneholder sluttkontrollen for 2027, `references/` lokale referanser, `run2026/` tilleggskontrollen og `leap/` skuddårstesten. Mappen er privat og kan forsvinne ved opprydding. Ingen datasett er lagt i Git.

| Kontrollert fil | SHA-256 |
| --- | --- |
| Python wheel | `36a4788355f3297893410b775c90b5f00660db6bbbf4aaae6f0c6bdde764ea6f` |
| npm tarball | `59f9892e3c54ed569e81fa322c390dee29479aa25d4dab12146f791b649290f2` |
| `data/places/norwayPlaces.json` | `64875430fde4eb51e84a790790277234acabb58e3228c07bb56889f074dcc560` |
| `data/corrections/norway.json` og pakkens liste | `ed10d616e19e0841bed4b03135350d3b6c14fd1e690643eb24e1da39ecf716ae` |
| `raw.csv` og `adjusted.csv`, hver for seg | `b6e4ec8c7f47617de94db303b273efb0348dbdcda5c37d628dd64f17c87bd772` |

### Kjør fra roten av Innsatt.no

```bash
umask 077
lab=$(mktemp -d /tmp/innsatt-mihrab.XXXXXX)
python3 -m venv "$lab/venv"
py="$lab/venv/bin/python"
git clone --depth 1 --branch v1.40.1 https://github.com/MihrabHQ/mihrab-methods.git "$lab/upstream"
git -C "$lab/upstream" rev-parse HEAD
"$py" -m pip download --only-binary=:all: --no-deps -d "$lab" mihrab-methods==1.40.1
sha256sum "$lab"/*.whl "$lab/upstream/data/places/norwayPlaces.json"
# Kontroller revisjon og summer mot tabellen før installasjon.
"$py" -m pip install --no-index --no-deps "$lab"/*.whl
"$py" -B -m unittest discover -s tools/mihrab -v
"$py" -IB tools/mihrab/investigate.py --year 2027 --upstream "$lab/upstream" --out "$lab/year"
```

For sammenligning, bruk en ny utmappe og legg til `--reference /sti/til/kontrollert.csv`. Bruk eventuelt `--place ilseng` med bare Stange i filen. Andre valg er `ringerike` og `kongsvinger`. Ved oppdatering låses både utgivelsen og pakken på nytt. Kontroller koordinater, revisjon, periode, SHA-256 og endringer mot forrige kjøring før resultatet brukes.

[Prototypen](../tools/mihrab/investigate.py) leser UTF-8 med overskrift `code,date,fajr,dhuhr,asr,maghrib,isha`. Én rad per kommune og bønnetidsdato, kommunekode som `NO3413`, dato `YYYY-MM-DD`, tid `HH:MM`. Tom celle eller fraværende rad blir et hull. Bekreftet Isha neste døgn merkes eksempelvis `00:01+1`. Uklar nattdato, tvetydig eller umulig lokaltid, feil rekkefølge, duplikat, feil år og fremmed sted avvises. Kontroll av kildens rettigheter og identitet skjer før innlesing.

`raw` og `adjusted` leveres som CSV og JSON med lokal ISO-tid, dato og UTC-avvik. `metadata.json` dokumenterer grunnlaget. `comparison.csv` har én rad per forventet tid med signerte avvik. `summary.csv` og `summary.json` grupperer på variant, fengsel, måned og bønn i alle kombinasjoner. `*` betyr alle. Uten referanse blir sammenligningsantallet null og samsvarsgraden tom.

## 4. Bekreftede stedsidentifikatorer

Kommunene ble valgt etter navn og kode i IRNs offentlige kalender og slått opp direkte i [Mihrabs stedsregister](https://github.com/MihrabHQ/mihrab-methods/blob/v1.40.1/data/places/norwayPlaces.json). JavaScript-registeret ga samme punkter. Python bruker `authority=norway` med de uavkortede koordinatene og `Europe/Oslo`. Ingen nærmeste-sted-søk eller værkoordinater.

| Fengsel | Kommune | IRN-kode | IRN API-ID | Mihrab-ID | Bredde N | Lengde Ø |
| --- | --- | --- | ---: | --- | ---: | ---: |
| Ringerike | Ringerike | NO3305 | 146 | `norway:NO3305` | 60.327406 | 10.021763 |
| Ilseng | Stange | NO3413 | 199 | `norway:NO3413` | 60.625323 | 11.382748 |
| Kongsvinger | Kongsvinger | NO3401 | 153 | `norway:NO3401` | 60.189910 | 12.216036 |

Koblingen er kontrollert mot [fengselsregisteret](../config/prisons.php) og [stedsavklaringen](bonnetider-kilder-og-reserve.md). ID 181 gjelder Oslo. Koordinatene er Mihrabs kommunepunkter. IRNs egne interne koordinater er ikke uavhengig bekreftet. Samsvar i januar støtter valg av referansepunkt.

## 5. Januar 2027

Vi kontrollerte alle 31 datoer og ukedager per kommune. Hver av de fem bønnene er sammenlignet enkeltvis. Soloppgang er utelatt. Alle tre normaliserte månedsseriene stemte også med SHA-256 i [kontroll C](oppfolging-s1-f2-2026-12-30.md#kontroll-c). Tabellen viser eksakte treff av sammenlignede tider og gjelder hver av de to variantene.

| Fengsel | Fajr | Dhuhr | Asr | Maghrib | Isha | Totalt |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Ringerike | 31/31 | 31/31 | 31/31 | 31/31 | 31/31 | 155/155 |
| Ilseng | 31/31 | 31/31 | 31/31 | 31/31 | 31/31 | 155/155 |
| Kongsvinger | 31/31 | 31/31 | 31/31 | 31/31 | 31/31 | 155/155 |
| Samlet | 93/93 | 93/93 | 93/93 | 93/93 | 93/93 | **465/465** |

**100 % samsvar**, ingen manglende datoer eller tider i januar. Ved siste [dokumenterte autentiserte kontroll](bonnetider-kilder-og-reserve.md) ga dagens API tom januarliste. Denne undersøkelsen fastslår ikke om API-et senere har publisert januar.

## 6. Hele 2027

365 dager × 3 steder × 5 bønner gir 5 475 unike klokkeslett i hver variant. Samme referansetid telles bare én gang per variant. Avvik er lokal beregning minus referanse i minutter, med faktisk dato og UTC-avvik. Positivt betyr senere. Treffprosent og gjennomsnittlig absolutt avvik (MAE) bruker bare tilgjengelige par.

| Sammenligning | Forventet | Sammenlignet | Mangler | Eksakte | Treff | ±1 min | Over 1 min i absoluttverdi | Min/maks | MAE |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| Grunnmetode mot IRN | 5 475 | 465 | 5 010 | 465 | 100 % | 0 | 0 | 0/0 | 0 min |
| Med liste mot IRN | 5 475 | 465 | 5 010 | 465 | 100 % | 0 | 0 | 0/0 | 0 min |
| Med liste mot grunnmetode | 5 475 | 5 475 | 0 | 5 475 | 100 % | 0 | 0 | 0/0 | 0 min |

Ingen positive eller negative avvik er observert. Derfor er feltene for største positive og negative avvik tomme. Per fengsel er 155 av 1 825 tider sammenlignet og 1 670 mangler. Per bønnetype er 93 av 1 095 sammenlignet og 1 002 mangler. For hver kombinasjon av fengsel og bønn mangler 334 av 365. Ingen avvik kan beregnes for en måned uten referansetider.

### Særkontroller

- **Klokkeomstilling.** Alle UTC-tidspunktene stemte med utskrevet lokaltid og UTC-avviket i metoden. 2 220 tider hadde +01 og 3 255 hadde +02. Skifte 28. mars og 31. oktober ved alle tre steder. Kontrollert også dagen før og etter hver omstilling.
- **Lyse netter.** 1. mai–31. august omfatter 1 845 tider. Tidligste Fajr og seneste Isha i året var henholdsvis 02:51 og 23:36 i Ringerike, 02:42 og 23:34 i Stange, 02:44 og 23:26 i Kongsvinger. Fajr lå minst 60 minutter før soloppgang og Isha minst 40 minutter etter Maghrib alle 365 dager ved alle tre steder.
- **Dato og midnatt.** Alle 5 475 tider lå på samme lokale dato som raden. Kontrollerte rekkefølgen gjennom alle månedsskifter, 24 første- og sistedager per kommune og overgangene 2026/27 og 2027/28. Syntetisk test av 23:59 mot 00:01 neste år ga −2 minutter.
- **Avrunding.** I Python ga 59,49 sekunder samme minutt og 59,50 neste minutt. Ved 30 sekunder ble minuttet beholdt. JavaScript og Python ga samme trykte minutt og absolutte tidspunkt for alle 5 475 med liste.
- **Ramadan.** Brukte 7. februar–10. mars som kontrollvindu rundt [forventede datoer](https://islamic-relief.no/om-islamic-relief/det-vi-gjor/ramadan/). Alle 480 tider var til stede og like med og uten listen. Vinduet fastsetter ikke religiøse datoer.
- **Skuddår og drift.** 5 490 tider for 2028, inkludert 29. februar, stemte mellom språkene. Listen ga ingen endringer. En kjøring for Stange alene ga 1 830 tider. Python brukte omtrent 0,4 sekunder for 2027 inkludert skriving på docker01. En Python-kjøring med blokkerte nettverkskall og underprosesser ga identiske CSV-filer. Gjentakelse med register og metadata fra utgivelsestaggen ga også identiske CSV-filer. Vi kontrollerte alle 936 grupper i avviksrapporten. [Fem prototypetester](../tools/mihrab/test_investigate.py) besto, også for avvik i begge retninger, delvis dekning, ugyldige tider, sted og duplikater.

Særkontrollene viser intern konsistens. Vi mangler IRN-grunnlag for begge omstillingene, lyse netter og Ramadan 2027.

## 7. Referanser, mangler og innhenting

På [bonnetid.no](https://bonnetid.no/) viser månedsvisningen navn, kommunekode i URL, år, måned og dagrader. Vi valgte hver kommune og januar 2027 i nettleseren og lagret et lokalt JSON-utdrag av den synlige tabellen med valgene, URL og UTC-tid. Ingen direkte kall fra undersøkelsesskriptet til kalenderens interne tjeneste.

**Nedlasting mistet kommunevalget.** «Se Full Kalender» pekte for alle tre kommuner til [samme organisasjonskalender](https://bonnetid.no/982842840/view-timetable). Den har dag, uke, måned og tilpasset fra/til og tilbyr CSV og PDF. Etter både Ringerike og Kongsvinger viste den desember 2026. Raden for 15. desember viste Oslo-tider, i samsvar med [tidligere Oslo-kontroll](bonnetider-kilder-og-reserve.md#korrigering-for-ilseng). Forhåndsvisningen viste Oslo-adresse og manglet kommunevalg. Vi forkastet dette grunnlaget. En adresse alene ville ikke avgjort saken.

[Zebra v1](https://api.bonnetid.no/?format=openapi) dokumenterer `/locations/{id}/` og `/prayertimes/{location_id}/{gregorian_year}/{gregorian_month}/`. Ingen konfigurert API-nøkkel var tilgjengelig i undersøkelsesmiljøet. Vi leste skjemaet og brukte tidligere autoriserte resultater som bakgrunn. Ingen produksjonsnøkkel ble hentet. Ingen automatisk årsinnhenting via udokumenterte endepunkter eller masseinnsamling fra nettleseren. En 406-respons under navigasjon er ikke grunnlag for å konkludere om publisering.

### Lokalt kilderegister

Alle nye uttrekk er fra 30. desember 2026. Råfilene er lokale avskrifter fra nettleservisningen, uten påstand om at IRN har signert eller godkjent dem. Kommuner og datoer følger også hver rad i den normaliserte CSV-filen.

| Kilde og periode | Fil | Tid UTC | SHA-256 |
| --- | --- | --- | --- |
| [Ringerike](https://bonnetid.no/loc/NO3305), 01.–31.01.2027 | `NO3305-01.json` | 19:56:23.162 | `8ed809e2ac60cf65325ec9e0b985300a378ad79febdcbca47f219919f040b703` |
| [Stange](https://bonnetid.no/loc/NO3413), 01.–31.01.2027 | `NO3413-01.json` | 19:57:06.893 | `d255637e968bed3a61870e960e031742fba650f6c7e22ad56344f0e9b0bbf030` |
| [Kongsvinger](https://bonnetid.no/loc/NO3401), 01.–31.01.2027 | `NO3401-01.json` | 19:57:19.919 | `05db34e461effb130b8fb77cbf7a8904aa0eea5e6d7b983017e15d4238bb96a4` |
| Disse tre januaruttrekkene, fem bønner | `january.csv` | 19:57:37, lokal konvertering | `e3966d20a833c4e3bf4853a6a85a5bf11aaf6da147cb433a9a10fdaa61e83408` |
| [Prosjektets IRN-stikkprøver](bonnetider-kilder-og-reserve.md#sommer-og-vinter), alle tre, 15.07 og 15.12.2026 | `sample2026.csv` | 19:59:52, lokal konvertering | `caf0f86c1966094ff172c22a7e2ff5df02bbc73cb1605808c22e30581637553c` |

Tilleggskontrollen ga **30/30 eksakte treff** i begge varianter for 2026. Opprinnelig klokkeslett for innhentingen av disse stikkprøvene er ukjent.

### Nøyaktig gjenstående omfang

| Måned 2027 | Forventet for tre kommuner | Sammenlignet | Mangler |
| --- | ---: | ---: | ---: |
| Januar | 465 | 465 | 0 |
| Februar | 420 | 0 | 420 |
| Mars | 465 | 0 | 465 |
| April | 450 | 0 | 450 |
| Mai | 465 | 0 | 465 |
| Juni | 450 | 0 | 450 |
| Juli | 465 | 0 | 465 |
| August | 465 | 0 | 465 |
| September | 450 | 0 | 450 |
| Oktober | 465 | 0 | 465 |
| November | 450 | 0 | 450 |
| Desember | 465 | 0 | 465 |

For **hver av NO3305, NO3413 og NO3401** mangler alle fem bønner hver dag **1. februar–31. desember 2027**. Dette beskriver tilgangen vår. Eventuell publisering på nettstedet i disse månedene er uavklart. Be IRN om tre komplette kommunefiler for 2027, alternativt de 33 manglende månedsarkene og godkjenning av januar. Ved manuell nedlasting må sted og periode være entydige også i eksporten. Kontroller mot synlige kommunerader, lagre original og SHA-256, noter kilde og hentetid og dobbeltkontroller konverteringen. Ved fortsatt Oslo-visning må filene komme fra IRN eller en avtalt API-tilgang.

## 8. Lisens og vedlikehold

- **Bibliotek.** [Utgivelsens lisens](https://github.com/MihrabHQ/mihrab-methods/blob/v1.40.1/LICENSE) er MPL-2.0. [Mozillas veiledning](https://www.mozilla.org/en-US/MPL/2.0/FAQ/) skiller intern bruk fra distribusjon utenfor organisasjonen. Ved ekstern distribusjon må lisensmerknader beholdes og mottakere få opplysning om tilgjengelig kildekode for de omfattede filene, inkludert distribuerte endringer under MPL. Separate Laravel-filer kan ha egen lisens. Serverbasert generering begrenser behovet for å distribuere biblioteket.
- **Register og korreksjoner.** Ingen separat lisens for det norske registeret eller listen ble funnet i utgivelsen. [Prosjektets egen vurdering](https://github.com/MihrabHQ/mihrab-methods/blob/v1.40.1/docs/legal.md) bygger på selvstendige formler og små uttrekk av fakta. Den gir ikke dokumentasjon fra IRN om opprinnelse eller viderebruksrett for et helt stedsregister. Behandle medfølgende filer som del av MPL-utgivelsen, behold historikk og avklar tredjepartsrettigheter før eventuell videreformidling.
- **IRN.** [Erklæringen om felles bønnetider](https://irn.no/kontrakt/) beskriver nøkkel og lisens for tilsluttede moskeer. Verken dette eller MIT-feltet i Zebra-skjemaet avklarer Innsatt.nos bruk av tabeller. Avklar referanselagring, beregnet reserve, kildeangivelse, nettvisning, papirutdeling, rettelser og sletting skriftlig. Dette er en teknisk vurdering. Rådata og beregnede serier holdes utenfor Git.
- **Forvaltning.** Lås utgivelse og kontrollsummer. Sett en ansvarlig for årlig kontroll av tidssoneregler, punkter, metode, lister og IRN-rettelser. En ny korreksjon eller endret register utløser ny sammenligning og godkjenning for berørte perioder. Unngå automatisk oppdatering av lister. For 2028 må ny dekning kontrolleres selv om beregningen allerede virker.

## 9. Anbefalt integrasjonsmodell

[PrayerController](../app/Http/Controllers/PrayerController.php) deler månedsvalg mellom skjerm og utskrift. [PrayerMonth](../app/Services/PrayerMonth.php) kontrollerer aktivt sted, datoer, felter og fullstendighet. [PrayerTimeService](../app/Services/PrayerTimeService.php) verner om godkjent måned, avgjør utskriftsstatus og registrerer kildedekning. En beregnet reserve må holdes utenfor denne IRN-cachen. Den må aldri sette IRN-forsøket til vellykket.

| Valg | Kompleksitet, drift og ytelse | Sikkerhet, vedlikehold og rettigheter | Retting, kildevisning og publisering |
| --- | --- | --- | --- |
| A. Python og kontrollert JSON-import | Lav beregningskostnad, middels arbeid med import. Ingen Python ved sidevisning. | Kjør isolert ved behov. Lås MPL-pakke og register. Valider størrelse, skjema og kontrollsum. Avklar lagring og visning. | Regenerer berørt måned, vis differanse og krev godkjenning. Merk ark med beregningsdato, versjon og kontrolltid. |
| B. Bibliotek eller intern tjeneste | Middels til høy kompleksitet. Lokal beregning er rask. Tjeneste gir ekstra driftsavhengighet og feilmulighet. | Vedlikehold kjøremiljø, tilgang, tidsgrenser og oppgraderinger. MPL må vurderes ved distribusjon. Samme datavilkår. | Lås listeversjon. Vis beregningstid og godkjent revisjon. Dynamiske resultater må sperres inntil kontrollert, også etter en rettelse. |
| C. Kontrollert årsreserve | Enkel og rask lesing uten nettverk. Arbeid med å holde hele året à jour. | Skrivebeskyttet lager utenfor webrot. Krever avklart lagringstid, tilgang og utløp for hver periode. | Erstatt eller trekk tilbake berørt måned. Vis kilde, periode og sist kontrollert. Avvis utløpt eller ukontrollert versjon. |
| D. IRN primær, separat godkjent Mihrab-reserve | Middels arbeid med kildevalg. Beholder dagens drift og lokal lesehastighet ved bortfall. | Hold tilganger og lagring adskilt. Bevar feilvarsler. Krever avklaring for begge kilder og sporbar godkjenning. | Vis faktisk kilde og hentetid eller beregnings- og kontrolltid. Krev aktivt valg av reserve. Sperr ved konflikt med ny IRN-versjon. |

**Velg D med A som arbeidsmåte og C som lagringsmodell når året er kontrollert.** Begynn eventuelt med én godkjent måned per sted. En separat tjeneste gir liten gevinst ved denne datamengden. Et godkjent IRN-ark er enklest hvis behovet er kortvarig.

## 10. Videre arbeid ved eventuell godkjenning

1. Avklar [F2a og F2e](utviklingsplan-2027.md) med IRN og fagansvarlig. Bekreft kommunepunkter, autorisert nedlasting, bruksvilkår og toleranse. Foreslå null uavklarte minuttavvik og full referansedekning for hver godkjent måned.
2. Last inn kontrollerte referanser i undersøkelsesmiljøet. Gjenta sammenligningen, også etter leverandørrettelser. Krev kontroll av en ekstra person. Dokumenter avvisning, godkjenner, dato, versjon og utløp per sted og måned.
3. Ved separat bestilling av pilot, bruk en egen forhåndsvisning og isolert lagring med fengselsslugg, kommunekode, API-ID, år/måned, metodeversjon og kontrollsum. Tilpass `dhuhr` til `duhr` og datoformat til `dd-mm-yyyy` før eksisterende månedsvalidering. Bevar faktisk dato ved Isha etter midnatt. Avvis feil sted, delvis måned, avvik og manglende godkjenning. Ingen blanding av flere kilder i ett ark.
4. Bruk samme godkjente grunnlag på skjerm og utskrift. Merk beregnet reserve tydelig med Mihrab Methods, sted, periode, versjon og kontrolltid. Test bortfall, rettet IRN-svar, tilbaketrekking og utløp i isolasjon. Registrer eventuelle nye tidsstyrte synlige endringer under Automatikk etter [prosjektregelen](planned-site-changes.md). Krev separat beslutning før produksjon.

Den opprinnelige leveransen omfattet bare undersøkelse, dokumentasjon og en frittstående prototype. Laravel-integrasjonen og produksjonsdeployen fulgte senere som del av F2h.

## 11. Permanent arkiv og januarkandidater

Det permanente arkivet på docker01 inneholder **84 filer på omtrent 19 MB** under `/home/aiworker/workspace/projects/innsatt-data/mihrab/2026-12-30/`, utenfor Git og webrot. Eier er `aiworker`. Katalogene har rettighet `0700` og filene `0600`. Originalene i `/tmp/innsatt-mihrab.TTU2lL` ble beholdt.

| Innhold | Formål |
| --- | --- |
| `verified/`, `run2027/`, `tag-test/` | Endelig kontroll, første kjøring og kontroll med utgivelsestaggen. Hver mappe har rå og korrigerte beregninger, gruppeoversikt, detaljavvik og metadata. |
| `references/`, `schema` | Tre private JSON-uttrekk, januar-CSV, 2026-stikkprøver og offentlig API-skjema. Ingen referansefil skal distribueres med applikasjonen. |
| `run2026/`, `run2028/`, `leap/`, `leap.log` | Tilleggskontroll, skuddår med Stange alene og alle tre kommuner. |
| `upstream/`, `release/`, `revisions.txt` | Utvalgte kilder, lisens, metode, register, liste og kontrollmetadata, taggens kontrollgrunnlag og versjoner. Koordinatene finnes også i `verified/metadata.json`. |
| `*.whl`, `*.tgz`, `mihrab-source-v1.40.1.tar.gz` | Python- og npm-pakkene og fullstendig kildearkiv fra taggen. Ingen avhengighet av det opprinnelige virtuelle miljøet. |
| `*.py`, `js-check.cjs` og rapportkopi | Prototypen, test, hjelpere fra kontrollen og [klargjøringsskriptet](../tools/mihrab/prepare_january.py). Historiske hjelpere kan ha opprinnelige filstier. Kjør i arbeidskopi. |
| `candidates/` | `ringerike-2027-01.json`, `ilseng-2027-01.json` og `kongsvinger-2027-01.json`. Kun beregnede januarrader med kilde- og kontrollmetadata. Arkivfilene beholder `approval=pending`. Separate markører styrer godkjenning og aktivering i produksjon. |
| `ORIGINALS.sha256` og `SHA256SUMS` | 73 originale filer kontrollert byte for byte. Det samlede manifestet dekker 83 filer pluss selve manifestet som har SHA-256 `3d6635ff2b3ab725472c655978dd04b673741c42bac3ca3deb92b8138a196ddf`. Totalt 84 filer. |

Ingen avvik ved rekursiv sammenligning med kopieringsgrunnlaget og ny sumkontroll både mot originalene og i arkivet. En ny kjøring uten nett fra arkivet ga identiske fire CSV-filer. Klargjøringen leste `verified/adjusted.csv`, kontrollerte begge CSV-summene, alle 465 minutter og tre uavhengige månedssummer fra kontroll C. Ingen manuell redigering. Den gjentatte klargjøringen ga identiske data unntatt nytt kontrolltidspunkt. En ny fil får derfor ny filsum og krever ny gjennomgang.

Før SCP-overføringen fra docker01 ble SHA-256 kontrollert for hver av de tre januarfilene. [Driftsloggen](server-changes.md#produksjon-2026-12-30) viser de samme kontrollsummene før og etter endelig flytting i produksjon. Disse gjelder hele JSON-filen, mens kontroll C sammenligner normaliserte klokkeslett.

### Gjenta uten nettverk fra det private arkivet

```bash
set -eu
umask 077
a=/home/aiworker/workspace/projects/innsatt-data/mihrab/2026-12-30
cd "$a"
sha256sum SHA256SUMS
# Sammenhold med dokumentert sum før bruk.
sha256sum --quiet -c SHA256SUMS
tmp=$(mktemp -d /tmp/innsatt-kontroll.XXXXXX)
python3 -m venv "$tmp/venv"
py="$tmp/venv/bin/python"
"$py" -m pip install --no-index --no-deps "$a"/*.whl
"$py" -IB offline.py investigate.py --year 2027 --upstream upstream --reference references/january.csv --out "$tmp/year"
for f in raw.csv adjusted.csv summary.csv comparison.csv; do cmp "verified/$f" "$tmp/year/$f"; done
"$py" -IB prepare_january.py "$a" "$tmp/candidates"
```

**Sikkerhetskopi.** Arkivet ligger på docker01s varige disk. Ingen bekreftet separat sikkerhetskopi eller gjenoppretting av mappen foreligger. Ingen lokal timer eller oppføring i `/etc/cron.d` bekreftet dekning. Avklar om vertens VM-kopi omfatter disken, om viderebruk og oppbevaring tillater kopien og hvem som kan lese den. Inkluder mappen i tilgangsbegrenset, kryptert sikkerhetskopi etter avklaring, og prøv gjenoppretting i egen privat mappe med manifestkontroll. Ingen sikkerhetskopijobb er endret.

## 12. Svar og etterkontroll 31. desember 2026

Hassan El Ghamri, utvikleren av Mihrab Methods, bekreftet at han kontrollerte alle 365 dager i 2027 for Ringerike, Stange og Kongsvinger mot deres IRN-referanser. Alle 6 570 klokkeslett, inkludert soloppgang, stemte på minuttet. Dette omfatter de 5 010 bønnetidene vi mangler egne referanser til. Referansetabellene tilhører IRN og kan ikke deles av Mihrab. Tallene i del 5–7 beskriver fortsatt **vår egen** kontroll.

Utvikleren anbefaler lokal reserve med IRN som primærkilde. Han bekreftet MPL-2.0 for biblioteket og at beregnede klokkeslett kan publiseres og skrives ut. De er ikke offisielle IRN-tider. Bruk kommunepunktene i del 4 og korreksjonslisten selv om disse tre punktene ikke har korreksjoner i 2026 eller 2027. Norsk lokaltid, sommernetter og Asr ved klokkeomstilling er allerede håndtert. Ramadan har ingen særregel. Innhent eventuelle Ramadan-datoer separat fra IRN.

### Samsvar med utgivelsen

Vi verifiserte hele arkivmanifestet og installerte arkivert Python-hjul 1.40.1 i et isolert miljø uten nedlasting. Ny beregning med `release/` fra taggen og korreksjonslisten i pakken ga identiske `raw.csv`, `adjusted.csv`, `comparison.csv` og `summary.csv` mot `verified/`. Registerets SHA-256 er `64875430fde4eb51e84a790790277234acabb58e3228c07bb56889f074dcc560`. Alle tre kommunepunktene og begge klokkeomstillingene 28. mars og 31. oktober stemte. 2 220 tider hadde UTC+1 og 3 255 UTC+2. Ingen skiftet lokal dato. Vi kontrollerte også 1 845 tider i mai–august.

Den norske delen av [certification.json](https://github.com/MihrabHQ/mihrab-methods/blob/main/certification.json) fra taggen, arkivets `upstream/` og ny henting fra main 31.12 har samme verifikasjonsgrunnlag. `checkedAt` var 26.12 i taggen og 30.12 i begge andre kopier. `revision=1`, `certified=true`, 358 steder og én kontroll i `checks` med 1 568 040 tider, 0 avvik med liste og 67 uten. Kontroll og korreksjoner dekker 01.01.2026–31.12.2027. Listen har 67 oppføringer, SHA-256 `ed10d616e19e0841bed4b03135350d3b6c14fd1e690643eb24e1da39ecf716ae`. Dette er aggregerte norske tall. Bekreftelsen for de tre konkrete stedene kommer fra Hassan. Se også [metodebeskrivelsen](https://mihrabhq.github.io/mihrab-methods/norway-prayer-times/).

### Årsfiler

Fra prosjektroten kan klargjøringen gjentas med en **ny** privat målkatalog uten nettverk.

```bash
umask 077
a=/home/aiworker/workspace/projects/innsatt-data/mihrab
work=$(mktemp -d)
python3 -B tools/mihrab/prepare_january.py --annual "$a/2026-12-30" "$work/candidates"
```

Levert sett er `/home/aiworker/workspace/projects/innsatt-data/mihrab/2026-12-31/candidates/`. De tre opprinnelige januarfilene ble sammenlignet med beregnet innhold og gjenbrukt byte for byte. For øvrige måneder viser `compared=0` og `exact=0` at vi ikke har egne sammenligningspar. `reference` viser til utviklerens bekreftelse. Ny klargjøring gir nytt kontrolltidspunkt og ny filsum for disse 33 filene. Bruk det leverte settet med [tilhørende manifest](../config/prayer-reserve-2027.json). Dette inneholder kun fil- og minuttsummer. Ingen markører, bibliotek eller IRN-tabeller følger med.

Søskenmappen inneholder også en kopi av offentlig verifikasjon og et SHA-256-manifest. [Driftsveiledningen](server-changes.md#årsreserve-2027) angir kontrollsummer og prosedyre. Utvid avklaring om separat sikkerhetskopi til begge mapper. Vi har takket Hassan og følger opp avvik eller en forklaring på manglende API-data fra IRN. Vi avventer fortsatt IRN.
