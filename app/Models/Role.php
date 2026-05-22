<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Role extends Model
{
    use HasFactory;

    protected $fillable = ['name'];

    const ADMIN = 'admin';
    const WORKER = 'worker';

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
