<x-exam-layout title="Teachers">
    <div class="page-header">
        <h1>Teachers</h1>
        <a href="{{ route('admin.teachers.create') }}" class="btn btn-primary">
            Create teacher
        </a>
    </div>

    @if (session('status'))
        <p class="flash">{{ session('status') }}</p>
    @endif

    <div class="card">
        <table class="table">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($teachers as $teacher)
                    <tr>
                        <td>{{ $teacher->name }}</td>
                        <td>{{ $teacher->email }}</td>
                        <td>
                            <a href="{{ route('admin.teachers.show', $teacher) }}" class="btn-edit">View</a>
                            <a href="{{ route('admin.teachers.edit', $teacher) }}" class="btn-edit">Edit</a>
                            <form method="POST" action="{{ route('admin.teachers.destroy', $teacher) }}"
                                  style="display:inline"
                                  onsubmit="return confirm('Permanently delete this teacher account and its exams?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn-delete">Delete</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="empty">No teacher accounts yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $teachers->links() }}
</x-exam-layout>
