@extends('layouts.app')

@section('title', 'Teoriprøve for klasse B | Lær noe nytt')

@section('content')
<div class="container page-container learning-page">
    @include('partials.header')

    <main class="learning-shell learning-sheet-screen">
        <nav class="learning-back" aria-label="Brødsmulesti">
            <a href="{{ $prisonUrl(route('learning.index', [], false)) }}">← Lær noe nytt</a>
        </nav>
        <header class="learning-intro">
            <h1><i class="fas fa-car" aria-hidden="true"></i> Teoriprøve for klasse B</h1>
            <p>Ta øvingsprøven direkte på denne siden. Velg ett svar per oppgave, og bruk fasiten til å se hva du bør lese mer om.</p>
            <p>Hos Statens vegvesen har du {{ $theory['facts']['minutes'] }} minutter på {{ $theory['facts']['questions'] }} oppgaver. Du trenger {{ $theory['facts']['pass'] }} riktige for å bestå. Oppgavene her er laget for øving.</p>
            <p><a class="btn btn-primary" href="#oppgave-1">Ta øvingsprøven her</a></p>
            <a class="btn btn-outline-primary mb-2" href="{{ route('learning.print-revision', ['prison' => app(\App\Services\PrisonContext::class)->prison()['slug']], false) }}">Skriv ut repetisjonsheftet</a>
            <a class="btn btn-outline-primary mb-2" href="{{ route('learning.print-practice', ['prison' => app(\App\Services\PrisonContext::class)->prison()['slug']], false) }}">Skriv ut øvingsprøven</a>
        </header>

        <div id="theory-questions">
            @php($questionNumber = 0)
            @foreach ($theory['sections'] as $section)
                <section class="mb-4" aria-labelledby="theory-section-{{ $loop->iteration }}">
                    <h2 class="h4" id="theory-section-{{ $loop->iteration }}">{{ $section['title'] }}</h2>
                    <ol start="{{ $questionNumber + 1 }}">
                        @foreach ($section['questions'] as $question)
                            @php($questionNumber++)
                            <li class="mb-3" id="oppgave-{{ $questionNumber }}">
                                <fieldset data-answer="{{ $question['answer'] }}">
                                    <legend class="fs-6 fw-semibold mb-2">{{ $question['question'] }}</legend>
                                    @foreach ($question['options'] as $index => $option)
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="theory-{{ $questionNumber }}"
                                                id="theory-{{ $questionNumber }}-{{ $index }}" value="{{ $index }}">
                                            <label class="form-check-label" for="theory-{{ $questionNumber }}-{{ $index }}">
                                                {{ chr(65 + $index) }}. {{ $option }} <span class="theory-error-label" hidden>Feil svar</span>
                                            </label>
                                        </div>
                                    @endforeach
                                    <p class="theory-unanswered" hidden>Ubesvart</p>
                                </fieldset>
                            </li>
                        @endforeach
                    </ol>
                </section>
            @endforeach
        </div>

        <button class="btn btn-primary mb-2" type="button" id="theory-score-button" hidden>Sjekk svarene</button>
        <p id="theory-score" role="status"></p>
        <div id="theory-errors" aria-live="polite"></div>
        <details class="mb-4" id="theory-answers">
            <summary>Vis fasit og forklaringer</summary>
            <ol class="mt-3">
                @foreach ($theory['sections'] as $section)
                    @foreach ($section['questions'] as $question)
                        <li class="mb-2">
                            <strong>{{ chr(65 + $question['answer']) }}. {{ $question['options'][$question['answer']] }}</strong>
                            <div>{{ $question['explanation'] }}</div>
                        </li>
                    @endforeach
                @endforeach
            </ol>
        </details>

        <details class="mb-4">
            <summary>Kilder og regelverk</summary>
            <p class="mt-2">Sjekket {{ $theory['checked'] }}.</p>
            <ul>
                @foreach ($theory['sources'] as [$label, $url])
                    <li><a href="{{ $url }}">{{ $label }}</a></li>
                @endforeach
            </ul>
        </details>
    </main>

    @include('partials.footer')
</div>

<script>
    (() => {
        const questions = document.querySelectorAll('#theory-questions fieldset[data-answer]');
        const button = document.getElementById('theory-score-button');
        const score = document.getElementById('theory-score');
        const answers = document.getElementById('theory-answers');
        const errors = document.getElementById('theory-errors');

        button.hidden = false;
        button.addEventListener('click', () => {
            let correct = 0;
            let unanswered = 0;
            const wrongQuestions = [];
            questions.forEach((question, index) => {
                const selected = question.querySelector('input:checked');
                question.classList.remove('theory-question--wrong', 'theory-question--unanswered');
                question.querySelectorAll('.theory-error-label').forEach((label) => { label.hidden = true; });
                question.querySelector('.theory-unanswered').hidden = true;

                if (!selected) {
                    unanswered++;
                    question.classList.add('theory-question--unanswered');
                    question.querySelector('.theory-unanswered').hidden = false;
                } else if (selected.value === question.dataset.answer) {
                    correct++;
                } else {
                    question.classList.add('theory-question--wrong');
                    selected.closest('.form-check').querySelector('.theory-error-label').hidden = false;
                    wrongQuestions.push(index + 1);
                }
            });
            errors.replaceChildren();
            if (wrongQuestions.length) {
                errors.append('Feil svar på oppgave: ');
                wrongQuestions.forEach((number, index) => {
                    if (index) errors.append(', ');
                    const link = document.createElement('a');
                    link.href = `#oppgave-${number}`;
                    link.textContent = number;
                    link.setAttribute('aria-label', `Gå til oppgave ${number} med feil svar`);
                    errors.append(link);
                });
            }
            answers.open = true;
            score.textContent = `${correct} av ${questions.length} riktige.`
                + (unanswered ? ` ${unanswered} ubesvart.` : '');
        });
    })();
</script>
@endsection
