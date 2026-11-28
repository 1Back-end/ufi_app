<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class SpecialRegulation extends Model
{
    protected $fillable = [
        'regulation_id',
        'regulation_type',
        'start_date',
        'end_date',
        'amount',
        'regulation_method_id',
        'number_piece',
        'date_piece',
        'date_reception',
        'assureur_id',
        'centre_id',
        'amount_waiting',
        'apply_ir',
        'ir_rate',
        'total_ir_amount',
        'apply_tva',
        'tva_rate',
        'total_tva_amount',
        'others_amount_excluded',
        'net_to_pay',
        'client_id',
        'regulated_at',
        'status'
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'date_piece' => 'date',
            'date_reception' => 'date',
        ];
    }

    protected function amount(): Attribute
    {
        return Attribute::make(
            get: fn($value, array $attributes) => $value / 100,
            set: fn($value) => $value * 100,
        );
    }

    /**
     * @return BelongsTo
     */
    public function regulationMethod(): BelongsTo
    {
        return $this->belongsTo(RegulationMethod::class, 'regulation_method_id');
    }

    /**
     * @return MorphTo
     */
    public function assureur(): MorphTo
    {
        return $this->morphTo(Assureur::class, 'regulation');
    }

    /**
     * @return MorphTo
     */
    public function client(): MorphTo
    {
        return $this->morphTo(Client::class, 'regulation');
    }
    public function assurance()
    {
        return $this->belongsTo(Assureur::class, 'assureur_id');
    }
    public function centre(): BelongsTo
    {
        return $this->belongsTo(Centre::class, 'centre_id');
    }


}
