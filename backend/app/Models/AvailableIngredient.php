<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AvailableIngredient extends Model
{
    protected $fillable = [
        'user_id', 
        'name', 
        'quantity', 
        'unit', 
        'expiration_date'
    ];

    protected $casts = [
        'quantity' => 'float',
        'expiration_date' => 'date',
    ];

    public function user() 
    { 
        return $this->belongsTo(User::class); 
    }
}