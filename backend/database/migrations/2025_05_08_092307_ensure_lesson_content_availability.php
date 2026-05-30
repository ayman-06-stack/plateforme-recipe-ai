<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

class EnsureLessonContentAvailability extends Migration
{
    /**
     * Run the migration.
     *
     * @return void
     */
    public function up()
    {
        // Vérifier si la table lesson_contents existe
        if (!Schema::hasTable('lesson_contents')) {
            // Créer la table si elle n'existe pas
            Schema::create('lesson_contents', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('lesson_id');
                $table->longText('content')->nullable();
                $table->timestamps();
                
                $table->foreign('lesson_id')->references('id')->on('course_lessons')->onDelete('cascade');
                $table->index('lesson_id');
            });
            
            // Copier les contenus existants des leçons vers la nouvelle table
            $lessons = DB::table('course_lessons')->whereNotNull('content')->get();
            foreach ($lessons as $lesson) {
                if (!empty($lesson->content)) {
                    DB::table('lesson_contents')->insert([
                        'lesson_id' => $lesson->id,
                        'content' => $lesson->content,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }

        // S'assurer que la colonne content existe dans la table course_lessons
        if (!Schema::hasColumn('course_lessons', 'content')) {
            Schema::table('course_lessons', function (Blueprint $table) {
                $table->longText('content')->nullable()->after('title');
            });
        }
    }

    /**
     * Reverse the migration.
     *
     * @return void
     */
    public function down()
    {
        // Ne rien faire pour ne pas risquer de perdre des données
    }
}