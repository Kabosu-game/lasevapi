<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * COMPAGNONS DE FORCE : les 7 Loas, leurs missions, les niveaux, le questionnaire de suggestion
 * et la progression de chaque utilisateur. Tout le contenu est modifiable dans l'admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loas', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 64)->unique();
            $table->string('name');
            $table->string('forces');                    // « Force · Courage · Action »
            $table->string('intro');                     // phrase d'introduction
            $table->string('main_force');                // force principale
            $table->string('domains', 500);              // domaines d'intervention
            $table->string('color', 7)->default('#D4A853');
            $table->text('symbolism')->nullable();
            $table->string('main_mission', 500)->nullable(); // « mission principale » (citation)
            $table->string('card_text')->nullable();     // phrase courte de la carte
            $table->text('suggestion_text')->nullable(); // explication quand LASÈV le suggère
            $table->text('messages')->nullable();        // messages de motivation, un par ligne
            $table->string('image')->nullable();         // portrait
            $table->string('animation')->nullable();     // vidéo débloquée avec les niveaux
            $table->unsignedTinyInteger('animation_level')->default(3);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('loa_missions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loa_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('description');
            $table->string('category', 16)->default('body'); // body, mind, creativity, personal
            $table->unsignedSmallInteger('duration_minutes')->default(15);
            $table->unsignedSmallInteger('xp')->default(20);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['loa_id', 'is_active']);
        });

        Schema::create('loa_levels', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('level')->unique();
            $table->string('name');
            $table->unsignedInteger('xp_required');
            $table->string('description', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('loa_quiz_questions', function (Blueprint $table) {
            $table->id();
            $table->string('question');
            $table->boolean('is_time_question')->default(false); // réponses = minutes disponibles
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('loa_quiz_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loa_quiz_question_id')->constrained()->cascadeOnDelete();
            $table->string('label');
            $table->json('loa_ids')->nullable();              // Loas vers lesquels oriente la réponse
            $table->unsignedTinyInteger('weight')->default(1);
            $table->unsignedSmallInteger('minutes')->nullable(); // question du temps disponible
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('loa_user_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loa_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('xp')->default(0);
            $table->unsignedInteger('missions_completed')->default(0);
            $table->boolean('is_active')->default(false);
            $table->string('chosen_by', 16)->nullable(); // manual | suggestion
            $table->timestamp('activated_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'loa_id']);
            $table->index(['user_id', 'is_active']);
        });

        Schema::create('loa_mission_completions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loa_mission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loa_id')->constrained()->cascadeOnDelete();
            $table->date('completed_on');
            $table->unsignedSmallInteger('xp_earned')->default(0);
            $table->timestamps();

            $table->unique(['user_id', 'loa_mission_id', 'completed_on'], 'loa_completion_once_a_day');
            $table->index(['user_id', 'completed_on']);
        });

        $this->seed();
    }

    public function down(): void
    {
        Schema::dropIfExists('loa_mission_completions');
        Schema::dropIfExists('loa_user_progress');
        Schema::dropIfExists('loa_quiz_answers');
        Schema::dropIfExists('loa_quiz_questions');
        Schema::dropIfExists('loa_levels');
        Schema::dropIfExists('loa_missions');
        Schema::dropIfExists('loas');
        $position = DB::table('home_menu_items')->where('slug', 'companions')->value('sort_order');
        DB::table('home_menu_items')->where('slug', 'companions')->delete();
        if ($position !== null) {
            DB::table('home_menu_items')->where('sort_order', '>', $position)->decrement('sort_order');
        }
        DB::table('app_settings')->where('group', 'companions')->delete();
    }

    private function seed(): void
    {
        $now = now();
        $ids = [];
        foreach ($this->loas() as $i => $loa) {
            $missions = $loa['missions'];
            unset($loa['missions']);
            $ids[$loa['slug']] = DB::table('loas')->insertGetId($loa + [
                'image' => 'loa-defaults/' . $loa['slug'] . '.jpg',
                'sort_order' => $i + 1,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            foreach ($missions as $j => [$category, $minutes, $title, $description]) {
                DB::table('loa_missions')->insert([
                    'loa_id' => $ids[$loa['slug']],
                    'title' => $title,
                    'description' => $description,
                    'category' => $category,
                    'duration_minutes' => $minutes,
                    'xp' => match (true) { $minutes <= 5 => 10, $minutes <= 15 => 20, $minutes <= 30 => 30, default => 50 },
                    'sort_order' => $j + 1,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        foreach ([
            [1, 'Éveil', 0, 'Tu fais connaissance avec cette force.'],
            [2, 'Initié', 100, 'Le portrait de ton compagnon s\'illumine : son aura apparaît.'],
            [3, 'Allié', 250, 'L\'aura s\'anime et l\'animation du compagnon se débloque.'],
            [4, 'Gardien', 500, 'Tu entretiens cette force sans qu\'on te le rappelle.'],
            [5, 'Maître de la force', 1000, 'Cette force est désormais la tienne : tu n\'as plus besoin d\'un guide pour l\'éveiller.'],
        ] as [$level, $name, $xp, $description]) {
            DB::table('loa_levels')->insert([
                'level' => $level, 'name' => $name, 'xp_required' => $xp, 'description' => $description,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        $questions = [
            ['Comment te sens-tu aujourd\'hui ?', false, [
                ['Fatigué', ['danbala', 'loko']],
                ['Motivé', ['ogou', 'legba']],
                ['Stressé', ['danbala', 'gede']],
                ['Perdu', ['legba', 'loko']],
                ['Créatif', ['ezili-freda', 'gede']],
                ['En quête de discipline', ['ogou', 'ayizan']],
                ['J\'ai besoin de changement', ['gede', 'legba']],
            ], 1],
            ['Qu\'aimerais-tu améliorer aujourd\'hui ?', false, [
                ['Mon corps', ['ogou', 'ayizan']],
                ['Mon mental', ['danbala', 'loko']],
                ['Mes émotions', ['ezili-freda', 'gede']],
                ['Ma créativité', ['ezili-freda']],
                ['Mon organisation', ['ayizan']],
                ['Ma spiritualité', ['danbala', 'loko']],
                ['Mon courage', ['ogou', 'legba']],
            ], 2],
            ['Combien de temps as-tu disponible ?', true, [
                ['5 minutes', [], 5], ['15 minutes', [], 15], ['30 minutes', [], 30], ['1 heure', [], 60],
            ], 0],
        ];
        foreach ($questions as $q => [$question, $isTime, $answers, $weight]) {
            $questionId = DB::table('loa_quiz_questions')->insertGetId([
                'question' => $question, 'is_time_question' => $isTime, 'sort_order' => $q + 1, 'is_active' => true,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            foreach ($answers as $a => $answer) {
                DB::table('loa_quiz_answers')->insert([
                    'loa_quiz_question_id' => $questionId,
                    'label' => $answer[0],
                    'loa_ids' => json_encode(array_map(fn ($slug) => $ids[$slug], $answer[1])),
                    'weight' => max(1, $weight),
                    'minutes' => $answer[2] ?? null,
                    'sort_order' => $a + 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        if (!DB::table('home_menu_items')->where('slug', 'companions')->exists()) {
            // Juste après « Mon compagnon » : les rubriques suivantes descendent d'un cran.
            DB::table('home_menu_items')->where('sort_order', '>=', 2)->increment('sort_order');
            DB::table('home_menu_items')->insert([
                'slug' => 'companions', 'name' => 'Compagnons de Force', 'sort_order' => 2, 'is_visible' => true,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        foreach ([
            ['companions_missions_per_day', '3', 'number', 'Missions proposées par jour', 'Nombre de missions du compagnon actif proposées chaque jour.'],
            ['companions_tagline', 'Chaque force en toi mérite d\'être éveillée.', 'text', 'Phrase d\'accroche', 'Affichée sous le titre « Compagnons de Force ».'],
            ['companions_principle', 'Chaque compagnon représente une force que tu apprends à développer en toi. Il t\'accompagne un temps, puis cette force devient la tienne : ta discipline, ton autonomie, ton équilibre.', 'textarea', 'Principe des compagnons', 'Rappel affiché sur la page : les compagnons ne rendent pas dépendant, ils aident à développer ses propres capacités.'],
            ['companions_hero_image', 'loa-defaults/hero.jpg', 'image', 'Image d\'en-tête', 'Bannière de la page Compagnons de Force.'],
        ] as [$key, $value, $type, $label, $description]) {
            if (!DB::table('app_settings')->where('key', $key)->exists()) {
                DB::table('app_settings')->insert([
                    'key' => $key, 'value' => $value, 'type' => $type, 'group' => 'companions',
                    'label' => $label, 'description' => $description, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    /** Les 7 Loas : des forces à développer en soi, présentées de façon symbolique. */
    private function loas(): array
    {
        return [
            [
                'slug' => 'ogou', 'name' => 'OGOU', 'color' => '#D32F2F',
                'forces' => 'Force · Courage · Action',
                'intro' => 'Le pouvoir de passer de l\'intention à l\'action.',
                'main_force' => 'Le courage d\'agir',
                'domains' => 'discipline, sport, décision, courage, persévérance',
                'symbolism' => 'Le feu et le fer : la volonté qui forge le caractère. Ogou rappelle que la force ne vient pas de l\'absence de peur, mais de l\'effort répété malgré elle.',
                'main_mission' => 'Ne laisse pas tes intentions devenir des excuses. Aujourd\'hui, passe à l\'action.',
                'card_text' => 'Passe à l\'action et dépasse tes limites.',
                'suggestion_text' => 'Tu as choisi de renforcer ta discipline et de passer à l\'action. Aujourd\'hui, tu n\'as pas besoin de motivation supplémentaire. Tu as besoin d\'un premier pas.',
                'messages' => "Tu n'as pas besoin d'attendre d'être prêt. Commence.\n{prenom}, le premier pas est toujours le plus lourd. Fais-le, le reste suivra.\nLa discipline, c'est choisir ce que tu veux le plus plutôt que ce que tu veux maintenant.\nTa force grandit à chaque effort que tu ne repousses pas.",
                'missions' => [
                    ['body', 5, 'La planche du guerrier', 'Tiens la position de gainage 3 fois 30 secondes, avec 30 secondes de repos entre chaque série. Adapte sur les genoux si besoin.'],
                    ['body', 15, 'Circuit d\'Ogou', 'Trois tours : 10 pompes, 15 squats, 20 montées de genoux. Va à ton rythme, l\'important est de finir.'],
                    ['body', 30, 'Marche ou course de 30 minutes', 'Sors marcher d\'un pas rapide ou courir 30 minutes, sans t\'arrêter avant la fin.'],
                    ['mind', 5, 'La décision repoussée', 'Choisis une décision que tu repousses depuis des jours et prends-la maintenant, même si elle est petite.'],
                    ['mind', 15, 'Trois peurs, trois pas', 'Écris trois peurs qui te freinent. Pour chacune, note un premier pas concret et réalisable cette semaine.'],
                    ['personal', 15, 'La tâche que tu évites', 'Consacre 15 minutes à la tâche que tu évites depuis le plus longtemps. Lance un minuteur et commence.'],
                ],
            ],
            [
                'slug' => 'legba', 'name' => 'LEGBA', 'color' => '#E0A526',
                'forces' => 'Ouverture · Communication',
                'intro' => 'Celui qui ouvre les portes et les chemins.',
                'main_force' => 'L\'ouverture',
                'domains' => 'communication, nouveaux départs, relations, opportunités, expression',
                'symbolism' => 'La croisée des chemins et la clé : chaque choix ouvre une porte. Legba invite à oser la première parole et le premier pas vers l\'inconnu.',
                'main_mission' => 'Une porte fermée n\'est souvent qu\'une porte que tu n\'as pas encore poussée.',
                'card_text' => 'Ouvre de nouvelles portes dans ta vie.',
                'suggestion_text' => 'Tu cherches une direction ou un nouvel élan. Aujourd\'hui, il ne s\'agit pas de tout comprendre : il s\'agit d\'ouvrir une porte et de voir ce qu\'il y a derrière.',
                'messages' => "Chaque conversation peut ouvrir un chemin.\n{prenom}, ose la première parole aujourd'hui.\nLe chemin se révèle à celui qui avance.\nCe que tu n'oses pas demander reste fermé. Demande.",
                'missions' => [
                    ['personal', 5, 'Le message oublié', 'Envoie un message sincère à quelqu\'un que tu n\'as pas contacté depuis longtemps.'],
                    ['personal', 15, 'Une nouvelle rencontre', 'Engage une vraie conversation avec une personne que tu connais peu : pose-lui une question et écoute la réponse.'],
                    ['mind', 5, 'Dire clairement', 'Exprime aujourd\'hui une chose que tu gardes pour toi depuis trop longtemps, avec calme et respect.'],
                    ['mind', 15, 'Trois portes à ouvrir', 'Écris trois portes que tu aimerais ouvrir cette année et une action pour chacune.'],
                    ['body', 15, 'Le chemin inconnu', 'Marche 15 minutes en empruntant une rue ou un sentier que tu n\'as jamais pris.'],
                    ['creativity', 15, 'Lettre à ton futur toi', 'Écris une lettre à la personne que tu seras dans un an. Dis-lui ce que tu as osé commencer aujourd\'hui.'],
                ],
            ],
            [
                'slug' => 'ezili-freda', 'name' => 'EZILI FRÈDA', 'color' => '#D81B60',
                'forces' => 'Amour · Créativité',
                'intro' => 'La beauté, la tendresse et l\'art de prendre soin.',
                'main_force' => 'L\'amour de soi',
                'domains' => 'amour de soi, créativité, beauté, relations, émotions',
                'symbolism' => 'Le cœur et le miroir : regarder ce qui est beau en soi et autour de soi. Ezili Frèda rappelle que la douceur est aussi une force.',
                'main_mission' => 'Aime-toi assez pour créer quelque chose de beau aujourd\'hui.',
                'card_text' => 'Aime-toi, crée et rayonne.',
                'suggestion_text' => 'Tu as envie de créer ou de prendre soin de tes émotions. Aujourd\'hui, la beauté que tu cherches commence par la tendresse que tu t\'accordes.',
                'messages' => "{prenom}, tu mérites la douceur que tu offres aux autres.\nCrée quelque chose de beau, même petit.\nCe que tu aimes chez toi grandit quand tu le regardes.\nPrends soin de toi : c'est le premier acte d'amour.",
                'missions' => [
                    ['personal', 5, 'Trois qualités', 'Écris trois qualités que tu aimes chez toi. Relis-les à voix haute.'],
                    ['personal', 5, 'Le compliment sincère', 'Adresse aujourd\'hui un compliment sincère et précis à quelqu\'un.'],
                    ['body', 15, 'Un vrai moment de soin', 'Offre à ton corps 15 minutes de soin : douche lente, massage des mains ou des pieds, étirements doux.'],
                    ['creativity', 15, 'Trois beautés', 'Photographie trois choses belles autour de toi que tu n\'avais pas remarquées.'],
                    ['creativity', 30, 'Créer quelque chose de beau', 'Crée librement pendant 30 minutes : un dessin, un bouquet, un plat soigné, un poème.'],
                    ['mind', 15, 'La musique qui touche', 'Écoute, les yeux fermés, une musique qui te touche. Puis écris ce qu\'elle t\'a fait ressentir.'],
                ],
            ],
            [
                'slug' => 'danbala', 'name' => 'DANBALA', 'color' => '#90A4C8',
                'forces' => 'Paix · Sagesse',
                'intro' => 'Le calme profond d\'où naît la clarté.',
                'main_force' => 'La paix intérieure',
                'domains' => 'paix intérieure, méditation, sagesse, patience, clarté',
                'symbolism' => 'Le serpent blanc et l\'eau claire : la sagesse avance lentement, sans bruit. Danbala invite à ralentir pour mieux voir.',
                'main_mission' => 'Quand l\'eau se calme, tout devient clair. Accorde-toi ce calme.',
                'card_text' => 'Retrouve le calme et la clarté.',
                'suggestion_text' => 'Tu as besoin de souffler et de retrouver ton calme. Aujourd\'hui, la réponse ne viendra pas en courant : elle viendra quand tu ralentiras.',
                'messages' => "Respire. Rien ne presse autant que ta paix.\n{prenom}, la clarté vient après le calme, jamais avant.\nLa patience est une force silencieuse.\nRalentis : ce que tu cherches se voit mieux dans une eau calme.",
                'missions' => [
                    ['mind', 5, 'Respiration 4-6', 'Pendant 5 minutes, inspire en 4 secondes et expire en 6 secondes. Laisse ton corps se poser.'],
                    ['mind', 15, 'Méditation silencieuse', 'Assieds-toi 15 minutes en silence. Observe ta respiration sans la contrôler.'],
                    ['mind', 5, 'Le verre d\'eau conscient', 'Bois un verre d\'eau lentement, en sentant chaque gorgée. Rien d\'autre pendant ce moment.'],
                    ['body', 15, 'Étirements lents', 'Étire doucement tout ton corps, des pieds à la tête, en respirant profondément à chaque position.'],
                    ['creativity', 15, 'Ce qui m\'apaise', 'Écris ou dessine les lieux, les sons et les personnes qui t\'apaisent.'],
                    ['personal', 60, 'Une heure sans écran', 'Passe une heure sans téléphone ni écran : marche, lis, cuisine, ou ne fais rien.'],
                ],
            ],
            [
                'slug' => 'ayizan', 'name' => 'AYIZAN', 'color' => '#2E9E4F',
                'forces' => 'Discipline · Pureté',
                'intro' => 'L\'ordre, la pureté et le soin du quotidien.',
                'main_force' => 'La discipline du quotidien',
                'domains' => 'organisation, hygiène de vie, routine, purification, engagement',
                'symbolism' => 'La feuille de palmier : l\'initiation passe par les gestes simples répétés avec soin. Ayizan rappelle que l\'ordre extérieur nourrit la paix intérieure.',
                'main_mission' => 'Range un espace, et tu libères ton esprit.',
                'card_text' => 'Organise ta vie et purifie ton esprit.',
                'suggestion_text' => 'Tu veux remettre de l\'ordre dans ta vie. Aujourd\'hui, commence petit : un espace rangé, une routine tenue, une priorité respectée.',
                'messages' => "{prenom}, un geste simple tenu chaque jour vaut mieux qu'un grand effort isolé.\nL'ordre autour de toi apaise le désordre en toi.\nTa routine est un engagement envers toi-même.\nPurifie ce qui t'encombre : objets, pensées, habitudes.",
                'missions' => [
                    ['personal', 5, 'Trois priorités', 'Écris les trois priorités de ta journée. Commence par la plus importante.'],
                    ['personal', 15, 'Un espace rangé', 'Range un espace précis : ton bureau, un tiroir, ton sac. Termine-le entièrement.'],
                    ['body', 5, 'L\'eau du matin', 'Bois un grand verre d\'eau et prépare ta bouteille pour la journée.'],
                    ['body', 30, 'Un repas sain', 'Prépare toi-même un repas simple et équilibré, et mange-le sans écran.'],
                    ['mind', 15, 'Le tri numérique', 'Fais le tri dans ton téléphone : notifications inutiles, applications oubliées, photos en double.'],
                    ['personal', 60, 'Préparer sa semaine', 'Organise ta semaine : rendez-vous, repas, sport, temps pour toi. Écris-la noir sur blanc.'],
                ],
            ],
            [
                'slug' => 'gede', 'name' => 'GEDE', 'color' => '#8E44AD',
                'forces' => 'Joie · Transformation',
                'intro' => 'Le rire qui libère et la transformation qui renouvelle.',
                'main_force' => 'Le lâcher-prise',
                'domains' => 'lâcher-prise, humour, transformation, fins et recommencements, vitalité',
                'symbolism' => 'Le seuil entre la fin et le recommencement : ce qui s\'achève laisse place à ce qui naît. Gede rappelle que le rire désarme la peur.',
                'main_mission' => 'Laisse partir ce qui te pèse. Ce qui reste, vis-le pleinement.',
                'card_text' => 'Lâche prise et vis pleinement.',
                'suggestion_text' => 'Tu as besoin de changement et de légèreté. Aujourd\'hui, tu n\'as pas à tout porter : laisse partir une chose, et fais de la place à la joie.',
                'messages' => "{prenom}, ris de bon cœur aujourd'hui : c'est sérieux.\nCe qui se termine ouvre la place à ce qui commence.\nLâche ce que tu ne peux pas changer, change ce que tu peux.\nLa vie est courte : danse un peu.",
                'missions' => [
                    ['body', 5, 'Danse libre', 'Mets une chanson que tu aimes et danse jusqu\'à la fin, sans te juger.'],
                    ['body', 15, 'Secouer le corps', 'Secoue tout ton corps pendant 2 minutes, puis marche tranquillement le reste du temps.'],
                    ['mind', 5, 'Ce que je laisse partir', 'Écris une chose que tu acceptes de laisser partir aujourd\'hui. Puis déchire le papier.'],
                    ['personal', 5, 'Faire rire', 'Fais rire quelqu\'un aujourd\'hui, ou offre-toi un vrai fou rire.'],
                    ['creativity', 15, 'Fin de chapitre', 'Écris la fin d\'un chapitre de ta vie, puis donne un titre au chapitre suivant.'],
                    ['personal', 30, 'Cinq objets en moins', 'Choisis cinq objets dont tu n\'as plus besoin : donne-les, recycle-les ou jette-les.'],
                ],
            ],
            [
                'slug' => 'loko', 'name' => 'LOKO', 'color' => '#7CB342',
                'forces' => 'Connaissance · Croissance',
                'intro' => 'La connaissance qui pousse comme un arbre.',
                'main_force' => 'La croissance',
                'domains' => 'apprentissage, guérison, nature, croissance, transmission',
                'symbolism' => 'L\'arbre et ses racines : grandir demande du temps, de la patience et un ancrage solide. Loko invite à apprendre chaque jour un peu.',
                'main_mission' => 'Chaque jour, une racine de plus. Apprends quelque chose de nouveau.',
                'card_text' => 'Apprends et fais grandir ton esprit.',
                'suggestion_text' => 'Tu as besoin de te ressourcer et de grandir. Aujourd\'hui, nourris tes racines : un peu de nature, un peu de savoir, un peu de patience.',
                'messages' => "{prenom}, un arbre ne pousse pas en un jour, mais il pousse chaque jour.\nApprends une chose aujourd'hui, transmets-en une demain.\nTes racines te portent quand le vent souffle.\nLa nature soigne celui qui prend le temps de l'écouter.",
                'missions' => [
                    ['mind', 5, 'Cinq pages', 'Lis au moins cinq pages d\'un livre qui t\'apprend quelque chose.'],
                    ['mind', 15, 'Apprendre du nouveau', 'Apprends pendant 15 minutes quelque chose que tu ne savais pas : une langue, un geste, une idée.'],
                    ['body', 5, 'Ancrage', 'Tiens-toi debout pieds nus, sens le sol sous toi et respire profondément pendant 5 minutes.'],
                    ['body', 30, 'Marche en nature', 'Marche 30 minutes dans un parc ou la nature. Arrête-toi devant un arbre et observe-le.'],
                    ['creativity', 15, 'Dessiner le vivant', 'Dessine une plante, un arbre ou une feuille en observant chaque détail.'],
                    ['personal', 15, 'Transmettre', 'Explique à quelqu\'un une chose que tu sais faire ou que tu as apprise récemment.'],
                ],
            ],
        ];
    }
};
