<?php

namespace App\Models;

use App\Models\Trait\CreateDefaultUser;
use App\Models\Trait\UpdatingUser;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Eloquent\SoftDeletes;

class ActeConsultant extends Pivot
{
    use HasFactory,SoftDeletes;
    protected $table = 'acte_consultant';

    public $incrementing = true;

    protected $fillable = [
        'acte_id',
        'consultant_id',
        'created_by',
        'updated_by',
    ];

    public function acte(): BelongsTo
    {
        return $this->belongsTo(Acte::class, 'acte_id');
    }

    public function consultant(): BelongsTo
    {
        return $this->belongsTo(Consultant::class, 'consultant_id');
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
