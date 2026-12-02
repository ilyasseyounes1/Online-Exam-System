<x-exam-layout title="group page">
    <div class="page-header">
        <h1>Groups</h1>
        <a href="{{ route('groupe.create') }}" class="btn btn-primary">New group</a>
    </div>

    @if (session('status'))
        <p class="flash">{{ session('status') }}</p>
    @endif

    <h2 class="section-title section-gap">Group register</h2>

    <div class="card">
        <table class="table">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Name</th>
                    <th>Students</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($groups as $group)
                    <tr>
                        <td>{{ $group->code }}</td>
                        <td>{{ $group->name }}</td>
                        <td>{{ $group->students_count }}</td>
                        <td>
                            <a href="{{ route('groupe.edit',$group->id) }}" class="btn-edit">Edit</a>
                            <form method="POST" action="{{ route('groupe.destroy', $group->id) }}" style="display:inline"
                                onsubmit="return confirm('Delete this exam?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn-delete">Delete</button>
                            </form>

                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="empty">No groups yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-exam-layout>
