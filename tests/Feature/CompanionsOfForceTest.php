<?php

namespace Tests\Feature;

use App\Models\Loa;
use App\Models\LoaMission;
use App\Models\LoaQuizAnswer;
use App\Models\LoaQuizQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** COMPAGNONS DE FORCE : 7 Loas, choix manuel ou suggéré, missions du jour et niveaux. */
class CompanionsOfForceTest extends TestCase
{
    use RefreshDatabase;

    protected function migrateFreshUsing()
    {
        $mysqlOnly = [
            '2026_01_13_100001_update_affirmations_table_add_category_id.php',
            '2026_01_12_152000_remove_user_id_from_food_comfort_forms_table.php',
            '2026_01_13_000000_add_user_id_back_to_food_comfort_forms_table.php',
        ];
        $paths = collect(glob(database_path('migrations/*.php')))
            ->reject(fn ($path) => in_array(basename($path), $mysqlOnly, true))
            ->values()->all();

        return ['--path' => $paths, '--realpath' => true];
    }

    private function token(string $name = 'Awa Mensah'): string
    {
        return $this->postJson('/api/auth/device', ['device_id' => Str::random(32), 'name' => $name])->assertOk()->json('token');
    }

    private function api(string $token): static
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeader('Authorization', 'Bearer ' . $token);
    }

    public function test_the_seven_companions_are_listed_with_their_sheet(): void
    {
        $token = $this->token();
        $data = $this->api($token)->getJson('/api/companions')->assertOk()->json('data');

        $this->assertSame(['OGOU', 'LEGBA', 'EZILI FRÈDA', 'DANBALA', 'AYIZAN', 'GEDE', 'LOKO'], array_column($data['loas'], 'name'));
        $this->assertNull($data['active']);
        $this->assertCount(5, $data['levels']);
        $this->assertStringEndsWith('/loa-defaults/hero.jpg', $data['hero_image_url']);

        $ogou = $this->api($token)->getJson('/api/companions/ogou')->assertOk()->json('data');
        $this->assertSame('Force · Courage · Action', $ogou['forces']);
        $this->assertSame('Le pouvoir de passer de l\'intention à l\'action.', $ogou['intro']);
        $this->assertContains('discipline', $ogou['domains']);
        $this->assertNotEmpty($ogou['symbolism']);
        $this->assertCount(6, $ogou['missions']);
        $this->assertSame(1, $ogou['progress']['level']['level']);
        $this->assertStringEndsWith('/loa-defaults/ogou.jpg', $ogou['image_url']);
    }

    public function test_manual_choice_activates_one_companion_and_proposes_daily_missions(): void
    {
        $token = $this->token();
        $this->api($token)->postJson('/api/companions/legba/activate')->assertOk();
        $active = $this->api($token)->postJson('/api/companions/ogou/activate')->assertOk()->json('data');

        $this->assertSame('ogou', $active['loa']['slug']);
        $this->assertSame('manual', $active['chosen_by']);
        $this->assertCount(3, $active['missions']);
        // Une mission par catégorie avant d'en répéter une.
        $this->assertCount(3, array_unique(array_column($active['missions'], 'category')));
        $this->assertNotEmpty($active['message']);
        $this->assertStringNotContainsString('{prenom}', $active['message']);

        $index = $this->api($token)->getJson('/api/companions')->json('data');
        $this->assertSame('ogou', $index['active']['loa']['slug']);
        $this->assertSame(1, collect($index['loas'])->where('progress.is_active', true)->count());

        // Mêmes missions toute la journée.
        $again = $this->api($token)->getJson('/api/companions/today')->json('data');
        $this->assertSame(array_column($active['missions'], 'id'), array_column($again['missions'], 'id'));
    }

    public function test_daily_missions_respect_the_available_time(): void
    {
        $token = $this->token();
        $this->api($token)->postJson('/api/companions/danbala/activate')->assertOk();
        $today = $this->api($token)->getJson('/api/companions/today?minutes=5')->json('data');
        $this->assertNotEmpty($today['missions']);
        foreach ($today['missions'] as $mission) {
            $this->assertLessThanOrEqual(5, $mission['duration_minutes']);
        }
    }

    public function test_completing_missions_earns_points_once_a_day_and_levels_up(): void
    {
        $token = $this->token();
        $this->api($token)->postJson('/api/companions/ogou/activate')->assertOk();
        $mission = LoaMission::whereHas('loa', fn ($q) => $q->where('slug', 'ogou'))->where('duration_minutes', 30)->firstOrFail();

        $done = $this->api($token)->postJson("/api/companions/missions/{$mission->id}/complete")->assertOk()->json('data');
        $this->assertSame(30, $done['xp_earned']);
        $this->assertSame(30, $done['loa']['progress']['xp']);
        $this->assertFalse($done['leveled_up']);

        $this->api($token)->postJson("/api/companions/missions/{$mission->id}/complete")->assertStatus(409);

        // 100 points : niveau 2 (Initié).
        $mission->update(['xp' => 70]);
        $other = LoaMission::whereHas('loa', fn ($q) => $q->where('slug', 'ogou'))->where('id', '!=', $mission->id)->firstOrFail();
        $other->update(['xp' => 70]);
        $levelUp = $this->api($token)->postJson("/api/companions/missions/{$other->id}/complete")->assertOk()->json('data');
        $this->assertTrue($levelUp['leveled_up']);
        $this->assertSame(2, $levelUp['level']['level']);
        $this->assertSame('Initié', $levelUp['level']['name']);

        $sheet = $this->api($token)->getJson('/api/companions/ogou')->json('data');
        $this->assertTrue(collect($sheet['missions'])->firstWhere('id', $other->id)['done_today']);
    }

    public function test_animation_is_unlocked_by_level(): void
    {
        $token = $this->token();
        Loa::where('slug', 'gede')->update(['animation' => 'loas/gede.mp4', 'animation_level' => 2]);

        $this->assertNull($this->api($token)->getJson('/api/companions/gede')->json('data.animation_url'));
        $mission = LoaMission::whereHas('loa', fn ($q) => $q->where('slug', 'gede'))->firstOrFail();
        $mission->update(['xp' => 150]);
        $this->api($token)->postJson("/api/companions/missions/{$mission->id}/complete")->assertOk();
        $this->assertStringEndsWith('/storage/loas/gede.mp4', $this->api($token)->getJson('/api/companions/gede')->json('data.animation_url'));
    }

    public function test_suggestion_follows_the_answers_and_explains_why(): void
    {
        $token = $this->token();
        $quiz = $this->api($token)->getJson('/api/companions/quiz')->assertOk()->json('data');
        $this->assertSame(['Comment te sens-tu aujourd\'hui ?', 'Qu\'aimerais-tu améliorer aujourd\'hui ?', 'Combien de temps as-tu disponible ?'], array_column($quiz, 'question'));

        $answer = fn (int $q, string $label) => collect($quiz[$q]['answers'])->firstWhere('label', $label)['id'];
        $result = $this->api($token)->postJson('/api/companions/suggest', ['answers' => [
            $answer(0, 'En quête de discipline'), $answer(1, 'Mon courage'), $answer(2, '15 minutes'),
        ]])->assertOk()->json('data');

        $this->assertSame('OGOU t\'accompagnera aujourd\'hui.', $result['title']);
        $this->assertStringContainsString('premier pas', $result['reason']);
        $this->assertSame(['En quête de discipline', 'Mon courage'], $result['matched_answers']);
        $this->assertSame(15, $result['minutes']);
        foreach ($result['missions'] as $mission) {
            $this->assertLessThanOrEqual(15, $mission['duration_minutes']);
        }

        $creative = $this->api($token)->postJson('/api/companions/suggest', ['answers' => [$answer(0, 'Créatif'), $answer(1, 'Ma créativité')]])
            ->json('data.loa.slug');
        $this->assertSame('ezili-freda', $creative);

        $this->api($token)->postJson('/api/companions/ezili-freda/activate', ['chosen_by' => 'suggestion'])->assertOk()
            ->assertJsonPath('data.chosen_by', 'suggestion');
    }

    public function test_endpoints_require_authentication_and_hidden_companions_are_absent(): void
    {
        $this->getJson('/api/companions')->assertUnauthorized();
        Loa::where('slug', 'loko')->update(['is_active' => false]);
        $token = $this->token();
        $this->assertNotContains('LOKO', array_column($this->api($token)->getJson('/api/companions')->json('data.loas'), 'name'));
        $this->api($token)->getJson('/api/companions/loko')->assertNotFound();
    }

    public function test_admin_manages_companions_missions_levels_and_quiz(): void
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'admin-loa@x.fr', 'password' => 'secret', 'role' => 'admin', 'device_id' => 'admin-' . Str::random(10)]);
        $this->actingAs($admin);

        foreach (['loas', 'loa-missions', 'loa-levels', 'loa-quiz-questions', 'loa-quiz-answers'] as $resource) {
            $this->get(route('admin.catalog.index', $resource))->assertOk();
            $this->get(route('admin.catalog.create', $resource))->assertOk();
        }
        $this->get(route('admin.catalog.settings', 'companions'))->assertOk()->assertSee('Missions proposées par jour');

        $ogou = Loa::where('slug', 'ogou')->first();
        $this->get(route('admin.catalog.edit', ['resource' => 'loas', 'id' => $ogou->id]))->assertOk()->assertSee('OGOU');
        $this->put(route('admin.catalog.update', ['resource' => 'loas', 'id' => $ogou->id]), [
            'name' => 'OGOU', 'slug' => 'ogou', 'color' => '#AA0000', 'sort_order' => 1, 'forces' => 'Force · Action',
            'main_force' => 'Agir', 'intro' => 'Intro', 'domains' => 'sport, courage', 'animation_level' => 3, 'is_active' => '1',
        ])->assertRedirect();
        $this->assertSame('#AA0000', $ogou->fresh()->color);

        $this->post(route('admin.catalog.store', 'loa-missions'), [
            'loa_id' => $ogou->id, 'category' => 'mind', 'title' => 'Visualiser', 'description' => 'Ferme les yeux.',
            'duration_minutes' => 5, 'xp' => 10, 'is_active' => '1', '_back' => ['loa_id' => $ogou->id],
        ])->assertRedirect(route('admin.catalog.index', ['resource' => 'loa-missions', 'loa_id' => $ogou->id]));
        $this->assertDatabaseHas('loa_missions', ['title' => 'Visualiser', 'loa_id' => $ogou->id]);

        $question = LoaQuizQuestion::first();
        $this->post(route('admin.catalog.store', 'loa-quiz-answers'), [
            'loa_quiz_question_id' => $question->id, 'label' => 'Inspiré', 'loa_ids' => [$ogou->id], 'weight' => 2,
        ])->assertRedirect();
        $this->assertSame([$ogou->id], LoaQuizAnswer::where('label', 'Inspiré')->first()->loa_ids);

        $this->post(route('admin.catalog.settings.save', 'companions'), [
            'companions_tagline' => 'Éveille ta force.', 'companions_missions_per_day' => 4,
        ])->assertRedirect();
        $token = $this->token();
        $this->api($token)->postJson('/api/companions/ogou/activate')->assertOk()->assertJsonCount(4, 'data.missions');

        $level = \App\Models\LoaLevel::where('level', 5)->first();
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin)->flushHeaders()->delete(route('admin.catalog.destroy', ['resource' => 'loa-levels', 'id' => $level->id]))->assertRedirect();
        $this->assertDatabaseMissing('loa_levels', ['level' => 5]);
    }
}
