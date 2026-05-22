<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Invoice extends Model
{
    use HasFactory;

    protected $fillable = [
        'project_id',
        'worker_id',
        'total_amount',
        'status',
        'file_path',
        'uploaded_by',
        'uploaded_at'
    ];

    protected $casts = [
        'total_amount' => 'decimal:2',
        'uploaded_at' => 'datetime',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function worker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'worker_id');
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
