<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Typeconsultation extends Model
{
    use HasFactory,SoftDeletes;
    protected $fillable = [
        'name',
        'order',
        'created_by',
        'updated_by',
        'is_active'
    ];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
    public function consultations(): HasMany
    {
        return $this->hasMany(Consultation::class, 'typeconsultation_id');
    }
}
