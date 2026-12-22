<?php

namespace App\Models;

use DateTime;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Exam extends Model
{
    use HasFactory;

    protected $fillable = [
        'creator_id',
        'title',
        'instructions',
        'duration_minutes',
        'starts_at',
        'ends_at',
        'status',
        'answer_layout',
    ];

    // EXAM-19: the two ways students can see the choices (same inputs, same choice ids).
    public const ANSWER_LAYOUTS = ['classic' => 'Classic list', 'cards' => 'Answer cards'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'published_at' => 'datetime',
            'results_published_at' => 'datetime',
        ];
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class)->orderBy('position');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function hasEnded(): bool
    {
        return $this->status === 'closed'
            || ($this->status === 'open' && $this->ends_at?->isPast());
    }

    public function availabilityStatus(?DateTimeInterface $now = null): string
    {
        if (
            $this->status !== 'open'
            || ! ($this->starts_at instanceof DateTimeInterface)
            || ! ($this->ends_at instanceof DateTimeInterface)
        ) {
            return 'Closed';
        }

        $now ??= new DateTime('now', new DateTimeZone(config('app.timezone')));

        if ($now < $this->starts_at) {
            return 'Upcoming';
        }

        if ($now <= $this->ends_at) {
            return 'Available';
        }

        return 'Closed';
    }
}
