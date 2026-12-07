<x-exam-layout title="Student account">
    <div class="page-header">
        <h1>Student account</h1>
        <a href="{{ route('admin.students.edit', $student) }}" class="btn btn-primary">Edit</a>
    </div>

    @if (session('status'))
        <p class="flash">{{ session('status') }}</p>
    @endif

    <section class="card">
        <p><strong>Name:</strong> {{ $student->name }}</p>
        <p><strong>Email:</strong> {{ $student->email }}</p>
        <p><strong>Group:</strong>
            {{ $student->group
                ? $student->group->code.' - '.$student->group->name
                : 'No group' }}
        </p>
    </section>

    <div class="actions">
        <a href="{{ route('admin.students.index') }}" class="link-action">Back to students</a>
    </div>
</x-exam-layout>
