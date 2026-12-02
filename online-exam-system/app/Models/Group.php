<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Group extends Model
{
    protected $fillable = ['code', 'name'];

    public function students(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
