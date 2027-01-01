@extends('layouts.app')
@section('title', 'Sport – tabeller og kampprogram | Innsatt.no')
@section('content')
<main class="container py-4 py-md-5">
    @include('partials.header')
    <a class="btn btn-outline-primary mb-4" href="{{ route('prison.home', $prison['slug'], false) }}">← Tilbake til forsiden</a>
    <h1>Sport – tabeller og kampprogram</h1>
    <p>{{ $prison['name'] }} · Ligaer, cuper og mesterskap</p>
    @foreach($categories as $category => $items)
        <section class="mb-4" aria-label="{{ $category }}">
            <h2 class="h4">{{ $category }}</h2>
            <div class="front-page-grid">
                @foreach($items as $item)
                    <a href="{{ route($item['route'], $prison['slug'], false) }}" class="btn btn-lg btn-block front-page-btn front-page-btn--shared {{ isset($item['icon']) ? 'front-page-btn--handball' : 'front-page-btn--football' }}">
                        {{ $item['icon'] ?? '⚽' }} {{ $item['name'] }} {{ $item['season_label'] ?? '' }}
                        @if($item['show_badge'])<span class="front-page-new-badge" aria-label="Ny tjeneste">NY</span>@endif
                        @if(isset($item['description']))<small>{{ $item['description'] }}</small>@endif
                    </a>
                @endforeach
            </div>
        </section>
    @endforeach
    @include('partials.footer')
</main>
@endsection
