<aside class="sidebar">
    <nav aria-label="Main navigation" class="nav">
        <a href="{{ route('dashboard') }}"
           class="nav-link {{ request()->routeIs('dashboard', 'student.dashboard') ? 'active' : '' }}">Dashboard</a>
        <a href="{{ route('student.exams.index') }}"
           class="nav-link {{ request()->routeIs('student.exams.*') ? 'active' : '' }}">My Exams</a>
        <a href="{{ route('student.results') }}"
           class="nav-link {{ request()->routeIs('student.results') ? 'active' : '' }}">My Results</a>
    </nav>

    <div class="sidebar-bottom">
        <a href="{{ route('account.password.edit') }}"
           class="nav-link {{ request()->routeIs('account.*') ? 'active' : '' }}">Account</a>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="nav-link nav-button">Sign out</button>
        </form>
    </div>
</aside>