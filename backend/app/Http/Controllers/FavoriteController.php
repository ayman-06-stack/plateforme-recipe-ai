<?php

namespace App\Http\Controllers;

use App\Models\FavoriteRecipe;
use App\Models\GeneratedRecipe;
use Illuminate\Http\Request;

class FavoriteController extends Controller
{
    /**
     * Affiche la liste des recettes favorites de l'utilisateur.
     */
    public function index()
    {
        $favorites = auth()->user()->favorites()
            ->with('recipe') // Charge les données de la recette associée
            ->get();
        
        return response()->json($favorites);
    }
    /**
     * Ajoute une recette aux favoris.
     */
    public function store(Request $request)
    {
        // Validation des données reçues
        $data = $request->validate([
            'recipe_id' => 'required|exists:generated_recipes,id',
        ]);
    
        // Vérifier si la recette n'est pas déjà dans les favoris
        $existingFavorite = auth()->user()->favorites()
            ->where('recipe_id', $data['recipe_id'])
            ->first();
            
        if ($existingFavorite) {
            return response()->json(['message' => 'Cette recette est déjà dans vos favoris'], 200);
        }
    
        // Ajouter la recette aux favoris
        $favorite = auth()->user()->favorites()->create([
            'recipe_id' => $data['recipe_id'],
        ]);
    
        return response()->json(['message' => 'Recette ajoutée aux favoris', 'favorite' => $favorite], 201);
    }
    
    /**
     * Supprime une recette des favoris.
     */
    public function destroy($id)
    {
        // Vérifier que le favori appartient bien à l'utilisateur connecté
        $favorite = auth()->user()->favorites()->where('id', $id)->first();
        
        if (!$favorite) {
            return response()->json(['message' => 'Favori non trouvé'], 404);
        }
        
        $favorite->delete();
        
        return response()->json(['message' => 'Recette retirée des favoris']);
    }
}