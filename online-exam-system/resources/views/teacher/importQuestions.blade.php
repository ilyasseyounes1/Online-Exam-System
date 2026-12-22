{{-- EXAM-17: import QCM questions into a draft exam from the README CSV template. --}}
<x-exam-layout title="Import questions">
    <div class="page-header">
        <h1>Import questions</h1>
        <a href="{{ route('teacher.edit', $exam) }}" class="btn">Back to the exam</a>
    </div>

    <p class="form-hint">Questions are added after the existing ones in <strong>{{ $exam->title }}</strong>.</p>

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

        <form method="POST" action="{{ route('teacher.questions.import.store', $exam) }}" enctype="multipart/form-data">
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
        <p><a href="{{ route('teacher.questions.import.template') }}" class="btn btn-secondary btn-download" download><svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M5 21h14"/></svg>Download template</a></p>
        <ul class="import-rules">
            <li>Each row is one question with <strong>at least two</strong> options. Leave unused options empty.</li>
            <li>Each question is worth <strong>1 point</strong> and has <strong>no correct answer</strong> yet:
                mark one in the editor before publishing.</li>
            <li>Every row is checked first. If one row has a problem, <strong>nothing</strong> is imported.</li>
            <li>At most {{ $maxRows }} questions per file.</li>
        </ul>
    </section>
</x-exam-layout>
