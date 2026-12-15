@extends('layouts.app')
@section('title', 'Håndball-EM 2026 | Innsatt.no')
@section('content')
<div class="container page-container">@include('partials.header')
<main class="weekly-football-page container my-4 my-md-5 handball-euro">
<a class="weekly-football-back" href="/{{ $prison }}">← Til forsiden</a>
<header class="weekly-football-header"><div><p class="weekly-football-kicker">{{ config('prisons.all.'.$prison.'.name') }}</p><h1>Håndball-EM for kvinner 2026</h1><p>Alle tider er norske. TV-kamper er filtrert etter fengselets kanaler.</p></div></header>
<p>Kamper sist oppdatert: {{ $data['scheduleUpdated'] ? \Carbon\Carbon::parse($data['scheduleUpdated'])->setTimezone('Europe/Oslo')->format('d.m.Y H.i') : 'ikke tilgjengelig' }} · Tabeller sist oppdatert: {{ $data['standingsUpdated'] ? \Carbon\Carbon::parse($data['standingsUpdated'])->setTimezone('Europe/Oslo')->format('d.m.Y H.i') : 'ikke tilgjengelig' }}.</p>
@if($data['failed'])<p role="status">Siste oppdatering feilet. Sist lagrede data vises der de finnes.</p>@endif
@if($channels === [])<p>TV-kanallisten for dette fengselet er ikke mottatt. TV-sendinger kan derfor ikke bekreftes.</p>@endif
<section><h2>{{ $liveNorway ? 'Norge spiller nå' : 'Norges neste kamp' }}</h2>@if($nextNorway)<div class="em-table"><table><tbody>@include('handball-euro.matches', ['matches' => [$nextNorway]])</tbody></table></div>@else<p>Ingen kommende kamp for Norge er avklart.</p>@endif</section>
<p><strong>Velg uke for TV-plakaten</strong></p>
<nav class="weekly-football-week-tabs" aria-label="Velg uke for TV-plakaten"><a class="{{ !$weekOffset ? 'active' : '' }}" @if(!$weekOffset) aria-current="page" @endif href="{{ route('prison.handball-euro', ['prison' => $prison, 'uke' => 'denne']) }}">Denne uken</a><a class="{{ $weekOffset ? 'active' : '' }}" @if($weekOffset) aria-current="page" @endif href="{{ route('prison.handball-euro', ['prison' => $prison, 'uke' => 'neste']) }}">Neste uke</a></nav>
<p><a class="btn btn-success" href="{{ route('prison.handball-euro.tv-print', ['prison' => $prison, 'uke' => $weekOffset ? 'neste' : 'denne']) }}">Skriv ut kamper på TV – uke {{ $weekStart->isoWeek }}</a> <a class="btn btn-success" href="{{ route('prison.handball-euro.program-print', ['prison' => $prison]) }}">Skriv ut EM-program og tabeller</a></p>
<section><h2>Gruppetabeller</h2><div class="em-groups">@include('handball-euro.groups')</div></section>
@if($live->isNotEmpty())<section><h2>Pågående kamper</h2><div class="em-table"><table><tbody>@include('handball-euro.matches', ['matches' => $live])</tbody></table></div></section>@endif
<section><h2>Kommende kamper</h2><div class="em-table"><table><thead><tr><th>Dato og kampstart</th><th>Kamp</th><th>Runde</th><th>TV i fengselet</th></tr></thead><tbody>@include('handball-euro.matches', ['matches' => $upcoming])</tbody></table></div></section>
<section><h2>Resultater</h2><div class="em-table"><table><thead><tr><th>Dato og kampstart</th><th>Kamp og resultat</th><th>Runde</th><th>TV i fengselet</th></tr></thead><tbody>@include('handball-euro.matches', ['matches' => $results])</tbody></table></div></section>
<p>Programmet kan endres. TV-kamper vises bare når en direktesending er bekreftet i den lokale TV-guiden. Uavklart kanal betyr ikke at kampen ikke vises.</p>
</main>@include('partials.footer')</div>
@endsection
