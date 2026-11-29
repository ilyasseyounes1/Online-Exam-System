<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Sign in · Online Exam System</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @vite('resources/css/app.css')
</head>
<body class="login-page">
    <main class="login-card">
        <h1>Sign in</h1>

        <form method="POST" action="{{ route('login.store') }}">
            @csrf

            <div class="login-field">
                <label for="email">Academic email</label>
                <input id="email" name="email" type="email"
                       value="{{ old('email') }}" autocomplete="username" required>
                @error('email')
                    <span role="alert">{{ $message }}</span>
                @enderror
            </div>

            <div class="login-field">
                <label for="password">Password</label>
                <input id="password" name="password" type="password"
                       autocomplete="current-password" required>
                @error('password')
                    <span role="alert">{{ $message }}</span>
                @enderror
            </div>

            <button type="submit">Sign in</button>
        </form>
    </main>
</body>
</html>
