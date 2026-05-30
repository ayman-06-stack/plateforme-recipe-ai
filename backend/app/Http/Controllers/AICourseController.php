<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\AvailableIngredient;
use App\Services\CourseGeneratorService;
use App\Models\CourseLesson;
use App\Jobs\GenerateCourseJob;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;

class AICourseController extends Controller
{
    protected $courseGenerator;
    
    public function __construct(CourseGeneratorService $courseGenerator)
    {
        $this->courseGenerator = $courseGenerator;
    }
    
    /**
     * Générer un nouveau cours avec l'IA
     */
    public function generate(Request $request)
    {
        // Valider les données d'entrée
        $validator = Validator::make($request->all(), [
            'title' => 'nullable|string|max:255',
            'category' => 'nullable|string|in:basiques,pâtisserie,cuisine française,cuisine internationale,nutrition',
            'difficulty' => 'nullable|string|in:débutant,intermédiaire,avancé',
            'ingredients' => 'nullable|array',
            'ingredients.*.name' => 'required|string',
            'ingredients.*.quantity' => 'nullable|string',
            'recipe_id' => 'nullable|integer|exists:recipes,id',
            'force_new' => 'nullable|boolean' // Option pour forcer la création même si un cours similaire existe
        ]);
        
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        
        try {
            $userId = auth()->id();
            // Chercher un cours similaire si on ne force pas la création d'un nouveau
            if (!$request->input('force_new', false)) {
                $similarCourse = $this->findSimilarCourse(
                    $request->input('title'), 
                    $request->input('category', 'basiques'),
                    $request->input('ingredients', []),
                    $userId
                );
                
                if ($similarCourse) {
                    return response()->json([
                        'message' => 'Un cours similaire existe déjà',
                        'course' => $similarCourse->load('lessons', 'ingredients'),
                        'suggestion' => true
                    ], 200);
                }
            }
            
            // Générer le cours avec gestion du temps d'exécution prolongé
            set_time_limit(180); // Augmenter la limite de temps d'exécution à 3 minutes
            
            $courseData = $request->all();
            $courseData['user_id'] = $userId;

            $course = $this->courseGenerator->generateCourse($courseData);
            
            return response()->json([
                'message' => 'Cours généré avec succès',
                'course' => $course
            ], 201);
        } catch (\Exception $e) {
            Log::error('Exception dans AICourseController@generate', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request' => $request->all()
            ]);
            
            return response()->json([
                'message' => 'Erreur lors de la génération du cours',
                'error' => $e->getMessage(),
                'suggestion' => 'Essayez avec moins d\'ingrédients ou un titre plus simple'
            ], 500);
        }
    }
// Dans AICourseController.php - Méthode corrigée

/**
 * Générer un cours basé sur les ingrédients de l'utilisateur
 */
public function generateFromUserIngredients(Request $request)
{
    try {
        $userId = auth()->id();
        
        // Valider les données d'entrée d'abord
        $validator = Validator::make($request->all(), [
            'title' => 'nullable|string|max:255',
            'category' => 'nullable|string|in:basiques,pâtisserie,cuisine française,cuisine internationale,nutrition',
            'difficulty' => 'nullable|string|in:débutant,intermédiaire,avancé'
        ]);
        
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        
        // Récupérer les ingrédients de l'utilisateur
        $userIngredients = AvailableIngredient::where('user_id', $userId)
            ->select('name', 'quantity')
            ->get();
            
        if ($userIngredients->isEmpty()) {
            return response()->json([
                'message' => 'Aucun ingrédient disponible dans votre inventaire. Veuillez d\'abord ajouter des ingrédients à votre inventaire.'
            ], 400);
        }
        
        // Convertir en array et limiter le nombre d'ingrédients
        $ingredientsArray = $userIngredients->take(10)->map(function($ingredient) {
            return [
                'name' => $ingredient->name,
                'quantity' => $ingredient->quantity ?? '1'
            ];
        })->toArray();
        
        // Log pour déboguer
        Log::info('Génération de cours avec ingrédients utilisateur', [
            'user_id' => $userId,
            'ingredients_count' => count($ingredientsArray),
            'ingredients' => $ingredientsArray,
            'request_data' => $request->all()
        ]);
        
        // Créer les paramètres pour la génération
        $courseData = [
            'title' => $request->input('title'),
            'category' => $request->input('category', 'basiques'),
            'difficulty' => $request->input('difficulty', 'débutant'),
            'ingredients' => $ingredientsArray,
            'force_new' => $request->input('force_new', false),
            'user_id' => $userId
        ];
        
        // Vérifier d'abord s'il existe un cours similaire
        if (!$request->input('force_new', false)) {
            $similarCourse = $this->findSimilarCourse(
                $request->input('title'), 
                $request->input('category', 'basiques'),
                $ingredientsArray,
                $userId
            );
            
            if ($similarCourse) {
                return response()->json([
                    'message' => 'Un cours similaire existe déjà avec ces ingrédients',
                    'course' => $similarCourse->load('lessons', 'ingredients'),
                    'suggestion' => true
                ], 200);
            }
        }
        
        // Générer le cours
        set_time_limit(180); // Augmenter la limite de temps
        
        $course = $this->courseGenerator->generateCourse($courseData);
        
        return response()->json([
            'message' => 'Cours généré avec succès à partir de vos ingrédients',
            'course' => $course
        ], 201);
        
    } catch (\Exception $e) {
        Log::error('Exception dans AICourseController@generateFromUserIngredients', [
            'message' => $e->getMessage(),
            'user_id' => auth()->id(),
            'trace' => $e->getTraceAsString(),
            'request' => $request->all()
        ]);
        
        return response()->json([
            'message' => 'Erreur lors de la génération du cours avec vos ingrédients',
            'error' => $e->getMessage(),
            'suggestion' => 'Vérifiez que vous avez des ingrédients dans votre inventaire et réessayez'
        ], 500);
    }
}
    
    /**
     * Régénérer une leçon spécifique
     */
    public function regenerateLesson(Request $request, $courseId, $lessonId)
    {
        try {

            $userId = auth()->id();

            // Vérifier que le cours existe et appartient à la catégorie IA
            $course = Course::where('id', $courseId)
                ->where('user_id', $userId)
                ->where('is_ai_generated', true)
                ->firstOrFail();
                
            // Vérifier que la leçon appartient au cours
            $lesson = $course->lessons()->where('id', $lessonId)->firstOrFail();
            
            // Régénérer le contenu de la leçon
            $updatedLesson = $this->courseGenerator->regenerateLesson($lessonId);
            
            return response()->json([
                'message' => 'Leçon régénérée avec succès',
                'lesson' => $updatedLesson
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'message' => 'Cours ou leçon non trouvé'
            ], 404);
        } catch (\Exception $e) {
            Log::error('Exception dans AICourseController@regenerateLesson', [
                'message' => $e->getMessage(),
                'courseId' => $courseId,
                'lessonId' => $lessonId
            ]);
            
            return response()->json([
                'message' => 'Erreur lors de la régénération de la leçon',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * Liste des cours générés par l'IA
     */
    public function index(Request $request)
{
    $userId = auth()->id();

    $query = Course::where('is_ai_generated', true)
        ->where('user_id', $userId) // Filtrer par utilisateur courant
        ->with(['lessons:id,course_id,title,order']);
        
    // Filtrer par catégorie si spécifié
    if ($request->has('category') && $request->category !== 'all') {
        $query->where('category', $request->category);
    }
    
    // Filtrer par difficulté si spécifié
    if ($request->has('difficulty') && $request->difficulty !== 'all') {
        $query->where('difficulty', $request->difficulty);
    }
    
    // Recherche par titre si spécifié
    if ($request->has('search') && !empty($request->search)) {
        $query->where('title', 'LIKE', '%' . $request->search . '%');
    }
    
    // Trier par date de création (plus récent d'abord)
    $query->orderBy('created_at', 'desc');
    
    // Pagination
    $perPage = $request->input('per_page', 10);
    $courses = $query->paginate($perPage);
    
    return response()->json($courses);
}
    
    /**
     * Vérifier si un cours similaire existe déjà
     */
   private function findSimilarCourse($title, $category, $ingredients, $userId)
{
    // Si un titre spécifique est fourni, chercher par titre
    if (!empty($title)) {
        $similar = Course::where('title', 'LIKE', '%' . $title . '%')
            ->where('is_ai_generated', true)
            ->where('user_id', $userId) // Filtrer par utilisateur
            ->first();
        
        if ($similar) {
            return $similar;
        }
    }
    
    // Si des ingrédients sont fournis, chercher par ingrédients
    if (!empty($ingredients)) {
        // Extraire les noms des ingrédients - gérer les différents formats
        $ingredientNames = [];
        
        foreach ($ingredients as $ingredient) {
            if (is_array($ingredient) && isset($ingredient['name'])) {
                $ingredientNames[] = $ingredient['name'];
            } elseif (is_string($ingredient)) {
                $ingredientNames[] = $ingredient;
            }
        }
        
        // Log pour déboguer
        Log::info('Recherche de cours similaire avec ingrédients', [
            'ingredient_names' => $ingredientNames,
            'category' => $category,
            'user_id' => $userId
        ]);
        
        if (!empty($ingredientNames)) {
            // Rechercher des cours avec au moins la moitié des ingrédients
            $minMatches = max(1, floor(count($ingredientNames) / 2));
            
            return Course::where('category', $category)
                ->where('is_ai_generated', true)
                ->where('user_id', $userId) // Filtrer par utilisateur
                ->whereHas('ingredients', function($query) use ($ingredientNames) {
                    $query->whereIn('name', $ingredientNames);
                }, '>=', $minMatches) // Au moins la moitié des ingrédients
                ->first();
        }
    }
    
    return null;
}
    
    /**
     * Supprimer un cours généré par l'IA
     */
    public function destroy($id)
    {
        try {
            $userId = auth()->id();
            
            $course = Course::where('id', $id)
                ->where('is_ai_generated', true)
                ->where('user_id', $userId) // Vérifier que l'utilisateur est propriétaire
                ->firstOrFail();
                
            $course->delete();
            
            return response()->json([
                'message' => 'Cours supprimé avec succès'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Erreur lors de la suppression du cours ou cours non trouvé'
            ], 500);
        }
    }

    /**
 * Générer un nouveau cours avec l'IA en mode asynchrone
 */
public function generateAsync(Request $request)
{
    // Valider les données d'entrée (comme dans la méthode generate)
    $validator = Validator::make($request->all(), [
        'title' => 'nullable|string|max:255',
        'category' => 'nullable|string|in:basiques,pâtisserie,cuisine française,cuisine internationale,nutrition',
        'difficulty' => 'nullable|string|in:débutant,intermédiaire,avancé',
        'ingredients' => 'nullable|array',
        'ingredients.*.name' => 'required|string',
        'ingredients.*.quantity' => 'nullable|string',
        'recipe_id' => 'nullable|integer|exists:recipes,id'
    ]);
    
    if ($validator->fails()) {
        return response()->json(['errors' => $validator->errors()], 422);
    }
    
    try {
        $userId = auth()->id();
        // Créer d'abord un cours vide avec statut "pending"
        $course = Course::create([
            'title' => $request->input('title') ?? 'Cours en préparation...',
            'description' => 'Le contenu est en cours de génération, veuillez patienter.',
            'difficulty' => $request->input('difficulty', 'débutant'),
            'duration' => 60, // Durée temporaire
            'category' => $request->input('category', 'basiques'),
            'recipe_id' => $request->input('recipe_id'),
            'is_ai_generated' => true,
            'generation_status' => 'pending',
            'image_url' => 'https://source.unsplash.com/random/800x600/?cooking',
            'user_id' => $userId 
        ]);
        
        // Ajouter l'ID du cours aux paramètres
        $params = $request->all();
        $params['course_id'] = $course->id;
        
        // Dispatch le job dans la file d'attente
        GenerateCourseJob::dispatch($params, auth()->id());
        
        return response()->json([
            'message' => 'Génération du cours lancée',
            'course' => $course,
            'status' => 'pending'
        ], 202); // 202 Accepted
    } catch (\Exception $e) {
        Log::error('Exception dans AICourseController@generateAsync', [
            'message' => $e->getMessage(),
            'request' => $request->all()
        ]);
        
        return response()->json([
            'message' => 'Erreur lors du lancement de la génération',
            'error' => $e->getMessage()
        ], 500);
    }
}

/**
 * Vérifier le statut de génération d'un cours
 */
public function checkGenerationStatus($id)
{
    try {
        $userId = auth()->id();

        $course = Course::where('id', $id)
                ->where('user_id', $userId) // Vérifier que l'utilisateur est propriétaire
                ->firstOrFail();
        
        return response()->json([
            'status' => $course->generation_status,
            'is_ready' => $course->isReady(),
            'course_id' => $course->id
        ]);
    } catch (\Exception $e) {
        return response()->json([
            'message' => 'Cours non trouvé'
        ], 404);
    }
}


public function getCourseStatus($id)
{
    try {

        $userId = auth()->id();
        
        $course = Course::where('id', $id)
        ->where('user_id', $userId)
        ->with(['lessons' => function($query) {
            $query->select('id', 'course_id', 'title', 'order') // Ne pas charger le contenu ici
                  ->orderBy('order', 'asc');
        }, 'ingredients'])
        ->firstOrFail();
        
        $response = [
            'status' => $course->generation_status,
            'course' => [
                'id' => $course->id,
                'title' => $course->title,
                'description' => $course->description,
                'difficulty' => $course->difficulty,
                'duration' => $course->duration,
                'category' => $course->category,
                'image_url' => $course->image_url,
                'created_at' => $course->created_at,
                'is_ready' => $course->generation_status === 'completed'
            ]
        ];
        
        // N'inclure les leçons complètes que si le cours est complètement généré
        if ($course->generation_status === 'completed') {
            $response['course']['lessons'] = $course->lessons->map(function($lesson) {
                return response()->json([
                    'id' => $lesson->id,
                    'title' => $lesson->title,
                    'content' => $lesson->content,
                    'video_url' => $lesson->video_url,
                    'order' => $lesson->order
                ]);
            });
            
            $response['course']['ingredients'] = $course->ingredients;
        } else {
            // Si le cours est toujours en génération, n'envoyer que les titres des leçons disponibles
            $response['course']['lessons'] = $course->lessons->map(function($lesson) {
                return [
                    'id' => $lesson->id,
                    'title' => $lesson->title,
                    'order' => $lesson->order,
                    'is_content_ready' => !empty($lesson->content)
                ];
            });
        }
        
        return response()->json($response);
    } catch (\Exception $e) {
        return response()->json([
            'message' => 'Cours non trouvé ou erreur',
            'error' => $e->getMessage()
        ], 404);
    }
}
// Modifiez la méthode getLessonContent dans AICourseController.php pour déboguer le problème

// Méthode à corriger dans AICourseController.php
public function getLessonContent($courseId, $lessonId)
    {
        try {
            $userId = auth()->id();

            // Vérifier que le cours appartient à l'utilisateur
            $course = Course::where('id', $courseId)
                ->where('user_id', $userId)
                ->firstOrFail();
            
            // Récupérer la leçon
            $lesson = CourseLesson::where('course_id', $courseId)
                ->where('id', $lessonId)
                ->firstOrFail();
            
            // Log pour débogage
            Log::info('Récupération du contenu de la leçon', [
                'lesson_id' => $lesson->id,
                'content_exists' => !empty($lesson->content),
                'course_id' => $courseId
            ]);

            // Récupérer et formater le contenu
            $content = '';
            
            // Vérifier si le contenu existe directement dans la leçon
            if (!empty($lesson->content)) {
                $content = $this->formatLessonContent($lesson->content);
                Log::info('Contenu récupéré depuis la colonne content', ['length' => strlen($content)]);
            } 
            // Si aucun contenu n'est trouvé
            else {
                $content = '<p>Le contenu de cette leçon n\'est pas encore disponible.</p>';
                Log::warning('Aucun contenu trouvé pour la leçon', ['lesson_id' => $lessonId]);
            }
            
            // Vérifier le contenu formaté avant de le renvoyer
            if (empty($content) || $content === '<p></p>') {
                Log::warning('Contenu formaté vide', ['lesson_id' => $lessonId]);
                $content = '<p>Le contenu de cette leçon n\'a pas pu être correctement formaté.</p>';
            }
            
            // Ajouter des en-têtes anti-cache pour éviter la mise en cache côté client
            $headers = [
                'Cache-Control' => 'no-cache, no-store, must-revalidate',
                'Pragma' => 'no-cache',
                'Expires' => '0'
            ];
            
            // Retourner les données au format JSON
            return response()->json([
                'id' => $lesson->id,
                'title' => $lesson->title,
                'content' => $content,
                'video_url' => $lesson->video_url,
                'order' => $lesson->order,
                'status' => 'success',
                'timestamp' => now()->timestamp // Ajouter un timestamp pour différencier les réponses
            ], 200, $headers);
            
        } catch (\Exception $e) {
            Log::error('Erreur lors de la récupération du contenu de la leçon', [
                'message' => $e->getMessage(),
                'course_id' => $courseId,
                'lesson_id' => $lessonId,
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'error' => 'Impossible de récupérer le contenu de la leçon',
                'message' => $e->getMessage(),
                'status' => 'error'
            ], 500);
        }
    }

    /**
     * Méthode d'aide améliorée pour formater le contenu de la leçon selon son type
     */
    private function formatLessonContent($content)
    {
        // Si vide ou null
        if (empty($content)) {
            return '<p>Le contenu de cette leçon n\'est pas encore disponible.</p>';
        }
        
        // Log du contenu brut pour debug
        Log::debug('Contenu brut à formater', [
            'content_preview' => substr($content, 0, 100),
            'type' => gettype($content)
        ]);
        
        // Détection et conversion de JSON si nécessaire
        if (is_string($content) && (substr($content, 0, 1) === '{' || substr($content, 0, 1) === '[')) {
            try {
                $decoded = json_decode($content, true);
                
                // Si c'est un JSON valide
                if (json_last_error() === JSON_ERROR_NONE) {
                    Log::info('Contenu JSON détecté et décodé avec succès');
                    
                    // Si le format contient un champ 'html'
                    if (isset($decoded['html'])) {
                        return $decoded['html'];
                    }
                    
                    // Si le format contient un champ 'content'
                    if (isset($decoded['content'])) {
                        return $decoded['content'];
                    }
                    
                    // Si c'est un tableau de sections
                    if (isset($decoded['sections'])) {
                        $html = '';
                        
                        foreach ($decoded['sections'] as $section) {
                            $title = isset($section['title']) ? $section['title'] : '';
                            $text = isset($section['text']) ? $section['text'] : '';
                            
                            if (!empty($title)) {
                                $html .= "<h2>{$title}</h2>";
                            }
                            
                            if (!empty($text)) {
                                $html .= "<div>{$text}</div>";
                            }
                        }
                        
                        return $html;
                    }
                    
                    // Si c'est un autre format JSON, le convertir en HTML
                    return '<pre>' . json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . '</pre>';
                }
            } catch (\Exception $e) {
                Log::warning('Erreur lors du décodage JSON du contenu', [
                    'error' => $e->getMessage(),
                    'content_preview' => substr($content, 0, 100)
                ]);
            }
        }

        // Si cela ressemble à du HTML (contient des balises)
        if (is_string($content) && (strpos($content, '<') !== false && strpos($content, '>') !== false)) {
            Log::info('Contenu HTML détecté');
            return $content;
        }
        
        // Si c'est du texte brut, le convertir en HTML
        if (is_string($content)) {
            Log::info('Contenu texte brut détecté');
            // Convertir les retours à la ligne en paragraphes
            $paragraphs = explode("\n\n", $content);
            $html = '';
            foreach ($paragraphs as $paragraph) {
                if (trim($paragraph) !== '') {
                    $html .= "<p>" . nl2br(htmlspecialchars(trim($paragraph))) . "</p>";
                }
            }
            return $html;
        }
        
        // Fallback pour tout autre type de contenu
        Log::warning('Type de contenu non reconnu', ['type' => gettype($content)]);
        return '<p>Le contenu de cette leçon est disponible mais nécessite un formatage spécial.</p>';
    }
    /**
     * Version améliorée pour le contenu brut HTML
     */
    public function getLessonRawContent($courseId, $lessonId)
{
    try {
        $userId = auth()->id();
        
        // Vérifier que le cours appartient à l'utilisateur
        $course = Course::where('id', $courseId)
            ->where('user_id', $userId)
            ->firstOrFail();
        
        // Récupérer la leçon avec ses relations
        $lesson = CourseLesson::where('course_id', $courseId)
            ->where('id', $lessonId)
            ->firstOrFail();
        
        // Récupérer et formater le contenu - SANS CACHE
        $content = '';
        
        // Si le contenu est directement stocké dans la leçon
        if (!empty($lesson->content)) {
            $content = $this->formatLessonContent($lesson->content);
            Log::info('Contenu brut récupéré depuis la colonne content', ['length' => strlen($content)]);
        } else {
            // Aucun contenu trouvé
            $content = '<p>Le contenu de cette leçon n\'est pas disponible pour le moment.</p>';
            Log::warning('Aucun contenu trouvé pour la leçon (raw)', ['lesson_id' => $lessonId]);
        }
        
        // Ajouter des styles CSS et structure HTML pour une meilleure présentation
        $styledHtml = $this->wrapContentWithHtml($lesson->title, $content);
        
        // Retourner le HTML avec les headers anti-cache
        return response($styledHtml)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Cache-Control', 'no-cache, no-store, must-revalidate')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
            
    } catch (\Exception $e) {
        Log::error('Erreur lors de la récupération du contenu brut', [
            'message' => $e->getMessage(),
            'course_id' => $courseId,
            'lesson_id' => $lessonId
        ]);
        
        $errorHtml = $this->generateErrorHtml('Erreur lors du chargement', $e->getMessage());
        return response($errorHtml, 500)
            ->header('Content-Type', 'text/html; charset=UTF-8');
    }
}

    /**
     * Enveloppe le contenu dans une structure HTML avec styles
     */
    private function wrapContentWithHtml($title, $content)
    {
        return <<<HTML
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{$title}</title>
    <style>
        :root {
            --primary-color: #34D399;
            --text-color: #374151;
            --heading-color: #111827;
            --bg-color: #ffffff;
            --border-color: #E5E7EB;
        }
        
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            line-height: 1.6;
            color: var(--text-color);
            background-color: var(--bg-color);
            padding: 1.5rem;
            margin: 0;
            max-width: 800px;
            margin: 0 auto;
        }
        
        h1, h2, h3, h4, h5, h6 {
            color: var(--heading-color);
            margin-top: 1.5rem;
            margin-bottom: 1rem;
            line-height: 1.3;
        }
        
        h1 { font-size: 2rem; border-bottom: 2px solid var(--primary-color); padding-bottom: 0.5rem; }
        h2 { font-size: 1.5rem; }
        h3 { font-size: 1.25rem; }
        
        p { margin-bottom: 1rem; }
        
        ul, ol {
            margin-bottom: 1rem;
            padding-left: 1.5rem;
        }
        
        li { margin-bottom: 0.5rem; }
        
        img {
            max-width: 100%;
            height: auto;
            border-radius: 0.375rem;
            display: block;
            margin: 1.5rem 0;
        }
        
        code {
            background-color: #F3F4F6;
            padding: 0.2rem 0.4rem;
            border-radius: 0.25rem;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 0.875rem;
        }
        
        pre {
            background-color: #F3F4F6;
            padding: 1rem;
            border-radius: 0.375rem;
            overflow-x: auto;
            margin: 1.5rem 0;
        }
        
        blockquote {
            border-left: 4px solid var(--primary-color);
            padding: 0.5rem 0 0.5rem 1rem;
            margin: 1.5rem 0;
            background-color: #F9FAFB;
        }
        
        table {
            border-collapse: collapse;
            width: 100%;
            margin: 1.5rem 0;
        }
        
        th, td {
            border: 1px solid var(--border-color);
            padding: 0.75rem;
            text-align: left;
        }
        
        th {
            background-color: #F9FAFB;
            font-weight: 600;
        }
        
        tr:nth-child(even) {
            background-color: #F9FAFB;
        }
        
        .note {
            background-color: #ECFDF5;
            border-left: 4px solid var(--primary-color);
            padding: 1rem;
            margin: 1.5rem 0;
            border-radius: 0.25rem;
        }
        
        .warning {
            background-color: #FEF3C7;
            border-left: 4px solid #F59E0B;
            padding: 1rem;
            margin: 1.5rem 0;
            border-radius: 0.25rem;
        }
        
        @media (max-width: 640px) {
            body {
                padding: 1rem;
            }
        }
    </style>
</head>
<body>
    <header>
        <h1>{$title}</h1>
    </header>
    <main>
        {$content}
    </main>
</body>
</html>
HTML;
    }

    /**
     * Génère une page HTML d'erreur
     */
    private function generateErrorHtml($title, $message)
    {
        return <<<HTML
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Erreur</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            line-height: 1.6;
            color: #374151;
            padding: 1rem;
            margin: 0;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
        }
        
        .error-container {
            max-width: 600px;
            padding: 2rem;
            border-radius: 8px;
            background-color: #FEE2E2;
            color: #7F1D1D;
            border: 1px solid #FECACA;
        }
        
        h2 {
            margin-top: 0;
            margin-bottom: 1rem;
        }
    </style>
</head>
<body>
    <div class="error-container">
        <h2>{$title}</h2>
        <p>{$message}</p>
    </div>
</body>
</html>
HTML;
    }


    public function debugUserIngredients(Request $request)
{
    $userId = auth()->id();
    
    // Récupérer tous les ingrédients de l'utilisateur
    $ingredients = AvailableIngredient::where('user_id', $userId)->get();
    
    $debugInfo = [
        'user_id' => $userId,
        'total_ingredients' => $ingredients->count(),
        'ingredients_raw' => $ingredients->toArray(),
        'ingredients_formatted' => $ingredients->map(function($ingredient) {
            return [
                'name' => $ingredient->name,
                'quantity' => $ingredient->quantity
            ];
        })->toArray()
    ];
    
    Log::info('Debug ingrédients utilisateur', $debugInfo);
    
    return response()->json($debugInfo);
}

/**
 * Test de génération avec ingrédients spécifiques
 */
public function testGenerateWithIngredients(Request $request)
{
    $testIngredients = [
        ['name' => 'Tomate', 'quantity' => '3'],
        ['name' => 'Oignon', 'quantity' => '1'],
        ['name' => 'Ail', 'quantity' => '2 gousses']
    ];
    
    $params = [
        'title' => 'Test avec ingrédients',
        'category' => 'basiques',
        'difficulty' => 'débutant',
        'ingredients' => $testIngredients,
        'user_id' => auth()->id()
    ];
    
    try {
        $courseGenerator = new \App\Services\CourseGeneratorService();
        $course = $courseGenerator->generateCourse($params);
        
        return response()->json([
            'success' => true,
            'course' => $course
        ]);
    } catch (\Exception $e) {
        return response()->json([
            'success' => false,
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString()
        ], 500);
    }
}



}