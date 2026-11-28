<?php

namespace Tests\Feature;

use App\Models\FitnessLesson;
use App\Models\FitnessMilestone;
use App\Models\FitnessProgram;
use App\Models\FitnessSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** LASÈV FITNESS CENTER : espaces sportifs, progression générale, niveaux et récompenses. */
class FitnessCenterTest extends TestCase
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

    private function token(): string
    {
        return $this->postJson('/api/auth/device', ['device_id' => Str::random(32), 'name' => 'Awa'])->assertOk()->json('token');
    }

    private function api(string $token): static
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeader('Authorization', 'Bearer ' . $token);
    }

    public function test_overview_lists_the_three_spaces_and_texts(): void
    {
        FitnessProgram::create(['title' => 'Cardio vélo', 'category' => 'bike', 'level' => 'debutant', 'duration_days' => 7, 'is_published' => true]);
        $data = $this->api($this->token())->getJson('/api/fitness/overview')->assertOk()->json('data');

        $this->assertSame('LASÈV FITNESS CENTER', $data['texts']['title']);
        $this->assertSame('Espace sportif', $data['texts']['subtitle']);
        $this->assertSame('Transforme ton corps.', $data['texts']['tagline']);
        $this->assertSame(['Sport à la maison', 'Yoga', 'Vélo sur place'], array_column($data['categories'], 'name'));
        $this->assertSame([1, 2, 3], array_column($data['categories'], 'number'));
        $this->assertSame(1, $data['categories'][2]['programs_count']);
        $this->assertSame(0.0, (float) $data['stats']['overall_progress']);
        $this->assertSame('Débutant', $data['stats']['level']['name']);
        $this->assertSame('Régulier', $data['stats']['next_level']['name']);
        $this->assertFalse(collect($data['stats']['badges'])->firstWhere('name', 'Premier pas')['earned']);
    }

    public function test_progress_level_and_rewards_follow_sessions(): void
    {
        $token = $this->token();
        $program = FitnessProgram::create(['title' => 'Maison 7 jours', 'category' => 'home', 'level' => 'debutant', 'duration_days' => 7, 'is_published' => true]);
        $lessons = collect(range(1, 4))->map(fn ($d) => FitnessLesson::create([
            'fitness_program_id' => $program->id, 'day_number' => $d, 'title' => "Jour $d", 'duration_minutes' => 20,
        ]));

        $this->api($token)->postJson('/api/fitness/sessions', ['lesson_id' => $lessons[0]->id])->assertCreated();
        $stats = $this->api($token)->getJson('/api/fitness/overview')->json('data.stats');
        $this->assertSame(0.25, (float) $stats['overall_progress']);
        $this->assertTrue(collect($stats['badges'])->firstWhere('name', 'Premier pas')['earned']);
        $this->assertSame(1, $stats['next_level']['current']);

        foreach ($lessons->slice(1) as $lesson) {
            $this->api($token)->postJson('/api/fitness/sessions', ['lesson_id' => $lesson->id])->assertCreated();
        }
        $this->api($token)->postJson('/api/fitness/sessions', ['lesson_id' => $lessons[0]->id])->assertCreated();
        $stats = $this->api($token)->getJson('/api/fitness/overview')->json('data.stats');
        $this->assertSame(1.0, (float) $stats['overall_progress']);
        $this->assertSame(1, $stats['programs_completed']);
        $this->assertSame('Régulier', $stats['level']['name']); // 5 séances
        $this->assertTrue(collect($stats['badges'])->firstWhere('name', 'Programme accompli')['earned']);
    }

    public function test_best_streak_keeps_streak_rewards(): void
    {
        $token = $this->token();
        $user = User::latest('id')->first();
        $program = FitnessProgram::create(['title' => 'Yoga', 'category' => 'yoga', 'level' => 'debutant', 'duration_days' => 7, 'is_published' => true]);
        $lesson = FitnessLesson::create(['fitness_program_id' => $program->id, 'day_number' => 1, 'title' => 'J1']);
        foreach ([20, 19, 18, 10] as $daysAgo) {
            FitnessSession::create(['user_id' => $user->id, 'fitness_lesson_id' => $lesson->id, 'completed_at' => now()->subDays($daysAgo)]);
        }
        $stats = $this->api($token)->getJson('/api/fitness/overview')->json('data.stats');
        $this->assertSame(0, $stats['current_streak']);
        $this->assertSame(3, $stats['best_streak']);
        $this->assertTrue(collect($stats['badges'])->firstWhere('name', '3 jours d\'affilée')['earned']);
    }

    public function test_admin_manages_spaces_rewards_and_texts(): void
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'admin-fit@x.fr', 'password' => 'secret', 'role' => 'admin', 'device_id' => 'admin-' . Str::random(10)]);
        $this->actingAs($admin);

        $this->get(route('admin.fitness-programs.index'))->assertOk()->assertSee('Niveaux et récompenses');
        foreach (['fitness-categories', 'fitness-milestones'] as $resource) {
            $this->get(route('admin.catalog.index', $resource))->assertOk();
            $this->get(route('admin.catalog.create', $resource))->assertOk();
        }
        $this->get(route('admin.catalog.settings', 'fitness'))->assertOk()->assertSee('Accroche');
        $this->get(route('admin.fitness-programs.create'))->assertOk()->assertSee('Vélo sur place');

        $this->post(route('admin.catalog.store', 'fitness-milestones'), [
            'kind' => 'badge', 'metric' => 'minutes', 'threshold' => 60, 'name' => 'Une heure', 'is_active' => '1',
        ])->assertRedirect();
        $this->assertDatabaseHas('fitness_milestones', ['name' => 'Une heure', 'threshold' => 60]);
        $this->post(route('admin.catalog.settings.save', 'fitness'), [
            'fitness_title' => 'FITNESS', 'fitness_subtitle' => 'Sport', 'fitness_tagline' => 'Bouge.', 'fitness_intro' => 'Go',
        ])->assertRedirect();

        $this->post(route('admin.fitness-programs.store'), [
            'title' => 'Vélo 21 jours', 'category' => 'bike', 'level' => 'intermediaire', 'duration_days' => 21, 'is_published' => '1',
        ])->assertRedirect();
        $this->assertDatabaseHas('fitness_programs', ['title' => 'Vélo 21 jours', 'category' => 'bike']);
        $this->assertSame(1, FitnessMilestone::where('name', 'Une heure')->count());
    }
}
