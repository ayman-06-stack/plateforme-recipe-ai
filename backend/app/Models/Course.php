<?php
// app/Models/Course.php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Course extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'description',
        'image_url',
        'difficulty',
        'duration',
        'category',
        'recipe_id',
        'is_ai_generated',
        'generation_status',
        'user_id',
    ];

    
    protected $casts = [
        'is_ai_generated' => 'boolean'
    ];
    
    protected $appends = ['lessons_count'];

    
    public function lessons()
    {
        return $this->hasMany(CourseLesson::class)->orderBy('order');
    }

    public function ingredients()
    {
        return $this->hasMany(CourseIngredient::class);
    }

    public function recipe()
    {
        return $this->belongsTo(GeneratedRecipe::class, 'recipe_id');
    }

    public function userProgress()
    {
        return $this->hasMany(UserCourseProgress::class);
    }

    public function getLessonsCountAttribute()
    {
        return $this->lessons()->count();
    }

    public function scopeFilterBySource($query, $source)
    {
        if ($source === 'ai') {
            return $query->where('is_ai_generated', true);
        } elseif ($source === 'standard') {
            return $query->where('is_ai_generated', false);
        }
        
        return $query;
    }


    public function isReady()
    {
        return $this->generation_status === 'completed';
    }
    public function isGenerating()
    {
        return in_array($this->generation_status, ['pending', 'processing']);
    }

    
}