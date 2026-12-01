<x-exam-layout :title="$title">
    <div class="page-header">
        <h1>{{ $title }}</h1>
        <a href="{{ route('teacher.create') }}" class="btn btn-primary">New exam</a>
    </div>

    <div class="stats">
        <div class="stat-card">
            <span class="stat-label">Drafts</span>
            <span class="stat-value">{{ str_pad($stats['drafts'], 2, '0', STR_PAD_LEFT) }}</span>
        </div>
        <div class="stat-card">
            <span class="stat-label">Upcoming / open</span>
            <span class="stat-value">{{ str_pad($stats['open'], 2, '0', STR_PAD_LEFT) }}</span>
        </div>
        <div class="stat-card">
            <span class="stat-label">Closed</span>
            <span class="stat-value">{{ str_pad($stats['closed'], 2, '0', STR_PAD_LEFT) }}</span>
        </div>
    </div>

    <h2 class="section-title">Exam register</h2>

    <div class="card">
        <table class="table">
            <thead>
                <tr>
                    <th>Exam</th>
                    <th>Groups</th>
                    @if ($isAdmin)
                        <th>Created by</th>
                    @endif
                    <th>Status</th>

                    <th>Completed</th>
                    @if (!$isAdmin)
                        <th>Action</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @forelse($exams as $exam)
                    <tr>
                        <td>{{ $exam['title'] }}</td>
                        <td>{{ implode(', ', ['ISI-M1-A', 'ISI-M1-B', 'ISI-M1-C']) }}</td>
                        @if ($isAdmin)
                            <td>{{ $exam->creator->name }}</td>
                        @endif

                        <td>{{ $exam['status'] }}</td>
                        <td>{{ $exam['completed'] ?? '—' }}</td>
                        @if (!$isAdmin)
                            <td>
                                <a href="{{ route('teacher.edit', $exam->id) }}" class="btn-edit">Edit</a>

                                <form method="POST" action="{{ route('teacher.publish', $exam->id) }}"
                                    style="display:inline"
                                    onsubmit="return confirm('{{ $exam->status === 'live' ? 'Move this exam back to draft?' : 'Publish this exam?' }}')">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit"
                                        class="{{ $exam->status === 'live' ? 'btn-unpublish' : 'btn-publish' }}">
                                        {{ $exam->status === 'live' ? 'Unpublish' : 'Publish' }}
                                    </button>
                                </form>


                                <form method="POST" action="{{ route('teacher.destroy', $exam->id) }}"
                                    style="display:inline" onsubmit="return confirm('Delete this exam?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn-delete">Delete</button>
                                </form>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="empty">No exams yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-exam-layout>
