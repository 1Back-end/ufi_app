<?php

namespace App\Models;

use App\Enums\SessionCaisseStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class SessionCaisse extends Model
{
    use HasFactory, SoftDeletes;


    protected $table = 'session_caisse';
    protected $fillable = [
        'user_id',
        'caisse_id',
        'created_by',
        'updated_by',
        'centre_id',
        'ouverture_ts',
        'fermeture_ts',
        'fonds_ouverture',
        'fonds_fermeture',
        'fonds_fermeture_exactly',
        'fonds_en_pause',
        'solde',
        'etat',
        'pause_ts',
        'current_sold',
        'sold_without_small_change',
        'amount_account',
    ];

    protected $casts = [
        'etat' => SessionCaisseStatus::class,
        'ouverture_ts' => 'datetime',
        'fermeture_ts' => 'datetime',
        'pause_ts' => 'datetime',
    ];
    public function utilisateur()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
    public function caisse()
    {
        return $this->belongsTo(Caisse::class, 'caisse_id');
    }
    public function centre()
    {
        return $this->belongsTo(Centre::class, 'centre_id');
    }
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
    public function updator()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
