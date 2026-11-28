<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DossierAccessRequest extends Model
{
    protected $fillable = [
        'centre_id',
        'patient_id',
        'requester_medecin_id',
        'owner_medecin_id',
        'motif',
        'status',
        'responded_at',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'responded_at' => 'datetime',
    ];

    public function centre(): BelongsTo
    {
        return $this->belongsTo(Centre::class, 'centre_id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'patient_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_medecin_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_medecin_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
