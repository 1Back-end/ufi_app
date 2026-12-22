<?php

namespace App\Models;

use App\Enums\TransfertFondsTamponStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class TransfertFondsTampon extends Model
{
    use HasFactory,SoftDeletes;

    protected $table = 'transfert_fonds_tampons';

    protected $fillable = [
        'code',
        'caisse_depart_id',
        'caisse_reception_id',
        'session_id',
        'status',
        'montant_send',
        'send_by',
        'created_by',
        'updated_by',
        'centre_id',
        'type',
        'validated_by',
        'validated_at',
        'rejected_by',
        'rejected_at',
        'reason',
        'small_change',
        'reason_of_transfer',
        'transfer_date',
        'transferred_by',
        'is_retransferred',
        'amount_account',
        'cancelled',
        'cancelled_at',
        'cancellation_reason',
        'cancelled_by'

    ];

    protected $casts = [
        'status'       => TransfertFondsTamponStatus::class,
        'validated_at' => 'datetime',
        'rejected_at'  => 'datetime',
        'cancelled_at' => 'datetime',
        'cancelled'    => 'boolean',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            $model->code = self::generateCode();
        });
    }

    public static function generateCode(): string
    {
        do {

            $code =
                'TRF-' .
                now()->format('YmdHis') .
                '-' .
                rand(1000, 9999);

        } while (
            self::withTrashed()
                ->where('code', $code)
                ->exists()
        );

        return $code;
    }

    // 🔹 Relations
    public function caisse_depart()
    {
        return $this->belongsTo(Caisse::class, 'caisse_depart_id');
    }

    public function caisse_reception()
    {
        return $this->belongsTo(Caisse::class, 'caisse_reception_id');
    }

    public function sender()
    {
        return $this->belongsTo(User::class, 'send_by');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function centre()
    {
        return $this->belongsTo(Centre::class, 'centre_id');
    }

    public function validated()
    {
        return $this->belongsTo(User::class, 'validated_by');
    }
    public function rejected()
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }
    public function session()
    {
        return $this->belongsTo(SessionCaisse::class, 'session_id');
    }
    public function transfered()
    {
        return $this->belongsTo(User::class, 'transfer_by');
    }
    public function cancelled()
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }
    //
}
