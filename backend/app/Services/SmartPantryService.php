<?php

namespace App\Services;

use App\Models\Recipe;
use App\Models\FavoriteRecipe;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SmartPantryService
{
    /**
     * Récupère les recettes suggérées pour l'utilisateur
     *
     * @param int $userId
     * @param int $limit
     * @return array
     */
    public function getSuggestedRecipes($userId, $limit = 5)
{
    try {
        // Vérifier si l'utilisateur a des recettes favorites
        $hasFavorites = DB::table('favorite_recipes')
            ->where('user_id', $userId)
            ->exists();
            
        // Si l'utilisateur n'a pas de favoris, retourner un tableau vide
        if (!$hasFavorites) {
            Log::info('Aucune recette favorite trouvée pour l\'utilisateur', [
                'user_id' => $userId
            ]);
            return [];
        }
        
        // Récupérer les recettes favoris qui ne sont pas déjà sélectionnées
        $recipes = DB::table('generated_recipes')
            ->join('favorite_recipes', 'generated_recipes.id', '=', 'favorite_recipes.recipe_id')
            ->where('favorite_recipes.user_id', $userId)
            ->select('generated_recipes.id', 'generated_recipes.title', 'generated_recipes.all_ingredients')
            ->limit($limit)
            ->get();

        $formattedRecipes = [];
        foreach ($recipes as $recipe) {
            // Calculer un pourcentage de correspondance fictif (à améliorer selon vos besoins)
            $matchPercentage = rand(75, 95);
            
            // Extraire le nombre d'ingrédients de la recette
            $ingredients = json_decode($recipe->all_ingredients, true);
            $ingredientCount = is_array($ingredients) ? count($ingredients) : 0;
            
            $formattedRecipes[] = [
                'id' => $recipe->id,
                'title' => $recipe->title,
                'match_percentage' => $matchPercentage,
                'ingredients' => $ingredients,
                'ingredients_count' => $ingredientCount
            ];
        }
        
        return $formattedRecipes;
    } catch (\Exception $e) {
        Log::error('Erreur lors de la récupération des recettes suggérées', [
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString()
        ]);
        return [];
    }
}
    
    /**
     * Récupère les suggestions d'ingrédients pour la liste de courses
     *
     * @param int $userId
     * @return array
     */
    public function getSuggestedShoppingItems($userId)
    {
        // Exemple de suggestions (à compléter avec des données réelles)
        return [
            'low_stock' => [
                ['name' => 'Lait', 'suggested_quantity' => '1', 'unit' => 'L'],
                ['name' => 'Œufs', 'suggested_quantity' => '6', 'unit' => '']
            ],
            'frequent_use' => [
                ['name' => 'Pain', 'suggested_quantity' => '1', 'unit' => ''],
                ['name' => 'Fromage', 'suggested_quantity' => '200', 'unit' => 'g']
            ],
            'seasonal' => [
                ['name' => 'Fraises', 'suggested_quantity' => '500', 'unit' => 'g'],
                ['name' => 'Asperges', 'suggested_quantity' => '1', 'unit' => 'botte']
            ],
            'recurring' => [
                ['name' => 'Café', 'suggested_quantity' => '250', 'unit' => 'g'],
                ['name' => 'Sel', 'suggested_quantity' => '1', 'unit' => 'kg']
            ]
        ];
    }

    /**
     * Sauvegarde une liste de courses
     *
     * @param int $userId
     * @param array $items
     * @return bool
     */

    public function saveShoppingList($userId, $items)
    {
        try {
            // Supprimer l'ancienne liste si elle existe
            DB::table('shopping_lists')->where('user_id', $userId)->delete();
            
            // Insérer les nouveaux éléments
            foreach ($items as $item) {
                DB::table('shopping_lists')->insert([
                    'user_id' => $userId,
                    'name' => $item['name'],
                    'quantity' => $item['quantity'] ?? '1',
                    'unit' => $item['unit'] ?? '',
                    'checked' => $item['checked'] ?? false,
                    'created_at' => now(),
                    'updated_at' => now()
                ]);
            }
            
            return true;
        } catch (\Exception $e) {
            Log::error('Erreur lors de la sauvegarde de la liste de courses', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return false;
        }
    }

    /**
     * Génère la liste des ingrédients manquants pour des recettes sélectionnées
     *
     * @param int $userId
     * @param array $recipeIds
     * @return array
     */
    /**
 * Génère la liste des ingrédients manquants pour des recettes sélectionnées
 *
 * @param int $userId
 * @param array $recipeIds
 * @return array
 */
public function generateMissingIngredients($userId, $recipeIds)
{
    Log::info('Début de generateMissingIngredients', [
        'user_id' => $userId,
        'recipe_ids' => $recipeIds
    ]);
    
    // Vérifier que les IDs de recettes sont valides
    if (empty($recipeIds) || !is_array($recipeIds)) {
        Log::warning('IDs de recettes invalides');
        return [
            'missing_items' => [],
            'existing_items' => []
        ];
    }
    
    try {
        // 1. Récupérer les ingrédients de toutes les recettes sélectionnées
        $recipeIngredients = $this->getIngredientsFromGeneratedRecipes($recipeIds);
        Log::info('Ingrédients récupérés', ['count' => count($recipeIngredients)]);
        
        // Si aucun ingrédient trouvé, retourner des tableaux vides
        if (empty($recipeIngredients)) {
            return [
                'missing_items' => [],
                'existing_items' => []
            ];
        }
        
        // 2. Récupérer l'inventaire actuel de l'utilisateur
        $userInventory = $this->getUserInventory($userId);
        
        // 3. Comparer les ingrédients nécessaires avec l'inventaire
        $missingItems = [];
        $existingItems = [];
        
        foreach ($recipeIngredients as $ingredient) {
            // Vérifier que l'ingrédient a un nom
            if (!isset($ingredient['name']) || empty($ingredient['name'])) {
                continue;
            }
            
            $ingredientName = $ingredient['name'];
            $ingredientQuantity = $ingredient['quantity'] ?? $ingredient['amount'] ?? 1;
            $ingredientUnit = $ingredient['unit'] ?? '';
            
            // Vérifier si l'ingrédient est dans l'inventaire
            $inventoryItem = $this->findInventoryItem($userInventory, $ingredientName);
            
            if ($inventoryItem) {
                // Convertir l'objet en tableau si nécessaire
                if (is_object($inventoryItem)) {
                    $inventoryItem = (array) $inventoryItem;
                }
                
                $existingItems[] = [
                    'name' => $ingredientName,
                    'available' => $inventoryItem['quantity'] ?? 0,
                    'unit' => $inventoryItem['unit'] ?? '',
                    'recipes' => $ingredient['recipes'] ?? []
                ];
            } else {
                // S'assurer que chaque propriété est définie
                $missingItems[] = [
                    'name' => $ingredientName,
                    'quantity' => (string) $ingredientQuantity, // Convertir en string pour le frontend
                    'unit' => $ingredientUnit,
                    'checked' => false, // Pour les listes de courses
                    'recipes' => $ingredient['recipes'] ?? []
                ];
            }
        }
        
        Log::info('Analyse terminée', [
            'missing_count' => count($missingItems),
            'existing_count' => count($existingItems)
        ]);
        
        // Retourner les résultats
        return [
            'missing_items' => array_values($missingItems), // Utiliser array_values pour garantir un tableau indexé
            'existing_items' => array_values($existingItems)
        ];
    } catch (\Exception $e) {
        Log::error('Erreur dans generateMissingIngredients', [
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString()
        ]);
        
        return [
            'missing_items' => [],
            'existing_items' => [],
            'error' => $e->getMessage()
        ];
    }
}
    
    /**
     * Récupère les ingrédients depuis la table generated_recipes
     * en utilisant le format JSON stocké dans all_ingredients
     * 
     * @param array $recipeIds
     * @return array
     */
    private function getIngredientsFromGeneratedRecipes($recipeIds)
    {
        try {
            // Récupérer les recettes avec leurs ingrédients
            $recipes = DB::table('generated_recipes')
                ->whereIn('id', $recipeIds)
                ->select('id', 'title', 'all_ingredients')
                ->get();
            
            if ($recipes->isEmpty()) {
                Log::warning('SmartPantryService - Aucune recette trouvée', [
                    'recipe_ids' => $recipeIds
                ]);
                return [];
            }
            
            $formattedIngredients = [];
            
            foreach ($recipes as $recipe) {
                // Décoder les ingrédients JSON
                $ingredients = json_decode($recipe->all_ingredients, true);
                
                if (!is_array($ingredients)) {
                    Log::warning('SmartPantryService - Format d\'ingrédients invalide pour la recette', [
                        'recipe_id' => $recipe->id,
                        'all_ingredients' => $recipe->all_ingredients
                    ]);
                    continue;
                }
                
                foreach ($ingredients as $ingredient) {
                    // Vérifier si l'ingrédient a un nom
                    if (!isset($ingredient['name']) || empty($ingredient['name'])) {
                        continue;
                    }
                    
                    $found = false;
                    
                    // Chercher si l'ingrédient existe déjà dans notre liste
                    foreach ($formattedIngredients as &$formattedIngredient) {
                        if (strtolower($formattedIngredient['name']) === strtolower($ingredient['name'])) {
                            // Vérifier si la recette est déjà référencée
                            $recipeExists = false;
                            foreach ($formattedIngredient['recipes'] as $recipeRef) {
                                if ($recipeRef['id'] == $recipe->id) {
                                    $recipeExists = true;
                                    break;
                                }
                            }
                            
                            // Ajouter la recette si elle n'est pas déjà référencée
                            if (!$recipeExists) {
                                $formattedIngredient['recipes'][] = [
                                    'id' => $recipe->id,
                                    'name' => $recipe->title
                                ];
                            }
                            
                            // Additionner les quantités si nécessaire
                            if (isset($ingredient['amount']) && isset($formattedIngredient['amount'])) {
                                // Seulement si les unités sont les mêmes
                                if ($ingredient['unit'] == $formattedIngredient['unit']) {
                                    $formattedIngredient['amount'] += $ingredient['amount'];
                                    $formattedIngredient['quantity'] = $formattedIngredient['amount'];
                                }
                            }
                            
                            $found = true;
                            break;
                        }
                    }
                    
                    // Si l'ingrédient n'existe pas encore, l'ajouter
                    if (!$found) {
                        $formattedIngredients[] = [
                            'name' => $ingredient['name'],
                            'amount' => $ingredient['amount'] ?? 1,
                            'quantity' => $ingredient['amount'] ?? 1,
                            'unit' => $ingredient['unit'] ?? '',
                            'recipes' => [[
                                'id' => $recipe->id,
                                'name' => $recipe->title
                            ]]
                        ];
                    }
                }
            }
            
            return $formattedIngredients;
            
        } catch (\Exception $e) {
            Log::error('SmartPantryService - Erreur lors de la récupération des ingrédients', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            // En cas d'erreur, retourner une liste vide
            return [];
        }
    }
    
    /**
     * Récupère l'inventaire de l'utilisateur
     * 
     * @param int $userId
     * @return array
     */
   private function getUserInventory($userId)
{
    try {
        // Modification: utiliser 'name' au lieu de 'ingredient_name'
        $inventory = DB::table('available_ingredients')
            ->where('user_id', $userId)
            ->select('name', 'quantity', 'unit')
            ->get();
                
        // Si l'inventaire est vide, renvoyer un tableau vide
        if ($inventory->isEmpty()) {
            return [];
        }
        
        return $inventory->toArray();
        
    } catch (\Exception $e) {
        Log::error('SmartPantryService - Erreur lors de la récupération de l\'inventaire', [
            'error' => $e->getMessage()
        ]);
        
        // En cas d'erreur, retourner une liste vide
        return [];
    }
}
    
    /**
     * Recherche un ingrédient dans l'inventaire
     * 
     * @param array $inventory
     * @param string $ingredientName
     * @return array|null
     */
    private function findInventoryItem($inventory, $ingredientName)
    {
        foreach ($inventory as $item) {
            // Recherche simple par nom d'ingrédient
            if (strtolower($item->name ?? $item['name'] ?? '') === strtolower($ingredientName)) {
                return $item;
            }
        }
        
        return null;
    }

    /**
 * Récupère la liste de courses d'un utilisateur
 *
 * @param int $userId
 * @return array
 */
public function getUserShoppingList($userId)
{
    try {
        // Récupérer les éléments de la liste de courses de l'utilisateur
        $items = DB::table('shopping_lists')
            ->where('user_id', $userId)
            ->select('id', 'name', 'quantity', 'unit', 'checked')
            ->orderBy('created_at', 'desc')
            ->get();
        
        if ($items->isEmpty()) {
            return [];
        }
        
        // Transformer les objets en tableaux pour faciliter la manipulation côté frontend
        $formattedItems = [];
        foreach ($items as $item) {
            $formattedItems[] = [
                'id' => $item->id,
                'name' => $item->name,
                'quantity' => $item->quantity,
                'unit' => $item->unit,
                'checked' => (bool) $item->checked
            ];
        }
        
        return $formattedItems;
    } catch (\Exception $e) {
        Log::error('Erreur lors de la récupération de la liste de courses', [
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString()
        ]);
        return [];
    }
}

/**
 * Met à jour le statut d'un élément de la liste de courses
 *
 * @param int $userId
 * @param int $itemId
 * @param bool $checked
 * @return bool
 */
public function updateShoppingListItemStatus($userId, $itemId, $checked)
{
    try {
        // Mettre à jour le statut de l'élément
        $updated = DB::table('shopping_lists')
            ->where('user_id', $userId)
            ->where('id', $itemId)
            ->update([
                'checked' => $checked,
                'updated_at' => now()
            ]);
        
        return $updated > 0;
    } catch (\Exception $e) {
        Log::error('Erreur lors de la mise à jour du statut d\'un élément de la liste de courses', [
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString(),
            'user_id' => $userId,
            'item_id' => $itemId
        ]);
        return false;
    }
}

/**
 * Supprime un élément de la liste de courses
 *
 * @param int $userId
 * @param int $itemId
 * @return bool
 */
public function deleteShoppingListItem($userId, $itemId)
{
    try {
        // Supprimer l'élément
        $deleted = DB::table('shopping_lists')
            ->where('user_id', $userId)
            ->where('id', $itemId)
            ->delete();
        
        return $deleted > 0;
    } catch (\Exception $e) {
        Log::error('Erreur lors de la suppression d\'un élément de la liste de courses', [
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString(),
            'user_id' => $userId,
            'item_id' => $itemId
        ]);
        return false;
    }
}

}