<aside class="sidebar">
    <nav aria-label="Main navigation" class="nav">
        <a href="{{ route('dashboard') }}"
           class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">Overview</a>

        <a href="{{ route('teacher.index') }}"
           class="nav-link {{ request()->routeIs('teacher.*') ? 'active' : '' }}">My Exams</a>

        <a href="#" class="nav-link">Results</a>
    </nav>

    <div class="sidebar-bottom">
        {{-- EXAM-23: Account now opens the password page --}}
        <a href="{{ route('account.password.edit') }}"
           class="nav-link {{ request()->routeIs('account.*') ? 'active' : '' }}">Account</a>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="nav-link nav-button">Sign out</button>
        </form>
    </div>
</aside>