@props(['title'])

<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} · Online Exam System</title>
    <style>
        body { margin: 0; font: 1rem/1.5 system-ui, sans-serif; }
        .shell { display: grid; grid-template-columns: 14rem 1fr; min-height: 100vh; }
        aside { padding: 1.5rem; background: #eef4fa; }
        main { padding: 1.5rem; }
        @media (max-width: 600px) {
            .shell { grid-template-columns: 1fr; align-content: start; }
        }
    </style>
</head>
<body>
    <div class="shell">
        @include('partials.sidebar')

        <main>
            <h1>{{ $title }}</h1>
            {{ $slot }}
        </main>
    </div>
</body>
</html>