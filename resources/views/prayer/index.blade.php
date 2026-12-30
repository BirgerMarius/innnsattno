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

    @if ($canGoBack)
    <a href="{{ $prayerUrl($month == 1 ? $year - 1 : $year, $month == 1 ? 12 : $month - 1) }}">
        ⬅ Forrige måned
    </a>
    @endif
    <strong>{{ $monthName }} {{ $year }}</strong>

    @if ($canAdvance)
    <a href="{{ $prayerUrl($month == 12 ? $year + 1 : $year, $month == 12 ? 1 : $month + 1) }}">
        Neste måned ➜
    </a>
    @endif
    <br><br>

    @if ($status['printable'])
    <a href="{{ $prayerPrintUrl($year, $month) }}">
        🖨 Skriv ut denne måneden
    </a>
    @endif
    @if ($canAdvance)
    <a href="{{ $prayerPrintUrl($month == 12 ? $year + 1 : $year, $month == 12 ? 1 : $month + 1) }}">
        🖨 Skriv ut neste måned
    </a>
    @endif
</div>

<h1>Bønnetider {{ $prison['name'] }}</h1>

@include('prayer.status')

@if ($error)
    <p>{{ $error }}</p>
@endif

@if ($days)
    @include('prayer.table')
@endif

@endsection
