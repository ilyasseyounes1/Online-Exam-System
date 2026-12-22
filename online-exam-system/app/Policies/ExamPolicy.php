<?php

namespace App\Policies;

use App\Models\Exam;
use App\Models\User;

class ExamPolicy
{
    public function update(User $user, Exam $exam): bool
    {
        return $this->canManageDraft($user, $exam);
    }

    public function delete(User $user, Exam $exam): bool
    {
        return $this->canManageDraft($user, $exam);
    }

    public function publish(User $user, Exam $exam): bool
    {
        return $exam->status === 'draft'
            && ($user->role === 'admin' || $this->isOwnerTeacher($user, $exam));
    }

    public function viewResults(User $user, Exam $exam): bool
    {
        return $user->role === 'admin' || $this->isOwnerTeacher($user, $exam);
    }

    // EXAM-19: the author (or an admin) sees the exam as a student would, in any status.
    public function preview(User $user, Exam $exam): bool
    {
        return $user->role === 'admin' || $this->isOwnerTeacher($user, $exam);
    }

    public function publishResults(User $user, Exam $exam): bool
    {
        return $this->viewResults($user, $exam);
    }

    private function canManageDraft(User $user, Exam $exam): bool
    {
        return $this->isOwnerTeacher($user, $exam)
            && $exam->status === 'draft';
    }

    private function isOwnerTeacher(User $user, Exam $exam): bool
    {
        return $user->role === 'teacher'
            && (int) $exam->creator_id === (int) $user->getKey();
    }
}
