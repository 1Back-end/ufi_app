<?php

namespace App\Models;

use App\Enums\PurchaseOrdersStatus;
use App\Enums\PurchaseOrdersType;
use App\Enums\StateExamen;
use App\Enums\StateFacture;
use App\Enums\StatusRegulation;
use App\Enums\TypePrestation;
use App\Enums\TypeVisitePrestation;
use App\Models\Trait\UpdatingUser;
use App\Pivots\PrelevementsPivot;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use function Laravel\Prompts\search;

class Prestation extends Model
{
    use HasFactory, UpdatingUser, SoftDeletes;

    protected $fillable = [
        'prise_charge_id',
        'client_id',
        'consultant_id',
        'payable_by',
        'convention_id',
        'programmation_date',
        'created_by',
        'updated_by',
        'type',
        'regulated',
        'centre_id',
        'apply_prelevement',
        'campagne_id',
        'is_campagne',
        'reason_for_delete',
        'reason_for_cancel',
        'consultant_amount',
        'consultant_amount_status',
        'validated_at',
        'validated_by',
        'printed_at',
        'printed_by',
        'prelevate_at',
        'prelevated_by',
        'delivered_by',
        'delivery_channels_id',
        'result_delivered_at',
        'is_result_emitted',
        'cancelled_at',
        'cancelled_by',
        'regulated',
        'entered_by',
        'entered_at',
        'type_visite',
        'recommended_by_doctor',
        'is_updated',
        'adjusted_at',
        'adjusted_by',
        'is_adjustable',
        'recommendated_by_me',
        'caisse_id',
        'is_special',
        'reason_or_cancel',
        'cancelled_at',
        'cancelled_by'
    ];

    protected function casts(): array
    {
        return [
            'payable' => 'boolean',
            'programmation_date' => 'datetime',
            'type' => TypePrestation::class,
            'printed_at' => 'datetime',
            'validated_at' => 'datetime',
            'prelevated_at' => 'datetime',
            'result_delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'entered_at' => 'datetime',
            'adjusted_at' => 'datetime',
            'is_adjustable' => 'boolean',
            'is_special' => 'boolean',
        ];
    }
    public function rendezVous()
    {
        return $this->hasMany(RendezVous::class);
    }

    protected $appends = [
        'type_label',
        'paid',
        'can_update',
        'associate_file',
        'associate_file_name',
        'state_examen',
        'prelevement',
        'last_prelevement',
        'validated_printed_count',
        'is_all_examens_validated',
        'tva_rate',
        'ir_rate',
        'unprocessed_examens',
        'unprocessed_summary',
        'type_label_visit'
    ];

    public function getTypeLabelVisitAttribute(): string
    {
        return TypeVisitePrestation::label($this->type_visite);
    }


    protected function unprocessedExamens(): Attribute
    {
        return Attribute::make(
            get: function () {
                return $this->examens()
                    ->get()
                    ->filter(function ($examen) {
                        $status = $examen->pivot?->status_examen;

                        return in_array($status, [
                                StateExamen::PENDING->value,
                                StateExamen::CREATED->value,
                            ]) || is_null($status);
                    })
                    ->map(function ($examen) {
                        return [
                            'id' => $examen->id,
                            'libelle' => $examen->name ?? 'Examen #' . $examen->id,
                            'status_examen' => $examen->pivot?->status_examen ?? StateExamen::PENDING->value,
                        ];
                    })
                    ->values();
            }
        );
    }

    protected function unprocessedSummary(): Attribute
    {
        return Attribute::make(
            get: function () {
                $unprocessed = $this->unprocessed_examens;
                $count = count($unprocessed);

                if ($count === 0) {
                    return "Tous les examens ont été traités.";
                }

                $labels = collect($unprocessed)->pluck('libelle')->implode(', ');

                return "Nous avons encore {$count} examen(s) en attente : {$labels}.";
            }
        );
    }

    protected function validatedPrintedCount(): Attribute
    {
        return Attribute::make(
            get: function () {
                // 1. Utiliser la relation déjà chargée (ou la charger avec pivot)
                // On s'assure que 'status_examen' est bien récupéré de la table pivot
                $examens = $this->relationLoaded('examens')
                    ? $this->examens
                    : $this->examens()->get();

                $total = $examens->count();

                if ($total === 0) {
                    return '0/0';
                }

                $validatedPrinted = $examens->filter(function($examen) {
                    $status = $examen->pivot?->status_examen;
                    $value = $status instanceof \UnitEnum ? $status->value : $status;

                    return in_array($value, [
                        StateExamen::VALIDATED->value,
                        StateExamen::PRINTED->value,
                        StateExamen::REMIS->value,
                        StateExamen::DELIVERED->value
                    ]);
                })->count();

                return "{$validatedPrinted}/{$total}";
            }
        );
    }

    protected function isAllExamensValidated(): Attribute
    {
        return Attribute::make(
            get: function () {
                $examens = $this->relationLoaded('examens')
                    ? $this->examens
                    : $this->examens()->get();

                $total = $examens->count();

                if ($total === 0) {
                    return false;
                }

                $validatedCount = $examens->filter(function ($examen) {
                    $status = $examen->pivot?->status_examen;
                    $value = $status instanceof \UnitEnum ? $status->value : $status;

                    return in_array($value, [
                        StateExamen::VALIDATED->value,
                        StateExamen::PRINTED->value,
                        StateExamen::REMIS->value,
                        StateExamen::DELIVERED->value
                    ]);
                })->count();
                return $validatedCount > 0 && $validatedCount < $total;
            }
        );
    }

    protected function typeLabel(): Attribute
    {
        return Attribute::make(
            get: fn() => TypePrestation::label($this->type),
        );
    }
    protected function tvaRate(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->type?->tvaRate(),
        );
    }
    protected function irRate(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->type?->irRate(),
        );
    }

    protected function associateFile(): Attribute
    {
        return Attribute::make(
            get: function ($value, array $attributes) {
                $media = $this->medias()->where('name', 'prestations-client-associate')->first();
                if ($media) {
                    return Storage::disk($media->disk)->url($media->path . '/' . $media->filename);
                }
            },
        );
    }

    protected function associateFileName(): Attribute
    {
        return Attribute::make(
            get: function ($value, array $attributes) {
                $media = $this->medias()->where('name', 'prestations-client-associate')->first();
                if ($media) {
                    return $media->filename;
                }
            },
        );
    }

    protected function stateExamen(): Attribute
    {
        return Attribute::make(
            get: function () {
                if (! $this->examens()->count()) return -1;

                $elt = 0;
                $this->examens->each(function (Examen $examen) use (&$elt) {
                    $elt += $examen->elementPaillasses()
                        ->whereDoesntHave('typeResult', function (Builder $builder) {
                            $builder->where('type', 'group')
                                ->orWhere('type', 'comment')
                                ->orWhere('type', 'inline');
                        })
                        ->whereNull('element_paillasses_id')->count();
                });

                if ($this->examens()->wherePivot('status_examen', StateExamen::CANCELLED->value)->count() > 0) {
                    return 12;
                }

                if ($this->examens()->wherePivotNull('prelevements')->count() == $this->examens()->count()) {
                    return 0; // return "Aucun prélèvement";
                } elseif (
                    $this->examens()->wherePivotNull('status_examen')->count() == $this->examens()->count()
                    && $this->examens()->wherePivotNull('prelevements')->count() > 0
                ) {
                    return 1; // return "En cours de prélèvement";
                } elseif ($this->examens()->wherePivotNull('status_examen')->count() == $this->examens()->count()
                    && $this->examens()->wherePivotNotNull('prelevements')->count() == $this->examens()->count()
                    || ($this->examens()->count() && !$this->results()->count() && ($this->examens()->wherePivot('status_examen', StateExamen::PENDING->value)->count() || $this->examens()->wherePivot('status_examen', StateExamen::CREATED->value)->count()))
                ) {
                    return 2; // return "En attente de résultats";
                } elseif ($this->examens()->wherePivot('status_examen', StateExamen::PENDING->value)->count() > 0) {
                    return 3; // return "Résultat en attente de validation";
                } elseif ($this->examens()->wherePivot('status_examen', StateExamen::PRINTED->value)->count() === $this->examens()->count()) {
                    return 5; // Résultat déjà imprimé
                }elseif ($this->examens()->whereIn('status_examen', [StateExamen::VALIDATED->value, StateExamen::PRINTED->value])->count() === $this->examens()->count()) {
                    return 4; // Résultat validé (mix VALIDATED + PRINTED)
                } elseif ($this->examens()->wherePivot('status_examen', StateExamen::PRINTED->value)->count() === $this->examens()->count()) {
                    return 5; // Résultat déjà imprimé
                } elseif ($this->results()->count() >= $elt && $this->examens()->wherePivot('status_examen', StateExamen::REMIS->value)->count()) {
                    return 6; // return "Résultat distribué";
                } elseif ($this->results()->count() && $this->results()->count() < $elt && $this->examens()->wherePivot('status_examen', StateExamen::PENDING->value)->count() && !$this->examens()->wherePivot('status_examen', StateExamen::VALIDATED->value)->count()) {
                    return 7; // return "Résultat partiel en attente de validation"
                } elseif (
                    $this->examens()->wherePivot('status_examen', StateExamen::VALIDATED->value)->count() > 0
                    && $this->examens()->wherePivot('status_examen', StateExamen::VALIDATED->value)->count() < $this->examens()->count()
                ) {
                    return 8; // Résultat partiel validé
                } elseif (
                    $this->examens()->wherePivot('status_examen', StateExamen::PRINTED->value)->count() > 0
                ) {
                    return 9;
                    // return "Résultat partiel imprimé";
                } elseif ($this->results()->count() < $elt && $this->examens()->wherePivot('status_examen', StateExamen::REMIS->value)->count()) {
                    return 10; // return "Résultat partiel distribué";
                } elseif ($this->results()->count() >= $elt && $this->examens()->wherePivot('status_examen', StateExamen::CREATED->value)->count()) {
                    return 11; // return "Résultat invalidé";
                }

                return -1;
            },
        );
    }

    protected function prelevement(): Attribute
    {
        return Attribute::make(
            get: function () {
                if ($this->examens()->wherePivotNotNull('prelevements')->count() == $this->examens()->count()) {
                    return "Prélèvement effectué";
                }

                if ($this->examens()->wherePivotNotNull('prelevements')->count() > 0) {
                    return "En cours de prélèvement";
                }

                return "Aucun prélèvement";
            },
        );
    }

    protected function lastPrelevement(): Attribute
    {
        return Attribute::make(
            get: function () {
                $prelevements = $this->prestationables()->whereNotNull('prelevements')->latest()->first()?->prelevements;
                return $prelevements ? $prelevements[count($prelevements) - 1] : [];
            },
        );
    }

    public function scopeFilterInProgress(
        Builder $query,
                $startDate,
                $endDate,
                $assurance = null,
                $payableBy = null,
                $search = ''
    ): Builder {
        $centreId = request()->header('centre');

        $factureFilter = function ($q) use ($startDate, $endDate, $search) {
            $q->where('factures.type', 2)
                ->whereIn('factures.state', [StateFacture::IN_PROGRESS->value,StateFacture::CREATE->value,StateFacture::PARTIALLY_PAID->value])
                ->when($search, fn($q) => $q->where('factures.code', 'like', "%$search%"))
                ->whereBetween('factures.date_fact', [$startDate, $endDate])
                ->orderBy('factures.date_fact', 'asc');
        };
        return $query->where('prestations.centre_id', $centreId)
            ->whereHas('factures', $factureFilter)
            ->with([
                'factures' => $factureFilter,
                'actes', 'soins', 'consultations', 'hospitalisations',
                'products', 'examens', 'client', 'priseCharge.assureur', 'payableBy'
            ])
            ->when($assurance, fn($q) => $q->whereHas('priseCharge.assureur', fn($q) => $q->where('id', $assurance)))
            ->when($payableBy, fn($q) => $q->where('payable_by', $payableBy));
    }





//    public function scopeFilterInProgress(
//        Builder $query,
//                $startDate,
//                $endDate,
//                $assurance = null,
//                $payableBy = null,
//        bool $latestFacture = false,
//                $search = ''
//    ): Builder {
//        $centreId = request()->header('centre');
//
//        // Filtre des factures
//        $factureFilter = function ($q) use ($startDate, $endDate, $latestFacture, $search) {
//            $q->where('factures.type', 2)
//                ->whereIn('factures.state', [StateFacture::IN_PROGRESS->value, StateFacture::CREATE->value])
//                ->when($search, fn($q) => $q->where('factures.code', 'like', "%$search%"))
//                ->when(
//                    $latestFacture,
//                    fn($q) => $q->whereDate('factures.date_fact', '<', $startDate),
//                    fn($q) => $q->whereBetween('factures.date_fact', [$startDate, $endDate])
//                )
//                ->orderByRaw("
//              CASE WHEN factures.date_fact < ? THEN 0 ELSE 1 END ASC
//          ", [$startDate])
//                ->orderBy('factures.date_fact', 'asc');
//        };
//
//        return $query->where('prestations.centre_id', $centreId)
//            ->whereHas('factures', $factureFilter)
//            ->with([
//                'factures' => $factureFilter, // applique le tri directement
//                'actes',
//                'soins',
//                'consultations',
//                'hospitalisations',
//                'products',
//                'examens',
//                'client',
//                'priseCharge',
//                'priseCharge.assureur',
//                'payableBy'
//            ])
//            ->when($assurance, fn($q) => $q->whereHas('priseCharge.assureur', fn($q) => $q->where('id', $assurance)))
//            ->when($payableBy, fn($q) => $q->where('payable_by', $payableBy));
//    }

    protected function paid(): Attribute
    {
        return Attribute::make(
            get: function () {
                if ($this->payable_by) return true;

                $facture = $this->factures()
                    ->where('type', 2)
                    ->first();

                if ($facture) {
                    return $facture->amount_client == $facture->regulations->sum('amount');
                }

                return false;
            }
        );
    }

    protected function canUpdate(): Attribute
    {
        return Attribute::make(
            get: function () {
                $facture = $this->factures()->where('factures.type', 2)->first();
                if ($facture) {
                    if ($this->payable_by || $this->priseCharge) {
//                        return $facture->created_at->addMinutes(30)->gt(now());
                        return true;
                    }

                    return $facture->amount_client && $facture->regulations()->where('regulations.state', StatusRegulation::ACTIVE->value)->count() == 0;
                }

                return true;
            }
        );
    }

    public function centre()
    {
        return $this->belongsTo(Centre::class, 'centre_id');
    }

    public function factures(): HasMany
    {
        return $this->hasMany(Facture::class, 'prestation_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function consultant(): BelongsTo
    {
        return $this->belongsTo(Consultant::class);
    }

    public function payableBy(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'payable_by');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function priseCharge(): BelongsTo
    {
        return $this->belongsTo(PriseEnCharge::class, 'prise_charge_id');
    }

    public function actes(): MorphToMany
    {
        return $this->morphedByMany(Acte::class, 'prestationable')
            ->withPivot(['remise', 'quantity', 'date_rdv', 'date_rdv_end', 'amount_regulate', 'b', 'k_modulateur', 'pu','day_of_week','amount_contested',
                'amount_prorate'])
            ->withTimestamps();
    }

    public function soins(): MorphToMany
    {
        return $this->morphedByMany(Soins::class, 'prestationable')
            ->withPivot(['remise', 'nbr_days', 'type_salle', 'honoraire', 'amount_regulate', 'pu','amount_contested',
                'amount_prorate'])
            ->withTimestamps();
    }

    public function consultations(): MorphToMany
    {
        return $this->morphedByMany(Consultation::class, 'prestationable')
            ->withPivot(['amount_regulate', 'date_rdv', 'remise', 'quantity', 'pu','day_of_week','amount_contested',
                'amount_prorate'])
            ->withTimestamps();
    }

    public function hospitalisations(): MorphToMany
    {
        return $this->morphedByMany(OpsTblHospitalisation::class, 'prestationable')
            ->withPivot(['amount_regulate', 'date_rdv', 'remise', 'quantity', 'pu','amount_contested',
                'amount_prorate'])
            ->withTimestamps();
    }

    public function products(): MorphToMany
    {
        return $this->morphedByMany(Product::class, 'prestationable')
            ->withPivot(['amount_regulate', 'remise', 'quantity', 'pu','amount_contested',
                'amount_prorate'])
            ->withTimestamps();
    }

    public function examens(): MorphToMany
    {
        return $this->morphedByMany(Examen::class, 'prestationable')
            ->withPivot([
                'amount_regulate',
                'remise',
                'quantity',
                'pu',
                'b',
                'prelevements',
                'status_examen',
                'is_preleve',
                'prelevement_count',
                'is_repreleve',
                'repreleve_date',
                'is_result_entered',
                'amount_contested',
                'amount_prorate'
            ])
            ->using(PrelevementsPivot::class)
            ->withTimestamps();
    }

    public function medias(): MorphOne
    {
        return $this->morphOne(Media::class, 'mediable');
    }

    public function convention(): BelongsTo
    {
        return $this->belongsTo(ConventionAssocie::class, 'convention_id');
    }

    public function appointments()
    {
        return $this->hasMany(RendezVous::class, 'prestation_id');
    }

    public function prestationables(): HasMany
    {
        return $this->hasMany(Prestationable::class, 'prestation_id');
    }

    public function results(): HasMany
    {
        return $this->hasMany(Result::class, 'prestation_id');
    }
    public function campagne()
    {
        return $this->belongsTo(Campagne::class, 'campagne_id', 'id');
    }
    public function printer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'printed_by');
    }
    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }
    public function prelevate(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prelevated_by');
    }
    public function deliverer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivered_by');
    }
    public function delivery_chanel(): BelongsTo
    {
        return $this->belongsTo(DeliveryChannel::class, 'delivery_channels_id');
    }
    public function cancellor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }
    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }
    public function adjustedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'adjusted_by');
    }
    public function recommendated_by_me(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recommendated_by_me');
    }
    public function cancelled()
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }
}
