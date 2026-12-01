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
                <li><a href="{{ $prisonUrl(route('learning.driving-theory', [], false)) }}"><span><i class="fas fa-car" aria-hidden="true"></i> Teoriprøve klasse B – øving og utskrift</span></a></li>
            </ul>
        </section>
    </main>

    @include('partials.footer')
</div>
@endsection
