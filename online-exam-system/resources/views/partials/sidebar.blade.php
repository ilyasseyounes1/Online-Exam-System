<aside>
    <strong>Online Exam System</strong>

    <nav aria-label="Main navigation">
        <p><a href="{{ route('dashboard') }}">My dashboard</a></p>
    </nav>

    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit">Sign out</button>
    </form>
</aside>