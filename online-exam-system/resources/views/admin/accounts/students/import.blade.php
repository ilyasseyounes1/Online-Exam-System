{{-- EXAM-16: import students from the README CSV template. --}}
<x-exam-layout title="Import students">
    <div class="page-header">
        <h1>Import students</h1>
        <a href="{{ route('admin.students.index') }}" class="btn">Back to students</a>
    </div>

    @if ($result = session('import_result'))
        <p class="alert-success" role="status">
            Import complete: {{ $result['created'] }} created,
            {{ $result['updated'] }} updated,
            {{ $result['unchanged'] }} unchanged.
        </p>
    @endif

    @if ($rowErrors = session('import_errors'))
        <section class="card import-errors" role="alert">
            <h2 class="card-title">Nothing was imported</h2>
            <p>
                {{ count($rowErrors) }} {{ count($rowErrors) === 1 ? 'problem' : 'problems' }}
                in <strong>{{ session('import_file') }}</strong>. Fix the file and upload it again.
            </p>
            <table class="table">
                <thead>
                    <tr><th>Row</th><th>Problem</th></tr>
                </thead>
                <tbody>
                    @foreach ($rowErrors as $error)
                        <tr><td>{{ $error['row'] }}</td><td>{{ $error['message'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif

    <section class="card form-card">
        <h2 class="card-title">Upload a CSV file</h2>

        <form method="POST" action="{{ route('admin.students.import.store') }}" enctype="multipart/form-data">
            @csrf
            <div class="field">
                <label for="file">CSV file</label>
                <input id="file" name="file" type="file" accept=".csv,text/csv" required>
                @error('file') <p class="field-error">{{ $message }}</p> @enderror
            </div>

            <button type="submit" class="btn btn-primary">Import</button>
        </form>
    </section>

    <section class="card form-card">
        <h2 class="card-title">File format</h2>
        <p>The first row must be exactly this header (comma or semicolon separated):</p>
        <pre class="import-header"><code>{{ $header }}</code></pre>
        <p><a href="{{ route('admin.students.import.template') }}" class="btn btn-secondary btn-download" download><svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M5 21h14"/></svg>Download template</a></p>
        <ul class="import-rules">
            <li>Create the groups first: <code>group_code</code> must match an existing group.</li>
            <li>Students are matched by <strong>Apogée</strong>. New students get the password
                <code>apogee@birth_year</code>; existing students keep their current password.</li>
            <li>Every row is checked first. If one row has a problem, <strong>nothing</strong> is imported.</li>
        </ul>
    </section>
</x-exam-layout>
