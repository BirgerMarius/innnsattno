# Håndball-EM 2026

SportsNext-turnering 114, sesong 9041 leverer kamper og tabeller. `php artisan handball-euro:refresh` oppdaterer begge uavhengig og bevarer siste gyldige datasett ved feil. Scheduleren gjør dette hvert femte minutt 3.–21. desember. Sidevisning leser bare lokal cache. Sist vellykkede tidspunkt vises separat for kamper og tabeller. Kommandoen kan også kjøres manuelt etter deploy.

VGs lokale TV-guide kobles bare ved eksakt lagnavn, turneringsnavn, kampdato og sendestart innen 90 minutter, med eksplisitt direktesending og uten reprisemarkering. Treff filtreres på fengselets kanaler. Det er med vilje færre treff enn i en generell sendeoversikt: usikker sendetype, strømming, studio og ukjente lag gir ingen bekreftet TV-kanal. Kongsvinger har ingen mottatt kanalliste og bruker aldri et annet fengsels kanaler.

EHF-kampprogrammet (versjon 9, 2. oktober 2026) og Viaplays sendeskjema fra 2. desember oppgir 18. desember kl. 15.00, 17.45 og 20.30 for femteplass og semifinaler. Disse suppleres når tilsvarende SportsNext-kamper mangler, og fjernes automatisk når de dukker opp. EHF og Viaplay oppgir finale 20. desember kl. 18.00, mens SportsNext per 5. desember oppga 18.30. Det konkrete avviket korrigeres til 18.00 inntil SportsNext svarer med et annet tidspunkt. Endringer fra EHF må følges opp manuelt ved behov i `HandballEuroService`; bekreftede SportsNext-oppdateringer for lag og resultater lagres ved neste vellykkede oppdatering. Kontrollér særlig disse tidene igjen når sluttspillet nærmer seg.

Kilder: https://tickets.eurohandball.com/fileadmin/fm_de/EHF2026W/Schedule/261002_EHF2026-W_MatchSchedule.pdf og https://presse.viaplaygroup.no/post/forjulstradisjon-pa-parketten-se-handball-em-pa-viaplay.
