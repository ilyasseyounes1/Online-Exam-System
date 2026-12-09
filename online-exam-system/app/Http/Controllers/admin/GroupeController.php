<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\GroupeRequest;
use App\Models\Group;

use Illuminate\Support\Facades\Route;
class GroupeController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $groups = Group::all();

        return view('admin.groupe.groupe', compact('groups'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {

        return view('admin.groupe.createGroupe');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(GroupeRequest $request)
    {
        $validated = $request->validated();
        $groups = Group::create($validated);

        return to_route('groupe.index');

    }

    /**
     * Display the specified resource.
     */
    public function show(Group $groupe)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Group $groupe)
    {

        return view('admin.groupe.editGroupe', compact('groupe'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(GroupeRequest $request, Group $groupe)
    {
        $groupe->update($request->validated());

        return to_route('groupe.index')->with('status', 'Group updated.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Group $groupe)
    {
        $groupe->delete();

        return to_route('groupe.index')->with('status', 'Group deleted.');
    }
}
