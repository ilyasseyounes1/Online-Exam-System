<x-exam-layout :title="$title">
    <div class="page-header">
        <h1>My Results</h1>
    </div>

    <div class="card">
        <table class="table">
            <thead>
                <tr>
                    <th>Exam</th>
                    <th>Exam date</th>
                    <th>Result status</th>
                    <th>Score</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($results as $result)
                    <tr>
                        <td>{{ $result['title'] }}</td>
                        <td>{{ $result['date'] }}</td>
                        <td>{{ $result['status'] }}</td>
                        <td>
                            @if ($result['status'] === 'Published'
                                && $result['score'] !== null
                                && $result['max_score'] !== null)
                                {{ number_format((float) $result['score'], 2) }}
                                /
                                {{ number_format((float) $result['max_score'], 2) }}
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="empty">You have no exam results yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-exam-layout>
