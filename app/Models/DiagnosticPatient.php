<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class DiagnosticPatient extends Model
{
    use SoftDeletes;

    protected $table = 'diagnostic_patients';

    protected $fillable = [
        'code',
        'description',
        'appointments_id',
        'created_by',
        'updated_by',
    ];

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(RendezVous::class, 'appointments_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
    protected static function booted(): void
    {
        static::creating(function (self $model) {
            if (empty($model->code)) {
                do {
                    $code = 'DIAG' . str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                } while (static::withTrashed()->where('code', $code)->exists());

                $model->code = $code;
            }

            if (auth()->check()) {
                $model->created_by ??= auth()->id();
                $model->updated_by ??= auth()->id();
            }
        });

        static::updating(function (self $model) {
            if (auth()->check()) {
                $model->updated_by = auth()->id();
            }
        });
    }

}
