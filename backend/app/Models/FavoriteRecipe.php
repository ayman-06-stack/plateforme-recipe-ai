<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FavoriteRecipe extends Model
{
    protected $fillable = ['user_id', 'user_id','recipe_id'];
    public function user() { return $this->belongsTo(User::class); }
    public function recipe() { return $this->belongsTo(GeneratedRecipe::class); }
   
    public function favorites()
{
    return $this->hasMany(Favorite::class);
}

/**
 * Obtenir les recettes en favoris de l'utilisateur.
 */

 public function generatedRecipe()
{
    return $this->belongsTo(GeneratedRecipe::class, 'recipe_id');
}


public function favoriteRecipes()
{
    return $this->belongsToMany(Recipe::class, 'favorites', 'user_id', 'recipe_id')
                ->withTimestamps();
}

public function predefinedRecipe()
    {
        return $this->belongsTo(Recipe::class, 'recipe_id');
    }

}
