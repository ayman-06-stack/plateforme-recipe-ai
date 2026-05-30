<?php


// app/Models/CourseIngredient.php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CourseIngredient extends Model
{
    use HasFactory;

    protected $fillable = [
        'course_id',
        'name',
        'quantity'
    ];

    public function course()
    {
        return $this->belongsTo(Course::class);
    }
}