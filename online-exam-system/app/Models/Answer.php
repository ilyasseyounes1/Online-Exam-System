<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// EXAM-12: the choices a student selected for one question of their attempt.
class Answer extends Model
{
    protected $fillable = ['attempt_id', 'question_id', 'choice_ids'];

    protected function casts(): array
    {
        return ['choice_ids' => 'array'];
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(Attempt::class);
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }
}
