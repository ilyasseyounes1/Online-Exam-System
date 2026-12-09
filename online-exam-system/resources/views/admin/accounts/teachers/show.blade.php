<x-exam-layout title="Teacher account">
    <div class="page-header">
        <h1>Teacher account</h1>
        <a href="{{ route('admin.teachers.edit', $teacher) }}" class="btn btn-primary">Edit</a>
    </div>

    @if (session('status'))
        <p class="flash">{{ session('status') }}</p>
    @endif

    <section class="card">
        <p><strong>Name:</strong> {{ $teacher->name }}</p>
        <p><strong>Email:</strong> {{ $teacher->email }}</p>
    </section>

    <div class="actions">
        <a href="{{ route('admin.teachers.index') }}" class="link-action">Back to teachers</a>
    </div>
</x-exam-layout>
