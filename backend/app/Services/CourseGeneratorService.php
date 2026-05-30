<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseLesson;
use App\Models\CourseIngredient;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;

class CourseGeneratorService
{
    protected $apiKey;
    protected $baseUrl;
    protected $cacheTimeout;

    public function __construct()
    {
        $this->apiKey = env('GOOGLE_AI_API_KEY');
        $this->baseUrl = 'https://generativelanguage.googleapis.com/v1beta';
        $this->cacheTimeout = 60; // Cache expiration en minutes
        
        if (!$this->apiKey) {
            throw new \RuntimeException('Clé API Google AI non configurée');
        }
    }

    protected function formatRecipe(array $searchData, array $detailsData)
{
    $usedIngredients = array_column($searchData['usedIngredients'] ?? [], 'name');
    $missedIngredients = array_column($searchData['missedIngredients'] ?? [], 'name');
    
    // Traduire les ingrédients
    $usedIngredients = array_map([$this, 'translateText'], $usedIngredients);
    $missedIngredients = array_map([$this, 'translateText'], $missedIngredients);
    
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
    
    // Traduire chaque étape
    $translatedSteps = [];
    foreach ($steps as $step) {
        $translatedSteps[] = [
            'step' => $this->translateText($step['step'])
        ];
    }
    
    // Si aucune instruction détaillée n'est disponible, utiliser la description
    if (empty($translatedSteps) && !empty($detailsData['instructions'])) {
        $translatedSteps = [['step' => $this->translateText($detailsData['instructions'])]];
    }

    return [
        'title' => $this->translateText($detailsData['title'] ?? $searchData['title'] ?? 'Recette sans nom'),
        'image' => $detailsData['image'] ?? $searchData['image'] ?? null,
        'ready_in_minutes' => $detailsData['readyInMinutes'] ?? null,
        'servings' => $detailsData['servings'] ?? null,
        'instructions' => $translatedSteps ?: [
            ['step' => $this->translateText('Mix all ingredients and cook according to your preferences')]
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
            'name' => $this->translateText($ingredient['name'] ?? ''),
            'amount' => $ingredient['amount'] ?? 0,
            'unit' => $this->translateText($ingredient['unit'] ?? ''),
            'original' => $this->translateText($ingredient['original'] ?? '')
        ];
    }, $recipeData['extendedIngredients']);
}


    protected function translateText(string $text, string $targetLanguage = 'fr'): string
{
    try {
        // Vérifiez si la traduction est déjà en cache
        $cacheKey = 'translation_' . md5($text . $targetLanguage);
        if (Cache::has($cacheKey)) {
            return Cache::get($cacheKey);
        }

        // Utilisez l'API Google Translate
        $response = Http::retry(3, 500)
            ->post('https://translation.googleapis.com/language/translate/v2', [
                'q' => $text,
                'target' => $targetLanguage,
                'key' => env('GOOGLE_TRANSLATE_API_KEY'),
            ]);

        if ($response->successful()) {
            $translatedText = $response->json('data.translations.0.translatedText');
            
            // Mettez en cache la traduction pour 30 jours
            Cache::put($cacheKey, $translatedText, now()->addDays(30));
            
            return $translatedText;
        }

        // En cas d'échec, retournez le texte original
        return $text;
    } catch (\Exception $e) {
        \Log::error('Erreur de traduction', ['message' => $e->getMessage()]);
        return $text;
    }
}



    /**
 * Vérifie si un ID YouTube est valide en interrogeant l'API YouTube
 * Cette méthode utilise l'API YouTube Data v3 et nécessite une clé API
 * 
 * @param string $videoId L'ID de la vidéo YouTube à vérifier
 * @return bool True si l'ID est valide, False sinon
 */

 /**
 * Recherche et récupère de nouveaux IDs YouTube pour une catégorie
 * 
 * @param string $category La catégorie pour laquelle chercher des vidéos
 * @param int $count Nombre de vidéos à récupérer
 * @return array Liste des IDs YouTube trouvés
 */
protected function findYouTubeVideosForCategory($category, $count = 3)
{
    $apiKey = env('YOUTUBE_API_KEY');
    
    if (empty($apiKey)) {
        Log::warning('Clé API YouTube manquante pour la recherche de vidéos');
        return [];
    }
    
    // Termes de recherche par catégorie
    $searchTerms = [
        'basiques' => 'tutoriel bases cuisine',
        'pâtisserie' => 'cours pâtisserie française',
        'cuisine française' => 'recette cuisine française traditionnelle',
        'cuisine internationale' => 'recette cuisine monde',
        'nutrition' => 'cours nutrition saine cuisine'
    ];
    
    $searchQuery = $searchTerms[$category] ?? 'tutoriel cuisine';
    
    // Clé de cache pour cette recherche
    $cacheKey = 'youtube_search_' . md5($searchQuery . $count);
    
    // Vérifier dans le cache d'abord
    if (Cache::has($cacheKey)) {
        return Cache::get($cacheKey);
    }
    
    try {
        $response = Http::timeout(10)->get('https://www.googleapis.com/youtube/v3/search', [
            'key' => $apiKey,
            'part' => 'snippet',
            'maxResults' => $count * 2, // Demander plus pour filtrer
            'q' => $searchQuery,
            'type' => 'video',
            'videoEmbeddable' => 'true',
            'videoSyndicated' => 'true',
            'relevanceLanguage' => 'fr',
            'safeSearch' => 'strict',
            'videoDuration' => 'medium' // Vidéos de longueur moyenne (4-20 minutes)
        ]);
        
        if ($response->successful()) {
            $results = $response->json();
            $validIds = [];
            
            // Filtrer et valider les IDs
            foreach ($results['items'] as $item) {
                $videoId = $item['id']['videoId'];
                
                // Vérifier que l'ID est valide
                if ($this->isYouTubeIdValid($videoId)) {
                    $validIds[] = $videoId;
                    
                    // Arrêter une fois qu'on a assez d'IDs valides
                    if (count($validIds) >= $count) {
                        break;
                    }
                }
            }
            
            // Mettre en cache les résultats pour 7 jours
            Cache::put($cacheKey, $validIds, 60 * 24 * 7);
            
            return $validIds;
        }
    } catch (\Exception $e) {
        Log::error('Erreur lors de la recherche YouTube', [
            'message' => $e->getMessage(),
            'category' => $category
        ]);
    }
    
    // En cas d'échec, retourner un tableau vide
    return [];
}

/**
 * Met à jour les IDs YouTube pour une catégorie spécifique
 * 
 * @param string $category La catégorie à mettre à jour
 * @return bool Succès de la mise à jour
 */
public function updateYouTubeIdsForCategory($category)
{
    // Rechercher de nouveaux IDs
    $newIds = $this->findYouTubeVideosForCategory($category, 3);
    
    if (empty($newIds)) {
        Log::warning('Aucun nouvel ID YouTube trouvé pour la catégorie', [
            'category' => $category
        ]);
        return false;
    }
    
    // Créer une clé de cache pour stocker les IDs par catégorie
    $cacheKey = 'category_youtube_ids_' . $category;
    
    // Stocker les nouveaux IDs en cache
    Cache::put($cacheKey, $newIds, 60 * 24 * 30); // 30 jours
    
    Log::info('IDs YouTube mis à jour pour la catégorie', [
        'category' => $category,
        'ids' => $newIds
    ]);
    
    return true;
}

protected function isYouTubeIdValid($videoId)
{
    // Clé API YouTube (à configurer dans le fichier .env)
    $apiKey = env('YOUTUBE_API_KEY');
    
    if (empty($apiKey)) {
        // Si pas de clé API, on suppose que l'ID est valide
        Log::warning('Tentative de validation YouTube sans clé API');
        return true;
    }
    
    // Utiliser le cache pour éviter de surcharger l'API (validité de 7 jours)
    $cacheKey = 'youtube_valid_id_' . $videoId;
    
    return Cache::remember($cacheKey, 60 * 24 * 7, function() use ($videoId, $apiKey) {
        try {
            $response = Http::timeout(5)->get('https://www.googleapis.com/youtube/v3/videos', [
                'id' => $videoId,
                'key' => $apiKey,
                'part' => 'id'
            ]);
            
            if ($response->successful()) {
                $data = $response->json();
                // Si la vidéo existe, il y aura au moins un élément dans les items
                return isset($data['items']) && count($data['items']) > 0;
            }
            
            return false;
        } catch (\Exception $e) {
            Log::error('Erreur lors de la validation de l\'ID YouTube', [
                'videoId' => $videoId,
                'error' => $e->getMessage()
            ]);
            
            // En cas d'erreur, on suppose que l'ID est valide pour ne pas bloquer l'utilisateur
            return true;
        }
    });
}

    /**
     * Générer un cours complet avec des leçons
     */
    public function generateCourse(array $params)
{
    try {
        // Paramètres pour la génération du cours
        $title = $params['title'] ?? null;
        $category = $params['category'] ?? 'basiques';
        $difficulty = $params['difficulty'] ?? 'débutant';
        $ingredients = $params['ingredients'] ?? [];
        
        // Log pour déboguer les ingrédients reçus
        Log::info('Génération de cours - ingrédients reçus', [
            'ingredients' => $ingredients,
            'ingredients_type' => gettype($ingredients),
            'ingredients_count' => is_array($ingredients) ? count($ingredients) : 'non-array'
        ]);

        // Générer le contenu du cours
        $courseData = $this->generateCourseStructure($title, $category, $difficulty, $ingredients);
        
        // Transaction DB pour assurer l'intégrité des données
        return \DB::transaction(function() use ($courseData, $params, $category, $difficulty, $ingredients) {
            // Créer le cours dans la base de données
            $course = Course::create([
                'title' => $courseData['title'],
                'description' => $courseData['description'],
                'difficulty' => $difficulty,
                'duration' => $courseData['duration'],
                'category' => $category,
                'image_url' => $this->getImageForCourseContent($courseData['title'], $courseData['description'], $category),
                'recipe_id' => $params['recipe_id'] ?? null,
                'is_ai_generated' => true,
                'user_id' => $params['user_id'] ?? auth()->id()
            ]);

            // Ajouter les ingrédients si disponibles
            if (!empty($ingredients) && is_array($ingredients)) {
                foreach ($ingredients as $ingredient) {
                    // Gérer les différents formats d'ingrédients
                    $ingredientData = [];
                    
                    if (is_array($ingredient)) {
                        $ingredientData['name'] = $ingredient['name'] ?? '';
                        $ingredientData['quantity'] = $ingredient['quantity'] ?? null;
                    } elseif (is_string($ingredient)) {
                        $ingredientData['name'] = $ingredient;
                        $ingredientData['quantity'] = null;
                    }
                    
                    // Créer l'ingrédient si le nom n'est pas vide
                    if (!empty($ingredientData['name'])) {
                        $course->ingredients()->create($ingredientData);
                    }
                }
                
                Log::info('Ingrédients ajoutés au cours', [
                    'course_id' => $course->id,
                    'ingredients_added' => count($ingredients)
                ]);
            }

            // Générer et ajouter les leçons
            foreach ($courseData['lessons'] as $index => $lessonData) {
                $lessonContent = $this->generateLessonContent(
                    $course->title,
                    $lessonData['title'],
                    $difficulty,
                    $ingredients
                );

                CourseLesson::create([
                    'course_id' => $course->id,
                    'title' => $lessonData['title'],
                    'content' => $lessonContent['content'],
                    'video_url' => $this->getVideoPlaceholder($category, $index),
                    'order' => $index + 1
                ]);
            }

            return $course->load('lessons', 'ingredients');
        });
    } catch (\Exception $e) {
        Log::error('Erreur lors de la génération du cours', [
            'message' => $e->getMessage(),
            'trace' => $e->getTraceAsString(),
            'params' => $params
        ]);
        throw $e;
    }
}

    /**
     * Régénérer le contenu d'une leçon spécifique
     */
    public function regenerateLesson($lessonId)
    {
        $lesson = CourseLesson::with(['course', 'course.ingredients'])->findOrFail($lessonId);
        $course = $lesson->course;
        $ingredients = $course->ingredients->toArray();
        
        $lessonContent = $this->generateLessonContent(
            $course->title,
            $lesson->title,
            $course->difficulty,
            $ingredients
        );
        
        $lesson->update([
            'content' => $lessonContent['content']
        ]);
        
        return $lesson;
    }

    /**
     * Générer la structure globale du cours avec mise en cache
     */
    protected function generateCourseStructure($title, $category, $difficulty, $ingredients)
    {
        // Créer une clé de cache unique basée sur les paramètres
        $cacheKey = 'course_structure_' . md5(json_encode([$title, $category, $difficulty, $ingredients]));
        
        // Tenter de récupérer du cache
        return Cache::remember($cacheKey, $this->cacheTimeout, function () use ($title, $category, $difficulty, $ingredients) {
            $prompt = "Crée un cours de cuisine complet sur " . ($title ?: $category) . 
                     ". Difficulté: $difficulty. ";
            
            if (!empty($ingredients)) {
                $prompt .= "Utilise ces ingrédients: " . implode(', ', array_column($ingredients, 'name')) . ". ";
            }
            
            $prompt .= "Renvoie un JSON avec: title (titre du cours), description (paragraphe descriptif), " .
                      "duration (durée totale en minutes, entre 30 et 120), " .
                      "lessons (tableau avec 3-5 leçons, chaque leçon ayant un title).";

            $response = $this->callGeminiAPI($prompt);
            
            // Essayer de parser la réponse comme JSON
            $jsonData = $this->extractJsonFromText($response);
            
            // Vérifier que la structure est correcte
            if (!isset($jsonData['title']) || !isset($jsonData['description']) || !isset($jsonData['lessons'])) {
                Log::error('Format de réponse incorrect', [
                    'response' => $response,
                    'extracted_json' => $jsonData
                ]);
                throw new \Exception('Format de réponse incorrect lors de la génération du cours');
            }
            
            return $jsonData;
        });
    }

    /**
     * Générer le contenu détaillé d'une leçon avec mise en cache
     */
    protected function generateLessonContent($courseTitle, $lessonTitle, $difficulty, $ingredients)
    {
        // Créer une clé de cache unique basée sur les paramètres
        $cacheKey = 'lesson_content_' . md5(json_encode([$courseTitle, $lessonTitle, $difficulty, $ingredients]));
        
        // Tenter de récupérer du cache avec une durée plus longue
        return Cache::remember($cacheKey, $this->cacheTimeout * 3, function () use ($courseTitle, $lessonTitle, $difficulty, $ingredients) {
            $prompt = "Crée le contenu détaillé pour une leçon de cuisine intitulée '$lessonTitle' " .
                    "faisant partie du cours '$courseTitle'. Niveau de difficulté: $difficulty. ";
            
            if (!empty($ingredients)) {
                $prompt .= "Utilise ces ingrédients si pertinent: " . implode(', ', array_column($ingredients, 'name')) . ". ";
            }
            
            $prompt .= "Retourne uniquement le contenu de la leçon formaté en HTML avec des éléments <h2>, <p>, <ul>, <ol> et <strong> " .
            "pour structurer le texte. Inclus: introduction, matériel nécessaire, étapes détaillées, " .
            "conseils, et conclusion. Minimum 400 mots. N'inclus pas de balises DOCTYPE, html, head, body, ou title.";

            try {
                $response = $this->callGeminiAPI($prompt);
                
                // S'assurer que le contenu est bien formaté en HTML
                if (!str_contains($response, '<')) {
                    $response = "<p>" . nl2br($response) . "</p>";
                }
                
                // Extraire uniquement le contenu utile si le HTML est complet
                if (str_contains($response, '<!DOCTYPE') || str_contains($response, '<html')) {
                    // Extraire le contenu à l'intérieur de <body> si présent
                    preg_match('/<body>(.*?)<\/body>/s', $response, $matches);
                    if (!empty($matches[1])) {
                        $response = $matches[1];
                    } else {
                        // Supprimer les balises HTML, head, body, etc.
                        $response = preg_replace('/<(!DOCTYPE|html|head|title|\/head|body|\/html)[^>]*>/', '', $response);
                    }
                }
                
                return [
                    'content' => $response
                ];
            } catch (\Exception $e) {
                Log::error('Erreur génération contenu leçon', [
                    'message' => $e->getMessage(),
                    'trace' => $e->getTraceAsString()
                ]);
                
                // Contenu de secours en cas d'erreur
                return [
                    'content' => "<h2>$lessonTitle</h2><p>Contenu en cours de préparation. Veuillez réessayer plus tard.</p>"
                ];
            }
        });
    }

    /**
     * Appeler l'API Gemini avec le format correct et gestion des erreurs améliorée
     */
    protected function callGeminiAPI($prompt)
    {
        $url = $this->baseUrl . '/models/gemini-2.0-flash:generateContent?key=' . $this->apiKey;
        
        $payload = [
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [
                        ['text' => 'Tu es un expert en cuisine qui crée des cours de cuisine détaillés, informatifs et pédagogiques.'],
                        ['text' => $prompt]
                    ]
                ]
            ],
            'generationConfig' => [
                'temperature' => 0.7,
                'maxOutputTokens' => 2000
            ]
        ];

        $attempts = 0;
        $maxAttempts = 3;
        $backoffTime = 1;

        while ($attempts < $maxAttempts) {
            try {
                $response = Http::timeout(30)->withHeaders([
                    'Content-Type' => 'application/json',
                ])->post($url, $payload);

                if ($response->successful()) {
                    // Format de réponse correct pour Gemini API
                    return $response->json()['candidates'][0]['content']['parts'][0]['text'];
                }

                // Gérer les erreurs d'API
                Log::warning('Erreur API Google AI, tentative ' . ($attempts + 1), [
                    'status' => $response->status(),
                    'body' => $response->body()
                ]);

                // Attendre avant de réessayer (backoff exponentiel)
                sleep($backoffTime);
                $backoffTime *= 2;
                $attempts++;
            } catch (\Exception $e) {
                Log::error('Exception lors de l\'appel API', [
                    'message' => $e->getMessage(),
                    'attempt' => $attempts + 1
                ]);

                sleep($backoffTime);
                $backoffTime *= 2;
                $attempts++;
            }
        }

        throw new \Exception('Échec après ' . $maxAttempts . ' tentatives d\'appel à l\'API Gemini');
    }

    /**
     * Extraire du JSON depuis une réponse textuelle avec plus de robustesse
     */
    protected function extractJsonFromText($text)
    {
        // Chercher du contenu entre accolades
        preg_match('/\{.*\}/s', $text, $matches);
        
        if (empty($matches)) {
            // Essai alternatif pour trouver du JSON
            if (strpos($text, '{') !== false && strpos($text, '}') !== false) {
                $start = strpos($text, '{');
                $end = strrpos($text, '}');
                $jsonText = substr($text, $start, $end - $start + 1);
            } else {
                Log::error('Échec d\'extraction JSON', ['text' => $text]);
                throw new \Exception('Aucun JSON trouvé dans la réponse');
            }
        } else {
            $jsonText = $matches[0];
        }
        
        $data = json_decode($jsonText, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            Log::error('Erreur parsing JSON', [
                'error' => json_last_error_msg(),
                'text' => $jsonText
            ]);
            throw new \Exception('Erreur de parsing JSON: ' . json_last_error_msg());
        }
        
        return $data;
    }

    /**
     * Générer une image pertinente basée sur le contenu du cours
     */
    public function getImageForCourseContent($courseTitle, $description, $category)
{
    $accessKey = env('UNSPLASH_ACCESS_KEY');
    
    if (!$accessKey) {
        Log::warning('Clé API Unsplash manquante');
        return $this->getFallbackImage($category);
    }
    
    // Créer une clé de cache pour éviter les appels répétitifs
    $cacheKey = 'course_image_' . md5($courseTitle . $description . $category);
    
    return Cache::remember($cacheKey, 60 * 24 * 7, function () use ($courseTitle, $description, $category, $accessKey) {
        // Extraire les mots-clés du titre et de la description
        $keywords = $this->extractCulinaryKeywords($courseTitle . ' ' . $description, $category);
        
        // Construire la requête de recherche
        $searchQuery = $this->buildSearchQuery($keywords, $category);
        
        Log::info('Recherche d\'image Unsplash', [
            'course_title' => $courseTitle,
            'category' => $category,
            'search_query' => $searchQuery
        ]);
        
        try {
            // Essayer plusieurs requêtes de recherche par ordre de priorité
            $searchQueries = $this->getSearchQueriesByPriority($searchQuery, $category);
            
            foreach ($searchQueries as $query) {
                $imageUrl = $this->searchUnsplashImage($accessKey, $query);
                
                if ($imageUrl) {
                    Log::info('Image trouvée', [
                        'url' => $imageUrl,
                        'query' => $query
                    ]);
                    return $imageUrl;
                }
                
                // Petite pause entre les requêtes
                usleep(500000); // 0.5 seconde
            }
            
        } catch (\Exception $e) {
            Log::error('Erreur lors de la récupération d\'image Unsplash', [
                'error' => $e->getMessage(),
                'course_title' => $courseTitle
            ]);
        }
        
        return $this->getFallbackImage($category);
    });
}

protected function buildSearchQuery($keywords, $category)
{
    $query = '';
    
    // Ajouter les mots-clés extraits
    if (!empty($keywords)) {
        $query = implode(' ', $keywords);
    }
    
    // Ajouter des termes de base selon la catégorie
    $categoryTerms = $this->getCategorySearchTerms();
    $baseTerms = $categoryTerms[$category] ?? 'cooking';
    
    // Combiner les mots-clés avec les termes de base
    if ($query) {
        $query .= ' ' . $baseTerms;
    } else {
        $query = $baseTerms;
    }
    
    // Ajouter toujours "food" pour rester dans le thème culinaire
    if (!strpos($query, 'food')) {
        $query .= ' food';
    }
    
    return trim($query);
}

protected function getCategorySearchTerms()
{
    return [
        'basiques' => 'cooking basics kitchen utensils',
        'pâtisserie' => 'pastry baking dessert cake',
        'cuisine française' => 'french cuisine traditional france',
        'cuisine internationale' => 'international cuisine world food',
        'nutrition' => 'healthy food nutrition fresh vegetables'
    ];
}


protected function extractCulinaryKeywords($text, $category)
{
    $text = strtolower($text);
    $keywords = [];
    
    // Dictionnaire de termes culinaires par catégorie
    $culinaryDictionary = [
        'basiques' => [
            'couteau', 'découper', 'cuisson', 'eau', 'feu', 'casserole', 'poêle',
            'technique', 'base', 'fondamental', 'apprentissage'
        ],
        'pâtisserie' => [
            'chocolat', 'gâteau', 'tarte', 'pâte', 'four', 'sucre', 'beurre',
            'crème', 'dessert', 'boulangerie', 'cake', 'cookie'
        ],
        'cuisine française' => [
            'sauce', 'vin', 'fromage', 'baguette', 'ratatouille', 'coq',
            'bourguignon', 'escargot', 'croissant', 'boeuf', 'french'
        ],
        'cuisine internationale' => [
            'épices', 'curry', 'sushi', 'pasta', 'pizza', 'tacos', 'paella',
            'world', 'international', 'exotic', 'spices'
        ],
        'nutrition' => [
            'légumes', 'fruits', 'santé', 'équilibré', 'vitamines', 'bio',
            'healthy', 'fresh', 'vegetable', 'salad', 'green'
        ]
    ];
    
    // Termes généraux à rechercher
    $generalTerms = [
        'poulet' => 'chicken', 'boeuf' => 'beef', 'poisson' => 'fish',
        'légumes' => 'vegetables', 'tomate' => 'tomato', 'carotte' => 'carrot',
        'oignon' => 'onion', 'ail' => 'garlic', 'salade' => 'salad',
        'soupe' => 'soup', 'riz' => 'rice', 'pâtes' => 'pasta'
    ];
    
    // Rechercher les termes spécifiques à la catégorie
    if (isset($culinaryDictionary[$category])) {
        foreach ($culinaryDictionary[$category] as $term) {
            if (strpos($text, $term) !== false) {
                $keywords[] = $term;
            }
        }
    }
    
    // Rechercher les termes généraux
    foreach ($generalTerms as $french => $english) {
        if (strpos($text, $french) !== false) {
            $keywords[] = $english; // Utiliser le terme anglais pour Unsplash
        }
    }
    
    // Limiter le nombre de mots-clés pour éviter des requêtes trop spécifiques
    return array_slice(array_unique($keywords), 0, 3);
}


protected function getSearchQueriesByPriority($mainQuery, $category)
{
    $queries = [];
    
    // 1. Requête principale avec mots-clés spécifiques
    $queries[] = $mainQuery;
    
    // 2. Requête avec catégorie + "food cooking"
    $categoryTerms = $this->getCategorySearchTerms();
    if (isset($categoryTerms[$category])) {
        $queries[] = $categoryTerms[$category] . ' food cooking kitchen';
    }
    
    // 3. Requête générale par catégorie
    $queries[] = $categoryTerms[$category] ?? 'cooking food';
    
    // 4. Requête de secours très générale
    $queries[] = 'cooking food kitchen';
    
    // Supprimer les doublons et les requêtes vides
    return array_unique(array_filter($queries));
}


protected function searchUnsplashImage($accessKey, $searchQuery)
{
    try {
        $response = Http::timeout(10)
            ->withHeaders([
                'Authorization' => 'Client-ID ' . $accessKey
            ])
            ->get('https://api.unsplash.com/photos/random', [
                'query' => $searchQuery,
                'orientation' => 'landscape',
                'count' => 1,
                'content_filter' => 'high', // Images de haute qualité
                'featured' => true // Images mises en avant
            ]);
        
        if ($response->successful()) {
            $data = $response->json();
            
            // Vérifier que nous avons des résultats
            if (is_array($data) && !empty($data[0])) {
                return $data[0]['urls']['regular'];
            } elseif (isset($data['urls']['regular'])) {
                return $data['urls']['regular'];
            }
        }
        
        return null;
        
    } catch (\Exception $e) {
        Log::warning('Erreur requête Unsplash', [
            'query' => $searchQuery,
            'error' => $e->getMessage()
        ]);
        return null;
    }
}

    /**
     * Extraire des mots-clés pertinents du texte
     */
    protected function extractKeywords($text)
    {
        // Filtrer les mots les plus significatifs (ingrédients, techniques de cuisine, etc.)
        $keywords = [];
        
        // Liste d'ingrédients et termes culinaires courants à rechercher
        $culinaryTerms = [
            // Ingrédients
            'poulet', 'boeuf', 'poisson', 'saumon', 'légumes', 'tomate', 'carotte', 'oignon',
            'ail', 'herbes', 'épices', 'fromage', 'chocolat', 'fruits', 'pâte', 'riz', 'pâtes',
            
            // Techniques
            'cuisson', 'rôtir', 'griller', 'mijoter', 'découper', 'mélanger', 'pétrir', 'fouetter',
            
            // Plats
            'soupe', 'salade', 'tarte', 'gâteau', 'dessert', 'plat principal', 'entrée', 'sauce'
        ];
        
        // Chercher les termes culinaires dans le texte
        foreach ($culinaryTerms as $term) {
            if (stripos($text, $term) !== false) {
                $keywords[] = $term;
                
                // Limiter à 3 mots-clés pour éviter des requêtes trop restrictives
                if (count($keywords) >= 3) {
                    break;
                }
            }
        }
        
        // Si aucun mot-clé spécifique n'est trouvé, extraire des mots généraux du titre
        if (empty($keywords)) {
            $words = explode(' ', $text);
            foreach ($words as $word) {
                $word = trim($word);
                // Ignorer les mots courts ou communs
                if (strlen($word) > 4 && !in_array(strtolower($word), ['dans', 'avec', 'pour', 'comment', 'votre'])) {
                    $keywords[] = $word;
                    if (count($keywords) >= 3) {
                        break;
                    }
                }
            }
        }
        
        // Toujours ajouter "food" et "cooking" pour rester dans le thème culinaire
        $keywords[] = 'food';
        $keywords[] = 'cooking';
        
        return $keywords;
    }

    /**
     * Images de secours par catégorie
     */
    protected function getFallbackImage($category)
{
    $fallbackImages = [
        'basiques' => [
            'https://images.unsplash.com/photo-1556909114-f6e7ad7d3136?w=800',
            'https://images.unsplash.com/photo-1556909220-bff31c812dba?w=800',
            'https://images.unsplash.com/photo-1556909232-f6e7ad7d3136?w=800'
        ],
        'pâtisserie' => [
            'https://images.unsplash.com/photo-1517686469429-8bdb88b9f907?w=800',
            'https://images.unsplash.com/photo-1578985545062-69928b1d9587?w=800',
            'https://images.unsplash.com/photo-1551024506-0bccd828d307?w=800'
        ],
        'cuisine française' => [
            'https://images.unsplash.com/photo-1554978991-33ef7f31d658?w=800',
            'https://images.unsplash.com/photo-1547592180-c4e7bea99525?w=800',
            'https://images.unsplash.com/photo-1590479773265-7464e5d48118?w=800'
        ],
        'cuisine internationale' => [
            'https://images.unsplash.com/photo-1512621776951-a57141f2eefd?w=800',
            'https://images.unsplash.com/photo-1565299624946-b28f40a0ca4b?w=800',
            'https://images.unsplash.com/photo-1504674900247-0877df9cc836?w=800'
        ],
        'nutrition' => [
            'https://images.unsplash.com/photo-1490645935967-10de6ba17061?w=800',
            'https://images.unsplash.com/photo-1512621776951-a57141f2eefd?w=800',
            'https://images.unsplash.com/photo-1505935428862-1f5fa5e62d8a?w=800'
        ]
    ];
    
    $categoryImages = $fallbackImages[$category] ?? $fallbackImages['basiques'];
    return $categoryImages[array_rand($categoryImages)];
}

public function testImageGeneration($courseTitle, $description, $category)
{
    Log::info('Test génération d\'image', [
        'title' => $courseTitle,
        'description' => $description,
        'category' => $category
    ]);
    
    $imageUrl = $this->getImageForCourseContent($courseTitle, $description, $category);
    
    return [
        'image_url' => $imageUrl,
        'extracted_keywords' => $this->extractCulinaryKeywords($courseTitle . ' ' . $description, $category),
        'search_queries' => $this->getSearchQueriesByPriority(
            $this->buildSearchQuery(
                $this->extractCulinaryKeywords($courseTitle . ' ' . $description, $category), 
                $category
            ), 
            $category
        )
    ];
}

    /**
 * Fournit une URL de vidéo YouTube incorporable avec gestion d'erreurs améliorée
 * 
 * @param string $category La catégorie du cours
 * @param int $lessonIndex L'index de la leçon
 * @return string L'URL d'intégration YouTube
 */
/**
 * Fournit une URL de vidéo YouTube incorporable avec validation
 * 
 * @param string $category La catégorie du cours
 * @param int $lessonIndex L'index de la leçon
 * @return string L'URL d'intégration YouTube
 */
/**
 * Fournit une URL de vidéo YouTube incorporable avec validation et sources multiples
 * 
 * @param string $category La catégorie du cours
 * @param int $lessonIndex L'index de la leçon
 * @return string L'URL d'intégration YouTube
 */
protected function getVideoPlaceholder($category, $lessonIndex)
{
    // IDs de vidéos YouTube statiques (fallback)
    $staticVideoIds = [
        'basiques' => ['_0JaYdMUTuQ', 'XTWzj-LpYu0', 'gCg8nGKQ_X4'],
        'pâtisserie' => ['v-eS-QFKjw0', '9iOWFLVo3AQ', 'vU_BMcxaZJY'],
        'cuisine française' => ['vG6XqEmdAq4', 'x9Qpa-XZ_SA', 'KdCZ1gysj7k'],
        'cuisine internationale' => ['eQQFNbCXbmY', 'k3gy-saKcHY', 'aPbmOU9wNT8'],
        'nutrition' => ['FVkboEL413Q', 'N5rwpygCe9s', 'aA35REPiEkc']
    ];
    
    // Essayer d'abord de récupérer des IDs dynamiques depuis le cache
    $dynamicCacheKey = 'category_youtube_ids_' . $category;
    $dynamicIds = Cache::get($dynamicCacheKey, []);
    
    // Si nous avons des IDs dynamiques, les utiliser en priorité
    $videoIds = !empty($dynamicIds) ? $dynamicIds : 
        (isset($staticVideoIds[$category]) ? $staticVideoIds[$category] : $staticVideoIds['basiques']);
    
    // S'assurer que l'index est valide
    if ($lessonIndex < 0) {
        $lessonIndex = 0;
    }
    
    // Calculer l'index de manière sécurisée
    $safeIndex = $lessonIndex % count($videoIds);
    
    // Récupérer l'ID de vidéo
    $videoId = $videoIds[$safeIndex];
    
    // Vérifier la validité de l'ID
    try {
        // Vérifier si nous avons déjà validé cet ID
        $validatedCacheKey = 'validated_youtube_id_' . $videoId;
        $isValidated = Cache::get($validatedCacheKey, false);
        
        // Si l'ID n'est pas en cache comme validé, le vérifier
        if (!$isValidated && !$this->isYouTubeIdValid($videoId)) {
            // ID invalide, utiliser l'ID de secours
            Log::warning('ID YouTube invalide, utilisation de secours', [
                'category' => $category, 
                'lessonIndex' => $lessonIndex,
                'invalid_id' => $videoId
            ]);
            $videoId = '_0JaYdMUTuQ'; // ID de secours connu pour fonctionner
        } else {
            // Mettre en cache l'ID validé pour 7 jours
            Cache::put($validatedCacheKey, true, 60 * 24 * 7);
        }
    } catch (\Exception $e) {
        // En cas d'erreur de validation, utiliser l'ID mais logger l'erreur
        Log::error('Erreur lors de la validation de l\'ID YouTube', [
            'message' => $e->getMessage(),
            'category' => $category,
            'lessonIndex' => $lessonIndex,
            'videoId' => $videoId
        ]);
    }
    
    // URL d'intégration avec paramètres optimisés
    return "https://www.youtube.com/embed/$videoId?rel=0&autoplay=0&controls=1&modestbranding=1";
}
/**
 * Vérifie et actualise la liste des IDs YouTube valides
 * Cette méthode peut être appelée par une tâche CRON hebdomadaire
 */
public function refreshYouTubeIds()
{
    $videoIds = [
        'basiques' => ['_0JaYdMUTuQ', 'XTWzj-LpYu0', 'gCg8nGKQ_X4'],
        'pâtisserie' => ['v-eS-QFKjw0', '9iOWFLVo3AQ', 'vU_BMcxaZJY'],
        'cuisine française' => ['vG6XqEmdAq4', 'x9Qpa-XZ_SA', 'KdCZ1gysj7k'],
        'cuisine internationale' => ['eQQFNbCXbmY', 'k3gy-saKcHY', 'aPbmOU9wNT8'],
        'nutrition' => ['FVkboEL413Q', 'N5rwpygCe9s', 'aA35REPiEkc']
    ];
    
    $invalidIds = [];
    $totalChecked = 0;
    
    foreach ($videoIds as $category => $ids) {
        foreach ($ids as $index => $videoId) {
            $totalChecked++;
            if (!$this->isYouTubeIdValid($videoId)) {
                $invalidIds[] = [
                    'category' => $category,
                    'index' => $index,
                    'id' => $videoId
                ];
                
                Log::warning('ID YouTube invalide détecté', [
                    'category' => $category,
                    'index' => $index,
                    'id' => $videoId
                ]);
            }
            
            // Pause pour respecter les limites de l'API
            if ($totalChecked % 10 == 0) {
                sleep(2);
            }
        }
    }
    
    if (!empty($invalidIds)) {
        // Envoyer une notification aux administrateurs
        Log::alert('IDs YouTube invalides détectés', [
            'count' => count($invalidIds),
            'ids' => $invalidIds
        ]);
        
        // Vous pourriez ici envoyer un email aux administrateurs
        // Mail::to('admin@example.com')->send(new YouTubeIdsAlert($invalidIds));
    }
    
    return [
        'total_checked' => $totalChecked,
        'invalid_count' => count($invalidIds),
        'invalid_ids' => $invalidIds
    ];
}

}