<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

class OptimizeLessonContentStorage extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // 1. Créer une table séparée pour les contenus volumineux
       
        
        // 2. Modifier la table course_lessons pour indiquer le statut du contenu
        Schema::table('course_lessons', function (Blueprint $table) {
            // Champ pour indiquer si le contenu est stocké directement ou dans la table liée
            $table->string('content_storage')->default('inline')->after('content');
            
            // Champ pour le statut de génération du contenu
            $table->string('generation_status')->default('completed')->after('content_storage');
            
            // Changement de type de contenu - optionnel, à adapter selon votre cas
            // $table->text('content')->change(); // Si vous voulez réduire la taille du champ content
        });
        
        // 3. Migration des données volumineuses vers la nouvelle table
        $this->migrateVoluminousContent();
    }
    
    /**
     * Migrate large contents to the dedicated table
     */
    private function migrateVoluminousContent()
    {
        // Définir une taille limite pour considérer qu'un contenu est volumineux (par exemple 10 Ko)
        $sizeThreshold = 10 * 1024; // 10 Ko
        
        $lessons = DB::table('course_lessons')->get();
        
        foreach ($lessons as $lesson) {
            // Si le contenu est volumineux
            if ($lesson->content && strlen($lesson->content) > $sizeThreshold) {
                // Stocker dans la nouvelle table
                DB::table('lesson_contents')->insert([
                    'lesson_id' => $lesson->id,
                    'content' => $lesson->content,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                
                // Mettre à jour la référence dans la table principale
                DB::table('course_lessons')
                    ->where('id', $lesson->id)
                    ->update([
                        'content' => null, // Libérer l'espace
                        'content_storage' => 'external',
                        'updated_at' => now(),
                    ]);
            } else {
                // Contenu de taille normale, mettre à jour uniquement le type de stockage
                DB::table('course_lessons')
                    ->where('id', $lesson->id)
                    ->update([
                        'content_storage' => 'inline',
                        'updated_at' => now(),
                    ]);
            }
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        // Restaurer les contenus dans la table principale
        $externalContents = DB::table('lesson_contents')->get();
        
        foreach ($externalContents as $content) {
            DB::table('course_lessons')
                ->where('id', $content->lesson_id)
                ->update([
                    'content' => $content->content,
                    'updated_at' => now(),
                ]);
        }
        
        // Supprimer les champs ajoutés
        Schema::table('course_lessons', function (Blueprint $table) {
            $table->dropColumn('content_storage');
            $table->dropColumn('generation_status');
        });
        
        // Supprimer la table de contenu
        Schema::dropIfExists('lesson_contents');
    }
}