<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up()
    {
        Schema::create('generated_recipes', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('image')->nullable();
            $table->integer('ready_in_minutes')->nullable();
            $table->integer('servings')->nullable();
            $table->float('match_score')->nullable();
            $table->text('all_ingredients')->nullable(); // Stocké en JSON
            $table->text('missing_ingredients')->nullable(); // Stocké en JSON
            $table->text('instructions')->nullable(); // Stocké en JSON
            $table->string('source_url')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('generated_recipes');
    }
};
