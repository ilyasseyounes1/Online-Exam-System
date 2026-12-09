<x-exam-layout title="Edit teacher">
    @include('admin.accounts.form', [
        'title' => 'Edit teacher',
        'submitLabel' => 'Save changes',
        'account' => $teacher,
        'action' => route('admin.teachers.update', $teacher),
        'httpMethod' => 'PUT',
        'backUrl' => route('admin.teachers.show', $teacher),
    ])
</x-exam-layout>
