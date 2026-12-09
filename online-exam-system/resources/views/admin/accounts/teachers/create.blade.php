<x-exam-layout title="Create teacher">
    @include('admin.accounts.form', [
        'title' => 'Create teacher',
        'submitLabel' => 'Create teacher',
        'account' => null,
        'action' => route('admin.teachers.store'),
        'httpMethod' => 'POST',
        'backUrl' => route('admin.teachers.index'),
    ])
</x-exam-layout>
