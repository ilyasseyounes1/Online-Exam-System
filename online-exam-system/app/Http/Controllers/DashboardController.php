<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DashboardController
{
    public function __invoke(Request $request): RedirectResponse
    {
        return match ($request->user()->role  ) {
            'admin' => to_route('admin.dashboard' ),
            'teacher' => to_route ('teacher.dashboard') ,
            'student' => to_route('student.dashboard'),
            default  => abort(403) ,
        } ;
       }
}