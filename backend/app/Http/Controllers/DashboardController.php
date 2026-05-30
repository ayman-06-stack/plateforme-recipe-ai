<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use App\Models\User;
use App\Models\Recipe;
use App\Models\Course;
use App\Models\Ingredient;
use App\Models\FavoriteRecipe;
use App\Models\GeneratedRecipe;
use Carbon\Carbon;

class DashboardController extends Controller
{
    /**
     * Récupère les données utilisateur pour le tableau de bord
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getUserProfile(Request $request)
    {
        try {
            $user = $request->user();
            
            if (!$user) {
                return response()->json([
                    'error' => 'Utilisateur non authentifié'
                ], 401);
            }
            
            // Renvoyer les informations principales de l'utilisateur
            return response()->json([
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'created_at' => $user->created_at
            ]);
            
        } catch (\Exception $e) {
            Log::error('User profile error: ' . $e->getMessage());
            return response()->json([
                'error' => 'Une erreur est survenue lors de la récupération du profil utilisateur'
            ], 500);
        }
    }
    
    /**
     * Récupère les recettes favorites de l'utilisateur
     * 
     * @return \Illuminate\Http\JsonResponse
     */
    public function getFavoriteRecipes()
    {
        try {
            $favorites = auth()->user()->favorites()
                ->with('recipe') // Charge les données de la recette associée
                ->get();
            
            return response()->json($favorites);
        } catch (\Exception $e) {
            Log::error('Favorite recipes error: ' . $e->getMessage());
            return response()->json([]);
        }
    }
    
    /**
     * Récupère les recettes récemment générées par l'utilisateur
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getRecentRecipes(Request $request)
    {
        try {
            $user = $request->user();
            
            // Récupérer les recettes générées par l'utilisateur, triées par date de création
            $recipes = $user->recipes()
                ->orderBy('created_at', 'desc')
                ->take(10) // Limiter à 10 recettes récentes
                ->get();
                
            return response()->json($recipes);
        } catch (\Exception $e) {
            Log::error('Recent recipes error: ' . $e->getMessage());
            return response()->json([]);
        }
    }
    
    /**
     * Récupère les cours recommandés pour l'utilisateur
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getRecommendedCourses(Request $request)
    {
        try {
            $user = $request->user();
            
            // Return user's courses
            $courses = Course::where('user_id', $user->id)
                ->orderBy('created_at', 'desc')
                ->take(6)
                ->get();
                
            $recommendedCourses = $courses->map(function($course) {
                $lessonCount = 0;
                
                // Check if the relationship exists
                if (method_exists($course, 'lessons')) {
                    $lessonCount = $course->lessons()->count();
                }
                
                return [
                    'id' => $course->id,
                    'title' => $course->title,
                    'description' => $course->description ?? 'No description available',
                    'difficulty' => $course->difficulty ?? 'Beginner',
                    'lessonsCount' => $lessonCount
                ];
            });
            
            return response()->json($recommendedCourses);
        } catch (\Exception $e) {
            Log::error('Recommended courses error: ' . $e->getMessage());
            return response()->json([]);
        }
    }

    /**
     * Récupère les statistiques pour le tableau de bord
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getStats(Request $request)
    {
        try {
            $user = $request->user();
            
            if (!$user) {
                return response()->json([
                    'error' => 'Utilisateur non authentifié'
                ], 401);
            }

            // Compter les ingrédients de l'utilisateur
            $ingredientsCount = 0;
            try {
                // Si vous avez une relation user->ingredients ou une table pivot user_ingredients
                if (method_exists($user, 'ingredients')) {
                    $ingredientsCount = $user->ingredients()->count();
                } else {
                    // Alternative: compter tous les ingrédients (à adapter selon votre structure)
                    $ingredientsCount = Ingredient::count();
                }
            } catch (\Exception $e) {
                Log::warning('Error counting ingredients: ' . $e->getMessage());
            }

            // Compter les recettes favorites
            $favoritesCount = 0;
            try {
                if (method_exists($user, 'favorites')) {
                    $favoritesCount = $user->favorites()->count();
                } else {
                    $favoritesCount = FavoriteRecipe::where('user_id', $user->id)->count();
                }
            } catch (\Exception $e) {
                Log::warning('Error counting favorites: ' . $e->getMessage());
            }

            // Compter les recettes générées par IA (ce mois)
            $generatedRecipesCount = 0;
            try {
                $startOfMonth = Carbon::now()->startOfMonth();
                
                if (method_exists($user, 'generatedRecipes')) {
                    $generatedRecipesCount = $user->generatedRecipes()
                        ->where('created_at', '>=', $startOfMonth)
                        ->count();
                } else if (method_exists($user, 'recipes')) {
                    // Si les recettes générées sont dans la table recipes avec un flag
                    $generatedRecipesCount = $user->recipes()
                        ->where('created_at', '>=', $startOfMonth)
                        ->where('is_generated', true)  // Adapter selon votre structure
                        ->count();
                } else {
                    // Alternative: utiliser GeneratedRecipe model
                    $generatedRecipesCount = GeneratedRecipe::where('user_id', $user->id)
                        ->where('created_at', '>=', $startOfMonth)
                        ->count();
                }
            } catch (\Exception $e) {
                Log::warning('Error counting generated recipes: ' . $e->getMessage());
            }

            // Compter les cours terminés
            $completedCoursesCount = 0;
            try {
                if (method_exists($user, 'completedCourses')) {
                    $completedCoursesCount = $user->completedCourses()->count();
                } else {
                    // Alternative: chercher dans une table pivot ou avec un status
                    $completedCoursesCount = DB::table('user_courses')
                        ->where('user_id', $user->id)
                        ->where('status', 'completed')
                        ->count();
                }
            } catch (\Exception $e) {
                Log::warning('Error counting completed courses: ' . $e->getMessage());
                // Alternative: compter les cours de l'utilisateur (à adapter)
                try {
                    $completedCoursesCount = Course::where('user_id', $user->id)->count();
                } catch (\Exception $e2) {
                    Log::warning('Error counting user courses: ' . $e2->getMessage());
                }
            }
        
            // Retourner les statistiques
            return response()->json([
                'ingredients' => $ingredientsCount,
                'favorites' => $favoritesCount,
                'generatedRecipes' => $generatedRecipesCount,
                'completedCourses' => $completedCoursesCount,
            ]);
            
        } catch (\Exception $e) {
            Log::error('Dashboard stats error: ' . $e->getMessage());
            return response()->json([
                'ingredients' => 0,
                'favorites' => 0,
                'generatedRecipes' => 0,
                'completedCourses' => 0
            ], 500);
        }
    }
}