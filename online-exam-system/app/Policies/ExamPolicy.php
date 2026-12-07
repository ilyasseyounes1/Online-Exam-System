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
        return $this->isOwnerTeacher($user, $exam)
            && in_array($exam->status, ['draft', 'live'], true);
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
