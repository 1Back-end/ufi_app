<?php

namespace App\Models;

use App\Enums\StateFacture;
use App\Models\Trait\UpdatingUser;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Facture extends Model
{
    use UpdatingUser, SoftDeletes;

    protected $fillable = [
        'code',
        'prestation_id',
        'created_by',
        'updated_by',
        'date_fact',
        'amount',
        'amount_pc',
        'amount_remise',
        'type',
        'sequence',
        'amount_client',
        'centre_id',
        'state',
        'contentieux',
        'amount_prelevement',
        'amount_prelevement_pc',
        'description_bay_by_assurance',
        'price_bay_by_assurance',
        'amount_contested',
        'amount_paid',
        'amount_ir',
        'amount_received',
        'amount_prorate',
        'others_amount_excluded',
        'regulated_at',
        'is_regulated',
        'regulated',
        'adjusted_at',
        'adjusted_by',
        'payable_by_file_url',
        'amount_insurance',
        'amount_insured',
        'previous_amount_pc',
        'description',
        'motif_contentieux',
        'motif_contentieux_at',
        'motif_contentieux_by',
        'reset_validation_motif',
        'reset_validation_at',
        'reset_validation_by',
        'special_regulation_id'
    ];

    protected function casts(): array
    {
        return [
            'date_fact' => 'datetime',
            'state' => StateFacture::class,
            'adjusted_at' => 'datetime',
        ];
    }

    protected $appends = [
        'regulations_total',
        'regulations_total_except_particular',
        'amount_rest'
    ];

    protected function amount(): Attribute
    {
        return Attribute::make(
            get: fn($value, array $attributes) => $value !== null ? (int) $value : 0,
            set: fn($value) => $value !== null ? (int) round((float) $value) : 0,
        );
    }

    protected function amountPc(): Attribute
    {
        return Attribute::make(
            get: fn($value, array $attributes) => $value !== null ? (int) $value : 0,
            set: fn($value) => $value !== null ? (int) round((float) $value) : 0,
        );
    }

    protected function amountRemise(): Attribute
    {
        return Attribute::make(
            get: fn($value, array $attributes) => $value !== null ? (int) $value : 0,
            set: fn($value) => $value !== null ? (int) round((float) $value) : 0,
        );
    }

    protected function amountClient(): Attribute
    {
        return Attribute::make(
            get: fn($value, array $attributes) => $value !== null ? (int) $value : 0,
            set: fn($value) => $value !== null ? (int) round((float) $value) : 0,
        );
    }

    protected function amountPrelevement(): Attribute
    {
        return Attribute::make(
            get: fn($value, array $attributes) => $value !== null ? (int) $value : 0,
            set: fn($value) => $value !== null ? (int) round((float) $value) : 0,
        );
    }

    protected function amountPrelevementPc(): Attribute
    {
        return Attribute::make(
            get: fn($value, array $attributes) => $value !== null ? (int) $value : 0,
            set: fn($value) => $value !== null ? (int) round((float) $value) : 0,
        );
    }

    protected function regulationsTotal(): Attribute
    {
        return Attribute::make(
            get: fn($value, array $attributes) => (int) $this->regulations()->sum('regulations.amount'),
        );
    }

    protected function regulationsTotalExceptParticular(): Attribute
    {
        return Attribute::make(
            get: fn($value, array $attributes) => $this->regulations()->where('regulations.particular', false)->where('regulations.state', 1)->sum('regulations.amount') / 100,
        );
    }

    protected function amountRest(): Attribute
    {
        return Attribute::make(
            get: function () {
                if ($this->state?->value === StateFacture::IN_PROGRESS->value) {
                    return $this->amount - $this->amount_remise - $this->regulations_total_except_particular;
                }

                return 0;
            },
        );
    }

    public function prestation(): BelongsTo
    {
        return $this->belongsTo(Prestation::class, 'prestation_id');
    }

    public function centre(): BelongsTo
    {
        return $this->belongsTo(Centre::class, 'centre_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function regulations()
    {
        return $this->hasMany(Regulation::class, 'facture_id');
    }
    public function sessionElements() {
        return $this->hasMany(SessionElement::class, 'facture_id');
    }
    public function adjustedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'adjusted_by');
    }
    public function motif_contentieux_by(): BelongsTo
    {
        return $this->belongsTo(User::class, 'motif_contentieux_by');
    }
    public function reset_validation_by()
    {
        return $this->belongsTo(User::class, 'reset_validation_by');
    }
    public function special_regulation()
    {
        return $this->belongsTo(SpecialRegulation::class, 'special_regulation_id');
    }
}
