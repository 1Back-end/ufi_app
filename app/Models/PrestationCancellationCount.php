<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PrestationCancellationCount extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'prestation_cancellation_counts';

    protected $fillable = [
        'user_id',
        'centre_id',
        'cancel_count',
        'last_cancelled_at',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'cancel_count'      => 'integer',
        'last_cancelled_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function centre(): BelongsTo
    {
        return $this->belongsTo(Centre::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
