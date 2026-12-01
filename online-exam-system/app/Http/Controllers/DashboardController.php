<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DashboardController
{
    public function dashboard(Request $request)
    {
        // return match ($request->user()->role  ) {
        //     'admin' => to_route('admin.dashboard' ),
        //     'teacher' => to_route ('teacher.dashboard'),
        //     'student' => to_route('student.dashboard'),
        //     default  => abort(403) ,
        // } ;



        return match ($request->user()->role  ) {
            'admin' => view('admin.dashboard',['title' => 'Administrator dashboard']),
            'teacher' => view('teacher.dashboard',['title' => 'teacher dashboard']),
            'student' => view('student.dashboard',['title' => 'student dashboard']),
           
        } ;


       }
}