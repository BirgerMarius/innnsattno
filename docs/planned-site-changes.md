# Planlagte, synlige endringer

«Automatikk → Planlagte endringer» i admin viser bare hendelser som faktisk kan
endre noe synlig på nettstedet. Tidspunkt vises alltid i `Europe/Oslo` og passerte
hendelser filtreres bort når siden lastes.

Tidsvinduer som vises og skjules på et bestemt tidspunkt skal bruke
`TimedVisibilityService` både i funksjonen som styrer visningen og i
`PlannedSiteChangesService`. Da er varighet og starttid ett
datagrunnlag, ikke to parallelle datoer. For regelbaserte funksjoner (som
klokkeomstillingen) skal kildetjenesten selv tilby kommende hendelser, slik
`ClockChangeReminderService::upcomingChanges()` gjør.

Når en ny tidsstyrt, offentlig funksjon legges til, registrer dens visnings- og
skjulehendelse i `config/planned_timed_elements.php` med referanser til de samme konfigurasjonsverdiene som funksjonen bruker. Tjenesten lager da begge hendelsene automatisk. Regelbaserte og databasebaserte funksjoner må tilby hendelser fra sin egen kildelogikk. Kontroll av oversikten og grenseverdier er et fast akseptansekriterium: test både funksjonen og planlisten. Ikke legg inn datoer eller parallelle vilkår i admin-visningen.

Oversikten inkluderer anbefalingen «Tillit er beredskap», Tidsfordriv og
Fangenytts Nyhet-merke. Anbefalingens start og varighet ligger i
`config/trust_recommendation.php` og brukes også av forsiden. For Fangenytt
henter `FangenyttBadgeService` publiseringstidspunktet for siste publiserte
utgave og deler varigheten mellom forsiden og oversikten. En senere utgivelse
kan dermed endre tidspunktet for når merket skjules. Kalenderknappens
tilbakeflytting bruker vinduet i `config/calendar_promotion.php`.

Nations League-merket vises på sportssiden. Oppføringen i planlisten og
knappen bruker begge `nations_league_badge` og `TimedVisibilityService`.
Forhåndsvisningen i admin beskriver plasseringen på sportssiden.
