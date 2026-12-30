<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class LotProduit extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'lot_produits';

    protected $primaryKey = 'id';

    protected $fillable = [
        'numero_lot_fabricant',
        'date_peremption',
        'date_reception',
        'quantite_actuelle',
        'statut',
        'id_produit',
        'id_emplacement',
        'created_by',
        'updated_by',
        'fournisseur_id',
        'justification',
        'centre_id',
        'manufacturer_id',
        'patient_count',
        'notes'
    ];

    protected $casts = [
        'date_peremption' => 'date',
        'date_reception'  => 'date',
    ];

    protected $appends = [
        'statut_calcule',
    ];

    public function determinerStatut(): string
    {
        $quantite = trim((string) $this->quantite_actuelle);

        if ($quantite !== '' && preg_match('/^\s*0+(?:[.,]0+)?(?:\s*[a-zA-Z%]+)?\s*$/', $quantite)) {
            return 'Épuisé';
        }

        if (!$this->date_peremption) {
            return 'Disponible';
        }

        $datePeremption = Carbon::parse($this->date_peremption)->startOfDay();
        $aujourdhui = Carbon::today();

        if ($datePeremption->lt($aujourdhui)) {
            return 'Périmé';
        }

        if ($datePeremption->lte($aujourdhui->copy()->addDays(30))) {
            return 'Bientôt expiré';
        }

        return 'Disponible';
    }

    public function getStatutCalculeAttribute(): string
    {
        return $this->determinerStatut();
    }


    public function produit()
    {
        return $this->belongsTo(Product::class, 'id_produit');
    }


    public function emplacement()
    {
        return $this->belongsTo(EmplacementsProduct::class, 'id_emplacement');
    }
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
    public function fournisseur()
    {
        return $this->belongsTo(Fournisseurs::class, 'fournisseur_id');
    }
    public function centre()
    {
        return $this->belongsTo(Centre::class, 'centre_id');
    }
    /**
     * Relation avec les conditionnements du produit associé au lot.
     */
    public function productDosages()
    {
        return $this->hasManyThrough(
            ApprovisionnementConditionnement::class,
            Product::class,
            'id',
            'product_id',
            'id_produit',
            'id'
        );
    }

    public function conditionnements()
    {
        return $this->hasMany(LotProduitConditionnement::class, 'lot_produit_id');
    }
    public function manufacturer()
    {
        return $this->belongsTo(ProductManufacturer::class, 'manufacturer_id');
    }
}
