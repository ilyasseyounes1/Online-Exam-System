<x-exam-layout :title="$title">
    <div class="page-header">
        <h1>My Exams</h1>
    </div>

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

                    @if ($item['availability'] === 'Available')
                        <a class="btn btn-primary" href="{{ route('student.exams.attempt', $exam) }}">Start exam</a>
                    @endif
                </article>
            @endforeach
        </div>
    @endif
</x-exam-layout>
