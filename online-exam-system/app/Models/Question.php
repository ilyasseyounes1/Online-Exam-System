<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Question extends Model
{
     protected $fillable = ['exam_id','prompt','type','points','position',];

    
    //  Une question appartient à un examen.
  
    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    // Une question possède plusieurs propositions.
    public function choices(): HasMany
    {
        return $this->hasMany(Choice::class);
    }
}
