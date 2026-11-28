<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class OpsTblAntecedent extends Model
{
    use HasFactory, SoftDeletes;
    protected $table = 'ops_tbl_antecedents';
    protected $fillable = [
        'dossier_consultation_id',
        'client_id',
        'categorie_antecedent_id',
        'souscategorie_antecedent_id',
        'category_label',
        'sous_categorie_label',
        'description',
        'pas_d_antecedent',
        'has_familial',
        'familial_description',
        'has_personnel',
        'personnel_description',
        'is_deleted',
        'created_by',
        'updated_by',
        'code'
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function categorie(): BelongsTo
    {
        return $this->belongsTo(CategorieAntecedent::class, 'categorie_antecedent_id');
    }

    public function sousCategorie(): BelongsTo
    {
        return $this->belongsTo(ConfigTblSousCategorieAntecedent::class, 'souscategorie_antecedent_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
    public function dossierConsultation(): BelongsTo
    {
        return $this->belongsTo(DossierConsultation::class, 'dossier_consultation_id');
    }
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (!empty($model->code)) {
                return;
            }

            do {
                $code = 'ANTCD' . str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            } while (self::where('code', $code)->exists());

            $model->code = $code;
        });
    }
}
