<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use phpDocumentor\Reflection\Location;

class DossierConsultation extends Model
{
    use HasFactory,SoftDeletes;
    protected $fillable = [
        'facture_id',
        'rendez_vous_id',
        'poids',
        'tension_arterielle_bg',
        'tension_arterielle_bd',
        'taille',
        'saturation',
        'autres_parametres',
        'temperature',
        'frequence_cardiaque',
        'is_deleted',
        'created_by',
        'updated_by',
        'is_open',
        'code',
        'physical_dossier_number',
        'location_id',
        'is_have_motif_consultation',
        'is_have_antecedent',
        'is_have_examen_physique',
        'is_have_rapport_consultation',
        'is_have_enquete_systemique',
        'centre_id',

    ];
    protected $appends = ['logo'];

   public  function facture()
   {
       return $this->belongsTo(Facture::class, 'facture_id');
   }
   public  function rendezVous()
   {
       return $this->belongsTo(RendezVous::class, 'rendez_vous_id');
   }
    public function motifsConsultation()
    {
        return $this->hasMany(OpsTbl_Motif_consultation::class, 'dossier_consultation_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function medias(): MorphMany
    {
        return $this->morphMany(Media::class, 'mediable');
    }
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (!empty($model->code)) {
                return;
            }

            do {
                $code = 'DOSSIER' . str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            } while (self::where('code', $code)->exists());

            $model->code = $code;
        });
    }
    protected function logo(): Attribute
    {
        return Attribute::make(
            get: function($value, array $attributes) {
                $media = $this->medias()->where('name', 'logo')->first();
                if ($media) {
                    return Storage::disk($media->disk)->url($media->path .'/'. $media->filename);
                }
            },
        );
    }

    public function emplacement():BelongsTo
    {
       return $this->belongsTo(DossierLocation::class, 'location_id');
    }
}
