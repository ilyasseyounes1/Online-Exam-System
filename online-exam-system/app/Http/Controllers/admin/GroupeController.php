<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\GroupeRequest;
use App\Models\Exam;
use App\Models\Group;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
        DB::transaction(function () use ($request, $groupe) {
            $lockedGroup = Group::query()->whereKey($groupe->getKey())->lockForUpdate()->firstOrFail();
            $lockedGroup->update($request->validated());
        }, 3);

        return to_route('groupe.index')->with('status', 'Group updated.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Group $groupe)
    {
        DB::transaction(function () use ($groupe) {
            $examIds = DB::table('exam_group')
                ->where('group_id', $groupe->getKey())
                ->orderBy('exam_id')
                ->pluck('exam_id')
                ->all();

            $exams = Exam::query()
                ->whereIn('id', $examIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $lockedGroup = Group::query()
                ->whereKey($groupe->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($exams->contains(fn (Exam $exam) => $exam->status !== 'draft')) {
                throw ValidationException::withMessages([
                    'group' => 'This group is assigned to a published or closed exam and cannot be deleted.',
                ]);
            }

            if ($lockedGroup->enrollments()->exists()) {
                throw ValidationException::withMessages([
                    'group' => 'This group is part of an exam enrollment snapshot and cannot be deleted.',
                ]);
            }

            DB::table('exam_group')
                ->where('group_id', $lockedGroup->getKey())
                ->orderBy('exam_id')
                ->lockForUpdate()
                ->get();

            DB::table('users')
                ->where('group_id', $lockedGroup->getKey())
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $lockedGroup->delete();
        }, 3);

        return to_route('groupe.index')->with('status', 'Group deleted.');
    }
}
