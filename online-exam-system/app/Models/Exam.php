<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Exam extends Model{
    protected $fillable = [
    'creator_id', 'title', 'instructions', 'duration_minutes',
    'starts_at', 'ends_at', 'status',
];
 public const GROUPS = ['ISI-M1-A', 'ISI-M1-B', 'ISI-M1-C'];

public function creator() { return $this->belongsTo(User::class, 'creator_id'); }
}
