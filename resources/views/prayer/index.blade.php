@extends('layouts.app')

@section('title', 'Bønnetider - ' . $prison['name'])

@push('styles')
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 20px;
        }

        table {
            border-collapse: collapse;
            width: 100%;
        }

        th, td {
            border: 1px solid #000;
            padding: 5px;
            text-align: center;
        }

        th {
            background: #eeeeee;
        }

        .toolbar {
            margin-bottom: 20px;
        }

        .prayer-months {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(8rem, 1fr));
            max-width: 36rem;
            gap: .5rem;
        }

        .prayer-months label:has(:disabled) {
            color: #666;
        }

        a {
            text-decoration: none;
            margin-right: 15px;
        }

        @media print {
            .toolbar {
                display: none;
            }
        }
    </style>
@endpush

@section('content')

@include('partials.header')

<div class="toolbar">
    <nav class="d-flex flex-wrap align-items-center gap-2 mb-3" aria-label="Velg måned">
        @if ($previous)
            <a href="{{ $prayerUrl($previous->year, $previous->month) }}">⬅ Forrige måned</a>
        @endif
        <strong>{{ $monthNames[$month] }} {{ $year }}</strong>
        @if ($next)
            <a href="{{ $prayerUrl($next->year, $next->month) }}">Neste måned ➜</a>
        @endif
        @if ($available)
            <select id="prayer-period" class="form-select w-auto" aria-label="Måned og år">
                @unless ($status['printable'])
                    <option value="" selected disabled>Velg måned og år</option>
                @endunless
                @foreach ($available as $optionYear => $numbers)
                    @foreach ($numbers as $number)
                        <option value="{{ $prayerUrl($optionYear, $number) }}" @selected($optionYear === $year && $number === $month)>
                            {{ $monthNames[$number] }} {{ $optionYear }}
                        </option>
                    @endforeach
                @endforeach
            </select>
            <button type="button" id="prayer-show" class="btn btn-outline-primary">Vis måned</button>
        @endif
    </nav>
    @if ($status['printable'])
        <a href="{{ $printUrl }}?year={{ $year }}&amp;month={{ $month }}">🖨 Skriv ut denne måneden</a>
    @endif
    @if ($next)
        <a href="{{ $printUrl }}?year={{ $next->year }}&amp;month={{ $next->month }}&amp;return_to={{ rawurlencode($prayerUrl($year, $month)) }}">🖨 Skriv ut neste måned</a>
    @endif
    @if ($available)
        <details class="mt-2">
            <summary>Skriv ut flere måneder eller hele året</summary>
            <form action="{{ $printUrl }}" method="get" class="mt-2" id="prayer-print">
                <label for="prayer-year">År for utskrift</label>
                <select name="year" id="prayer-year" class="form-select d-inline-block w-auto">
                    @foreach ($available as $optionYear => $numbers)
                        <option value="{{ $optionYear }}" @selected($optionYear === $year)>{{ $optionYear }}</option>
                    @endforeach
                </select>
                <fieldset class="my-3">
                    <legend class="fs-6">Velg én eller flere tilgjengelige måneder</legend>
                    <div class="prayer-months">
                        @foreach ($monthNames as $number => $name)
                            <label>
                                <input type="checkbox" name="months[]" value="{{ $number }}"
                                    @disabled(! in_array($number, $available[$year] ?? reset($available), true))>
                                {{ $name }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <div class="d-flex flex-wrap gap-2">
                    <button class="btn btn-primary" name="scope" value="selected">Skriv ut valgte måneder</button>
                    <button class="btn btn-outline-primary" name="scope" value="year">Skriv ut hele året</button>
                </div>
            </form>
        </details>
    @endif
</div>

<h1>Bønnetider {{ $prison['name'] }}</h1>

@include('prayer.status')

@if ($days)
    <div class="table-responsive">
        @include('prayer.table')
    </div>
@endif
@endsection

@push('scripts')
@if ($available)
<script>
    (() => {
        const period = document.getElementById('prayer-period');
        document.getElementById('prayer-show').addEventListener('click', () => {
            if (period.value) window.location.assign(period.value);
        });

        const available = @json($available);
        const year = document.getElementById('prayer-year');
        const boxes = document.querySelectorAll('#prayer-print input[type="checkbox"]');
        const selected = document.querySelector('#prayer-print button[value="selected"]');
        function updateSelection() {
            selected.disabled = !Array.from(boxes).some(box => box.checked && !box.disabled);
        }
        function updateMonths() {
            boxes.forEach(box => {
                box.checked = false;
                box.disabled = !available[year.value].includes(Number(box.value));
            });
            updateSelection();
        }
        year.addEventListener('change', updateMonths);
        boxes.forEach(box => box.addEventListener('change', updateSelection));
        updateMonths();
    })();
</script>
@endif
@endpush
