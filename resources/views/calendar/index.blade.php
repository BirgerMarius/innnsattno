@extends('layouts.app')

@section('title', 'Månedskalender - For utskrift')

@section('content')
<div class="container page-container calendar-page">
    @include('partials.header')

    <main class="calendar-choice-content">
        <h1>Månedskalender – For utskrift</h1>

        @if($errors->any())
            <div class="alert alert-danger">
                Velg en gyldig periode. Sluttmåneden må være samme måned som eller etter startmåneden, og året må være mellom 1970 og 2099.
            </div>
        @endif

        <form method="GET" action="{{ route('calendar.print') }}" class="calendar-choice-form">
            <input type="hidden" name="prison" value="{{ app(\App\Services\PrisonContext::class)->prison()['slug'] }}">
            <fieldset>
                <legend>Velg periode</legend>

                <div class="mb-3">
                    <label class="d-block">
                        <input type="radio" name="periode" value="current_month" @checked(old('periode', $defaultPeriod) === 'current_month')>
                        Denne måneden
                    </label>

                    <label class="d-block">
                        <input type="radio" name="periode" value="rest_of_year" @checked(old('periode', $defaultPeriod) === 'rest_of_year')>
                        Resten av året
                    </label>

                    <label class="d-block">
                        <input type="radio" name="periode" value="custom" @checked(old('periode', $defaultPeriod) === 'custom')>
                        Valgfri periode
                    </label>
                    @foreach (['fra' => 'Fra måned og år', 'til' => 'Til måned og år'] as $name => $label)
                        @php($value = old($name, request()->query($name, $defaultMonth)))
                        <label class="d-block mt-2" for="calendar-{{ $name }}">{{ $label }}</label>
                        <input id="calendar-{{ $name }}" class="form-control" type="month" name="{{ $name }}" min="1970-01" max="2099-12" value="{{ is_string($value) ? $value : $defaultMonth }}">
                    @endforeach
                </div>

                <button type="submit" class="btn btn-primary btn-lg calendar-generate-button">
                    Skriv ut kalender
                </button>
            </fieldset>
        </form>
    </main>

    @include('partials.footer')
</div>
<script>
    document.querySelector('.calendar-choice-form').addEventListener('submit', function () {
        const returnInput = this.querySelector('input[name="return_to"]');
        if (!returnInput) return;
        const returnUrl = new URL(returnInput.value, window.location.origin);
        returnUrl.searchParams.set('prison', this.elements.prison.value);
        returnUrl.searchParams.set('periode', this.elements.periode.value);
        for (const name of ['fra', 'til']) {
            returnUrl.searchParams.set(name, this.elements[name].value);
        }
        returnInput.value = returnUrl.pathname + returnUrl.search + returnUrl.hash;
    });
    document.querySelectorAll('.calendar-choice-form input[type="month"]').forEach((input) => {
        input.addEventListener('change', () => {
            document.querySelector('.calendar-choice-form input[value="custom"]').checked = true;
        });
    });
</script>
@endsection
