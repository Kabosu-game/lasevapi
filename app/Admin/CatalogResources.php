<?php

namespace App\Admin;

use App\Models\ArtActivity;
use App\Models\ArtCategory;
use App\Models\ArtChallenge;
use App\Models\ArtInspiration;
use App\Models\Loa;
use App\Models\LoaLevel;
use App\Models\LoaMission;
use App\Models\LoaQuizAnswer;
use App\Models\LoaQuizQuestion;
use Illuminate\Support\Facades\DB;

/**
 * Contenus gérés par l'admin générique (Compagnons de Force et LASÈV ART) : modèle, champs du
 * formulaire, colonnes de la liste et filtres. Ajouter un champ ici suffit à l'afficher partout.
 */
class CatalogResources
{
    /** Sections du menu de l'admin : onglets affichés en haut des pages. */
    public const GROUPS = [
        'companions' => ['title' => 'Compagnons de Force', 'icon' => 'bi-stars'],
        'art' => ['title' => 'LASÈV ART', 'icon' => 'bi-palette'],
        'fitness' => ['title' => 'Fitness Center', 'icon' => 'bi-activity'],
    ];

    /** Réglages (app_settings) modifiables dans chaque section. */
    public const SETTINGS = [
        'companions' => ['companions_tagline', 'companions_principle', 'companions_hero_image', 'companions_missions_per_day'],
        'art' => ['art_tagline', 'art_subtitle', 'art_intro', 'art_space_create', 'art_space_gallery', 'art_space_community', 'art_space_inspiration', 'art_requires_approval'],
        'fitness' => ['fitness_title', 'fitness_subtitle', 'fitness_tagline', 'fitness_intro'],
    ];

    public static function names(): array
    {
        return array_keys(self::all());
    }

    public static function get(string $name): ?array
    {
        return self::all()[$name] ?? null;
    }

    /** @return array<string,array> */
    public static function forGroup(string $group): array
    {
        return array_filter(self::all(), fn ($r) => $r['group'] === $group);
    }

    public static function all(): array
    {
        $loaOptions = fn () => Loa::orderBy('sort_order')->orderBy('id')->pluck('name', 'id')->all();
        $categoryOptions = fn () => ArtCategory::orderBy('sort_order')->orderBy('id')->pluck('name', 'id')->all();

        return [
            // ---------- COMPAGNONS DE FORCE ----------
            'loas' => [
                'group' => 'companions',
                'model' => Loa::class,
                'title' => 'Compagnons (Loas)',
                'singular' => 'un compagnon',
                'icon' => 'bi-stars',
                'folder' => 'loas',
                'order' => [['sort_order', 'asc'], ['id', 'asc']],
                'help' => 'Chaque compagnon représente une force que l\'utilisateur apprend à développer en lui-même. Tous les textes de la fiche viennent d\'ici.',
                'columns' => [
                    ['', fn ($l) => ['image', $l->image_url]],
                    ['Compagnon', fn ($l) => ['html', '<strong style="color:' . e($l->color) . '">' . e($l->name) . '</strong><br><small class="text-muted">' . e($l->forces) . '</small>']],
                    ['Missions', fn ($l) => ['link', $l->missions()->count() . ' mission(s)', route('admin.catalog.index', ['resource' => 'loa-missions', 'loa_id' => $l->id])]],
                    ['Compagnon actif de', fn ($l) => ['text', DB::table('loa_user_progress')->where('loa_id', $l->id)->where('is_active', true)->count() . ' membre(s)']],
                    ['Missions accomplies', fn ($l) => ['text', (string) DB::table('loa_mission_completions')->where('loa_id', $l->id)->count()]],
                    ['Actif', fn ($l) => ['bool', $l->is_active]],
                ],
                'fields' => [
                    ['name', 'Nom', 'text', 'required|string|max:100', ['col' => 4, 'placeholder' => 'OGOU']],
                    ['slug', 'Identifiant (slug)', 'text', 'required|string|max:64|alpha_dash|unique:loas,slug,{id}', ['col' => 4, 'help' => 'Lettres, chiffres et tirets. Ne pas modifier une fois publié.']],
                    ['color', 'Couleur', 'color', 'required|string|regex:/^#[0-9A-Fa-f]{6}$/', ['col' => 2]],
                    ['sort_order', 'Ordre', 'number', 'nullable|integer|min:0|max:999', ['col' => 2]],
                    ['forces', 'Forces (sous le nom)', 'text', 'required|string|max:255', ['col' => 6, 'placeholder' => 'Force · Courage · Action']],
                    ['main_force', 'Force principale', 'text', 'required|string|max:255', ['col' => 6, 'placeholder' => 'Le courage d\'agir']],
                    ['intro', 'Phrase d\'introduction', 'text', 'required|string|max:255', ['col' => 6, 'placeholder' => 'Le pouvoir de passer de l\'intention à l\'action.']],
                    ['card_text', 'Phrase de la carte', 'text', 'nullable|string|max:255', ['col' => 6, 'placeholder' => 'Passe à l\'action et dépasse tes limites.']],
                    ['domains', 'Domaines d\'intervention', 'text', 'required|string|max:500', ['help' => 'Séparés par des virgules : discipline, sport, décision…']],
                    ['main_mission', 'Mission principale (citation)', 'textarea', 'nullable|string|max:500', ['rows' => 2]],
                    ['symbolism', 'Symbolique', 'textarea', 'nullable|string|max:3000', ['rows' => 3]],
                    ['suggestion_text', 'Explication lors d\'une suggestion', 'textarea', 'nullable|string|max:2000', ['rows' => 3, 'help' => 'Affichée sous « … t\'accompagnera aujourd\'hui. » quand LASÈV suggère ce compagnon.']],
                    ['messages', 'Messages de motivation', 'textarea', 'nullable|string|max:5000', ['rows' => 5, 'help' => 'Un message par ligne ; un message différent est affiché chaque jour. {prenom} est remplacé par le prénom.']],
                    ['image', 'Portrait', 'image', 'nullable|image|max:5120', ['col' => 4]],
                    ['animation', 'Animation (vidéo MP4/WebM)', 'file', 'nullable|file|mimes:mp4,webm,mov|max:51200', ['col' => 4, 'accept' => 'video/*', 'help' => 'Débloquée au niveau ci-contre.']],
                    ['animation_level', 'Niveau qui débloque l\'animation', 'number', 'required|integer|min:1|max:20', ['col' => 4, 'default' => 3]],
                    ['is_active', 'Visible dans l\'app', 'checkbox', 'boolean', ['default' => true]],
                ],
            ],
            'loa-missions' => [
                'group' => 'companions',
                'model' => LoaMission::class,
                'title' => 'Missions',
                'singular' => 'une mission',
                'icon' => 'bi-check2-square',
                'order' => [['loa_id', 'asc'], ['sort_order', 'asc'], ['id', 'asc']],
                'filters' => ['loa_id' => ['Compagnon', $loaOptions], 'category' => ['Catégorie', fn () => LoaMission::CATEGORIES]],
                'help' => 'Exercices physiques, mentaux, créatifs ou personnels proposés par chaque compagnon. Les missions du jour sont choisies parmi elles, selon le temps disponible.',
                'columns' => [
                    ['Compagnon', fn ($m) => ['text', $m->loa?->name]],
                    ['Mission', fn ($m) => ['html', '<strong>' . e($m->title) . '</strong><br><small class="text-muted">' . e(\Illuminate\Support\Str::limit($m->description, 110)) . '</small>']],
                    ['Catégorie', fn ($m) => ['badge', LoaMission::CATEGORIES[$m->category] ?? $m->category]],
                    ['Durée', fn ($m) => ['text', $m->duration_minutes . ' min']],
                    ['Points', fn ($m) => ['text', (string) $m->xp]],
                    ['Active', fn ($m) => ['bool', $m->is_active]],
                ],
                'fields' => [
                    ['loa_id', 'Compagnon', 'select', 'required|integer|exists:loas,id', ['col' => 6, 'options' => $loaOptions]],
                    ['category', 'Catégorie', 'select', 'required|in:' . implode(',', array_keys(LoaMission::CATEGORIES)), ['col' => 6, 'options' => fn () => LoaMission::CATEGORIES]],
                    ['title', 'Titre', 'text', 'required|string|max:255', []],
                    ['description', 'Consigne', 'textarea', 'required|string|max:3000', ['rows' => 4]],
                    ['duration_minutes', 'Durée (minutes)', 'number', 'required|integer|min:1|max:600', ['col' => 4, 'default' => 15, 'help' => 'Utilisée pour respecter le temps disponible indiqué par l\'utilisateur.']],
                    ['xp', 'Points de force gagnés', 'number', 'required|integer|min:0|max:1000', ['col' => 4, 'default' => 20]],
                    ['sort_order', 'Ordre', 'number', 'nullable|integer|min:0|max:999', ['col' => 4]],
                    ['is_active', 'Active', 'checkbox', 'boolean', ['default' => true]],
                ],
            ],
            'loa-levels' => [
                'group' => 'companions',
                'model' => LoaLevel::class,
                'title' => 'Niveaux',
                'singular' => 'un niveau',
                'icon' => 'bi-bar-chart-steps',
                'order' => [['xp_required', 'asc']],
                'help' => 'Chaque mission accomplie rapporte des points de force au compagnon concerné. Le portrait gagne une aura au niveau 2, s\'anime au niveau 3 et l\'animation vidéo d\'un compagnon se débloque au niveau choisi sur sa fiche.',
                'columns' => [
                    ['Niveau', fn ($l) => ['text', (string) $l->level]],
                    ['Nom', fn ($l) => ['text', $l->name]],
                    ['Points requis', fn ($l) => ['text', (string) $l->xp_required]],
                    ['Ce qui se débloque', fn ($l) => ['text', $l->description]],
                ],
                'fields' => [
                    ['level', 'Niveau', 'number', 'required|integer|min:1|max:50|unique:loa_levels,level,{id}', ['col' => 3]],
                    ['name', 'Nom', 'text', 'required|string|max:100', ['col' => 5]],
                    ['xp_required', 'Points requis', 'number', 'required|integer|min:0|max:1000000', ['col' => 4]],
                    ['description', 'Ce qui se débloque', 'textarea', 'nullable|string|max:500', ['rows' => 2]],
                ],
            ],
            'loa-quiz-questions' => [
                'group' => 'companions',
                'model' => LoaQuizQuestion::class,
                'title' => 'Questionnaire',
                'singular' => 'une question',
                'icon' => 'bi-question-circle',
                'order' => [['sort_order', 'asc'], ['id', 'asc']],
                'help' => 'Mode « suggestion intelligente » : LASÈV additionne les réponses qui orientent vers chaque compagnon. La question « temps disponible » sert à choisir des missions de la bonne durée.',
                'columns' => [
                    ['Question', fn ($q) => ['text', $q->question]],
                    ['Réponses', fn ($q) => ['link', $q->answers()->count() . ' réponse(s)', route('admin.catalog.index', ['resource' => 'loa-quiz-answers', 'loa_quiz_question_id' => $q->id])]],
                    ['Temps disponible', fn ($q) => ['bool', $q->is_time_question]],
                    ['Active', fn ($q) => ['bool', $q->is_active]],
                ],
                'fields' => [
                    ['question', 'Question', 'text', 'required|string|max:255', []],
                    ['sort_order', 'Ordre', 'number', 'nullable|integer|min:0|max:999', ['col' => 4]],
                    ['is_time_question', 'Question du temps disponible (les réponses indiquent des minutes)', 'checkbox', 'boolean', []],
                    ['is_active', 'Active', 'checkbox', 'boolean', ['default' => true]],
                ],
            ],
            'loa-quiz-answers' => [
                'group' => 'companions',
                'model' => LoaQuizAnswer::class,
                'title' => 'Réponses',
                'singular' => 'une réponse',
                'icon' => 'bi-list-check',
                'order' => [['loa_quiz_question_id', 'asc'], ['sort_order', 'asc'], ['id', 'asc']],
                'filters' => ['loa_quiz_question_id' => ['Question', fn () => LoaQuizQuestion::orderBy('sort_order')->pluck('question', 'id')->all()]],
                'columns' => [
                    ['Question', fn ($a) => ['text', $a->question?->question]],
                    ['Réponse', fn ($a) => ['text', $a->label]],
                    ['Oriente vers', fn ($a) => ['text', Loa::whereIn('id', (array) $a->loa_ids)->orderBy('sort_order')->pluck('name')->implode(', ') ?: '—']],
                    ['Poids', fn ($a) => ['text', (string) $a->weight]],
                    ['Minutes', fn ($a) => ['text', $a->minutes ? $a->minutes . ' min' : '—']],
                ],
                'fields' => [
                    ['loa_quiz_question_id', 'Question', 'select', 'required|integer|exists:loa_quiz_questions,id', ['options' => fn () => LoaQuizQuestion::orderBy('sort_order')->pluck('question', 'id')->all()]],
                    ['label', 'Réponse', 'text', 'required|string|max:255', ['col' => 8]],
                    ['sort_order', 'Ordre', 'number', 'nullable|integer|min:0|max:999', ['col' => 4]],
                    ['loa_ids', 'Compagnons vers lesquels oriente cette réponse', 'multiselect', 'nullable|array', ['options' => $loaOptions]],
                    ['weight', 'Poids', 'number', 'required|integer|min:1|max:10', ['col' => 6, 'default' => 1, 'help' => 'Points ajoutés à chaque compagnon coché.']],
                    ['minutes', 'Minutes disponibles', 'number', 'nullable|integer|min:1|max:600', ['col' => 6, 'help' => 'Uniquement pour la question du temps disponible.']],
                ],
            ],

            // ---------- FITNESS CENTER ----------
            'fitness-categories' => [
                'group' => 'fitness',
                'model' => \App\Models\FitnessCategory::class,
                'title' => 'Espaces sportifs',
                'singular' => 'un espace',
                'icon' => 'bi-grid-1x2',
                'folder' => 'fitness/categories',
                'order' => [['sort_order', 'asc'], ['id', 'asc']],
                'help' => 'Les espaces affichés sur la page d\'accueil du Fitness Center (01. Sport à la maison, 02. Yoga, 03. Vélo sur place…). Chaque programme est rangé dans un espace.',
                'columns' => [
                    ['', fn ($c) => ['image', $c->image_url]],
                    ['Espace', fn ($c) => ['html', '<strong>' . e($c->name) . '</strong><br><small class="text-muted">' . e($c->description) . '</small>']],
                    ['Programmes', fn ($c) => ['text', \App\Models\FitnessProgram::where('category', $c->key)->count() . ' programme(s)']],
                    ['Actif', fn ($c) => ['bool', $c->is_active]],
                ],
                'fields' => [
                    ['name', 'Nom', 'text', 'required|string|max:100', ['col' => 6, 'placeholder' => 'Vélo sur place']],
                    ['key', 'Identifiant', 'text', 'required|string|max:32|alpha_dash|unique:fitness_categories,key,{id}', ['col' => 6, 'help' => 'Ne pas modifier si des programmes l\'utilisent.']],
                    ['description', 'Description', 'text', 'nullable|string|max:255', ['placeholder' => 'Endurance et activité cardiovasculaire']],
                    ['image', 'Image', 'image', 'nullable|image|max:5120', ['col' => 6]],
                    ['sort_order', 'Ordre (numéro affiché)', 'number', 'nullable|integer|min:0|max:999', ['col' => 6]],
                    ['is_active', 'Visible dans l\'app', 'checkbox', 'boolean', ['default' => true]],
                ],
            ],
            'fitness-milestones' => [
                'group' => 'fitness',
                'model' => \App\Models\FitnessMilestone::class,
                'title' => 'Niveaux et récompenses',
                'singular' => 'un niveau ou une récompense',
                'icon' => 'bi-award',
                'order' => [['kind', 'desc'], ['metric', 'asc'], ['threshold', 'asc']],
                'filters' => ['kind' => ['Type', fn () => \App\Models\FitnessMilestone::KINDS]],
                'help' => '« Mes performances » : le niveau dépend du seuil atteint ; une récompense est obtenue dès que son seuil est atteint.',
                'columns' => [
                    ['Type', fn ($m) => ['badge', \App\Models\FitnessMilestone::KINDS[$m->kind] ?? $m->kind]],
                    ['Nom', fn ($m) => ['html', '<strong>' . e($m->name) . '</strong><br><small class="text-muted">' . e($m->description) . '</small>']],
                    ['Condition', fn ($m) => ['text', $m->threshold . ' · ' . (\App\Models\FitnessMilestone::METRICS[$m->metric] ?? $m->metric)]],
                    ['Actif', fn ($m) => ['bool', $m->is_active]],
                ],
                'fields' => [
                    ['kind', 'Type', 'select', 'required|in:level,badge', ['col' => 4, 'options' => fn () => \App\Models\FitnessMilestone::KINDS]],
                    ['metric', 'Mesure', 'select', 'required|in:' . implode(',', array_keys(\App\Models\FitnessMilestone::METRICS)), ['col' => 4, 'options' => fn () => \App\Models\FitnessMilestone::METRICS]],
                    ['threshold', 'Seuil', 'number', 'required|integer|min:0|max:100000', ['col' => 4, 'default' => 1]],
                    ['name', 'Nom', 'text', 'required|string|max:255', []],
                    ['description', 'Description', 'textarea', 'nullable|string|max:500', ['rows' => 2]],
                    ['sort_order', 'Ordre', 'number', 'nullable|integer|min:0|max:999', ['col' => 4]],
                    ['is_active', 'Actif', 'checkbox', 'boolean', ['default' => true]],
                ],
            ],

            // ---------- LASÈV ART ----------
            'art-challenges' => [
                'group' => 'art',
                'model' => ArtChallenge::class,
                'title' => 'Défis créatifs',
                'singular' => 'un défi',
                'icon' => 'bi-trophy',
                'folder' => 'art/challenges',
                'order' => [['starts_at', 'desc'], ['id', 'desc']],
                'help' => 'Chaque défi donne une raison de créer. Pendant ses dates, les membres peuvent y participer ; ensuite, toutes les œuvres reçues forment son exposition.',
                'columns' => [
                    ['', fn ($c) => ['image', $c->image_url]],
                    ['Défi', fn ($c) => ['html', '<small class="text-muted">' . e($c->label()) . ' · ' . e($c->theme) . '</small><br><strong>' . e($c->title) . '</strong>']],
                    ['Dates', fn ($c) => ['text', $c->starts_at?->format('d/m/Y') . ' → ' . $c->ends_at?->format('d/m/Y')]],
                    ['Statut', fn ($c) => ['badge', !$c->is_published ? 'Brouillon' : ['upcoming' => 'À venir', 'open' => 'Ouvert', 'ended' => 'Terminé'][$c->status]]],
                    ['Œuvres', fn ($c) => ['link', $c->works()->where('status', 'published')->count() . ' œuvre(s)', route('admin.art-works.index', ['challenge' => $c->id])]],
                ],
                'fields' => [
                    ['number', 'Numéro', 'number', 'nullable|integer|min:1|max:99999', ['col' => 2, 'help' => '« Défi #001 »']],
                    ['theme', 'Thème', 'text', 'nullable|string|max:255', ['col' => 4, 'placeholder' => 'L\'identité']],
                    ['subtitle', 'Type de défi', 'text', 'nullable|string|max:255', ['col' => 6, 'placeholder' => 'Défi créatif · Expression personnelle']],
                    ['title', 'Titre', 'text', 'required|string|max:255', ['placeholder' => 'Qui es-tu lorsque personne ne te regarde ?']],
                    ['description', 'Consigne', 'textarea', 'nullable|string|max:5000', ['rows' => 4]],
                    ['starts_at', 'Début', 'date', 'required|date', ['col' => 4]],
                    ['ends_at', 'Fin', 'date', 'required|date|after_or_equal:starts_at', ['col' => 4]],
                    ['image', 'Image', 'image', 'nullable|image|max:5120', ['col' => 4]],
                    ['is_collaborative', 'Défi à plusieurs (créer avec un autre membre)', 'checkbox', 'boolean', []],
                    ['is_published', 'Publié (visible dans l\'app)', 'checkbox', 'boolean', ['default' => true]],
                ],
            ],
            'art-activities' => [
                'group' => 'art',
                'model' => ArtActivity::class,
                'title' => 'Activités « Créer »',
                'singular' => 'une activité',
                'icon' => 'bi-brush',
                'order' => [['sort_order', 'asc'], ['id', 'asc']],
                'help' => 'Exercices et missions créatives proposés dans l\'espace « Créer ».',
                'columns' => [
                    ['Activité', fn ($a) => ['text', trim($a->emoji . ' ' . $a->title)]],
                    ['Mission', fn ($a) => ['text', $a->mission]],
                    ['Catégorie', fn ($a) => ['text', $a->category?->name ?? '—']],
                    ['Active', fn ($a) => ['bool', $a->is_active]],
                ],
                'fields' => [
                    ['emoji', 'Emoji', 'text', 'nullable|string|max:16', ['col' => 2, 'placeholder' => '🎨']],
                    ['title', 'Activité', 'text', 'required|string|max:255', ['col' => 6, 'placeholder' => 'Dessin']],
                    ['art_category_id', 'Catégorie', 'select', 'nullable|integer|exists:art_categories,id', ['col' => 4, 'options' => $categoryOptions, 'empty' => 'Aucune']],
                    ['mission', 'Mission', 'textarea', 'required|string|max:500', ['rows' => 2]],
                    ['sort_order', 'Ordre', 'number', 'nullable|integer|min:0|max:999', ['col' => 4]],
                    ['is_active', 'Active', 'checkbox', 'boolean', ['default' => true]],
                ],
            ],
            'art-categories' => [
                'group' => 'art',
                'model' => ArtCategory::class,
                'title' => 'Catégories artistiques',
                'singular' => 'une catégorie',
                'icon' => 'bi-grid',
                'folder' => 'art/categories',
                'order' => [['sort_order', 'asc'], ['id', 'asc']],
                'columns' => [
                    ['', fn ($c) => ['image', $c->image_url]],
                    ['Catégorie', fn ($c) => ['html', '<strong>' . e($c->name) . '</strong><br><small class="text-muted">' . e($c->description) . '</small>']],
                    ['Œuvres', fn ($c) => ['link', $c->works()->where('status', 'published')->count() . ' œuvre(s)', route('admin.art-works.index', ['category' => $c->id])]],
                    ['Active', fn ($c) => ['bool', $c->is_active]],
                ],
                'fields' => [
                    ['name', 'Nom', 'text', 'required|string|max:100', ['col' => 6]],
                    ['slug', 'Identifiant (slug)', 'text', 'required|string|max:64|alpha_dash|unique:art_categories,slug,{id}', ['col' => 6]],
                    ['description', 'Description', 'text', 'nullable|string|max:255', ['placeholder' => 'Dessin, peinture, illustration']],
                    ['image', 'Image', 'image', 'nullable|image|max:5120', ['col' => 6]],
                    ['sort_order', 'Ordre', 'number', 'nullable|integer|min:0|max:999', ['col' => 6]],
                    ['is_active', 'Active', 'checkbox', 'boolean', ['default' => true]],
                ],
            ],
            'art-inspirations' => [
                'group' => 'art',
                'model' => ArtInspiration::class,
                'title' => 'Inspiration',
                'singular' => 'une inspiration',
                'icon' => 'bi-lightbulb',
                'folder' => 'art/inspirations',
                'order' => [['sort_order', 'asc'], ['id', 'asc']],
                'help' => 'Textes, artistes et œuvres qui inspirent, affichés dans l\'espace « Inspiration » avec les coups de cœur de la galerie.',
                'columns' => [
                    ['', fn ($i) => ['image', $i->image_url]],
                    ['Titre', fn ($i) => ['text', $i->title]],
                    ['Auteur', fn ($i) => ['text', $i->author]],
                    ['Active', fn ($i) => ['bool', $i->is_active]],
                ],
                'fields' => [
                    ['title', 'Titre', 'text', 'required|string|max:255', ['col' => 8]],
                    ['author', 'Auteur / artiste', 'text', 'nullable|string|max:255', ['col' => 4]],
                    ['body', 'Texte', 'textarea', 'nullable|string|max:5000', ['rows' => 4]],
                    ['image', 'Image', 'image', 'nullable|image|max:5120', ['col' => 6]],
                    ['link', 'Lien (facultatif)', 'text', 'nullable|url|max:255', ['col' => 6]],
                    ['sort_order', 'Ordre', 'number', 'nullable|integer|min:0|max:999', ['col' => 4]],
                    ['is_active', 'Active', 'checkbox', 'boolean', ['default' => true]],
                ],
            ],
        ];
    }
}
