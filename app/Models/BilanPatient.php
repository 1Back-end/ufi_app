<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class BilanPatient extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $table = 'bilans_patients';

    protected $fillable = [
        'code',
        'titre',
        'description',
        'appointments_id',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (BilanPatient $bilan): void {
            if (empty($bilan->code)) {
                $bilan->code = self::generateUniqueCode();
            }

            if (auth()->check()) {
                $userId = auth()->id();
                $bilan->created_by ??= $userId;
                $bilan->updated_by ??= $userId;
            }
        });

        static::updating(function (BilanPatient $bilan): void {
            if (auth()->check()) {
                $bilan->updated_by = auth()->id();
            }
        });
    }

    public static function generateUniqueCode(): string
    {
        do {
            $code = 'BIL' . strtoupper(Str::random(6));
        } while (self::withTrashed()->where('code', $code)->exists());

        return $code;
    }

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
}
