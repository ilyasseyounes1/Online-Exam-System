<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController
{
    /**
     * EXAM-7: Role-based dashboard redirect.
     *
     * /dashboard shows no page itself. It reads the signed-in user's role
     * and redirects them to their own dashboard:
     *
     *   admin   → /admin/dashboard    (route: admin.dashboard)
     *   teacher → /teacher/dashboard  (route: teacher.dashboard)
     *   student → /student/dashboard  (route: student.dashboard)
     *   other   → 403 Forbidden
     *
     * Why a redirect (and not returning the view here)?
     *   - Each dashboard gets its own URL and its own route.
     *   - Each route is protected by RequireRole, so a student who
     *     opens /admin/dashboard directly gets 403.
     *
     * Why to_route()?
     *   - Shortcut for redirect()->route('name'): finds the route by its name
     *     set with ->name(...) in routes/web.php.
     *   - If a URL changes, only web.php needs updating.
     *   - A wrong name throws "Route [x] not defined" instead of
     *     silently sending the user to a 404.
     *
     */
    public function dashboard(Request $request): RedirectResponse
    {
        return match ($request->user()->role) {
            'admin' => to_route('admin.dashboard'),
            'teacher' => to_route('teacher.dashboard'),
            'student' => to_route('student.dashboard'),
            default => abort(403),
        };
    }

    public function admin(): View
    {
        return view('admin.dashboard', ['title' => 'Administrator dashboard']);
    }

    public function teacher(): View
    {
        return view('teacher.dashboard', ['title' => 'Teacher dashboard']);
    }

    public function student(): View
    {
        return view('student.dashboard', ['title' => 'Student dashboard']);
    }
}