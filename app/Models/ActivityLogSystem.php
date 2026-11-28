<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityLogSystem extends Model
{
    protected $table = 'activity_logs_system';

    protected $fillable = [
        'centre_id',
        'user_id',
        'category',
        'module',
        'event',
        'subject_id',
        'route_or_action',
        'changes',
        'meta',
    ];

    protected $casts = [
        'changes' => 'array',
        'meta' => 'array',
    ];

    public function centre(): BelongsTo
    {
        return $this->belongsTo(Centre::class, 'centre_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
