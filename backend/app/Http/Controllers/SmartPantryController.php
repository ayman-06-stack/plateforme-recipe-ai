<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Services\SmartPantryService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use App\Models\GeneratedRecipe; // Assurez-vous d'ajouter cette ligne
use App\Models\FavoriteRecipe; // Assurez-vous d'ajouter cette ligne

class SmartPantryController extends Controller
{
    protected $smartPantryService;
    
    public function __construct(SmartPantryService $smartPantryService)
    {
        $this->smartPantryService = $smartPantryService;
    }
    
    /**
     * Récupérer les recettes suggérées pour l'utilisateur
     * Cette méthode est appelée par la route /api/smart-pantry/recipes
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getSuggestedRecipes(Request $request)
    {
        try {
            $limit = $request->input('limit', 5);
            $userId = Auth::id();
            
            if (!$userId) {
                Log::warning('Tentative d\'accès aux suggestions de recettes sans authentification');
                return response()->json([
                    'error' => 'Utilisateur non authentifié'
                ], 401);
            }
            
            // Journalisation pour débogage
            Log::info('Demande de suggestions de recettes', [
                'user_id' => $userId,
                'limit' => $limit
            ]);
            
            $suggestedRecipes = $this->smartPantryService->getSuggestedRecipes($userId, $limit);
            
            // Si aucune recette n'est retournée, renvoyer un tableau vide au lieu d'une erreur
            if (empty($suggestedRecipes)) {
                Log::info('Aucune recette suggérée trouvée pour l\'utilisateur', [
                    'user_id' => $userId
                ]);
                return response()->json([]);
            }
            
            // Assurez-vous que chaque recette a un champ 'match_percentage'
            foreach ($suggestedRecipes as &$recipe) {
                if (!isset($recipe['match_percentage'])) {
                    $recipe['match_percentage'] = 85; // Valeur par défaut si manquante
                }
            }
            
            // Journalisation pour débogage
            Log::info('Recettes suggérées récupérées', [
                'count' => count($suggestedRecipes)
            ]);
            
            return response()->json($suggestedRecipes);
        } catch (\Exception $e) {
            Log::error('Erreur lors de la récupération des recettes suggérées', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            // En cas d'erreur, retourner un tableau vide plutôt qu'une erreur 500
            // pour éviter de bloquer le frontend
            return response()->json([]);
        }
    }
    
    /**
     * Récupérer les suggestions d'ingrédients pour la liste de courses
     * Cette méthode est appelée par la route /api/smart-pantry/shopping/suggestions
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getSuggestedShoppingItems()
    {
        try {
            $userId = Auth::id();
            
            if (!$userId) {
                Log::warning('Tentative d\'accès aux suggestions d\'articles sans authentification');
                return response()->json([
                    'error' => 'Utilisateur non authentifié'
                ], 401);
            }
            
            // Plus de journalisation pour mieux comprendre ce qui se passe
            Log::info('Début de la demande de suggestions d\'articles', [
                'user_id' => $userId
            ]);
            
            $suggestedItems = $this->smartPantryService->getSuggestedShoppingItems($userId);
            
            // Assurer que toutes les catégories attendues par le frontend sont présentes
            $expectedCategories = ['low_stock', 'frequent_use', 'seasonal', 'recurring'];
            foreach ($expectedCategories as $category) {
                if (!isset($suggestedItems[$category])) {
                    Log::warning("Catégorie manquante: $category, ajout d'un tableau vide");
                    $suggestedItems[$category] = [];
                }
            }
            
            // Vérifier la structure des données avant de les renvoyer
            foreach ($suggestedItems as $category => $items) {
                // S'assurer que chaque catégorie est bien un tableau
                if (!is_array($items)) {
                    Log::warning("Structure incorrecte pour la catégorie: $category, correction appliquée", [
                        'original_type' => gettype($items)
                    ]);
                    $suggestedItems[$category] = [];
                    continue;
                }
                
                // Vérifier chaque élément pour s'assurer qu'il a la structure attendue
                foreach ($items as $index => $item) {
                    if (!is_array($item) || !isset($item['name'])) {
                        Log::warning("Structure incorrecte d'élément dans la catégorie: $category", [
                            'index' => $index,
                            'item' => $item
                        ]);
                        
                        // Corriger l'élément si nécessaire
                        $suggestedItems[$category][$index] = [
                            'name' => is_string($item) ? $item : 'Item inconnu',
                            'suggested_quantity' => '1',
                            'unit' => ''
                        ];
                    }
                }
            }
            
            // Journalisation finale avant renvoi de la réponse
            Log::info('Articles suggérés prêts à être renvoyés', [
                'categories' => array_keys($suggestedItems),
                'counts' => array_map('count', $suggestedItems),
                'data_sample' => array_map(function($items) {
                    return array_slice($items, 0, 1);  // Juste le premier élément par catégorie
                }, $suggestedItems)
            ]);
            
            return response()->json($suggestedItems);
        } catch (\Exception $e) {
            Log::error('Erreur lors de la récupération des articles suggérés', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            // En cas d'erreur, retourner une structure vide mais valide
            return response()->json([
                'low_stock' => [],
                'frequent_use' => [],
                'seasonal' => [],
                'recurring' => []
            ]);
        }
    }
    
    /**
     * Sauvegarder une liste de courses
     * Cette méthode est appelée par la route /api/smart-pantry/shopping-list
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function saveShoppingList(Request $request)
    {
        try {
            $userId = Auth::id();
            
            if (!$userId) {
                Log::warning('Tentative de sauvegarde d\'une liste sans authentification');
                return response()->json([
                    'error' => 'Utilisateur non authentifié'
                ], 401);
            }
            
            $items = $request->input('items', []);
            
            if (!is_array($items)) {
                Log::warning('Format de liste invalide', [
                    'type' => gettype($items)
                ]);
                return response()->json([
                    'error' => 'Format de liste invalide'
                ], 400);
            }
            
            // Journalisation pour débogage
            Log::info('Demande de sauvegarde de liste de courses', [
                'user_id' => $userId,
                'items_count' => count($items)
            ]);
            
            $result = $this->smartPantryService->saveShoppingList($userId, $items);
            
            if ($result) {
                return response()->json(['success' => true]);
            } else {
                return response()->json(['success' => false, 'message' => 'Impossible de sauvegarder la liste']);
            }
        } catch (\Exception $e) {
            Log::error('Erreur lors de la sauvegarde de la liste de courses', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Une erreur est survenue lors de la sauvegarde de la liste'
            ]);
        }
    }
    
    /**
     * Récupérer les ingrédients manquants pour des recettes sélectionnées
     * Cette méthode est appelée par la route /api/smart-pantry/missing-ingredients
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getMissingIngredients(Request $request)
    {
        try {
            $userId = Auth::id();
            
            if (!$userId) {
                return response()->json([
                    'error' => 'Utilisateur non authentifié'
                ], 401);
            }
            
            $recipeIds = $request->input('recipe_ids', []);
            
            // S'assurer que nous avons des IDs de recettes valides
            Log::info('Demande d\'ingrédients manquants reçue', [
                'user_id' => $userId,
                'recipe_ids' => $recipeIds
            ]);
            
            if (!is_array($recipeIds) || empty($recipeIds)) {
                return response()->json([
                    'error' => 'Liste de recettes invalide'
                ], 400);
            }
            
            // CORRECTION: Récupérer directement les recettes et leurs ingrédients depuis la base de données
            $missingItems = [];
            $existingItems = [];
            
            // Récupérer les recettes générées correspondant aux IDs
            $recipes = GeneratedRecipe::whereIn('id', $recipeIds)->get();
            
            if ($recipes->isEmpty()) {
                Log::warning('Aucune recette trouvée pour les IDs fournis', [
                    'recipe_ids' => $recipeIds
                ]);
                
                return response()->json([
                    'missing_items' => [],
                    'existing_items' => [],
                    'error' => 'Recettes non trouvées'
                ]);
            }
            
            foreach ($recipes as $recipe) {
                // Traiter les ingrédients en JSON
                $ingredientsJson = $recipe->all_ingredients;
                
                if (empty($ingredientsJson)) {
                    Log::warning('Recette sans ingrédients', [
                        'recipe_id' => $recipe->id,
                        'recipe_title' => $recipe->title
                    ]);
                    continue;
                }
                
                // Décoder les ingrédients depuis la chaîne JSON
                $ingredients = json_decode($ingredientsJson, true);
                
                if (!is_array($ingredients)) {
                    Log::warning('Format d\'ingrédients invalide', [
                        'recipe_id' => $recipe->id,
                        'value' => $ingredientsJson
                    ]);
                    continue;
                }
                
                foreach ($ingredients as $ingredient) {
                    if (isset($ingredient['name'])) {
                        // Créer l'élément pour la liste de courses
                        $item = [
                            'name' => $ingredient['name'],
                            'quantity' => isset($ingredient['amount']) ? (string)$ingredient['amount'] : '1',
                            'unit' => isset($ingredient['unit']) ? $ingredient['unit'] : '',
                            'recipes' => [
                                [
                                    'id' => $recipe->id,
                                    'name' => $recipe->title
                                ]
                            ]
                        ];
                        
                        // Ajouter à la liste des ingrédients manquants
                        $missingItems[] = $item;
                    }
                }
            }
            
            // Pour cet exemple, nous supposons qu'aucun ingrédient n'est déjà disponible
            // Dans une implémentation complète, vous devriez vérifier avec l'inventaire de l'utilisateur
            
            $result = [
                'missing_items' => $missingItems,
                'existing_items' => $existingItems
            ];
            
            Log::info('Ingrédients manquants traités avec succès', [
                'count' => count($missingItems)
            ]);
            
            return response()->json($result);
        } catch (\Exception $e) {
            Log::error('Erreur lors de la récupération des ingrédients manquants', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'missing_items' => [],
                'existing_items' => [],
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
 * Récupérer la liste de courses de l'utilisateur
 * Cette méthode sera appelée par la route /api/smart-pantry/shopping-list
 *
 * @return \Illuminate\Http\JsonResponse
 */
// SmartPantryController.php - Méthode getShoppingList à vérifier

/**
 * Récupérer la liste de courses de l'utilisateur
 * Cette méthode est appelée par la route /api/smart-pantry/shopping-list [GET]
 *
 * @return \Illuminate\Http\JsonResponse
 */
public function getShoppingList()
{
    try {
        $userId = Auth::id();
        
        if (!$userId) {
            Log::warning('Tentative d\'accès à la liste de courses sans authentification');
            return response()->json([
                'error' => 'Utilisateur non authentifié'
            ], 401);
        }
        
        // Journalisation pour débogage
        Log::info('Demande de récupération de liste de courses', [
            'user_id' => $userId
        ]);
        
        $shoppingList = $this->smartPantryService->getUserShoppingList($userId);
        
        // Journalisation pour débogage
        Log::info('Liste de courses récupérée', [
            'user_id' => $userId,
            'items_count' => count($shoppingList)
        ]);
        
        return response()->json($shoppingList);
        
    } catch (\Exception $e) {
        Log::error('Erreur lors de la récupération de la liste de courses', [
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString()
        ]);
        
        return response()->json([
            'error' => 'Une erreur est survenue lors de la récupération de la liste de courses'
        ], 500);
    }
}

/**
 * Mettre à jour le statut d'un élément de la liste de courses
 * Cette méthode sera appelée par la route /api/smart-pantry/shopping-list/item/{id}
 *
 * @param Request $request
 * @param int $id ID de l'élément à mettre à jour
 * @return \Illuminate\Http\JsonResponse
 */
public function updateShoppingListItem(Request $request, $id)
{
    try {
        $userId = Auth::id();
        
        if (!$userId) {
            return response()->json([
                'error' => 'Utilisateur non authentifié'
            ], 401);
        }
        
        // Valider les données
        $request->validate([
            'checked' => 'required|boolean'
        ]);
        
        $checked = $request->input('checked');
        
        // Journalisation pour débogage
        Log::info('Demande de mise à jour d\'un élément de liste de courses', [
            'user_id' => $userId,
            'item_id' => $id,
            'checked' => $checked
        ]);
        
        $result = $this->smartPantryService->updateShoppingListItemStatus($userId, $id, $checked);
        
        if ($result) {
            return response()->json(['success' => true]);
        } else {
            return response()->json([
                'success' => false,
                'message' => 'Impossible de mettre à jour l\'élément'
            ], 404);
        }
        
    } catch (\Exception $e) {
        Log::error('Erreur lors de la mise à jour d\'un élément de la liste de courses', [
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString()
        ]);
        
        return response()->json([
            'success' => false,
            'message' => 'Une erreur est survenue lors de la mise à jour de l\'élément'
        ], 500);
    }
}

/**
 * Supprimer un élément de la liste de courses
 * Cette méthode sera appelée par la route /api/smart-pantry/shopping-list/item/{id}
 *
 * @param int $id ID de l'élément à supprimer
 * @return \Illuminate\Http\JsonResponse
 */
public function deleteShoppingListItem($id)
{
    try {
        $userId = Auth::id();
        
        if (!$userId) {
            return response()->json([
                'error' => 'Utilisateur non authentifié'
            ], 401);
        }
        
        // Journalisation pour débogage
        Log::info('Demande de suppression d\'un élément de liste de courses', [
            'user_id' => $userId,
            'item_id' => $id
        ]);
        
        $result = $this->smartPantryService->deleteShoppingListItem($userId, $id);
        
        if ($result) {
            return response()->json(['success' => true]);
        } else {
            return response()->json([
                'success' => false,
                'message' => 'Impossible de supprimer l\'élément'
            ], 404);
        }
        
    } catch (\Exception $e) {
        Log::error('Erreur lors de la suppression d\'un élément de la liste de courses', [
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString()
        ]);
        
        return response()->json([
            'success' => false,
            'message' => 'Une erreur est survenue lors de la suppression de l\'élément'
        ], 500);
    }
}

}