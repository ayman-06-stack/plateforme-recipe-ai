<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use App\Models\Preference;
use App\Models\AvailableIngredient;
use App\Models\GeneratedRecipe;
use App\Models\FavoriteRecipe;
use App\Models\Recipe;
use App\Models\Course;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Les préférences alimentaires de l'utilisateur
     */
    public function preferences() { 
        return $this->hasMany(Preference::class); 
    }

    /**
     * Les ingrédients disponibles de l'utilisateur
     */
    public function ingredients() { 
        return $this->hasMany(AvailableIngredient::class); 
    }

    /**
     * Les recettes générées par l'utilisateur
     */
    public function recipes() { 
        return $this->hasMany(GeneratedRecipe::class); 
    }

    /**
     * Les recettes favorites de l'utilisateur (relation avec FavoriteRecipe)
     */
    public function favorites() { 
        return $this->hasMany(FavoriteRecipe::class);
    }

    /**
     * Les cours complétés par l'utilisateur
     */
    public function completedCourses() {
        return $this->belongsToMany(Course::class, 'course_user')
                    ->withPivot('completed')
                    ->wherePivot('completed', true);
    }

    /**
     * Toutes les recettes en favoris (relation many-to-many)
     * Cette méthode est une alternative à favorites() qui utilise une relation many-to-many
     */
    public function favoriteRecipes()
    {
        return $this->belongsToMany(Recipe::class, 'favorite_recipes', 'user_id', 'recipe_id')
                    ->withTimestamps();
    }
}