<?php
// app/Http/Controllers/CourseController.php
namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\CourseLesson;
use App\Models\CompletedLesson;
use App\Models\UserCourseProgress;
use App\Models\AvailableIngredient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CourseController extends Controller
{
    /**
     * Liste des cours avec filtrage
     */
    public function index(Request $request)
{
    // Ajouter cette ligne pour récupérer l'ID de l'utilisateur connecté
    $userId = auth()->id();
    
    $query = Course::with(['lessons:id,course_id,title,order', 'ingredients:id,course_id,name,quantity'])
        ->where('user_id', $userId); // Ajouter cette ligne pour filtrer par utilisateur
    
    // Appliquer les filtres
    if ($request->has('difficulty') && $request->difficulty !== 'all') {
        $query->where('difficulty', $request->difficulty);
    }
    
    if ($request->has('duration') && $request->duration !== 'all') {
        // Convertir la durée en minutes
        $durationRanges = [
            'court' => [0, 30],
            'moyen' => [31, 60],
            'long' => [61, 999]
        ];
        
        if (isset($durationRanges[$request->duration])) {
            $range = $durationRanges[$request->duration];
            $query->whereBetween('duration', $range);
        }
    }
    
    if ($request->has('category') && $request->category !== 'all') {
        $query->where('category', $request->category);
    }
    
    // Si vous voulez filtrer par source (IA ou standard)
    if ($request->has('source') && $request->source !== 'all') {
        if ($request->source === 'ai') {
            $query->where('is_ai_generated', true);
        } else if ($request->source === 'standard') {
            $query->where('is_ai_generated', false);
        }
    }
    
    $courses = $query->get();
    
    // Le reste du code reste identique...
    // Récupérer le progrès de l'utilisateur
    $userProgress = [];
    if (auth()->check()) {
        $userId = auth()->id();
        
        // Récupérer toutes les leçons complétées pour l'utilisateur
        $completedLessons = CompletedLesson::where('user_id', $userId)
            ->join('course_lessons', 'completed_lessons.lesson_id', '=', 'course_lessons.id')
            ->select('course_lessons.course_id', 'completed_lessons.lesson_id')
            ->get();
            
        // Récupérer le nombre total de leçons par cours
        $lessonsCount = CourseLesson::select('course_id', DB::raw('count(*) as total'))
            ->groupBy('course_id')
            ->pluck('total', 'course_id')
            ->toArray();
            
        // Calculer le progrès pour chaque cours
        $courseProgress = [];
        foreach ($completedLessons as $lesson) {
            $courseId = $lesson->course_id;
            
            if (!isset($courseProgress[$courseId])) {
                $courseProgress[$courseId] = [
                    'completedLessons' => [],
                    'total' => $lessonsCount[$courseId] ?? 0,
                    'progress' => 0
                ];
            }
            
            $courseProgress[$courseId]['completedLessons'][] = $lesson->lesson_id;
        }
        
        // Calculer le pourcentage de progression
        foreach ($courseProgress as $courseId => $progress) {
            $total = $progress['total'];
            $completed = count($progress['completedLessons']);
            
            $courseProgress[$courseId]['progress'] = $total > 0 
                ? round(($completed / $total) * 100) 
                : 0;
        }
        
        $userProgress = $courseProgress;
    }
    
    return response()->json([
        'courses' => $courses,
        'userProgress' => $userProgress
    ]);
}
    
    /**
     * Afficher un cours spécifique
     */
    public function show($id)
    {
        $course = Course::with([
            'lessons' => function($query) {
                $query->select('id', 'course_id', 'title', 'content', 'video_url', 'order')
                      ->orderBy('order', 'asc');
            },
            'ingredients'
        ])->findOrFail($id);
        
        // Vérifiez que le contenu est bien présent
        foreach($course->lessons as $lesson) {
            if(empty($lesson->content)) {
                \Log::warning("Leçon sans contenu détectée: Cours ID {$course->id}, Leçon ID {$lesson->id}");
            }
        }

        
        $userProgress = null;
        
        if (auth()->check()) {
            $userId = auth()->id();
            
            // Récupérer les leçons complétées
            $completedLessons = CompletedLesson::where('user_id', $userId)
                ->join('course_lessons', 'completed_lessons.lesson_id', '=', 'course_lessons.id')
                ->where('course_lessons.course_id', $id)
                ->pluck('lesson_id')
                ->toArray();
                
            // Calculer la progression
            $totalLessons = $course->lessons->count();
            $completedCount = count($completedLessons);
            
            $userProgress = [
                'completedLessons' => $completedLessons,
                'progress' => $totalLessons > 0 ? round(($completedCount / $totalLessons) * 100) : 0
            ];
        }
        
        return response()->json([
            'course' => $course,
            'userProgress' => $userProgress
        ]);
    }
    
    /**
     * Marquer une leçon comme complétée
     */
    public function completeLesson(Request $request, $courseId, $lessonId)
    {
        $userId = auth()->id();
        
        // Vérifier que la leçon existe et appartient au cours
        $lesson = CourseLesson::where('id', $lessonId)
            ->where('course_id', $courseId)
            ->firstOrFail();
        
        // Enregistrer la leçon comme complétée
        CompletedLesson::updateOrCreate(
            ['user_id' => $userId, 'lesson_id' => $lessonId],
            ['user_id' => $userId, 'lesson_id' => $lessonId]
        );
        
        // Mettre à jour ou créer le progrès de l'utilisateur
        UserCourseProgress::updateOrCreate(
            ['user_id' => $userId, 'course_id' => $courseId],
            ['last_completed_lesson_id' => $lessonId]
        );
        
        // Calculer le nouveau progrès
        $totalLessons = CourseLesson::where('course_id', $courseId)->count();
        $completedLessons = CompletedLesson::where('user_id', $userId)
            ->join('course_lessons', 'completed_lessons.lesson_id', '=', 'course_lessons.id')
            ->where('course_lessons.course_id', $courseId)
            ->count();
            // return response()->json([
            //     'message' => 'Ingrédients ajoutés à votre inventaire',
            //     'ingredients' => $addedIngredients
            // ]);

            $progress = $totalLessons > 0 ? round(($completedLessons / $totalLessons) * 100) : 0;
    
            return response()->json([
                'message' => 'Leçon marquée comme terminée',
                'progress' => $progress,
                'completedLessons' => CompletedLesson::where('user_id', $userId)
                    ->join('course_lessons', 'completed_lessons.lesson_id', '=', 'course_lessons.id')
                    ->where('course_lessons.course_id', $courseId)
                    ->pluck('lesson_id')
            ]);
        }
        
        /**
         * Recommander des cours en fonction des ingrédients dans l'inventaire de l'utilisateur
         */
        public function getRecommendedCourses()
        {
            $userId = auth()->id();
            
            // Récupérer les ingrédients de l'utilisateur
            $userIngredients = AvailableIngredient::where('user_id', $userId)
            ->pluck('name')
            ->toArray();
                
            if (empty($userIngredients)) {
                return response()->json(['courses' => []]);
            }
                
            // Trouver les cours qui utilisent les ingrédients de l'utilisateur
            $coursesWithMatchingIngredients = Course::with(['ingredients', 'lessons'])
                ->whereHas('ingredients', function($query) use ($userIngredients) {
                    $query->whereIn('name', $userIngredients);
                })
                ->get();
                
            // Calculer le score de correspondance pour chaque cours
            $recommendedCourses = $coursesWithMatchingIngredients->map(function($course) use ($userIngredients) {
                $courseIngredients = $course->ingredients->pluck('name')->toArray();
                $matchingCount = count(array_intersect($courseIngredients, $userIngredients));
                $totalIngredients = count($courseIngredients);
                
                $course->match_score = $totalIngredients > 0 
                    ? round(($matchingCount / $totalIngredients) * 100) 
                    : 0;
                    
                return $course;
            })
            ->sortByDesc('match_score')
            ->values()
            ->take(5);
            
            return response()->json(['courses' => $recommendedCourses]);
        }
        
        /**
         * Récupérer les cours populaires (les plus suivis)
         */
        public function getPopularCourses()
        {
            $popularCourses = Course::withCount('userProgress')
                ->orderByDesc('user_progress_count')
                ->take(5)
                ->get();
                
            return response()->json(['courses' => $popularCourses]);
        }

        
    }