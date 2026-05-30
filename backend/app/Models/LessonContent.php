<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LessonContent extends Model
{
    use HasFactory;

    protected $fillable = ['lesson_id', 'content', 'created_at', 'updated_at'];

    /**
     * Obtenir la leçon associée à ce contenu
     */
    public function lesson()
    {
        return $this->belongsTo(CourseLesson::class, 'lesson_id');
    }
    
    /**
     * Accessor pour formater le contenu automatiquement si nécessaire
     */
    public function getFormattedContentAttribute()
    {
        if (empty($this->content)) {
            return null;
        }
        
        // Détection automatique de JSON
        if (is_string($this->content) && (substr($this->content, 0, 1) === '{' || substr($this->content, 0, 1) === '[')) {
            try {
                $decoded = json_decode($this->content, true);
                
                // Si c'est un JSON valide
                if (json_last_error() === JSON_ERROR_NONE) {
                    // Si le format contient un champ html ou content
                    if (isset($decoded['html'])) {
                        return $decoded['html'];
                    }
                    
                    if (isset($decoded['content'])) {
                        return $decoded['content'];
                    }
                    
                    // Si le format est un tableau de sections
                    if (isset($decoded['sections'])) {
                        $html = '';
                        
                        foreach ($decoded['sections'] as $section) {
                            $title = $section['title'] ?? '';
                            $text = $section['text'] ?? '';
                            
                            if (!empty($title)) {
                                $html .= "<h2>{$title}</h2>";
                            }
                            
                            if (!empty($text)) {
                                $html .= "<div>{$text}</div>";
                            }
                        }
                        
                        return $html;
                    }
                }
            } catch (\Exception $e) {
                // En cas d'erreur, retourner le contenu brut
                \Log::warning('Erreur lors du décodage JSON du contenu', [
                    'error' => $e->getMessage(),
                    'lesson_id' => $this->lesson_id
                ]);
            }
        }
        
        // Par défaut, retourner le contenu tel quel
        return $this->content;
    }
}