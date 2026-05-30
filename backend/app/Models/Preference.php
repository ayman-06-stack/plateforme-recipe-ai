<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Preference extends Model
{
    protected $fillable = ['user_id', 'ingredient_name', 'type'];
    public function user() { return $this->belongsTo(User::class); }
}
