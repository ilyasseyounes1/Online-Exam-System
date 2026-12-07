<x-exam-layout title="Edit student">
    @include('admin.accounts.form', [
        'title' => 'Edit student',
        'submitLabel' => 'Save changes',
        'account' => $student,
        'action' => route('admin.students.update', $student),
        'httpMethod' => 'PUT',
        'backUrl' => route('admin.students.show', $student),
        'groups' => $groups,
    ])
</x-exam-layout>
