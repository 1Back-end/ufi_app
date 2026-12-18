<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ConsultantPrestationShare extends Model
{
    use SoftDeletes,HasFactory;

    protected $table = 'consultant_prestation_shares';

    protected $fillable = [
        'consultant_id',
        'prestation_type_id',
        'context',
        'share_rate',
        'center_share_rate',
        'calculation_type',
        'is_active',
        'created_by',
        'updated_by',
        'price',
        'center_price',
        'account_id',
        'apply_on_care',
        'apply_on_clients',
        'apply_on_all_clients',
        'note',
    ];

    protected $casts = [
        'share_rate' => 'decimal:2',
        'center_share_rate' => 'decimal:2',
        'price' => 'decimal:2',
        'center_price' => 'decimal:2',
        'is_active' => 'boolean',
        'apply_on_care' => 'boolean',
        'apply_on_clients' => 'boolean',
        'apply_on_all_clients' => 'boolean',
    ];

    public function consultant()
    {
        return $this->belongsTo(Consultant::class, 'consultant_id');
    }
    public function account()
    {
        return $this->belongsTo(PaymentAccount::class, 'account_id');
    }

    public function prestationType()
    {
        return $this->belongsTo(PrestationCategory::class, 'prestation_type_id');
    }

    // Créateur
    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // Modificateur
    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
