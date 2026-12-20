<x-exam-layout title="Students">
    <div class="page-header">
        <h1>Students</h1>
        <div class="page-header-actions">
            {{-- EXAM-16 --}}
            <a href="{{ route('admin.students.import') }}" class="btn">Import CSV</a>
            <a href="{{ route('admin.students.create') }}" class="btn btn-primary">
                Create student
            </a>
        </div>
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
                    <th>Group</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($students as $student)
                    <tr>
                        <td>{{ $student->name }}</td>
                        <td>{{ $student->email }}</td>
                        <td>
                            {{ $student->group
                                ? $student->group->code.' - '.$student->group->name
                                : 'No group' }}
                        </td>
                        <td>
                            <a href="{{ route('admin.students.show', $student) }}" class="btn-edit">View</a>
                            <a href="{{ route('admin.students.edit', $student) }}" class="btn-edit">Edit</a>
                            <form method="POST" action="{{ route('admin.students.destroy', $student) }}"
                                  style="display:inline"
                                  onsubmit="return confirm('Permanently delete this student account?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn-delete">Delete</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="empty">No student accounts yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $students->links() }}
</x-exam-layout>
