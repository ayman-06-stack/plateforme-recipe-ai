<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PredefinedRecipe extends Model
{
    protected $fillable = ['title', 'description', 'instructions', 'category'];
    public function ingredients() { return $this->hasMany(PredefinedRecipeIngredient::class); }
}
