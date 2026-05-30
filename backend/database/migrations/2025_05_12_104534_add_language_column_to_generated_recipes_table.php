<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddLanguageColumnToGeneratedRecipesTable extends Migration
{
    public function up()
    {
        Schema::table('generated_recipes', function (Blueprint $table) {
            $table->string('language', 10)->default('en')->after('source_url');
        });
    }

    public function down()
    {
        Schema::table('generated_recipes', function (Blueprint $table) {
            $table->dropColumn('language');
        });
    }
}