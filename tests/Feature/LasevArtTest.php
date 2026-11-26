<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\ArtChallenge;
use App\Models\ArtComment;
use App\Models\ArtWork;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** LASÈV ART : créer, exposer, apprécier, commenter, suivre, collaborer, défis et modération. */
class LasevArtTest extends TestCase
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

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    private function token(string $name): string
    {
        return $this->postJson('/api/auth/device', ['device_id' => Str::random(32), 'name' => $name])->assertOk()->json('token');
    }

    private function api(string $token): static
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeader('Authorization', 'Bearer ' . $token);
    }

    private function publishPhoto(string $token, array $extra = []): array
    {
        return $this->api($token)->post('/api/art/works', $extra + [
            'title' => 'Renaissance',
            'description' => 'J\'ai voulu représenter la personne que je suis en train de devenir.',
            'media_type' => 'photo',
            'media' => [UploadedFile::fake()->image('a.jpg', 800, 600), UploadedFile::fake()->image('b.jpg', 600, 800)],
            'publish' => '1',
        ], ['Accept' => 'application/json'])->assertCreated()->json('data');
    }

    public function test_creative_home_lists_spaces_categories_activities_and_weekly_challenge(): void
    {
        $token = $this->token('Mikaël Durand');
        $home = $this->api($token)->getJson('/api/art/home')->assertOk()->json('data');

        $this->assertSame('Créer. Exprimer. Exposer. Connecter.', $home['texts']['tagline']);
        $this->assertSame('La galerie des talents', $home['texts']['subtitle']);
        $this->assertSame(['Arts visuels', 'Photographie', 'Écriture', 'Performance', 'Musique', 'Artisanat'], array_column($home['categories'], 'name'));
        $this->assertCount(7, $home['activities']);
        $this->assertSame('Dessiner quelque chose qui représente la paix intérieure', $home['activities'][0]['mission']);
        $this->assertSame('Qui es-tu lorsque personne ne te regarde ?', $home['challenges'][0]['title']);
        $this->assertSame('open', $home['challenges'][0]['status']);
        $this->assertSame('Défi #001', $home['challenges'][0]['label']);
        $this->assertCount(3, $home['inspirations']);
    }

    public function test_publish_a_creation_with_author_title_inspiration_challenge_and_date(): void
    {
        $token = $this->token('Mikaël Durand');
        $challenge = ArtChallenge::where('number', 1)->first();
        $work = $this->publishPhoto($token, ['challenge_id' => $challenge->id, 'category_id' => 1]);

        $this->assertSame('published', $work['status']);
        $this->assertCount(2, $work['media_urls']);
        $this->assertSame('Mikaël D.', $work['author']['name']);
        $this->assertSame('Défi #001', $work['challenge']['label']);
        $this->assertNotNull($work['published_at']);
        $this->assertStringEndsWith('/art/oeuvres/' . $work['id'], $work['share_url']);
        Storage::disk('public')->assertExists(ArtWork::find($work['id'])->media[0]);

        // Visible par un autre membre et par les visiteurs (page publique).
        $other = $this->token('Awa Mensah');
        $gallery = $this->api($other)->getJson('/api/art/works')->assertOk()->json('data');
        $this->assertSame([$work['id']], array_column($gallery, 'id'));
        $this->get('/art/oeuvres/' . $work['id'])->assertOk()->assertSee('Renaissance')->assertSee('Mikaël D.');

        $exhibition = $this->api($other)->getJson('/api/art/challenges/' . $challenge->id)->assertOk()->json('data');
        $this->assertSame(1, $exhibition['works_count']);
        $this->assertSame($work['id'], $exhibition['works'][0]['id']);
    }

    public function test_drafts_stay_private_and_text_works_need_text(): void
    {
        $token = $this->token('Léa Martin');
        $draft = $this->api($token)->post('/api/art/works', [
            'title' => 'Brouillon', 'media_type' => 'text', 'text_content' => '',
        ], ['Accept' => 'application/json'])->assertCreated()->json('data');
        $this->assertSame('draft', $draft['status']);
        $this->assertNull($draft['share_url']);

        $other = $this->token('Awa Mensah');
        $this->api($other)->getJson('/api/art/works/' . $draft['id'])->assertNotFound();
        $this->get('/art/oeuvres/' . $draft['id'])->assertNotFound();
        $this->assertSame([$draft['id']], array_column($this->api($token)->getJson('/api/art/works?scope=drafts')->json('data'), 'id'));

        $this->api($token)->post('/api/art/works/' . $draft['id'], ['publish' => '1'], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('text_content');

        $published = $this->api($token)->post('/api/art/works/' . $draft['id'], [
            'text_content' => "Je deviens celle qui ose.\nPas à pas.", 'publish' => '1',
        ], ['Accept' => 'application/json'])->assertOk()->json('data');
        $this->assertSame('published', $published['status']);

        // L'auteur retire sa création de la galerie.
        $this->api($token)->post('/api/art/works/' . $draft['id'], ['publish' => '0'], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.status', 'draft');
    }

    public function test_appreciate_comment_favorite_follow_and_report(): void
    {
        $author = $this->token('Mikaël Durand');
        $work = $this->publishPhoto($author);
        $fan = $this->token('Awa Mensah');

        $this->api($fan)->postJson("/api/art/works/{$work['id']}/like")->assertOk()->assertJsonPath('data.liked', true)->assertJsonPath('data.likes_count', 1);
        $this->api($fan)->postJson("/api/art/works/{$work['id']}/like")->assertOk()->assertJsonPath('data.liked', false)->assertJsonPath('data.likes_count', 0);
        $this->api($fan)->postJson("/api/art/works/{$work['id']}/like")->assertOk();

        $comment = $this->api($fan)->postJson("/api/art/works/{$work['id']}/comments", ['body' => 'Magnifique, continue !'])
            ->assertCreated()->json('data');
        $this->assertSame('Awa M.', $comment['author']['name']);
        $this->assertSame(1, $comment['comments_count']);

        $this->api($fan)->postJson("/api/art/works/{$work['id']}/favorite")->assertOk()->assertJsonPath('data.favorited', true);
        $this->assertSame([$work['id']], array_column($this->api($fan)->getJson('/api/art/works?scope=favorites')->json('data'), 'id'));

        $authorId = ArtWork::find($work['id'])->user_id;
        $this->api($fan)->postJson("/api/art/creators/{$authorId}/follow")->assertOk()->assertJsonPath('data.following', true);
        $this->assertSame([$work['id']], array_column($this->api($fan)->getJson('/api/art/works?scope=following')->json('data'), 'id'));

        $detail = $this->api($fan)->getJson("/api/art/works/{$work['id']}")->assertOk()->json('data');
        $this->assertTrue($detail['liked']);
        $this->assertTrue($detail['favorited']);
        $this->assertTrue($detail['following_author']);
        $this->assertSame('Magnifique, continue !', $detail['comments'][0]['body']);

        // L'auteur de l'œuvre peut retirer un commentaire reçu.
        $this->api($author)->deleteJson("/api/art/comments/{$comment['id']}")->assertOk()->assertJsonPath('data.comments_count', 0);

        $this->api($fan)->postJson("/api/art/works/{$work['id']}/report", ['reason' => 'Contenu inapproprié'])->assertOk();
        $this->assertDatabaseHas('art_reports', ['art_work_id' => $work['id'], 'reason' => 'Contenu inapproprié']);

        $profile = $this->api($fan)->getJson("/api/art/creators/{$authorId}")->assertOk()->json('data');
        $this->assertSame(1, $profile['works_count']);
        $this->assertSame(1, $profile['followers_count']);
        $this->assertTrue($profile['is_new_talent']);
    }

    public function test_collaboration_and_creative_profile(): void
    {
        $partner = $this->token('Awa Mensah');
        $this->api($partner)->post('/api/art/me', ['pseudonym' => 'Awa Lumière', 'bio' => 'Photographe débutante'], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.name', 'Awa Lumière');
        $partnerId = User::where('name', 'Awa Mensah')->value('id');

        $author = $this->token('Mikaël Durand');
        $found = $this->api($author)->getJson('/api/art/creators?q=Lumi')->assertOk()->json('data');
        $this->assertSame([$partnerId], array_column($found, 'id'));

        $connection = ArtChallenge::where('is_collaborative', true)->first();
        $connection->update(['starts_at' => now()->subDay(), 'ends_at' => now()->addDays(5)]);
        $work = $this->publishPhoto($author, ['collaborators' => [$partnerId], 'challenge_id' => $connection->id]);
        $this->assertSame('Awa Lumière', $work['collaborators'][0]['name']);

        $this->assertSame([$work['id']], array_column($this->api($partner)->getJson('/api/art/works?scope=collaborations')->json('data'), 'id'));
        $this->assertSame([$work['id']], array_column($this->api($author)->getJson('/api/art/works?creator=' . $partnerId)->json('data'), 'id'));

        $this->api($partner)->postJson("/api/art/works/{$work['id']}/leave")->assertOk();
        $this->assertSame([], $this->api($partner)->getJson('/api/art/works?scope=collaborations')->json('data'));
    }

    public function test_ended_challenge_refuses_new_entries_and_only_author_edits(): void
    {
        $token = $this->token('Mikaël Durand');
        $ended = ArtChallenge::create(['title' => 'Ancien défi', 'starts_at' => now()->subDays(20), 'ends_at' => now()->subDays(10), 'is_published' => true]);
        $this->api($token)->post('/api/art/works', [
            'title' => 'Trop tard', 'media_type' => 'photo', 'media' => [UploadedFile::fake()->image('c.jpg')],
            'challenge_id' => $ended->id, 'publish' => '1',
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('challenge_id');

        $work = $this->publishPhoto($token);
        $intruder = $this->token('Awa Mensah');
        $this->api($intruder)->post('/api/art/works/' . $work['id'], ['title' => 'Piraté'], ['Accept' => 'application/json'])->assertForbidden();
        $this->api($intruder)->deleteJson('/api/art/works/' . $work['id'])->assertForbidden();
        $this->api($token)->deleteJson('/api/art/works/' . $work['id'])->assertOk();
        $this->assertDatabaseMissing('art_works', ['id' => $work['id']]);
    }

    public function test_approval_mode_and_admin_moderation(): void
    {
        AppSetting::where('key', 'art_requires_approval')->update(['value' => '1']);
        $token = $this->token('Mikaël Durand');
        $work = $this->publishPhoto($token);
        $this->assertSame('pending', $work['status']);
        $other = $this->token('Awa Mensah');
        $this->assertSame([], $this->api($other)->getJson('/api/art/works')->json('data'));

        $admin = User::create(['name' => 'Admin', 'email' => 'admin-art@x.fr', 'password' => 'secret', 'role' => 'admin', 'device_id' => 'admin-' . Str::random(10)]);
        $this->actingAs($admin);
        $this->get(route('admin.art-works.index'))->assertOk()->assertSee('Renaissance');
        $this->get(route('admin.art-works.index', ['status' => 'pending']))->assertOk()->assertSee('Renaissance');
        $this->get(route('admin.art-works.show', $work['id']))->assertOk();

        $this->post(route('admin.art-works.status', $work['id']), ['status' => 'published'])->assertRedirect();
        $this->post(route('admin.art-works.feature', $work['id']))->assertRedirect();
        $model = ArtWork::find($work['id']);
        $this->assertSame('published', $model->status);
        $this->assertTrue($model->is_featured);

        $comment = ArtComment::create(['art_work_id' => $model->id, 'user_id' => $admin->id, 'body' => 'Spam']);
        $this->post(route('admin.art-comments.toggle', $comment))->assertRedirect();
        $this->assertTrue($comment->fresh()->is_hidden);

        foreach (['art-challenges', 'art-activities', 'art-categories', 'art-inspirations'] as $resource) {
            $this->get(route('admin.catalog.index', $resource))->assertOk();
            $this->get(route('admin.catalog.create', $resource))->assertOk();
        }
        $this->get(route('admin.catalog.settings', 'art'))->assertOk()->assertSee('Valider les œuvres avant publication');
        $this->post(route('admin.catalog.store', 'art-challenges'), [
            'number' => 7, 'title' => 'Le silence', 'theme' => 'Le calme', 'starts_at' => now()->toDateString(),
            'ends_at' => now()->addDays(6)->toDateString(), 'is_published' => '1', 'image' => UploadedFile::fake()->image('d.jpg'),
        ])->assertRedirect();
        $created = ArtChallenge::where('number', 7)->first();
        Storage::disk('public')->assertExists($created->image);

        $this->post(route('admin.art-works.status', $work['id']), ['status' => 'hidden'])->assertRedirect();
        $this->app['auth']->forgetGuards();
        $this->assertSame([], $this->api($other)->getJson('/api/art/works?scope=featured')->json('data'));
        $this->get('/art/oeuvres/' . $work['id'])->assertNotFound();
    }

    public function test_art_endpoints_require_authentication(): void
    {
        $this->getJson('/api/art/home')->assertUnauthorized();
        $this->postJson('/api/art/works', [])->assertUnauthorized();
    }
}
