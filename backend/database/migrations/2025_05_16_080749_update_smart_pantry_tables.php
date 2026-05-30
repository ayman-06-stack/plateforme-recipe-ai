<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class UpdateSmartPantryTables extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // Mettre à jour la table available_ingredients
        if (Schema::hasTable('available_ingredients')) {
            Schema::table('available_ingredients', function (Blueprint $table) {
                // Vérifier et ajouter la colonne quantity si manquante
                if (!Schema::hasColumn('available_ingredients', 'quantity')) {
                    $table->float('quantity')->default(1)->after('name');
                }
                
                // Vérifier et ajouter la colonne unit si manquante
                if (!Schema::hasColumn('available_ingredients', 'unit')) {
                    $table->string('unit')->nullable()->after('quantity');
                }
                
                // Vérifier et ajouter la colonne expiration_date si manquante
                if (!Schema::hasColumn('available_ingredients', 'expiration_date')) {
                    $table->date('expiration_date')->nullable()->after('unit');
                }
            });
        }

        // Vérifier si la table recipe_ingredients existe et la créer sinon
        if (!Schema::hasTable('recipe_ingredients')) {
            Schema::create('recipe_ingredients', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('recipe_id');
                $table->string('ingredient_name');
                $table->float('quantity')->nullable();
                $table->string('unit')->nullable();
                $table->timestamps();
                
                $table->foreign('recipe_id')->references('id')->on('recipes')->onDelete('cascade');
            });
        } else {
            // Mettre à jour la table recipe_ingredients si elle existe déjà
            Schema::table('recipe_ingredients', function (Blueprint $table) {
                // Vérifier et ajouter les colonnes si manquantes
                if (!Schema::hasColumn('recipe_ingredients', 'ingredient_name')) {
                    $table->string('ingredient_name')->after('recipe_id');
                }
                
                if (!Schema::hasColumn('recipe_ingredients', 'quantity')) {
                    $table->float('quantity')->nullable()->after('ingredient_name');
                }
                
                if (!Schema::hasColumn('recipe_ingredients', 'unit')) {
                    $table->string('unit')->nullable()->after('quantity');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        // Ne supprime pas les colonnes au rollback pour éviter la perte de données
        // Si vous souhaitez quand même annuler ces changements, décommentez le code ci-dessous
        
        /*
        if (Schema::hasTable('available_ingredients')) {
            Schema::table('available_ingredients', function (Blueprint $table) {
                if (Schema::hasColumn('available_ingredients', 'quantity')) {
                    $table->dropColumn('quantity');
                }
                if (Schema::hasColumn('available_ingredients', 'unit')) {
                    $table->dropColumn('unit');
                }
                if (Schema::hasColumn('available_ingredients', 'expiration_date')) {
                    $table->dropColumn('expiration_date');
                }
            });
        }
        
        // Ne pas supprimer la table recipe_ingredients si elle a été créée précédemment
        // Mais seulement supprimer les colonnes ajoutées si nécessaire
        if (Schema::hasTable('recipe_ingredients')) {
            Schema::table('recipe_ingredients', function (Blueprint $table) {
                // Seulement supprimer les colonnes si elles ont été ajoutées par cette migration
                // Ce qui est difficile à déterminer, donc commenté par défaut
            });
        }
        */
    }
}