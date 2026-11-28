<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * LASÈV FITNESS CENTER : les espaces sportifs (Sport à la maison, Yoga, Vélo sur place),
 * les niveaux et récompenses de « Mes performances » et les textes d'accueil, gérés dans l'admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fitness_categories', function (Blueprint $table) {
            $table->id();
            $table->string('key', 32)->unique();       // valeur de fitness_programs.category
            $table->string('name');
            $table->string('description')->nullable();
            $table->string('image')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('fitness_milestones', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 16)->default('badge');     // level | badge
            $table->string('metric', 24)->default('sessions'); // sessions, minutes, streak, programs
            $table->unsignedInteger('threshold')->default(1);
            $table->string('name');
            $table->string('description', 500)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $now = now();
        $stamp = ['created_at' => $now, 'updated_at' => $now];

        foreach ([
            ['home', 'Sport à la maison', 'Renforcement musculaire et condition physique'],
            ['yoga', 'Yoga', 'Souplesse, équilibre et respiration'],
            ['bike', 'Vélo sur place', 'Endurance et activité cardiovasculaire'],
        ] as $i => [$key, $name, $description]) {
            DB::table('fitness_categories')->insert([
                'key' => $key, 'name' => $name, 'description' => $description, 'sort_order' => $i + 1, 'is_active' => true,
            ] + $stamp);
        }
        // Les anciens « entraînements sportifs » deviennent le Sport à la maison.
        DB::table('fitness_programs')->where('category', 'training')->update(['category' => 'home']);

        $milestones = [
            ['level', 'sessions', 0, 'Débutant', 'Tu poses les bases de ta pratique.'],
            ['level', 'sessions', 5, 'Régulier', 'Le sport commence à faire partie de ta semaine.'],
            ['level', 'sessions', 15, 'Engagé', 'Ta discipline se voit dans ta régularité.'],
            ['level', 'sessions', 30, 'Athlète', 'Ton corps et ton mental avancent ensemble.'],
            ['level', 'sessions', 60, 'Maître de la discipline', 'Tu as fait de l\'effort une habitude.'],
            ['badge', 'sessions', 1, 'Premier pas', 'Ta première séance est faite : le plus dur est derrière toi.'],
            ['badge', 'sessions', 10, '10 séances', 'Dix séances réalisées.'],
            ['badge', 'streak', 3, '3 jours d\'affilée', 'Trois jours d\'entraînement sans interruption.'],
            ['badge', 'streak', 7, 'Une semaine de feu', 'Sept jours d\'affilée.'],
            ['badge', 'minutes', 300, '5 heures d\'effort', 'Cinq heures d\'entraînement au total.'],
            ['badge', 'programs', 1, 'Programme accompli', 'Toutes les leçons d\'un programme réalisées.'],
            ['badge', 'programs', 3, 'Trois programmes', 'Trois programmes menés jusqu\'au bout.'],
        ];
        foreach ($milestones as $i => [$kind, $metric, $threshold, $name, $description]) {
            DB::table('fitness_milestones')->insert([
                'kind' => $kind, 'metric' => $metric, 'threshold' => $threshold, 'name' => $name,
                'description' => $description, 'sort_order' => $i + 1, 'is_active' => true,
            ] + $stamp);
        }

        foreach ([
            ['fitness_title', 'LASÈV FITNESS CENTER', 'text', 'Titre', 'En haut du Fitness Center.'],
            ['fitness_subtitle', 'Espace sportif', 'text', 'Sous-titre', 'Sous le titre.'],
            ['fitness_tagline', 'Transforme ton corps.', 'text', 'Accroche', 'Grande phrase d\'accroche.'],
            ['fitness_intro', 'Entraîne ton corps, développe ta discipline et dépasse progressivement tes limites.', 'textarea', 'Présentation', 'Texte sous l\'accroche.'],
        ] as [$key, $value, $type, $label, $description]) {
            if (!DB::table('app_settings')->where('key', $key)->exists()) {
                DB::table('app_settings')->insert([
                    'key' => $key, 'value' => $value, 'type' => $type, 'group' => 'fitness', 'label' => $label, 'description' => $description,
                ] + $stamp);
            }
        }
    }

    public function down(): void
    {
        DB::table('fitness_programs')->whereIn('category', ['home', 'bike'])->update(['category' => 'training']);
        Schema::dropIfExists('fitness_milestones');
        Schema::dropIfExists('fitness_categories');
        DB::table('app_settings')->where('group', 'fitness')->delete();
    }
};
