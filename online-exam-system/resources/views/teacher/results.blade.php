<x-exam-layout :title="$exam->title . ' - Results'">
    <div class="page-header">
        <h1>{{ $exam->title }} - Results</h1>
        <a href="{{ $isAdmin ? route('admin.index') : route('teacher.index') }}" class="btn btn-primary">
            Back to exams
        </a>
    </div>

    <div class="card">
        <table class="table">
            <thead>
                <tr>
                    <th>Student</th>
                    <th>Enrollment group</th>
                    <th>Status</th>
                    <th>Score</th>
                    <th>Maximum score</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($enrollments as $enrollment)
                    <tr>
                        <td>{{ $enrollment->student->name }}</td>
                        <td>{{ $enrollment->group->code }} - {{ $enrollment->group->name }}</td>
                        <td>{{ $enrollment->participation_status }}</td>
                        <td>
                            {{ $enrollment->attempt?->score !== null
                                ? number_format((float) $enrollment->attempt->score, 2)
                                : '—' }}
                        </td>
                        <td>
                            {{ $enrollment->attempt?->max_score !== null
                                ? number_format((float) $enrollment->attempt->max_score, 2)
                                : '—' }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="empty">No students are enrolled in this exam.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-exam-layout>
