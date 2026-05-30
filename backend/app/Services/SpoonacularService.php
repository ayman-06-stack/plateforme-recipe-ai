<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;

class SpoonacularService
{
    protected $baseUrl = 'https://api.spoonacular.com';
    protected $apiKey;
    protected $translationService;


    // public function __construct()
    // {
    //     $this->apiKey = env('SPOONACULAR_API_KEY');
    //     if (!$this->apiKey) {
    //         throw new \RuntimeException('Clé API Spoonacular non configurée');
    //     }
    // }

    public function __construct(TranslationService $translationService)
    {
        $this->apiKey = env('SPOONACULAR_API_KEY');
        if (!$this->apiKey) {
            throw new \RuntimeException('Clé API Spoonacular non configurée');
        }
        $this->translationService = $translationService;
    }

    public function generateRecipe(array $ingredients, array $preferences = [], $offset = null, $language = 'en')
    {
        try {
            $offset = $offset ?? rand(0, 50);
            
            $searchResponse = Http::retry(3, 500)
                ->get("{$this->baseUrl}/recipes/findByIngredients", [
                    'apiKey' => $this->apiKey,
                    'ingredients' => implode(',', $ingredients),
                    'number' => 10,
                    'ranking' => 1,
                    'ignorePantry' => true
                ]);

            if (!$searchResponse->successful() || empty($searchResponse->json())) {
                \Log::warning('Aucune recette trouvée', [
                    'ingredients' => $ingredients,
                    'response' => $searchResponse->body()
                ]);
                return null;
            }

            $results = $searchResponse->json();
            $randomIndex = array_rand($results);
            $selectedRecipe = $results[$randomIndex];
            $recipeId = $selectedRecipe['id'];

            $detailsResponse = Http::retry(3, 500)
                ->get("{$this->baseUrl}/recipes/{$recipeId}/information", [
                    'apiKey' => $this->apiKey,
                    'includeNutrition' => false
                ]);

            $recipeData = $this->formatRecipe($selectedRecipe, $detailsResponse->json());
            
            // Traduire la recette uniquement si la langue demandée est différente de l'anglais
            return $language !== 'en' 
                ? $this->translateRecipe($recipeData, $language) 
                : $recipeData;
        } catch (\Exception $e) {
            \Log::error('Erreur API', ['message' => $e->getMessage()]);
            return null;
        }
    }

    protected function translateRecipe(array $recipeData, string $language): array
    {
        // Traduire les champs textuels
        $translated = $this->translationService->translateArray($recipeData, $language);
        
        return $translated;
    }

    protected function formatRecipe(array $searchData, array $detailsData)
    {
        $usedIngredients = array_column($searchData['usedIngredients'] ?? [], 'name');
        $missedIngredients = array_column($searchData['missedIngredients'] ?? [], 'name');
        
        // S'assurer que les instructions sont bien formatées
        $steps = [];
        if (!empty($detailsData['analyzedInstructions'])) {
            foreach ($detailsData['analyzedInstructions'] as $instruction) {
                if (!empty($instruction['steps'])) {
                    $steps = $instruction['steps'];
                    break;
                }
            }
        }
        
        // Si aucune instruction détaillée n'est disponible, utiliser la description
        if (empty($steps) && !empty($detailsData['instructions'])) {
            $steps = [['step' => $detailsData['instructions']]];
        }

        return [
            'title' => $detailsData['title'] ?? $searchData['title'] ?? 'Recette sans nom',
            'image' => $detailsData['image'] ?? $searchData['image'] ?? null,
            'ready_in_minutes' => $detailsData['readyInMinutes'] ?? null,
            'servings' => $detailsData['servings'] ?? null,
            'instructions' => $steps ?: [
                ['step' => 'Mélanger tous les ingrédients et cuire selon vos préférences']
            ],
            'used_ingredients' => $usedIngredients,
            'missing_ingredients' => $missedIngredients,
            'all_ingredients' => $this->extractIngredients($detailsData),
            'match_score' => $this->calculateMatchScore($usedIngredients, $missedIngredients),
            'is_fallback' => false,
            'source_url' => $detailsData['sourceUrl'] ?? null,
            'recipe_id' => $detailsData['id'] ?? $searchData['id'] ?? null
        ];
    }

    protected function extractIngredients(array $recipeData)
    {
        if (empty($recipeData['extendedIngredients'])) {
            return [];
        }

        return array_map(function($ingredient) {
            return [
                'name' => $ingredient['name'] ?? '',
                'amount' => $ingredient['amount'] ?? 0,
                'unit' => $ingredient['unit'] ?? '',
                'original' => $ingredient['original'] ?? ''
            ];
        }, $recipeData['extendedIngredients']);
    }

    protected function calculateMatchScore(array $used, array $missed)
    {
        $total = count($used) + count($missed);
        return $total > 0 ? round((count($used) / $total) * 100) : 0;
    }
}