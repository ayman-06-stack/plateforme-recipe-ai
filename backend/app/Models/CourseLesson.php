<?php

// app/Models/CourseLesson.php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CourseLesson extends Model
{
    use HasFactory;

    protected $fillable = ['course_id', 'title', 'content', 'video_url', 'order', 'content_storage', 'generation_status'];

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function lessonContent()
    {
        return $this->hasOne(LessonContent::class, 'lesson_id');
    }
    
    public function completedByUsers()
    {
        return $this->hasMany(CompletedLesson::class, 'lesson_id');
    }

    public function isCompletedBy($userId)
    {
        return $this->completedByUsers()->where('user_id', $userId)->exists();
    }
}