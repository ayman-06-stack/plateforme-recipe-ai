<?php

namespace App\Http\Controllers;

use App\Models\GeneratedRecipe;
use App\Services\SpoonacularService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use App\Services\TranslationService;

class RecipeController extends Controller
{
    protected $spoonacularService;
    protected $translationService;

    public function __construct(
        SpoonacularService $spoonacularService, 
        TranslationService $translationService
    )
    {
        $this->spoonacularService = $spoonacularService;
        $this->translationService = $translationService;
    }

    public function getSupportedLanguages()
    {
        return response()->json(
            $this->translationService->getSupportedLanguages()
        );
    }

    public function getRecent(Request $request)
    {
        $user = $request->user();
        $recipes = Recipe::where('user_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->take(5)
            ->get();
        
        return response()->json($recipes);
    }

    public function generateAI(Request $request)
    {
        // Validation des données en premier
        $validator = Validator::make($request->all(), [
            'ingredients' => 'required|array|min:1',
            'preferences' => 'nullable|array',
            'language' => 'nullable|string|in:en,fr,es,de,it',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation échouée',
                'errors' => $validator->errors()
            ], 422);
        }

        // Récupération des ingrédients et préférences
        $ingredients = $request->input('ingredients', []);
        $preferences = $request->input('preferences', []);
        $language = $request->input('language', 'en');
        
        // Utilisation d'un paramètre de seed pour assurer des résultats différents
        $randomSeed = $request->input('seed', time());
        
        // Génération de la recette avec une seed aléatoire pour varier les résultats
        $recipeData = $this->spoonacularService->generateRecipe(
            $ingredients, 
            $preferences, 
            $randomSeed % 100, 
            $language
        );

        if (!$recipeData) {
            return response()->json([
                'message' => 'Aucune recette trouvée avec les ingrédients spécifiés. Essayez d\'ajouter plus d\'ingrédients ou de modifier vos restrictions.'
            ], 404);
        }
        
        // Sauvegarder la recette dans la base de données
        // Nous nous assurons ici que la langue est correctement enregistrée
        $recipe = GeneratedRecipe::create([
            'title' => $recipeData['title'],
            'image' => $recipeData['image'] ?? null,
            'ready_in_minutes' => $recipeData['ready_in_minutes'] ?? null,
            'servings' => $recipeData['servings'] ?? null,
            'match_score' => $recipeData['match_score'] ?? null,
            'all_ingredients' => json_encode($recipeData['all_ingredients'] ?? []),
            'missing_ingredients' => json_encode($recipeData['missing_ingredients'] ?? []),
            'instructions' => json_encode($recipeData['instructions'] ?? []),
            'source_url' => $recipeData['source_url'] ?? null,
            'language' => $language // Assurez-vous que cette valeur est correcte
        ]);
        
        // Ajouter l'ID de la recette aux données retournées
        $recipeData['id'] = $recipe->id;
        // Ajoutons également la langue pour assurer la cohérence
        $recipeData['language'] = $language;

        return response()->json($recipeData);
    }
    
    public function regenerateRecipe(Request $request)
    {
        // Validation des données en premier
        $validator = Validator::make($request->all(), [
            'ingredients' => 'required|array|min:1',
            'preferences' => 'nullable|array',
            'language' => 'nullable|string|in:en,fr,es,de,it',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation échouée',
                'errors' => $validator->errors()
            ], 422);
        }

        $ingredients = $request->input('ingredients', []);
        $preferences = $request->input('preferences', []);
        $language = $request->input('language', 'en');
        
        // Utiliser un timestamp pour assurer des résultats différents à chaque appel
        $offset = rand(0, 100);
        
        $recipeData = $this->spoonacularService->generateRecipe(
            $ingredients, 
            $preferences, 
            $offset, 
            $language
        );

        if (!$recipeData) {
            return response()->json([
                'message' => 'Aucune recette trouvée avec les ingrédients spécifiés. Essayez d\'ajouter plus d\'ingrédients ou de modifier vos restrictions.'
            ], 404);
        }
        
        // Sauvegarder la recette dans la base de données
        // Nous nous assurons ici que la langue est correctement enregistrée
        $recipe = GeneratedRecipe::create([
            'title' => $recipeData['title'],
            'image' => $recipeData['image'] ?? null,
            'ready_in_minutes' => $recipeData['ready_in_minutes'] ?? null,
            'servings' => $recipeData['servings'] ?? null,
            'match_score' => $recipeData['match_score'] ?? null,
            'all_ingredients' => json_encode($recipeData['all_ingredients'] ?? []),
            'missing_ingredients' => json_encode($recipeData['missing_ingredients'] ?? []),
            'instructions' => json_encode($recipeData['instructions'] ?? []),
            'source_url' => $recipeData['source_url'] ?? null,
            'language' => $language // Assurez-vous que cette valeur est correcte
        ]);
        
        // Ajouter l'ID de la recette aux données retournées
        $recipeData['id'] = $recipe->id;
        // Ajoutons également la langue pour assurer la cohérence
        $recipeData['language'] = $language;

        return response()->json($recipeData);
    }
}