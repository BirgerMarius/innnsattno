# Sportssiden

## Produksjonskontroll

Prosjekteier opplyser at commit `814993e` er deployet til produksjon, inkludert
sportssiden fra `2930d3a`. Deploydato er ikke oppgitt. Lokal visuell kontroll er
godkjent. Produksjonskontrollen av sportssiden for Ringerike, Ilseng og
Kongsvinger er bestått: alle 11 konkurranseknapper og fem kategorier, lesbare
sesongnavn, riktige lenkeprefikser og tilbakeknapper er verifisert. Ingen
interne sesong-ID-er vises.

Utskriftsflyten og Automatikk er ikke særskilt bekreftet i den rapporterte
produksjonskontrollen. PHPUnit-kjøringen før deploy besto med 872 tester.

## Struktur og vedlikehold

Forsidens sportsknapp leder til `/{fengsel}/sport`. Siden bruker eksisterende
fengselsprefikserte ruter for konkurranser og utskrifter. «Fotball på TV» har
fortsatt sin egen knapp og følger fengselets TV-konfigurasjon.

Kategorier og knapper vedlikeholdes i `config/sport.php`. Legg til navn og
navngitt fengselsrute i ønsket kategori. For sesongtekst kan `season` vise til
en konkurranse i `services.schibsted_sports.competitions`. Sesongvalget leses
fra lokal database og cache; sportssiden gjør ingen sports-API-kall. Ikon og
beskrivelse kan også angis i konfigurasjonen. Sesongteksten formateres fra
navnet som tilhører den valgte sesongen. Mangler et lesbart sesongår, vises
bare konkurransenavnet; interne sesong-ID-er vises ikke på sportssiden.

Tidsstyrte nyhetsmerker kan vise til konfigurasjonsnøkler for start og varighet,
slik Nations League gjør. Registrer samme nøkler i `planned_timed_elements.php`
og test visning, grenseverdier og Automatikk. Nye tidsstyrte knapper eller
mesterskap krever tilsvarende felles visningslogikk og registrering etter
[reglene for planlagte endringer](planned-site-changes.md). Håndball-EM er
foreløpig alltid synlig, som før. Fotball-VM 2026 er ikke en knapp på siden.
