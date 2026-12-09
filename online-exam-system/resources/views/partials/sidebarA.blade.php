<aside class="sidebar">
    <nav aria-label="Main navigation" class="nav">
        <a href="" class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">Overview</a>

        <a href="{{ route('admin.index') }}" class="nav-link {{ request()->routeIs('teacher.*') ? 'active' : '' }}">All exames</a>
        <a href="{{ route('admin.students.index') }}"
           class="nav-link {{ request()->routeIs('admin.students.*') ? 'active' : '' }}">
            Students
        </a>
        <a href="{{ route('admin.teachers.index') }}"
           class="nav-link {{ request()->routeIs('admin.teachers.*') ? 'active' : '' }}">
            Teachers
        </a>
        <a href="{{ route('groupe.index') }}" class="nav-link">Groups</a>
    </nav>

    <div class="sidebar-bottom">
        <a href="#" class="nav-link">Account</a>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="nav-link nav-button">Sign out</button>
        </form>
    </div>
</aside>
