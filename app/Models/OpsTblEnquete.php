<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class OpsTblEnquete extends Model
{
    use SoftDeletes,HasFactory;
    protected $table = 'ops_tbl_enquetes';

    protected $fillable = [
        'code',
        'libelle',
        'resultat',
        'dossier_consultation_id',
        'categories_enquetes_id',
        'is_deleted',
        'created_by',
        'updated_by',
    ];


    public function dossierConsultation ()
    {
        return $this->belongsTo(DossierConsultation::class, 'dossier_consultation_id');

    }

    public function categorieEnquete()
    {
        return $this->belongsTo(ConfigTbl_Categories_enquetes::class, 'categories_enquetes_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (!empty($model->code)) {
                return;
            }

            do {
                $code = 'EXMPSH' . str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            } while (self::where('code', $code)->exists());

            $model->code = $code;
        });
    }
}
