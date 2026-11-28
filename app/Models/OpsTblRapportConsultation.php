<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class OpsTblRapportConsultation extends Model
{
    use HasFactory, SoftDeletes;
    protected $fillable = [
        'code',
        'resume',
        'conclusion',
        'recommandations',
        'dossier_consultation_id',
        'created_by',
        'updated_by',
        'can_add_examens',
        'can_add_actes',
        'can_add_diagnostic',
        'can_add_ordonnance',
        'can_add_certificat_medical',
        'can_add_mise_en_observation',
        'can_add_referre_medical',
    ];

    public function dossierConsultation()
    {
        return $this->belongsTo(DossierConsultation::class, 'dossier_consultation_id');

    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
    public function misesEnObservation()
    {
        return $this->hasMany(OpsTblMiseEnObservationHospitalisation::class, 'rapport_consultation_id');
    }
    public function ordonnance()
    {
        return $this->hasOne(Ordonnance::class, 'rapport_consultations_id', 'id');
    }
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (!empty($model->code)) {
                return;
            }

            do {
                $code = 'REPORTS' . str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            } while (self::where('code', $code)->exists());

            $model->code = $code;
        });
    }
}
