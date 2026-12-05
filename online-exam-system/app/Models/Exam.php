<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;



class Exam extends Model{
  
    protected $fillable = [
    'creator_id', 'title', 'instructions', 'duration_minutes',
    'starts_at', 'ends_at', 'status',
];

 public const GROUPS = ['ISI-M1-A', 'ISI-M1-B', 'ISI-M1-C'];
  protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

public function creator() { return $this->belongsTo(User::class, 'creator_id'); }
public function questions() { return $this->hasMany(Question::class); }
}
