<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class SpoonacularService
{
    protected $apiUrl = 'https://api.spoonacular.com/recipes';
    protected $apiKey;

    public function __construct()
    {
        $this->apiKey = env('SPOONACULAR_API_KEY');
    }

    public function generateRecipe(array $ingredients, array $preferences)
    {
        try {
            $response = Http::get("{$this->apiUrl}/findByIngredients", [
                'ingredients' => implode(',', $ingredients),
                'number' => 1,
                'apiKey' => $this->apiKey,
                'ranking' => 1,
                'ignorePantry' => true
            ]);

            if ($response->successful() && !empty($response->json())) {
                $recipeId = $response->json()[0]['id'];
                return $this->getRecipeDetails($recipeId);
            }

        } catch (\Exception $e) {
            \Log::error('Spoonacular Error: '.$e->getMessage());
        }

        return null;
    }

    protected function getRecipeDetails($recipeId)
    {
        $response = Http::get("{$this->apiUrl}/{$recipeId}/information", [
            'apiKey' => $this->apiKey,
            'includeNutrition' => false
        ]);

        return $response->successful() ? $response->json() : null;
    }
}