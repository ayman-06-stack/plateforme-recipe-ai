<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PredefinedRecipeIngredient extends Model
{
    protected $fillable = ['recipe_id', 'ingredient_name'];
    public function recipe() { return $this->belongsTo(PredefinedRecipe::class); }
}
