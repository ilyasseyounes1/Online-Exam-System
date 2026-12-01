<aside class="sidebar">
    <nav aria-label="Main navigation" class="nav">
        <a href="{{ route('dashboard') }}"
           class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">Overview</a>

        <a href="{{ route('teacher.index') }}"
           class="nav-link {{ request()->routeIs('teacher.*') ? 'active' : '' }}">My Exams</a>

        <a href="#" class="nav-link">Results</a>
    </nav>

    <div class="sidebar-bottom">
        <a href="#" class="nav-link">Account</a>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="nav-link nav-button">Sign out</button>
        </form>
    </div>
</aside>
