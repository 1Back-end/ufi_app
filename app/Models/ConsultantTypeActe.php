<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ConsultantTypeActe extends Model
{
    use SoftDeletes,HasFactory;

    protected $table = 'consultant_type_acte';

    protected $fillable = [
        'consultant_id',
        'type_acte_id',
        'created_by',
        'updated_by',
    ];

    public function consultant(): BelongsTo
    {
        return $this->belongsTo(Consultant::class, 'consultant_id');
    }

    public function typeActe(): BelongsTo
    {
        return $this->belongsTo(TypeActe::class, 'type_acte_id');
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
