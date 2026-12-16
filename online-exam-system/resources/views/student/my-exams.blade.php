<x-exam-layout :title="$title">
    <div class="page-header">
        <h1>My Exams</h1>
    </div>

    @if (session('status'))
        <div class="alert-success" role="status">{{ session('status') }}</div>
    @endif

    @if ($exams->isEmpty())
        <div class="card exam-empty">
            <p>You have no assigned exams.</p>
        </div>
    @else
        <div class="exam-list">
            @foreach ($exams as $item)
                @php($exam = $item['exam'])
                <article class="card exam-card">
                    <h2>{{ $exam->title }}</h2>
                    <p>{{ $exam->instructions ?: 'No instructions provided.' }}</p>
                    <dl class="exam-details">
                        <div>
                            <dt>Starts</dt>
                            <dd>{{ $exam->starts_at?->format('M j, Y g:i A') ?? 'Not scheduled' }}</dd>
                        </div>
                        <div>
                            <dt>Ends</dt>
                            <dd>{{ $exam->ends_at?->format('M j, Y g:i A') ?? 'Not scheduled' }}</dd>
                        </div>
                        <div>
                            <dt>Duration</dt>
                            <dd>{{ $exam->duration_minutes ? $exam->duration_minutes . ' minutes' : '—' }}</dd>
                        </div>
                        <div>
                            <dt>Availability</dt>
                            <dd>{{ $item['availability'] }}</dd>
                        </div>
                    </dl>

                    {{-- EXAM-9: Start (POST), Resume, or finished. --}}
                    @php($attempt = $item['attempt'])
                    @if ($attempt && $attempt->isOpen())
                        <a class="btn btn-primary" href="{{ route('student.exams.attempt', $exam) }}">Resume exam</a>
                        <p class="form-hint">Time left until {{ $attempt->deadline_at->format('g:i A') }}.</p>
                    @elseif ($attempt)
                        <p class="exam-finished">Attempt finished.</p>
                    @elseif ($item['availability'] === 'Available')
                        <form method="POST" action="{{ route('student.exams.start', $exam) }}">
                            @csrf
                            <button type="submit" class="btn btn-primary">Start exam</button>
                        </form>
                        @if ($exam->duration_minutes)
                            <p class="form-hint">The {{ $exam->duration_minutes }}-minute timer starts when you click.</p>
                        @endif
                    @endif
                </article>
            @endforeach
        </div>
    @endif
</x-exam-layout>
