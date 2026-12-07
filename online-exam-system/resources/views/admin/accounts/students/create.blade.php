<x-exam-layout title="Create student">
    @include('admin.accounts.form', [
        'title' => 'Create student',
        'submitLabel' => 'Create student',
        'account' => null,
        'action' => route('admin.students.store'),
        'httpMethod' => 'POST',
        'backUrl' => route('admin.students.index'),
        'groups' => $groups,
    ])
</x-exam-layout>
