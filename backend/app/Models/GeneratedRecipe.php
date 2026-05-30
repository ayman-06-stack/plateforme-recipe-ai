<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GeneratedRecipe extends Model
{
    protected $fillable = [
        'title', 
        'image', 
        'ready_in_minutes', 
        'servings',
        'match_score',
        'all_ingredients',
        'missing_ingredients',
        'instructions',
        'source_url'
    ];
    
    protected $casts = [
        'all_ingredients' => 'json',
        'missing_ingredients' => 'json',
        'instructions' => 'json',
        'match_score' => 'float',
        'ready_in_minutes' => 'integer',
        'servings' => 'integer'
    ];
    
    public function favorites()
    {
        return $this->hasMany(FavoriteRecipe::class, 'recipe_id');
    }
}