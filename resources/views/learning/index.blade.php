@extends('layouts.app')

@section('title', 'Lær noe nytt | INNSATT.NO')

@section('content')
<div class="container page-container learning-page">
    @include('partials.header')

    <main class="learning-shell">
        <header class="learning-intro">
            <h1>Lær noe nytt</h1>
        </header>
        <section aria-labelledby="driving-title">
            <h2 id="driving-title">Førerkort klasse B</h2>
            <ul class="learning-sheet-list">
                <li><a href="{{ asset('pdf/repetisjonshefte-klasse-b.pdf') }}">Les før teoriprøven – klasse B (PDF)</a></li>
                <li><a href="{{ route('learning.driving-theory') }}">Ta øvingsprøven – klasse B</a></li>
                <li><a href="{{ asset('pdf/teoriprovehefte-klasse-b.pdf') }}">Skriv ut øvingsprøven (PDF)</a></li>
            </ul>
        </section>
    </main>

    @include('partials.footer')
</div>
@endsection
