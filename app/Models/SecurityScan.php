<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SecurityScan extends Model
{
    protected $fillable = [
        'user_id',
        'filename',
        'storage_path',
        'status',
        'progress',
        'current_stage',
        'scan_logs',
        'summary',
    ];

    protected $casts = [
        'scan_logs' => 'array',
        'progress' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
