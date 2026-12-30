# Bønnetider, stedsavklaring og mulig reserve

Undersøkelse 30. desember 2026. Se [produksjonskontrollene](oppfolging-s1-f2-2026-12-30.md#produksjonsresultater-30-desember-2026) og [metodebeskrivelsen fra desember](undersokelse-bonnetider-2026-12.md#faktisk-sammenligning).

## Beslutning før utdeling

Innsatt.no manglet januardata for alle tre fengslene i den autentiserte tjenesten. Be IRN om avklaring nå. Behold leverandør og ID-er. **Avklar Ilseng særskilt før ark deles ut.** En positiv kontroll av den numeriske ID-en bekrefter at den finnes. Den bekrefter ikke hvilket geografisk område den representerer.

| Tjeneste | Hva er bekreftet | Hva gjenstår |
| --- | --- | --- |
| [Bønnetid/Zebra v1](https://api.bonnetid.no/) | Dokumenterte GET-endepunkter for sted og måned med numerisk ID. På produksjonsserveren svarte tjenesten 200 med tom liste for januar både 26. og 30. desember. | Er tjenesten fortsatt støttet, og når blir januar tilgjengelig for denne tilgangen? |
| [Offentlig IRN-kalender](https://bonnetid.no/) | Nettleseren bruker `disp-api.bonnetider.eu` og kommunevalg som NO3413. Ved ny kontroll ga alle tre januartabeller samme 31 datoer og samme 155 klokkeslett per kommune som i referansegrunnlaget for kontroll C. | Ingen offentlig integrasjonsavtale, dokumentert alternativt API for tredjepart eller garanti for samme publiseringsløp funnet i de undersøkte kildene. At kalenderen kan vises og lastes ned gir ikke tilstrekkelig grunnlag for automatisk innhenting. |

[IRNs erklæring om felles bønnetider](https://irn.no/kontrakt/) omtaler API-nøkler og lisens for moskeer som har sluttet seg til avtalen. Den avklarer ikke vilkårene for Innsatt.no. MIT-henvisningen i API-dokumentasjonen avklarer heller ikke alene retten til videreformidling av tabellene. Finn eventuell eksisterende avtale og be IRN bekrefte tillatt bruk på offentlig web, papir til innsatte, varighet på lokal reserve, kildeangivelse, korreksjoner, forespørselsgrenser og manuell import. Ingen alternativ tjeneste eller import er koblet inn.

## Korrigering for Ilseng

[Kriminalomsorgen](https://www.kriminalomsorgen.no/fengsel/innlandet-kriminalomsorgen-innlandet-avd-lavere-sikkerhet-ilseng) plasserer fengselet i Stange. Ved ny kontroll ble både valgt kommunekode og datolinjen i IRNs nettlesertabell kontrollert. **Det tidligere utsagnet om samsvar for alle 15 tidene 15. desember var feil.** Ringerike og Kongsvinger stemte. De fem tidene for Ilseng på Innsatt.no sammenfalt med Oslo (NO0301). Ingen av de fem stemte med Stange (NO3413).

| Referanse 15.12.2026 | Fajr | Dhuhr | Asr | Maghrib | Isha |
| --- | --- | --- | --- | --- | --- |
| Innsatt.no Ilseng og offentlig IRN Oslo | 06:45 | 12:17 | 13:23 | 15:15 | 17:30 |
| Offentlig IRN Stange | 06:44 | 12:14 | 13:15 | 15:06 | 17:25 |

Sammenfallet beviser ingen kobling mellom ID 181 og Oslo. Det opprinnelige kontrollskriptet sammenlignet bare navn og kommune med forventet tekst og returnerte boolske verdier. Det faktiske navnet ble dermed ikke rapportert. Avklar med IRN hva feltene skal inneholde for disse ID-ene, også ved kommunenavn som avviker fra stedsnavnet. Ikke gjett en erstatnings-ID.

**Avgrenset kontroll for prosjekteier.** Bruk [blokk C](oppfolging-s1-f2-2026-12-30.md#kontroll-c) med `CHECK_IRN=1`. For bare ett stedsoppslag kan følgende erstatte alt fra og med `foreach ($refs as $slug => $ref)` til rett før den avsluttende `PHP`-linjen i kopien som kjøres. Det skriver bare ut ID, offentlig stedsnavn, kommune og distriktskode. Det endrer ingen filer eller data.

```php
if (!$call || (string)config('prisons.all.ilseng.prayer_location_id') !== '181') {
    exit("Kontroller tilgang og konfigurert ID\n");
}
$r = $client->get($base.'/locations/181/', [
    'headers' => ['Accept'=>'application/json', 'api-token'=>$token],
]);
if ($r->getStatusCode() !== 200) exit('HTTP '.$r->getStatusCode().PHP_EOL);
$data = json_decode((string)$r->getBody(), true, 512, JSON_THROW_ON_ERROR);
foreach (['pk','name','kommune','district_code'] as $key) {
    $value = $data[$key] ?? null;
    echo $key, ' ', json_encode(is_scalar($value) ? $value : null, JSON_UNESCAPED_UNICODE), PHP_EOL;
}
```

## Sommer og vinter

Nedenfor står IRNs offentlige tider på nytt kontrollert i kalenderen, i samme rekkefølge som over. Siste to kolonner viser **AlAdhan minus IRN i minutter**, med prosjektets værkoordinater og metode 3 fra desemberundersøkelsen. Isha etter midnatt er regnet på neste dag. Sammenligningen er en stikkprøve. Stange er geografisk referanse for Ilseng i denne tabellen. Godkjent referanseserie for ID 181 mangler.

| Kommune | IRN 15.12.2026 | IRN 15.07.2026 | Avvik desember | Avvik juli |
| --- | --- | --- | --- | --- |
| Ringerike | 06:49 12:20 13:23 15:14 17:32 | 03:20 13:35 18:01 22:35 23:15 | −18 −5 −15 −2 +18 | −114 −9 0 −7 +130 |
| Stange | 06:44 12:14 13:15 15:06 17:25 | 03:12 13:30 17:56 22:33 23:13 | −16 −4 −16 −6 +18 | −111 −9 +2 −3 +128 |
| Kongsvinger | 06:40 12:11 13:16 15:07 17:23 | 03:13 13:27 17:52 22:25 23:05 | −16 −4 −16 −4 +19 | −115 −9 +2 −4 +133 |

[AlAdhan](https://aladhan.com/prayer-times-api) med disse parameterne er uegnet som direkte reserve. Avvikene kan påvirkes av både koordinater og metode. [Mihrab](https://mihrabhq.github.io/mihrab-methods/norway-prayer-times/) beskriver en norsk metode. [Egen verifikasjon](https://mihrabhq.github.io/mihrab-methods/verification/) erstatter ikke kontroll mot godkjente tider for våre steder. En lokal beregning med eksempelvis [Adhan](https://github.com/batoulapps/Adhan) krever også valg av høybredderegler, asr, koordinater og tidssone. Det er ikke kjørt lokale biblioteker eller fastslått faglig samsvar. Før eventuell pilot, avtal referanse og toleranse med fagansvarlig og IRN. Mål per bønn og dato over et helt år, inkludert begge klokkeomstillinger, skuddår og midnatt. Registrer mangler, største avvik, versjon og rettigheter.

## Mulig manuell reserve

1. Ved akutt behov, be IRN om godkjent månedsark til riktig sted. Avklar tillatelse, og kontroller sted, datoer, siste rad og klokkeslett med en ekstra leser. Merk arket med periode, kilde og versjon. Trekk tilbake utdaterte kopier ved rettelse.
2. Bare ved gjentatt behov og uttrykkelig godkjenning, vurder en administrativ import av strukturert fil fra IRN. Bruk samme validering som API-et, begrens størrelse og filtype, krev full måned, godkjent sted og eksplisitt forhåndsvisning. Avvis avvik helt. Registrer kildereferanse, kontrolltid og godkjenning. Hold reserven atskilt fra API-cache og vis opprinnelsen på arket.
3. En reserve må aldri registrere vellykket primærhenting. Ved gjenoppretting, vis differanser til godkjenning, avslutt bruken for utløpt periode og følg avtalte sletteregler. Ingen slik import er implementert.

## Utkast til henvendelse til IRN

**Emne – Januartider og steds-ID 181 i Bønnetid-API-et**

Hei!

Innsatt.no formidler blant annet bønnetider på papir til innsatte. Den 26. og 30. desember fikk vi HTTP 200 med tom liste for januar 2027 fra `/prayertimes/{id}/2027/1/` for 146, 181 og 153. Den offentlige kalenderen viser hele januar for Ringerike, Stange og Kongsvinger.

Er dette fortsatt riktig API, og når publiseres neste måned og år? Finnes det en støttet integrasjon med den offentlige kalenderen? Kan dere bekrefte navn, kommune og riktig ID for Ilseng i Stange? Kommunefeltet for 181 avviker fra Stange.

Kan dere også bekrefte vilkårene for visning, utskrift, lokal mellomlagring og eventuell manuell reserve, og om dere kan tilby godkjente januartabeller i mellomtiden?

Vennlig hilsen

Innsatt.no
