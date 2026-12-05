@props(['title'])

<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} · Online Exam System</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
    .shell { display: flex; flex-direction: column; min-height: 100vh; }
    .shell-body { display: flex; flex: 1; }
    .topbar { height: 80px; display: flex; align-items: center; justify-content: space-between; padding: 0 30px; background: #fff; }
    .sidebar { width: 240px; flex-shrink: 0; display: flex; flex-direction: column; justify-content: space-between; padding: 16px 20px 24px; background: #fff; }
    .content { flex: 1; min-width: 0; background: #eef3fb; padding: 40px 48px; }
    </style>
</head>
<body>
    <div class="shell">
        <header class="topbar">
            <div class="brand">
                <span class="brand-logo">E</span>
                <strong>Online Exam System</strong>
            </div>
            {{-- EXAM-23: show the real role instead of always "Teacher" --}}
            <span class="topbar-role">{{ ucfirst(auth()->user()?->role ?? '') }}</span>
        </header>

        <div class="shell-body">
            @includeWhen(auth()->user()?->role === 'teacher', 'partials.sidebar')
            @includeWhen(auth()->user()?->role === 'admin', 'partials.sidebarA')
            {{-- EXAM-23: students get a sidebar so they can reach Account --}}
            @includeWhen(auth()->user()?->role === 'student', 'partials.sidebarS')

            <main class="content">
                {{ $slot }}
            </main>
        </div>
    </div>
</body>
</html>