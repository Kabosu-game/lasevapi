<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * LASÈV ART — « Créer. Exprimer. Exposer. Connecter. » : galerie communautaire des membres,
 * défis créatifs, catégories artistiques, profils créatifs, appréciations, commentaires,
 * favoris, abonnements, collaborations et signalements.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('art_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug', 64)->unique();
            $table->string('description')->nullable();
            $table->string('image')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('art_activities', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('emoji', 16)->nullable();
            $table->string('mission', 500);
            $table->foreignId('art_category_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('art_challenges', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('number')->nullable();
            $table->string('title');
            $table->string('theme')->nullable();         // « L'identité »
            $table->string('subtitle')->nullable();      // « Défi créatif · Expression personnelle »
            $table->text('description')->nullable();
            $table->string('image')->nullable();
            $table->date('starts_at');
            $table->date('ends_at');
            $table->boolean('is_collaborative')->default(false);
            $table->boolean('is_published')->default(true);
            $table->timestamps();

            $table->index(['is_published', 'starts_at', 'ends_at']);
        });

        Schema::create('art_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('pseudonym', 60)->nullable();
            $table->string('bio', 500)->nullable();
            $table->string('avatar')->nullable();
            $table->timestamps();
        });

        Schema::create('art_works', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();            // son inspiration
            $table->string('media_type', 16);                   // photo, drawing, video, audio, text
            $table->json('media')->nullable();                  // chemins des fichiers
            $table->text('text_content')->nullable();           // œuvres écrites
            $table->foreignId('art_category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('art_challenge_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('art_activity_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 16)->default('draft');     // draft, pending, published, hidden
            $table->boolean('is_featured')->default(false);     // coup de cœur de l'équipe
            $table->timestamp('published_at')->nullable();
            $table->unsignedInteger('likes_count')->default(0);
            $table->unsignedInteger('comments_count')->default(0);
            $table->timestamps();

            $table->index(['status', 'published_at']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('art_work_collaborators', function (Blueprint $table) {
            $table->id();
            $table->foreignId('art_work_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['art_work_id', 'user_id']);
        });

        foreach (['art_likes', 'art_favorites'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->foreignId('art_work_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->timestamps();
                $table->unique(['art_work_id', 'user_id']);
            });
        }

        Schema::create('art_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('art_work_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->boolean('is_hidden')->default(false);
            $table->timestamps();
            $table->index(['art_work_id', 'is_hidden']);
        });

        Schema::create('art_follows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('follower_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('creator_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['follower_id', 'creator_id']);
        });

        Schema::create('art_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('art_work_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('art_comment_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('reason', 500)->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('art_inspirations', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('body')->nullable();
            $table->string('author')->nullable();
            $table->string('image')->nullable();
            $table->string('link')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $this->seed();
    }

    public function down(): void
    {
        foreach (['art_inspirations', 'art_reports', 'art_follows', 'art_comments', 'art_favorites', 'art_likes',
                     'art_work_collaborators', 'art_works', 'art_profiles', 'art_challenges', 'art_activities', 'art_categories'] as $table) {
            Schema::dropIfExists($table);
        }
        $position = DB::table('home_menu_items')->where('slug', 'art')->value('sort_order');
        DB::table('home_menu_items')->where('slug', 'art')->delete();
        if ($position !== null) {
            DB::table('home_menu_items')->where('sort_order', '>', $position)->decrement('sort_order');
        }
        DB::table('app_settings')->where('group', 'art')->delete();
    }

    private function seed(): void
    {
        $now = now();
        $stamp = ['created_at' => $now, 'updated_at' => $now];

        $categories = [
            ['Arts visuels', 'arts-visuels', 'Dessin, peinture, illustration'],
            ['Photographie', 'photographie', 'Portrait, nature, paysage'],
            ['Écriture', 'ecriture', 'Poésie, textes, récits'],
            ['Performance', 'performance', 'Danse, théâtre, expression'],
            ['Musique', 'musique', 'Chant, composition, instruments'],
            ['Artisanat', 'artisanat', 'Création manuelle, sculpture, objets'],
        ];
        $categoryIds = [];
        foreach ($categories as $i => [$name, $slug, $description]) {
            $categoryIds[$slug] = DB::table('art_categories')->insertGetId([
                'name' => $name, 'slug' => $slug, 'description' => $description, 'sort_order' => $i + 1, 'is_active' => true,
            ] + $stamp);
        }

        $activities = [
            ['Dessin', '🎨', 'Dessiner quelque chose qui représente la paix intérieure', 'arts-visuels'],
            ['Écriture', '✍🏾', 'Écrire un texte sur la personne que tu veux devenir', 'ecriture'],
            ['Photographie', '📸', 'Photographier quelque chose que les autres ne remarquent pas', 'photographie'],
            ['Expression', '🎭', 'Faire une vidéo de 60 secondes pour exprimer une émotion', 'performance'],
            ['Musique', '🎵', 'Créer un rythme, chanter ou inventer une mélodie', 'musique'],
            ['Imagination', '🧠', 'Inventer un objet qui pourrait changer la vie des gens', 'arts-visuels'],
            ['Nature', '🌿', 'Créer une œuvre à partir d\'éléments inspirés de la nature', 'artisanat'],
        ];
        foreach ($activities as $i => [$title, $emoji, $mission, $category]) {
            DB::table('art_activities')->insert([
                'title' => $title, 'emoji' => $emoji, 'mission' => $mission, 'art_category_id' => $categoryIds[$category],
                'sort_order' => $i + 1, 'is_active' => true,
            ] + $stamp);
        }

        // Un défi par semaine, à partir de la semaine en cours.
        $challenges = [
            ['Qui es-tu lorsque personne ne te regarde ?', 'L\'identité', 'Défi créatif · Expression personnelle',
                'Crée une œuvre, une photographie, un texte ou une vidéo qui représente la personne que tu es lorsque tu n\'as plus besoin de plaire, de prouver ou de prétendre.', false],
            ['Ce que la nature nous enseigne', 'La nature', 'Défi créatif · Nature',
                'Crée à partir de ce que la nature t\'enseigne : une feuille, une pierre, la lumière, le vent. Montre ce qu\'elle t\'a appris.', false],
            ['Invente ce qui n\'existe pas', 'L\'imagination', 'Défi créatif · Imagination',
                'Invente quelque chose qui n\'existe pas encore : un objet, un lieu, une créature, une histoire. Donne-lui une forme.', false],
            ['Transforme une émotion', 'L\'émotion', 'Défi créatif · Émotions',
                'Choisis une émotion que tu as ressentie cette semaine et transforme-la en création.', false],
            ['Représente ton avenir', 'La vision', 'Défi créatif · Vision',
                'Représente l\'avenir que tu construis : ce que tu vois, ce que tu ressens, qui tu deviens.', false],
            ['Créer à deux', 'La connexion', 'Défi créatif · Collaboration',
                'Crée une œuvre avec un autre membre de LASÈV. Ajoute-le comme collaborateur lors de la publication.', true],
        ];
        $start = $now->copy()->startOfWeek();
        foreach ($challenges as $i => [$title, $theme, $subtitle, $description, $collaborative]) {
            DB::table('art_challenges')->insert([
                'number' => $i + 1,
                'title' => $title,
                'theme' => $theme,
                'subtitle' => $subtitle,
                'description' => $description,
                'starts_at' => $start->copy()->addWeeks($i)->toDateString(),
                'ends_at' => $start->copy()->addWeeks($i)->addDays(6)->toDateString(),
                'is_collaborative' => $collaborative,
                'is_published' => true,
            ] + $stamp);
        }

        foreach ([
            ['Commence avant d\'être prêt', 'Personne ne naît artiste. On le devient en créant, une fois, puis une autre. Ta première création n\'a pas besoin d\'être belle : elle a besoin d\'exister.'],
            ['Regarde autrement', 'Choisis un objet banal autour de toi et observe-le pendant une minute. Sa forme, son ombre, son histoire. L\'inspiration commence souvent là où l\'on ne regarde plus.'],
            ['Créer, c\'est se rencontrer', 'Chaque œuvre dit quelque chose de toi que les mots ne disent pas. Laisse parler tes mains, ta voix, ton regard.'],
        ] as $i => [$title, $body]) {
            DB::table('art_inspirations')->insert([
                'title' => $title, 'body' => $body, 'author' => 'LASÈV', 'sort_order' => $i + 1, 'is_active' => true,
            ] + $stamp);
        }

        if (!DB::table('home_menu_items')->where('slug', 'art')->exists()) {
            DB::table('home_menu_items')->where('sort_order', '>=', 3)->increment('sort_order');
            DB::table('home_menu_items')->insert([
                'slug' => 'art', 'name' => 'LASÈV ART', 'sort_order' => 3, 'is_visible' => true,
            ] + $stamp);
        }

        foreach ([
            ['art_tagline', 'Créer. Exprimer. Exposer. Connecter.', 'text', 'Devise', 'Affichée en haut de LASÈV ART.'],
            ['art_subtitle', 'La galerie des talents', 'text', 'Sous-titre', 'Affiché sous « LASÈV ART ».'],
            ['art_intro', 'Une galerie vivante où chaque membre, artiste ou débutant, peut créer, exposer ses réalisations et suivre son évolution.', 'textarea', 'Présentation', 'Texte d\'accueil de LASÈV ART.'],
            ['art_space_create', 'Défis créatifs, exercices, missions et activités proposées par LASÈV.', 'text', 'Espace « Créer »', 'Description de l\'espace Créer.'],
            ['art_space_gallery', 'Exposition publique des créations de tous les membres.', 'text', 'Espace « Galerie »', 'Description de l\'espace Galerie.'],
            ['art_space_community', 'Découvrir les créateurs, suivre leurs univers et se connecter.', 'text', 'Espace « Communauté »', 'Description de l\'espace Communauté.'],
            ['art_space_inspiration', 'Découvrir des talents, des créations et des œuvres qui inspirent.', 'text', 'Espace « Inspiration »', 'Description de l\'espace Inspiration.'],
            ['art_requires_approval', '0', 'boolean', 'Valider les œuvres avant publication', 'Si activé, les œuvres soumises attendent la validation d\'un administrateur avant d\'apparaître dans la galerie.'],
        ] as [$key, $value, $type, $label, $description]) {
            if (!DB::table('app_settings')->where('key', $key)->exists()) {
                DB::table('app_settings')->insert([
                    'key' => $key, 'value' => $value, 'type' => $type, 'group' => 'art', 'label' => $label, 'description' => $description,
                ] + $stamp);
            }
        }
    }
};
