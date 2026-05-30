<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Recipe extends Model
{
    protected $fillable = [
        'title',
        'user_id',
        'category',
        'ready_in_minutes',
        'duration',
        'instructions',
        'is_public'
    ];
    
    public function user()
    {
        return $this->belongsTo(User::class);
    }
    
    public function ingredients()
    {
        return $this->hasMany(RecipeIngredient::class);
    }
    
    // public function favorites()
    // {
    //     return $this->hasMany(Favorite::class);
    // }
    
    // Users who favorited this recipe
    public function favoritedBy()
    {
        return $this->belongsToMany(User::class, 'favorites', 'recipe_id', 'user_id');
    }

    public function getDisplayDurationAttribute()
{
    return $this->duration ?? $this->preparation_time ?? $this->ready_in_minutes ?? null;
}

    public function favorites()
{
    return $this->hasMany(FavoriteRecipe::class);
}



}