# Produksjonsdrift

Dette er gjeldende, korte driftsveiledning for innsatt.no. Den versjonerte
PowerShell-menyen er [tools/windows/innsatt.ps1](../tools/windows/innsatt.ps1).
Se [rutine for servervedlikehold](server-maintenance.md) for planlegging,
gjennomføring og kontroll av operativsystem- og pakkevedlikehold. Historiske
serverendringer starter under «Historikk» og er ikke en deployoppskrift.

## Vanlig deploy

1. Kontroller at riktig commit er pushet til `origin/main`, og at arbeidsområdet
   er rent for den aktuelle endringen.
2. Start `innsatt` på administratør-PC-en og velg **3 – Deploy innsatt.no til
   produksjon**. Bekreft med `j`. Menyen kjører `innsatt-deploy` via SSH-aliaset
   `innsatt-prod`.
3. Les hele resultatet. En feilstatus betyr at deployen ikke er godkjent.
4. Kontroller etterpå `https://innsatt.no/ringerike`, `/ilseng` og
   `/kongsvinger`, inkludert en aktuell fengselsspesifikk lenke når den berørte
   endringen krever det.

Vanlig deploy er tilstrekkelig for kode- og konfigurasjonsendringer. Ikke kjør
`cache:clear` eller `optimize:clear` som del av rutinen: applikasjonsoptimalisering
er noe annet enn datacachene for eksterne kilder. Deployen skal bevare de siste
brukbare eksterne dataene.

## Årsreserve 2027

**[Aktivert og teknisk verifisert i produksjon 31.12.2026](#produksjon-2026-12-31).** Månedsvelger og samleutskrift er [verifisert i produksjon](#produksjon-f2j-2026-12-31). Behold alle filer og markører. Ikke gjenta overføring, godkjenning eller aktivering.

[Kildegrunnlag](bonnetider-kilder-og-reserve.md#årsreserve-2027) og [overvåking](automatic-data-status.md#årsreserve-2027). Bruk de eksisterende januarfilene og deres seks markører uendret. Årsmarkørene styrer februar–desember samlet. Det trengs ingen installasjon av Mihrab eller Python i produksjon, migrering, ny cron-jobb, konfigurasjonsendring på serveren eller tømming av cache.

### Etterkontroll av månedsvelger og samleutskrift

1. Bekreft aktiv commit og åpne `/{fengsel}/bonnetider` for Ringerike, Ilseng og Kongsvinger. Kontroller inneværende måned, årsbytte, februar og desember 2027 og begge enkeltutskriftene.
2. Velg januar–mars og deretter hele 2027. Med full dekning skal forhåndsvisningen ha henholdsvis 3 og 12 A4-sider i rekkefølge, én dialog, riktig fengsel, datoer og kilde på hvert ark. Avbryt og sjekk retur til utgangspunktet. Ved mangler skal brukeren se berørte måneder før eventuell ny utskrift. Ikke fremprovoser feil ved å endre produksjonsfiler.
3. Kontroller kildevalg og overvåking i `/adm` og kommende utløp i Automatikk for alle tre fengsler. Samleutskrift skal ikke endre tidspunkt for siste IRN-henting. Ved feil i den nye funksjonen kan forrige versjon `b565afc` gjenopprettes med ordinær tilbakeføring. Behold aktiv reserve.

### Førstegangsoppsett av årsreserven

Følgende prosedyre dokumenterer det separate førstegangsoppsettet for 2027.

1. Noter aktiv commit, PHP/Laravel-versjon, scheduler, siste IRN-status, åpne hendelser og januarstatus i admin. Bekreft at siste gode release kan gjenopprettes, at `storage/app/prayer-reserve` er varig og privat og at web og scheduler kjører som `forge`. Stopp ved avvik i januarfiler eller markører. Avklar e-postmottaker og utgående HTTPS til `raw.githubusercontent.com`.
2. Kjør følgende på docker01 fra den kontrollerte versjonen av `innsatt-test`. Kontroller at Git-versjonen er den som skal deployes, og at kontrollene avsluttes uten feil.

```bash
set -eu
a=/home/aiworker/workspace/projects/innsatt-data/mihrab
git rev-parse HEAD origin/main
(cd "$a/2026-12-30" && sha256sum --quiet -c SHA256SUMS)
(
  cd "$a/2026-12-31"
  printf '%s  SHA256SUMS\n' 1de8f581b89c84c227054b684cc5dbaaab61fc578193ed4458018bdffd0aa1fb | sha256sum -c -
  sha256sum --quiet -c SHA256SUMS
  for p in ringerike ilseng kongsvinger; do
    cmp "candidates/$p-2027-01.json" "../2026-12-30/candidates/$p-2027-01.json"
  done
)
cmp config/prayer-reserve-2027.json "$a/2026-12-31/candidates/manifest.json"
```

3. Utfør [vanlig deploy](#vanlig-deploy) fra administratør-PC-en med menyvalg **3**. Kontroller aktiv commit, inngangssidene og at januar fortsatt virker før videre arbeid. Koden aktiverer ingen nye ark. Bruk `ssh innsatt-prod` som `forge` i Bash. Kjør følgende fra aktiv prosjektrot. Ved delt lager brukes samme virkelige katalog for alle instanser. Kontroller hver instans hvis de har separat lager.

```bash
set -eu
umask 077
cd /home/forge/innsatt.no/innnsattno
git rev-parse HEAD
php artisan prisons:validate
php artisan schedule:list | grep -E 'prayer:reserve|external-data:(check-others|evaluate)'
dir=storage/app/prayer-reserve
test "$(stat -c '%U:%a' "$dir")" = forge:700
for p in ringerike ilseng kongsvinger; do
  base="$dir/$p-2027-01"
  sha256sum "$base.json"
  for ext in approved active; do
    test ! -L "$base.$ext"
    sha256sum "$base.json" | cut -d' ' -f1 | cmp - "$base.$ext"
  done
done
for ext in approved active; do
  test ! -e "$dir/mihrab-2027.$ext" && test ! -L "$dir/mihrab-2027.$ext" || exit 1
done
mkdir -m 0700 "$dir/incoming-2027"
```

Sammenhold januarsummene med [driftsloggen](#produksjon-2026-12-30). Et eksisterende innkommende område eller en eksisterende årsmarkør krever kontroll før fortsettelse.

### Overfør kun de 33 nye beregnede filene

Fra administratør-PC med verifiserte SSH-aliaser, bruk PowerShell og SCP via PC-en. Ingen IRN-uttrekk, pakker, januarark eller markører skal overføres.

```powershell
$src = '/home/aiworker/workspace/projects/innsatt-data/mihrab/2026-12-31/candidates'
$dst = '/home/forge/innsatt.no/innnsattno/storage/app/prayer-reserve/incoming-2027'
foreach ($slug in 'ringerike','ilseng','kongsvinger') {
    foreach ($month in 2..12) {
        $file = '{0}-2027-{1:D2}.json' -f $slug,$month
        scp -3 "docker01:$src/$file" "innsatt-prod:$dst/$file"
        if ($LASTEXITCODE -ne 0) { throw "Overføring stoppet ved $file" }
    }
}
```

Fortsett som `forge` i samme Bash-skall. Sjekk alle filene mot deployet manifest før flytting. Avbryt ved avvik. Ved avbrutt overføring, sammenhold filene på begge steder med manifestet før ny flytting. Ikke overskriv.

```bash
printf '%s  config/prayer-reserve-2027.json\n' a09bd97a56d1713d47862c9c90d8b5b2a2abf409ccf82f08dc628ed0ed28a617 | sha256sum -c -
php -r '
$dir = "storage/app/prayer-reserve";
foreach (json_decode(file_get_contents("config/prayer-reserve-2027.json"), true, 4, JSON_THROW_ON_ERROR) as $name => $hashes) {
    $jan = str_ends_with($name, "-01.json");
    $target = "$dir/$name";
    $path = $jan ? $target : "$dir/incoming-2027/$name";
    if ((!$jan && (file_exists($target) || is_link($target))) || is_link($path) || !is_file($path)
        || hash_file("sha256", $path) !== $hashes["file"]) { fwrite(STDERR, "$name feilet\n"); exit(1); }
}'
for p in ringerike ilseng kongsvinger; do
  for m in {02..12}; do
    f="$p-2027-$m.json"
    chmod 0600 "$dir/incoming-2027/$f"
    mv -n "$dir/incoming-2027/$f" "$dir/$f"
    test ! -e "$dir/incoming-2027/$f"
  done
done
rmdir "$dir/incoming-2027"
php artisan prayer:reserve check
```

### Godkjenn og aktiver årsreserven

1. Forvent 365 dager for hvert fengsel, 36 gyldige filer, 5 475 tider og manifestets SHA-256 `a09bd97a56d1713d47862c9c90d8b5b2a2abf409ccf82f08dc628ed0ed28a617`. Kontroller `/adm` for alle tre. Før godkjenning er februar–desember inaktive. Dokumenter lokal beslutning, ansvarlig, tidspunkt og sum.
2. Etter eksplisitt godkjenning, kjør `php artisan prayer:reserve approve`. Dette oppretter kun `mihrab-2027.approved` med summen og LF. Kontroller at admin viser godkjent, deaktivert reserve og ingen avvik. Avvik sperrer utdeling selv før aktivering.
3. Ved beslutning om aktivering, kjør `php artisan prayer:reserve activate`. Dette oppretter `mihrab-2027.active`. Begge kommandoene kontrollerer alle filer, komplette lagrede IRN-måneder og fersk GitHub-verifikasjon på nytt. Ved feil skal årsmarkører aldri lages for hånd. Avklar årsak og gjenta bare det manglende steget.
4. Bekreft status i [hele planlisten](https://innsatt.no/adm?planned_changes=all&planned_changes_display=all) på nettstedet. Januar har eget utløp 01.02.2027. Med månedsvelgeren åpner årsreserven for februar–desember fra 31.12.2026 kl. 00.00, forutsatt godkjenning og aktivering. Den utløper 01.01.2028 kl. 00.00 norsk tid. Bare kommende hendelser vises. Sjekk alle tre fengslene.
5. Etter ordinær scheduler, kontroller tidspunkt for kildeforsøk, undertrykte datoer, IRN-feil og valgt kilde per måned i `/adm`. Sjekk `/{slug}/bonnetider` og `/{slug}/bonnetider/utskrift` for inneværende og neste måned med `?year=2027&month=1` eller riktig måned. Prøvetrykk ett fysisk A4-ark per sted. Kontroller datoer, siste rad, kilde og retur. Bekreft mottak ved reelle varsel og automatisk retur når IRN leverer. Ikke fremprovoser feil i produksjon.

### Deaktivering og tilbakeføring av årsreserven

Stans utdeling ved tvil. I prosjektroten som `forge`, flytt bare aktiveringsmarkøren. Alle nye reserveark slutter å vises ved neste lesing. IRN-kontroll og avvikssperre fortsetter. Januar påvirkes ikke.

```bash
set -eu
base=storage/app/prayer-reserve/mihrab-2027
stamp=$(date -u +%Y%m%dT%H%M%SZ)
mv -n "$base.active" "$base.active.off-$stamp"
test ! -e "$base.active"
```

Kontroller admin, planliste, skjerm og utskrift. Ved ny aktivering, bruk `check` og `activate` etter ny beslutning. Bare ved særskilt tilbaketrekking av godkjenningen etter manuell vurdering av samtlige avvik, kjør i samme skall `mv -n "$base.approved" "$base.approved.withdrawn-$stamp"` og kontroller fravær av markøren. Dette opphever også sperren for tidligere avvikende IRN-måneder. Bevar filer og loggfør beslutningen. Følg [egen januarprosedyre](#retur-til-irn-og-tilbaketrekking) ved behov.

Ved kodefeil, følg [tilbakeføringsrutinen](#ved-mislykket-deploy-eller-tilbakeføring) til kontrollert januarversjon etter deaktivering. Gammel kode mangler avvikssperre for februar–desember og kan gjenoppta IRN-påminnelser. Hold utdeling av berørte ark stanset ved uløste avvik. Ingen datacacher skal tømmes.

## Januarreserve 2027

**Aktiv for Ringerike, Ilseng og Kongsvinger fra 30. desember 2026.** Se [driftsloggen for deploy og aktivering](#produksjon-2026-12-30). Prosjekteier godkjente midlertidig bruk lokalt mens svar fra IRN avventes. Særskilt faglig godkjenning og vilkår for viderebruk er fortsatt uavklart.

Nedenfor står den opprinnelige prosedyren for klargjøring, kontroll og tilbaketrekking. Overførings- og aktiveringsstegene gjelder et nytt oppsett. Bevar eksisterende filer og markører. Før en ny overføring må eier avklare viderebruk på nett og papir, lagring og faglig godkjenning for stedet. Registrer beslutning, ansvarlig, klokkeslett, filsum, periode og eventuell tidligere sluttdato. Kode deployes separat. Aktivering krever ingen Mihrab-installasjon, databaseendring, ny miljøvariabel eller tømming av cache.

### Kontroller og overfør bare det godkjente arket

1. På docker01, kontroller [det private arkivet](undersokelse-mihrab-methods-2026-12-30.md#11-permanent-arkiv-og-januarkandidater) med `sha256sum --quiet -c SHA256SUMS` fra `/home/aiworker/workspace/projects/innsatt-data/mihrab/2026-12-30`. Velg kun én fil fra `candidates/` per beslutning. Ingen referansefiler eller årsdata skal overføres.
2. Kontroller med driftsansvarlig at aktiv Laravel-versjon inneholder [fil- og minuttkontrollene](../config/prayer_reserve.php), at PHP kjører som `forge` og at `storage/app/prayer-reserve` er privat, varig og utenfor webrot på alle instanser. Eksemplene under kjøres som `forge` i Bash fra aktiv prosjektrot `/home/forge/innsatt.no/innnsattno`. Bruk faktiske delte lagringsstier ved lenket storage. Gjenta per instans hvis de ikke deler lagring.
3. Velg `slug` i første blokk. Lag privat målmappe. Bruk SFTP eller SCP med kjent vertsnøkkel og autorisert konto for å legge den ene filen på den utskrevne innkommende stien. Eksempel fra en autorisert maskin med filen og verifisert SSH-alias er `scp ilseng-2027-01.json innsatt-prod:/home/forge/innsatt.no/innnsattno/storage/app/prayer-reserve/ilseng-2027-01.json.incoming`. Kontroller faktisk bruker og sti før overføring. Ikke overskriv eksisterende filer. Bruk samme skall for resten av stegene.

```bash
set -eu
umask 077
cd /home/forge/innsatt.no/innnsattno
slug=ilseng
case "$slug" in
  ringerike) sum=71fc1fce7aaa50d2664686ef50d091276356fd4043aa9fc7bf7c0b4511a4e0a7 ;;
  ilseng) sum=14b723c0388b1bb26fbc136a9d1c1f789a7d98fbb18cf6736978362806a999fb ;;
  kongsvinger) sum=83baaa4e2f25c432b08799f8ef56d1d8f0e580db3e5272dddc17f92668b0455e ;;
  *) exit 1 ;;
esac
dir=storage/app/prayer-reserve
install -d -m 0700 "$dir"
base="$dir/$slug-2027-01"
for ext in json json.incoming approved active; do
  test ! -e "$base.$ext"
  test ! -L "$base.$ext"
done
realpath -m "$base.json.incoming"
```

Etter overføring, kontroller filen lokalt på produksjonsserveren. Sammenhold SHA-256 med den aktuelle versjonen av `config/prayer_reserve.php`. Bruk atomisk flytting på samme filsystem.

```bash
test -f "$base.json.incoming"
test ! -L "$base.json.incoming"
printf '%s  %s\n' "$sum" "$base.json.incoming" | sha256sum -c -
chmod 0600 "$base.json.incoming"
mv -n "$base.json.incoming" "$base.json"
test ! -e "$base.json.incoming"
printf '%s  %s\n' "$sum" "$base.json" | sha256sum -c -
```

### Godkjenning og aktivering er to forskjellige handlinger

Ved fil alene skal admin vise manglende godkjenning. JSON-feltet `approval=pending` er opprinnelig status ved klargjøring og skal aldri redigeres. Hver markør må inneholde nøyaktig filens SHA-256 som små bokstaver etterfulgt av ett LF-tegn. Kun eier skal ha tilgang. Den opprinnelige planen var å avklare faglig godkjenning og rettigheter før første markør. For januar dokumenterer `.approved` prosjekteiers lokale beslutning. Den aktiverer sammenligningssperren for komplett IRN, men kan ikke vise lokale tider alene.

```bash
( set -C; printf '%s\n' "$sum" > "$base.approved" )
```

Kontroller `/adm`. Ved IRN-avvik, følg vurderingen under. Hvis IRN allerede er komplett og samsvarer, trengs ingen lokal aktivering. **Kun etter egen beslutning om aktivering** og ny kontroll av sted og fil i samme skall, opprett den andre markøren.

```bash
printf '%s  %s\n' "$sum" "$base.json" | sha256sum -c -
printf '%s\n' "$sum" | cmp - "$base.approved"
( set -C; printf '%s\n' "$sum" > "$base.active" )
```

Kontroller [kilde og eventuelt varsel i admin](automatic-data-status.md#januarreserve-2027), Automatikk → Planlagte endringer, `/{slug}/bonnetider?year=2027&month=1` og `/{slug}/bonnetider/utskrift?year=2027&month=1`. Sammenhold alle datoer og klokkeslett, kilde, kontrolltid og siste rad på ett fysisk prøveark. Mihrab skal bare vises ved mangel på komplett IRN-måned. Kontroller at IRN-varsler fortsatt følges. Aldri fremprovoser en feil i produksjon. Avslutt tidligere ved kortere tillatelse. Tidsvindu for forhåndsutskrift og bruk er 01.12.2026 kl. 00.00 til 01.02.2027 kl. 00.00 eksklusiv slutt, Europe/Oslo. Bare januararket kan brukes.

### Retur til IRN og tilbaketrekking

- Ved første komplette, samsvarende IRN-måned overtar IRN automatisk. Kontroller 155/155, siste IRN-oppdatering, kildetekst og logg. Noter tidspunkt, ID, kontrollresultat og hvem som bekreftet byttet. Deaktiver reservevisning når behovet opphører.
- Ved avvik sperres begge månedsark. Stans utdeling og trekk tilbake usikre utskrifter. Behold godkjenningsmarkøren mens avvik utredes. Bruk [kontroll C](oppfolging-s1-f2-2026-12-30.md#kontroll-c) og få IRN til å bekrefte eventuelle rettelser. Kontroller alle 155 tider og dokumenter vurderingen. Nytt komplett samsvar opphever sperren. Ved bekreftet avvikende IRN-rettelse må ansvarlig godkjenne overgang til de nye tidene og trekke tilbake reservegodkjenningen eksplisitt. Ingen manuell retting av JSON.
- **Deaktiver** ved å flytte `.active` ut av bruk. Det stopper lokal visning ved neste lesing uten å fjerne avvikssperren. **Trekk tilbake godkjenning** ved også å flytte `.approved`. Det gjeninnfører ordinært IRN-valg, også for en tidligere sperret komplett måned. Utfør derfor siste steg ved konflikt først etter manuell vurdering. Bevar JSON og logg beslutningen. Verifiser admin og utskrift på nytt. Ved ny innlogging, sett `base=storage/app/prayer-reserve/ilseng-2027-01` med riktig slug fra prosjektroten.

```bash
stamp=$(date -u +%Y%m%dT%H%M%SZ)
if test -f "$base.active"; then mv "$base.active" "$base.active.off-$stamp"; fi
```

Bare ved separat tilbaketrekking av godkjenningen etter deaktivering i samme skall kan denne blokken brukes.

```bash
test ! -e "$base.active"
mv "$base.approved" "$base.approved.withdrawn-$stamp"
```

For februar–desember gjelder [egen årsprosedyre](#årsreserve-2027).

## Etterkontroll av F2b

Prosjekteier bekreftet ordinær deploy til `fa65fea` og ID 199 i aktiv produksjonskonfigurasjon. I sjekklisten nedenfor gjenstår særlig kontroll av ordinær desemberhenting for 199 og fravær av nye kildehendelser og varsler for 181. Ved tilbakeføring til en versjon med ID 181 må utdeling for Ilseng stanses inntil Stange igjen er bekreftet.

1. Noter tidspunktet for deploy og aktiv commit. Kontroller at aktiv konfigurasjon har `prisons.all.ilseng.prayer_location_id` lik 199, registrert på `ilseng` med Stange og NO3413. Behold 146 og 153 for Ringerike og Kongsvinger. Bruk [kontroll A](oppfolging-s1-f2-2026-12-30.md#kontroll-a) før og etter en ordinær kjøring.
2. **Vent med å åpne publikumssidene.** La `external-data:check-others` kjøre som normalt. Den vurderer behov hvert femte minutt. Se etter nytt tidspunkt i `last_check_at` for `199-`, og for komplett desember også `last_success_at` etter deploy og `usable=1` for de kontrollerte datoene. Sjekk at 181 ikke får nye forsøk. Ved årsskiftet går ordinær jobb over til januar. Da kan desember kontrolleres separat som forrige måned, men en sidehenting i desembervisningen er ikke bevis for en planlagt desemberkontroll.
3. Kontroller først `/adm`. Mens desember er inneværende måned, forventes 31 av 31 dager, tidspunkt for siste komplette oppdatering og ny oppføring for `prayer-times.irn.ilseng.199.2026-12`. Verifiser deretter `/ilseng/bonnetider?year=2026&month=12` og tilhørende utskrift mot [Stange 15. desember](bonnetider-kilder-og-reserve.md#korrigering-for-ilseng). Bekreft alle fem tider, siste rad på arket, én dialog og riktig retur. Sjekk også Ringerike og Kongsvinger. Hvis datokontrollene mangler, undersøk scheduler, aktiv release og driftslogg før manuell henting.
4. [Kontroll C](oppfolging-s1-f2-2026-12-30.md#kontroll-c) leser januar. Velg `CHECK_IRN=0` for cache alene. Ved fortsatt tomt svar uten godkjent reserve skal januar vise 0 av 31, tydelig melding og ingen automatisk utskrift. Ved publisering, sjekk alle tider mot referansen, status, kilde og utskrift. Ikke marker F2a som løst bare fordi stedsbyttet er verifisert.
5. Etter ordinær `external-data:evaluate`, kontroller at 181 ikke inngår i nye varsler. Bekreft mottak ved en reell hendelse. Registrer resultat og aktiv commit under [F2b](utviklingsplan-2027.md).

### Historiske overvåkingsdata

Kontroll A viser sist registrerte forsøk for gammel og ny ID separat og antall gamle nøkler i lagret hendelse. Sammenlign registrerte tider i samme tidssone. Historiske kildehendelser og `external_data_checks` beholdes. Ikke gi gamle Oslo-rader ny ID og ikke kopier eller slett cache.

- **Bare utgåtte nøkler.** Raden kan stå i `external_data_incidents` uten å sende påminnelse eller falsk friskmelding. Den blokkerer ikke første kritiske varsel for en aktiv ID. Ved et slikt varsel oppdateres tjenestens hendelse gjennom vanlig varslingsflyt.
- **Blandet hendelse.** Bare aktive nøkler vurderes. Uavklarte aktive datoer må fortsatt bli brukbare før ordinær friskmelding. Tidligere 181-nøkler kan ligge i lagret JSON frem til neste ordinære oppdatering eller avslutning. Antallet lagrede nøkler alene viser derfor ikke hvor mange feil som er aktive.
- **Avvik.** Manuell opprydding er ikke nødvendig for korrekt varsling. Ved fortsatte oppslag mot 181 etter at en eventuell pågående jobb er avsluttet, undersøk eldre instanser, konfigurasjonscache og schedulerens arbeidskatalog. Hvis en separat arkivrutine senere krever opprydding, avstem ID-er og nøkkelantall med kontroll A, sikre gjenopprettbar kopi, prøv på en isolert kopi og innhent egen godkjenning. Behold alle aktive nøkler og varslingstidspunkter. Gjenta kontroll A etterpå.

## Kontroll av S1 og F2 etter deploy

Se [utførte deployer](#produksjon-2026-12-30) og [prosjekteiers kontrollresultater](oppfolging-s1-f2-2026-12-30.md#etter-deploy). Sjekklisten nedenfor beskriver den planlagte kontrollen. Før start, bekreft at deploy-skriptet ikke uventet installerer Laravel 9.34.0 fra låsefilen over 9.52.20. Ved slik risiko må driftsansvarlig avklare bygg og tilbakeføring først. Bevar alle eksisterende datacacher. Ingen ny migrering, avhengighet eller serverinnstilling kreves av disse kodeendringene.

1. Sammenlign aktiv commit og versjoner med den godkjente leveransen på alle instanser. Bruk [kontroll A](oppfolging-s1-f2-2026-12-30.md#kontroll-a). Forvent standard `web`, ingen token-guard og ingen `auth:api` eller brukersti. Kontroller eventuell kompilert konfigurasjon og ruter fra aktiv release. Eldre rutecache eller prosesser med gammel kode krever oppfølging i deployprosedyren.
2. Kontroller ordinær tilgang til alle tre forsider. Prøv admininnlogging, tilgang til `/adm`, utlogging og at admin deretter krever innlogging. Kontroller vanlig utgående trafikk via eksisterende kildestatus for TV, sport og bønnetider. Undersøk eventuelle nye feil. Unngå aktive sikkerhetstester.
3. Etter ordinær planlagt oppdatering, kontroller institusjon, måned, antall hele dager, tidspunkt, feilkategori og eventuell reserve på `/adm`. [Kontroll C](oppfolging-s1-f2-2026-12-30.md#kontroll-c) gjelder januar 2027. Sammenlign riktig måned og sted med godkjent IRN-tabell. Følg [etterkontrollen for Stange](#etterkontroll-av-f2b) for Ilseng. Del ikke ut ark fra et uavklart sted.
4. Prøv ett komplett ark per bekreftet sted og kontroller siste rad, lesbarhet og retur etter avbrutt dialog. Ved manglende eller delvise data skal det vises en forklaring uten utskriftsdialog. Ikke fremprovoser feil ved å fjerne nøkkel eller cache. Kontroller mottak av tidligere varsel og eventuell senere gjenoppretting med mottaker.
5. Ved avvik, stopp utdeling for berørt sted og følg tilbakeføringsrutinen. Gammel release kan gjeninnføre API-ruten og leser bare tidligere cachenøkler. Behold eventuell midlertidig sperre gjennom tilbakeføring. Oppdater [utviklingsplanen](utviklingsplan-2027.md) med aktiv commit og faktisk kontrollresultat.

### Mulig midlertidig sperre før deploy

Ved ventetid før S1 eller tilbakeføring til tidligere kode kan drift vurdere denne avgrensningen i relevante Nginx-serverblokker før omskriving til PHP. Den gjelder alle metoder, også varianten med `index.php` og avsluttende skråstrek. Ingen regel er lagt inn på serveren. Se [Nginx om normalisert URI](https://nginx.org/en/docs/http/ngx_http_core_module.html#var_uri) og [return](https://nginx.org/en/docs/http/ngx_http_rewrite_module.html#return).

```nginx
if ($uri ~ ^/(?:index[.]php/)?api/user/?$) {
    return 404;
}
```

Kontroller vertsnavn, alternativ inngang og omskrivinger i en isolert kopi av aktiv konfigurasjon. Verifiser syntaks, at begge stier stoppes før PHP, og at andre API-stier, forsider og admin beholder vanlig oppførsel. Endringen krever egen driftsbeslutning. Vurder å fjerne regelen når alle instanser er verifisert på ny kode og faren ved tilbakeføring er håndtert.

## Når eksterne data må oppdateres

Velg **9 – Oppdater cache/data** i samme meny bare når data faktisk må fornyes.
Velg ett fengsel for dets TV-guide, lokale nyheter, vær og eventuelle bønnetider;
velg «alt» når også felles fotball-, kalender- og nyhetsdata skal fornyes.
Menyen bruker `external-data:refresh` etterfulgt av `external-data:warm`, uten å
tømme cache. Les resultatet: kommandoen beholder reservecache der dette støttes,
men returnerer feilstatus også ved delvis feil.

Menyen installeres på en ny Windows-PC fra den versjonerte filen:

```powershell
New-Item -ItemType Directory -Force "$HOME\PowerShellScripts"
Copy-Item .\tools\windows\innsatt.ps1 "$HOME\PowerShellScripts\innsatt.ps1"
function innsatt { & "$HOME\PowerShellScripts\innsatt.ps1" }
```

`docker01` og `innsatt-prod` må finnes som personlige SSH-aliaser med egne
nøkler. Ikke lagre nøkler eller passord i repositoryet.

## Ved mislykket deploy eller tilbakeføring

1. Stopp etter den feilede deployen; ikke tøm cache eller start dataoppdatering
   for å skjule feilen.
2. Ta vare på deployutskriften og bruk menyvalg **8** for å undersøke serveren.
   Prosjektet ligger dokumentert som `/home/forge/innsatt.no/innnsattno`.
3. Kontroller de tre inngangssidene når tjenesten igjen svarer. Hvis siste
   godkjente versjon må gjenopprettes, bruk serverens vanlige deploy-/release-
  mekanisme med sist kjente gode commit og dokumenter utfallet her.

Det finnes ikke en versjonert, verifisert manuell rollback-kommando i dette
repositoryet. Ikke gjett en slik kommando; avklar den med serveransvarlig før
tilbakeføring.

## Legge til et nytt fengsel

1. Kopier den kommenterte malen i `config/prisons.example.php` inn i
   `config/prisons.php` under `all`. Bruk en unik URL-ID, verifisert navn og
   bare dokumenterte lokale data.
2. Sett alle funksjonsbrytere. Deaktiverte tjenester skal stå `false` og skal
   ikke få kanaler, nyhetskilder eller visitasjonsdata fra et annet fengsel.
3. Legg bare inn verifiserte værkoordinater, TV-kanaler fra VGs TV-guide,
   bønnetids-ID, offentlige nyhetskilder og eventuelle visitasjonsceller.
   Nye værmiljøvariabler følger mønsteret `WEATHER_<ID>_LATITUDE/LONGITUDE`.
4. Kjør `php artisan prisons:validate`, målrettede tester og test det nye
   `/{fengsel}`-prefikset lokalt. Kommandoen gjør ingen nettverkskall eller
   dataendringer.
5. Commit og push, og gjennomfør vanlig manuell deploy. Oppdater PowerShell-
   menyen dersom den skal tilby et eget valg for målrettet dataoppdatering av
   fengselet; dette er det eneste manuelle tilleggssteget utenfor registeret.

Ruter, kontekstnavigasjon og planlagte kontroller leser aktive fengsler fra
registeret. Felles sider og visninger gjenbrukes; et nytt fengsel skal ikke ha
egne sidekopier.

## Mer dokumentasjon

- `PROJECT.md` og `context/project-rules.md`: arbeidsflyt, testing og Git.
- `README.md`: utviklings- og datakildedokumentasjon.
- [Rutine for servervedlikehold](server-maintenance.md): kontrollert
  operativsystem- og pakkevedlikehold.
- `docs/`: avgrenset fag- og tjenestedokumentasjon.
- Resten av denne filen: bekreftet historikk for manuelle serverendringer.

## Historikk – manuelle produksjonsendringer

## 2027-01-01 – Produksjonsvedlikehold

Alle 37 tilgjengelige pakkeoppdateringer ble installert uten nye eller fjernede
pakker. PHP ble oppdatert til 8.3.38, Nginx til 1.31.11 og Node.js til 22.24.0.
`libgd3` ble oppdatert til Ubuntu-versjon `2.3.3-9ubuntu5.1`, som retter
CVE-2026-9672 (USN-9838-1). Eksisterende lokale `php.ini`-konfigurasjoner ble
beholdt.

Pakkelåsen på `libgd3` ble fjernet og erstattet med følgende i
`/etc/apt/preferences.d/99libgd3`. APT-pinningen ble verifisert.

```text
Package: libgd3
Pin: origin packages.sury.org
Pin-Priority: -1
```

Serveren ble startet på nytt med aktiv Linux-kjerne `6.8.0-163-generic`. Ingen
pakkeoppdateringer eller omstartskrav gjensto. Nginx, PHP-FPM, Redis og cron
var aktive, uten feilede systemd-tjenester eller registrerte systemfeil etter
omstart. Alle tre fengselsforsider returnerte HTTP 200. Automatiske timere og
Laravel Scheduler ble kontrollert. Pakkestatus i admin ble verifisert etter
manuell innsamling og import.

Kontrollen avdekket at automatisk import kan vise foreldet pakkestatus:
serveren bruker `Etc/UTC`, timeren starter kl. 04:45 UTC med inntil ti
minutters tilfeldig forsinkelse, mens Laravel importerer kl. 05:10
Europe/Oslo, før dagens innsamling er ferdig. Manuell kjøring av
`innsatt-server-maintenance.service`, etterfulgt av
`php artisan server-maintenance:process-status`, løste dette midlertidig.

D6 følger opp funnet med import hvert femte minutt i UTC, deduplisering av
databaseoppdateringer og varsler, og norske tidsstempler med CET eller CEST i
admin. Innsamleren beholder siste gyldige status også ved feil i lesing av
pakkeliste, pakkelåser og pakkeversjoner. Ukesvarselet bruker fortsatt én
levering per Oslo-uke. Endringen er implementert i Git og avventer ordinær
deploy, skriptoppdatering og kontroll av neste automatiske import.
Gjennomgang av `.dpkg-dist`-, `.dpkg-old`- og `.ucf-dist`-filer står også
åpen. Se [driftsrutinen](server-maintenance.md#oppdatering-etter-ordinær-deploy)
og D6 i [utviklingsplanen](utviklingsplan-2027.md).

<a id="produksjon-f2j-2026-12-31"></a>

## 2026-12-31 – Deploy av månedsnavigasjon og samleutskrift

Prosjekteier bekreftet vellykket produksjonsdeploy til `02870a6` og beståtte produksjonskontroller for Ringerike, Ilseng og Kongsvinger. Kontrollene omfattet fri månedsnavigasjon, tilgang til alle måneder i 2027, måneds- og årsvelger, ordinære månedsutskrifter og utskrift av valgte måneder. Årsutskriften hadde 12 A4-sider, med riktige fengselsnavn, datoer og kildeinformasjon. Administrasjon og reservestatus fungerte.

Januarreserven utløper fortsatt 1. februar 2027 kl. 00.00 norsk tid. [F2k i utviklingsplanen](utviklingsplan-2027.md) registrerer en fremtidig vurdering av om januar skal inngå i årsreservens ordinære gyldighetsperiode når IRN-data mangler.

<a id="produksjon-2026-12-31"></a>

## 2026-12-31 – Deploy og aktivering av årsreserven

Prosjekteier bekreftet deploy til `b565afc` og aktivering av årsreserven for 2027 **31. desember 2026 kl. 11.07.06 CET**. Dette tidspunktet gjelder aktiveringen i produksjon. Den nye månedsvelgeren og samleutskriften inngikk ikke i denne deployen.

- Ringerike, Ilseng og Kongsvinger hadde til sammen 36 validerte reservefiler, 1 095 kalenderdager fordelt på tre steder og 5 475 bønnetider.
- Produksjonskontrollene av administrasjon, Automatikk, nettsidevisning og utskrifter besto. Overvåkingsjobbene var registrert. Administrasjonen viste at unødvendige IRN-påminnelser ble undertrykt.
- Faktisk e-postlevering og automatisk tilbakegang til IRN ved komplett samsvar gjenstår å bekrefte i ordinær drift. Se [utviklingsplanen](utviklingsplan-2027.md#åpne-avklaringer-og-driftsoppfølging-for-f2gf2i).

<a id="produksjon-2026-12-30"></a>

## 2026-12-30 – Tre deployer og aktivering av januarreserven

Alle tre leveransene fulgte ordinær deployprosedyre. Gjennomgangen av `innsatt-deploy` viste ingen Composer-oppdatering, generell cachetømming eller databasemigrering.

| Revisjon | Leveranse | Bekreftet i produksjon |
| --- | --- | --- |
| `bc60ef6` | Laravel-sikkerhet, validering av bønnetider og overvåking | Ren arbeidskopi, fast-forward, vellykket tømming av konfigurasjons-, rute-, visnings- og hendelsescache og HTTP 200. |
| `fa65fea` | Ilseng fra Oslo (181) til Stange (199, NO3413) | Prosjekteier bekreftet deploy og riktig steds-ID i aktiv konfigurasjon. |
| `aaefc61` | Lokal januarreserve og kildevalg | Prosjekteier bekreftet deploy. Aktiv commit ble også kontrollert direkte på produksjonsserveren. |

Etter `bc60ef6` ble PHP 8.3.37 og Laravel 9.52.20 bekreftet. Ny versjonskontroll etter de to neste deployene er ikke dokumentert. Avviket fra Laravel 9.34.0 i låsefilen følges opp i T1a.

### Overføring og lokal godkjenning

Prosjekteier besluttet å bruke de lokalt beregnede og verifiserte januartidene midlertidig mens svar fra IRN avventes. Beslutningen gjelder januar 2027. Formell godkjenning fra IRN og særskilt faglig godkjenning er ikke mottatt. Vilkårene for viderebruk er fortsatt uavklart.

SHA-256 for alle tre filer ble kontrollert i [arkivet på docker01](undersokelse-mihrab-methods-2026-12-30.md#11-permanent-arkiv-og-januarkandidater) før overføring via SCP. Produksjonskatalogen `/home/forge/innsatt.no/innnsattno/storage/app/prayer-reserve/` ble opprettet med rettighet `0700`. Alle tre kontrollsummene stemte både før og etter endelig flytting på produksjonsserveren.

| Fengsel | Aktiv fil | SHA-256 |
| --- | --- | --- |
| Ringerike | `ringerike-2027-01.json` | `71fc1fce7aaa50d2664686ef50d091276356fd4043aa9fc7bf7c0b4511a4e0a7` |
| Ilseng | `ilseng-2027-01.json` | `14b723c0388b1bb26fbc136a9d1c1f789a7d98fbb18cf6736978362806a999fb` |
| Kongsvinger | `kongsvinger-2027-01.json` | `83baaa4e2f25c432b08799f8ef56d1d8f0e580db3e5272dddc17f92668b0455e` |

Serverens `ls`-utskrift viser følgende tidspunkter 30. desember 2026. Serverens tidssone er ubekreftet.

- **Kl. 20.58** ble filoverføringen registrert. Alle tre JSON-filer hadde eier `forge:forge` og rettighet `0600`.
- **Kl. 21.00** ble lokal godkjenning og aktivering registrert. Det ble opprettet én `.approved` og én `.active` per fengsel. Alle seks markørene hadde eier `forge:forge`, rettighet `0600` og størrelse 65 byte hver.

Aktiveringen medførte ingen cachetømming eller databaseendring.

### Resultat og oppfølging

Prosjekteier bekreftet [15 av 15 kontroller av skjerm og utskriftsvisning](oppfolging-s1-f2-2026-12-30.md#etter-aktivering) og [5 av 5 i admin og Automatikk](automatic-data-status.md#produksjonskontroll-30-desember-2026). Alle tre viste 31 komplette dager med Mihrab Methods som kilde. IRN er fortsatt primærkilde og kildefeilen var synlig. Kontroller automatisk retur ved faktisk gjenoppretting og følg opp utløpet for alle tre 1. februar 2027 kl. 00.00 norsk tid.

## 2026-12-28 – Ny signeringsnøkkel for Redis APT-kilde

Siste vellykkede automatiske APT-status før rettelsen var 16.12.2026.
Deretter feilet kontrollen med `NO_PUBKEY 1DAFBC586C45B649` fordi Redis
hadde byttet GPG-signeringsnøkkel etter sikkerhetshendelsen i desember 2026.
Redis beskriver hendelsen og nøkkelbyttet i sin [offisielle sikkerhetsmelding](https://redis.io/blog/security-incident-redis-development-systems-122026/).

28.12.2026 ble den gamle nøkkelen erstattet i
`/usr/share/keyrings/redis-archive-keyring.gpg`. Den nye nøkkelen ble hentet
fra `https://packages.redis.io/keys/deb`, og fingeravtrykket ble verifisert:
`7D18B3118601AE8E7164060C1DAFBC586C45B649`. Dette samsvarer med [Redis sin
APT-dokumentasjon](https://redis.io/docs/latest/operate/oss_and_stack/install/install-stack/apt/).

APT Update ble deretter gjennomført uten advarsler og med exitkode 0, og
vedlikeholdstjenesten fungerer igjen. Ingen pakker ble oppgradert, og Redis ble
ikke restartet.

## 2026-12-01 – PHP-utvidelser og servervedlikehold

### Utførte endringer

- Fem PHP 8.3-utvidelser ble oppgradert og versjonene verifisert med
  `dpkg-query`:
  - `php8.3-igbinary`: `3.2.16-8+debsuryorg24.04.1+1`
  - `php8.3-imagick`: `3.8.1-5+debsuryorg24.04.1+1`
  - `php8.3-memcached`: `3.4.0-3+debsuryorg24.04.1+1`
  - `php8.3-msgpack`: `1:3.0.1-4+debsuryorg24.04.1+1`
  - `php8.3-redis`: `6.3.0-5+debsuryorg24.04.1+1`
- `php8.3-swoole` ble oppgradert separat fra 6.2.3 til 6.3.0. Før
  oppgraderingen var utvidelsen lastet i både PHP-FPM og CLI. Sjekken fant
  ingen referanser i de undersøkte prosjektfilene og ingen kjørende Octane-
  eller Swoole-prosesser startet via Artisan.
- `rsyslog` var allerede på `8.2312.0-3ubuntu9.5`, og `libgd3` ble beholdt
  på hold.

### Kontroller og oppfølging

- Etter begge installasjonsrundene besto `php-fpm8.3 -t`, PHP-FPM var aktiv
  etter reload, og `https://innsatt.no/tv` svarte HTTP 200.
- Swoole 6.3.0 ble bekreftet fra PHP CLI.
- `needrestart` meldte at kjernen var oppdatert og listet utsatt omstart for
  `dbus`, `systemd-logind` og `unattended-upgrades`.
- Det ordinære oppdateringsvarselet ble mottatt på `innsatt@innsatt.no`. Se
  [varsling, kontroll og deaktivering](server-maintenance.md#varsling-kontroll-og-deaktivering).

## 2026-11-20 – NGINX- og PHP-vedlikehold

### Utførte endringer

- Serveren kjører Ubuntu 24.04 LTS.
- NGINX ble byttet fra Sury-pakken 1.28.0 til nginx.org mainline
  1.31.9-1~noble. `nginx-common` ble fjernet som del av pakkebyttet.
- Eksisterende `/etc/nginx/nginx.conf` og `fastcgi_params` ble beholdt. Ingen
  dynamiske NGINX-moduler ble funnet i aktiv konfigurasjon.
- PHP-kilden ble flyttet fra `ondrej/php`-PPA-et til
  `https://packages.sury.org/php/` for `noble`, med egen Signed-By-nøkkel.
  Den gamle kildefilen er beholdt med endelsen `.sources.disabled`.
- PHP ble oppgradert fra 8.3.36 til 8.3.37 og er fortsatt på PHP 8.3.
  Nettsidene bruker fortsatt `php8.3-fpm.sock`.

### Kontroller

- `nginx -t` besto, NGINX ble restartet, tjenesten var aktiv og HTTP svarte
  200.
- HTTP/2 var aktivert. Oppdateringen håndterer DigitalOcean-varselet om
  CVE-2026-123633 og CVE-2026-123007.
- `php-fpm8.3 -t` besto, PHP-FPM ble restartet og var aktiv.
- `https://innsatt.no/tv` svarte HTTP 200 etter både NGINX- og
  PHP-oppdateringen.
- `apt-get check` besto. Siste kontrollerte `apt-mark showhold` viste bare
  `libgd3`.
- Tidsstemplede `tar.gz`-sikkerhetskopier av `/etc/nginx`, `/etc/php` og
  `/etc/apt` ble lagret under `/root` før endringene.
- `pgrep -a java` fant ingen kjørende Java-prosesser. Dette er ikke en
  fullstendig kontroll av eventuelle container-runtimer.

### Avgrensning og oppfølging

- Ingen Laravel-deploy eller cachetømming ble utført.
- NGINX-låsen fra oktober er nå løst: NGINX er ikke lenger på hold.
- `libgd3` er fortsatt på hold. Vurder låsen og eventuell APT-pinning.
- Kontroller faktisk dekning for automatiske sikkerhetsoppdateringer,
  inkludert tredjepartskilder.
- Oppfølgingen om oppgradering fra Laravel 9 til en støttet versjon består.

## 2026-10-24 – Servervedlikehold og oppdatert produksjonsstatus

### Produksjonsmiljø

Produksjonsserveren er en DigitalOcean VPS med Ubuntu 24.04. Prosjektet ligger i
`/home/forge/innsatt.no/innnsattno`.

| Komponent | Versjon / status |
| --- | --- |
| Linux-kjerne | 6.8.0-147-generic |
| Nginx | 1.28.0 |
| PHP | 8.3.36 |
| MySQL | 8.0.46 |
| Redis | 8.10.2 |
| Node.js | 22.23.4 |
| Laravel | 9.52.20 |
| cloud-init | 26.2 |

Laravel kjører med produksjonsmiljø og debug deaktivert. Laravel Scheduler
startes hvert minutt fra `forge`-brukerens crontab:

```cron
* * * * * cd /home/forge/innsatt.no/innnsattno && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

### Utført vedlikehold

Ubuntu-pakker, PHP, MySQL, Redis, Node.js, cloud-init og Linux-kjernen ble
oppdatert 24.10.2026. Serveren ble deretter startet på nytt.

### Kontroller etter omstart

- Den nye Linux-kjernen var aktiv.
- SSH og nettverk fungerte.
- Nginx, PHP-FPM, MySQL og Redis var aktive.
- innsatt.no svarte normalt.
- Laravel startet uten feil.
- Laravel Scheduler var registrert og ble startet fra cron etter omstart.
- Det ble ikke funnet feilede systemd-tjenester eller uferdige pakkeinstallasjoner.

### Kjente oppfølgingspunkter

- Laravel 9 må oppgraderes til en støttet versjon.
- NGINX-låsen og `nginx-common`-problematikken er løst ved vedlikeholdet
  20.11.2026; se den nyere historikkoppføringen over.
- `libgd3` er midlertidig satt på hold for å beholde Ubuntu-versjonen fremfor
  Sury-versjonen. Vurder APT-pinning slik at sikkerhetsoppdateringer fortsatt
  kan mottas.
- Ikke fjern disse pakkelåsene automatisk.

## 2026-10-04 – Poppler for Fangenytt-forsider

### Produksjonsserver

- `poppler-utils` ble installert via `apt`.
- Produksjonen har nå `/usr/bin/pdftoppm`, versjon 24.02.0.
- Verktøyet genererer komprimerte JPEG-forsider fra første side i lokale Fangenytt-PDF-er.

Deretter ble følgende kjørt uten feil:

```bash
sudo -u forge php artisan fangenytt:covers
```

Forsider for Fangenytt nr. 1–18 ble generert i `storage/app/fangenytt/covers/`.

### Merknader

- PDF- og coverfilene ligger utenfor Git.

## 2026-09-22 – Avgrenset blokkering av distribuert bot på «Dagen i dag»

### Bakgrunn

- En distribuert bot ga 617 treff på daterte «Dagen i dag»-sider med samme User-Agent fra mange IP-adresser.

### Produksjonsserver

- Fil: `/etc/nginx/sites-available/innsatt.no`
- Det er lagt inn en regel som svarer med HTTP 403 bare når den aktuelle User-Agent-en besøker en datert URL på formen `/dagen-i-dag/YYYY-MM-DD`.
- Andre URL-er og andre User-Agents omfattes ikke av regelen.

### Verifisering

- `nginx -t`: OK
- Nginx ble lastet inn på nytt etter valideringen.

## 2026-09-16 – Automatisk nyhetstjeneste på forsiden

Den automatiske forsidetjenesten for kriminalomsorgsnyheter ble deployet med hovedcommit `d38189983f7c508b7b59ab36cb13b5dd7574f13e` og etterfølgende justering `8b6e260f795d44bd0900fe6914dc344075487b8c`.

### Produksjonsserver

- Migreringene `2026_09_16_000000_create_correctional_news_clusters_table`, `2026_09_16_000100_create_correctional_news_items_table` og `2026_09_16_000200_add_national_significance_to_correctional_news_tables` ble kjørt uten feil.
- Første produksjonsinnhenting lyktes for NFF-magasinet, KY, KDI/NTB og Sivilombudet.
- Forsiden svarte HTTP 200.
- NFF- og KY-saker vises bare under «Fra fagforeningene».
- «Nasjonalt» skjules når ingen KDI- eller Sivilombudet-saker kvalifiserer.

Laravel-scheduleren ble aktivert i `forge`-brukerens crontab:

```cron
* * * * * cd /home/forge/innsatt.no/innnsattno && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

Cron ble bekreftet kjørt hvert minutt gjennom systemloggen. Laravel kjører KDI hvert 15. minutt og NFF, KY og Sivilombudet hvert 30. minutt. Scheduleroppgavene bruker `withoutOverlapping()`.

### Senere kontroll

```bash
sudo -u forge crontab -l
sudo -u forge /usr/bin/php /home/forge/innsatt.no/innnsattno/artisan schedule:list
sudo -u forge /usr/bin/php /home/forge/innsatt.no/innnsattno/artisan correctional-news:fetch
```

## 2026-09-10 – Blokkering av SERankingBacklinksBot

### Produksjonsserver

- Fil: `/etc/nginx/sites-enabled/innsatt.no`

Lagt inn regel:

```nginx
if ($http_user_agent ~* "SERankingBacklinksBot") {
    return 403;
}
```

### Bakgrunn

- SERankingBacklinksBot sto for 593 requests i de gjennomgåtte Nginx-loggene.
- 68 av disse gikk mot bønnetidssidene.
- Bot-en traff systematisk blant annet parameteriserte bønnetids-URL-er og utskriftssider.
- En request mot `/bonnetider?year=2027&month=1` sammenfalt svært tett med et Bonnetid.no-feilvarsel og var sannsynlig årsak til dette.
- Bot-en ble derfor blokkert i Nginx før Laravel.

### Verifisering

- `nginx -t`: OK
- `systemctl reload nginx`: utført
- Vanlig request mot `https://innsatt.no/bonnetider`: HTTP 200
- Request med `SERankingBacklinksBot` som User-Agent: HTTP 403

### Merknader

- Ingen Laravel-kode ble endret.
- Endringen er gjort direkte på produksjonsserveren.
- Regelen står foreløpig direkte i `/etc/nginx/sites-enabled/innsatt.no`.
- Den kan senere flyttes til en Forge include-fil dersom vi ønsker en mer varig løsning.
