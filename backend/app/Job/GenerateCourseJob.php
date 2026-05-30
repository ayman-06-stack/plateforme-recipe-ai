<?php

namespace App\Jobs;

use App\Models\Course;
use App\Models\CourseLesson;
use App\Services\CourseGeneratorService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class GenerateCourseJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $params;
    protected $userId;
    protected $courseId;

    /**
     * Create a new job instance.
     *
     * @param array $params
     * @param int $userId
     * @return void
     */
    public function __construct(array $params, int $userId)
    {
        $this->params = $params;
        $this->userId = $userId;
        $this->courseId = $params['course_id'] ?? null;
    }

    /**
     * Execute the job.
     *
     * @param CourseGeneratorService $generator
     * @return void
     */
    public function handle(CourseGeneratorService $generator)
    {
        try {
            // Récupérer le cours existant
            $course = Course::findOrFail($this->courseId);
            
            // Mettre à jour le statut en "processing"
            $course->update(['generation_status' => 'processing']);
            
            // Générer la structure du cours
            $courseData = $generator->generateCourseStructure(
                $this->params['title'] ?? null,
                $this->params['category'] ?? 'basiques',
                $this->params['difficulty'] ?? 'débutant',
                $this->params['ingredients'] ?? []
            );
            
            // Mettre à jour les données du cours
            $course->update([
                'title' => $courseData['title'],
                'description' => $courseData['description'],
                'duration' => $courseData['duration'],
                'image_url' => $generator->getRandomImageForCategory($this->params['category'] ?? 'basiques')
            ]);
            
            // Ajouter les ingrédients
            if (!empty($this->params['ingredients'])) {
                foreach ($this->params['ingredients'] as $ingredient) {
                    $course->ingredients()->create([
                        'name' => $ingredient['name'],
                        'quantity' => $ingredient['quantity'] ?? null
                    ]);
                }
            }
            
            // Générer et ajouter les leçons
            foreach ($courseData['lessons'] as $index => $lessonData) {
                $lessonContent = $generator->generateLessonContent(
                    $course->title,
                    $lessonData['title'],
                    $this->params['difficulty'] ?? 'débutant',
                    $this->params['ingredients'] ?? []
                );
                
                // Stocker la leçon avec son contenu
                CourseLesson::create([
                    'course_id' => $course->id,
                    'title' => $lessonData['title'],
                    'content' => $lessonContent['content'],
                    'video_url' => $generator->getVideoPlaceholder($this->params['category'] ?? 'basiques', $index),
                    'order' => $index + 1
                ]);
            }
            
            // Marquer le cours comme complété
            // $course->update(['generation_status' => 'completed']);
            
            $course = Course::find($this->courseId);
            $course->generation_status = 'completed';
            $course->save();
        
        
            // Notifier l'utilisateur si nécessaire
            // Vous pourriez ajouter un système de notification ici
            
        } catch (\Exception $e) {
            // En cas d'erreur, mettre à jour le statut du cours
            if ($this->courseId) {
                Course::where('id', $this->courseId)->update([
                    'generation_status' => 'failed',
                    'description' => 'Une erreur est survenue lors de la génération. Veuillez réessayer.'
                ]);
            }
            
            Log::error('Erreur lors de la génération de cours (Job)', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'params' => $this->params,
                'userId' => $this->userId
            ]);
            
            // Relancer l'exception pour qu'elle soit gérée par le système de file d'attente
            throw $e;
        }
    }
}