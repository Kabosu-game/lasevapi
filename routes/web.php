<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\Request;
use App\Http\Controllers\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\MeditationController;
use App\Http\Controllers\Admin\AffirmationController;
use App\Http\Controllers\Admin\AffirmationCategoryController;
use App\Http\Controllers\Admin\EventController;
use App\Http\Controllers\Admin\BlogController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\RetreatPlanController;
use App\Http\Controllers\Admin\FoodComfortFormController;
use App\Http\Controllers\Admin\DailyQuoteController;
use App\Http\Controllers\Admin\DishController;
use App\Http\Controllers\Admin\ChefController;
use App\Http\Controllers\Admin\HomeMenuItemController;
use App\Http\Controllers\Admin\PaymentAdminController;
use App\Http\Controllers\Admin\PaymentSettingsController;
use App\Http\Controllers\DeployHookController;
use App\Http\Controllers\CacheToolsController;

// Favicon (évite le 404 sur la page login)
Route::get('/favicon.ico', function () {
    $path = public_path('favicon.ico');
    if (!file_exists($path)) {
        abort(204);
    }
    return response()->file($path, ['Content-Type' => 'image/x-icon']);
});

// Accueil public (download app) au lieu d'une redirection admin
Route::get('/', function () {
    return view('home');
});

// Page politique de confidentialite accessible publiquement
Route::get('/politique-confidentialite.html', function () {
    $policyFile = base_path('politique-confidentialite.html');

    if (!file_exists($policyFile)) {
        abort(404, 'Fichier de politique introuvable.');
    }

    return response()->file($policyFile, [
        'Content-Type' => 'text/html; charset=UTF-8',
    ]);
})->name('privacy.policy');

// LASÈV ART : page publique d'une œuvre partagée (visible sans être membre)
Route::get('/art/oeuvres/{work}', function (\App\Models\ArtWork $work) {
    abort_unless($work->isPublished(), 404);
    $work->load(['user:id,name', 'collaborators:id,name', 'challenge', 'category']);
    return view('art.work', ['work' => $work, 'art' => app(\App\Services\ArtService::class)]);
})->whereNumber('work')->name('art.public');

// Déploiement : migrations + optimize:clear (sans clé — restreindre côté serveur si besoin)
Route::match(['get', 'post'], '/deploy/hook', DeployHookController::class)
    ->name('deploy.hook');

// Page publique pour vider les caches (sans cle)
Route::get('/cache-tools', [CacheToolsController::class, 'index'])
    ->name('cache.tools.index');
Route::post('/cache-tools/clear', [CacheToolsController::class, 'clear'])
    ->name('cache.tools.clear');

// Servir les fichiers storage (évite 403 avec php artisan serve sous Windows)
// Utiliser /serve-storage/... pour que la requête passe par Laravel
Route::get('/serve-storage/{path}', function (Request $request, string $path) {
    $requestedPath = $path;
    try {
        $path = rawurldecode($path);
        $path = str_replace("\0", '', $path);
        $path = str_replace('..', '', $path);
        if (preg_match('#^storage/#', $path)) {
            $path = substr($path, 8);
        }
        $path = trim($path, '/');
        if ($path === '' || strlen($path) > 500) {
            abort(404);
        }
        if (!Storage::disk('public')->exists($path)) {
            abort(404);
        }
        $fullPath = Storage::disk('public')->path($path);
        if (!is_file($fullPath) || !is_readable($fullPath)) {
            abort(404);
        }
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mimeTypes = [
            'mp3' => 'audio/mpeg',
            'm4a' => 'audio/mp4',
            'ogg' => 'audio/ogg',
            'oga' => 'audio/ogg',
            'wav' => 'audio/wav',
            'mp4' => 'video/mp4',
            'webm' => 'video/webm',
            'mov' => 'video/quicktime',
        ];
        $mimeType = $mimeTypes[$ext] ?? 'application/octet-stream';
        if (!isset($mimeTypes[$ext])) {
            $detected = @mime_content_type($fullPath);
            if ($detected) {
                $mimeType = $detected;
            }
        }

        $contentLength = filesize($fullPath);
        $headersBase = [
            'Content-Type' => $mimeType,
            'Accept-Ranges' => 'bytes',
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Expose-Headers' => 'Content-Length, Content-Type, Content-Range',
        ];

        // Support du header Range (important pour les vidéos longues + seek côté Flutter)
        $rangeHeader = $request->header('Range');
        if ($rangeHeader && preg_match('/bytes=(\d+)-(\d*)/', $rangeHeader, $m)) {
            $start = (int) $m[1];
            $end = ($m[2] !== '') ? (int) $m[2] : ($contentLength - 1);

            if ($start >= $contentLength || $start > $end) {
                return response('', 416, array_merge($headersBase, [
                    'Content-Range' => 'bytes */' . $contentLength,
                ]));
            }

            $length = $end - $start + 1;
            $headers = array_merge($headersBase, [
                'Content-Range' => 'bytes ' . $start . '-' . $end . '/' . $contentLength,
                'Content-Length' => (string) $length,
            ]);

            return response()->stream(function () use ($fullPath, $start, $end) {
                $h = fopen($fullPath, 'rb');
                if (!$h) return;

                fseek($h, $start);
                $remaining = ($end - $start) + 1;
                $bufferSize = 1024 * 1024; // 1MB chunks

                while ($remaining > 0 && !feof($h)) {
                    $readSize = min($bufferSize, $remaining);
                    $chunk = fread($h, $readSize);
                    if ($chunk === false) break;
                    echo $chunk;
                    $remaining -= strlen($chunk);
                }

                fclose($h);
            }, 206, $headers);
        }

        return response()->stream(function () use ($fullPath) {
            $h = fopen($fullPath, 'rb');
            if ($h) {
                fpassthru($h);
                fclose($h);
            }
        }, 200, array_merge($headersBase, [
            'Content-Length' => (string) $contentLength,
        ]));
    } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
        throw $e;
    } catch (\Throwable $e) {
        \Log::error('serve-storage 500', [
            'message' => $e->getMessage(),
            'requested_path' => $requestedPath,
            'path_after_clean' => $path ?? null,
            'trace' => $e->getTraceAsString(),
        ]);
        abort(500, 'Erreur lors de la lecture du fichier.');
    }
})->where('path', '.*')->name('storage.serve');

// Route de redirection pour le middleware auth par défaut
Route::get('/login', function () {
    return redirect()->route('admin.login');
})->name('login');

// Routes admin - Authentification
Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/login', [AdminAuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AdminAuthController::class, 'login']);
    Route::post('/logout', [AdminAuthController::class, 'logout'])->name('logout');

    // Diagnostic payment-settings (accessible sans auth pour déboguer les erreurs 500)
    Route::get('/payment-settings/diagnostic', [PaymentSettingsController::class, 'diagnostic'])->name('payment-settings.diagnostic');

    // Diagnostic limites PHP pour l'upload de médias (sans auth)
    Route::get('/upload-limits', function () {
        $uploadMax = ini_get('upload_max_filesize');
        $postMax = ini_get('post_max_size');
        $loadedIni = php_ini_loaded_file();
        $bytes = function ($val) {
            $val = trim($val);
            $unit = strtoupper(substr($val, -1));
            $num = (int) $val;
            if ($unit === 'G') return $num * 1024 * 1024 * 1024;
            if ($unit === 'M') return $num * 1024 * 1024;
            if ($unit === 'K') return $num * 1024;
            return (int) $val;
        };
        $uploadBytes = $bytes($uploadMax);
        $postBytes = $bytes($postMax);
        $ok = $uploadBytes >= 500 * 1024 * 1024 && $postBytes >= 500 * 1024 * 1024;
        return response()->json([
            'upload_max_filesize' => $uploadMax,
            'post_max_size' => $postMax,
            'upload_max_bytes' => $uploadBytes,
            'post_max_bytes' => $postBytes,
            'php_ini_loaded_file' => $loadedIni ?: '(aucun fichier chargé)',
            'ok' => $ok,
            'message' => $ok
                ? 'Les limites sont suffisantes pour des fichiers jusqu\'à 500 Mo.'
                : 'Modifiez le fichier php.ini indiqué ci-dessus (php_ini_loaded_file), mettez upload_max_filesize = 500M et post_max_size = 500M, puis redémarrez Apache (WAMP → Redémarrer tous les services). Si vous avez modifié un autre fichier, c\'est normal que ça ne change pas.',
        ], 200, [], JSON_UNESCAPED_UNICODE);
    })->name('upload-limits');

    // Même diagnostic en HTML (plus lisible)
    Route::get('/upload-limits-info', function () {
        $uploadMax = ini_get('upload_max_filesize');
        $postMax = ini_get('post_max_size');
        $loadedIni = php_ini_loaded_file() ?: '(aucun)';
        $bytes = function ($val) {
            $val = trim($val);
            $u = strtoupper(substr($val, -1));
            $n = (int) $val;
            if ($u === 'G') return $n * 1024 * 1024 * 1024;
            if ($u === 'M') return $n * 1024 * 1024;
            if ($u === 'K') return $n * 1024;
            return (int) $val;
        };
        $ok = $bytes($uploadMax) >= 500*1024*1024 && $bytes($postMax) >= 500*1024*1024;
        $html = '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Limites PHP</title></head><body style="font-family:sans-serif;margin:2rem;">';
        $html .= '<h1>Diagnostic upload (médias)</h1>';
        $html .= '<p><strong>Fichier php.ini utilisé par Apache :</strong><br><code style="background:#eee;padding:4px;">' . htmlspecialchars($loadedIni) . '</code></p>';
        $html .= '<p><strong>upload_max_filesize</strong> = ' . htmlspecialchars($uploadMax) . '</p>';
        $html .= '<p><strong>post_max_size</strong> = ' . htmlspecialchars($postMax) . '</p>';
        if (!$ok) {
            $html .= '<p style="color:red;"><strong>Ces valeurs sont trop basses.</strong> Ouvrez le fichier indiqué ci-dessus dans un éditeur, cherchez <code>upload_max_filesize</code> et <code>post_max_size</code>, mettez-les à <code>500M</code>, enregistrez, puis WAMP → Redémarrer tous les services.</p>';
        } else {
            $html .= '<p style="color:green;">Les limites sont suffisantes (≥ 500 Mo).</p>';
        }
        $html .= '</body></html>';
        return response($html)->header('Content-Type', 'text/html; charset=utf-8');
    })->name('upload-limits-info');

    // Routes protégées par authentification admin
    Route::middleware(['auth', 'admin'])->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        
        // CRUD Méditations
        Route::resource('meditations', MeditationController::class);
        
        // CRUD Affirmations
        Route::resource('affirmations', AffirmationController::class);
        // Catégories d'affirmations (ajouter / supprimer)
        Route::resource('affirmation-categories', AffirmationCategoryController::class)->except(['show']);
        
        // CRUD Événements
        Route::resource('events', EventController::class);
        
        // CRUD Blogs
        Route::resource('blogs', BlogController::class);
        
        // CRUD Utilisateurs
        Route::resource('users', UserController::class);
        
        // CRUD Plans de retraite
        Route::resource('retreat-plans', RetreatPlanController::class);

        // Gestion des paiements
        Route::prefix('payments')->name('payments.')->group(function () {
            Route::get('/', [PaymentAdminController::class, 'index'])->name('index');
            Route::get('/export', [PaymentAdminController::class, 'export'])->name('export');
            Route::get('/statistics', [PaymentAdminController::class, 'statistics'])->name('statistics');
            Route::get('/{id}', [PaymentAdminController::class, 'show'])->name('show');
            Route::post('/{id}/status', [PaymentAdminController::class, 'updateStatus'])->name('update-status');
            Route::post('/{id}/refund', [PaymentAdminController::class, 'refund'])->name('refund');
            Route::get('/user/{userId}', [PaymentAdminController::class, 'userStats'])->name('user-stats');
        });

        // Cuisine : Plats et Chefs
        Route::resource('dishes', DishController::class)->except(['show']);
        Route::resource('chefs', ChefController::class)->except(['show']);
        
        // Formulaires de confort alimentaire
        Route::get('food-comfort-forms', [FoodComfortFormController::class, 'index'])->name('food-comfort-forms.index');
        Route::get('food-comfort-forms/{id}', [FoodComfortFormController::class, 'show'])->name('food-comfort-forms.show');
        Route::delete('food-comfort-forms/{id}', [FoodComfortFormController::class, 'destroy'])->name('food-comfort-forms.destroy');
        
        // Phrases du jour
        Route::get('daily-quotes', [DailyQuoteController::class, 'index'])->name('daily-quotes.index');
        Route::get('daily-quotes/create', [DailyQuoteController::class, 'create'])->name('daily-quotes.create');
        Route::post('daily-quotes', [DailyQuoteController::class, 'store'])->name('daily-quotes.store');
        Route::get('daily-quotes/{id}/edit', [DailyQuoteController::class, 'edit'])->name('daily-quotes.edit');
        Route::put('daily-quotes/{id}', [DailyQuoteController::class, 'update'])->name('daily-quotes.update');
        Route::delete('daily-quotes/{id}', [DailyQuoteController::class, 'destroy'])->name('daily-quotes.destroy');
        
        // Menus page d'accueil (images par section : Affirmation, Meditation, etc.)
        Route::get('home-menu-items', [HomeMenuItemController::class, 'index'])->name('home-menu-items.index');
        Route::get('home-menu-items/{id}/edit', [HomeMenuItemController::class, 'edit'])->name('home-menu-items.edit');
        Route::put('home-menu-items/{id}', [HomeMenuItemController::class, 'update'])->name('home-menu-items.update');
        
        // ORACLES : jeu de cartes
        Route::resource('oracle-cards', \App\Http\Controllers\Admin\OracleCardController::class)->except(['show']);

        // DÉFIS DU MOIS : créer, modifier, programmer, clôturer, récompenser
        Route::resource('challenges', \App\Http\Controllers\Admin\ChallengeAdminController::class);
        Route::post('challenges/{challenge}/close', [\App\Http\Controllers\Admin\ChallengeAdminController::class, 'close'])->name('challenges.close');
        Route::post('challenges/{challenge}/participants/{participant}/reward', [\App\Http\Controllers\Admin\ChallengeAdminController::class, 'toggleReward'])->name('challenges.reward');

        // FITNESS CENTER : programmes et leçons
        Route::resource('fitness-programs', \App\Http\Controllers\Admin\FitnessProgramController::class);
        Route::prefix('fitness-programs/{fitnessProgram}/lessons')->name('fitness-programs.lessons.')->group(function () {
            Route::get('create', [\App\Http\Controllers\Admin\FitnessProgramController::class, 'createLesson'])->name('create');
            Route::post('/', [\App\Http\Controllers\Admin\FitnessProgramController::class, 'storeLesson'])->name('store');
            Route::get('{lesson}/edit', [\App\Http\Controllers\Admin\FitnessProgramController::class, 'editLesson'])->name('edit');
            Route::put('{lesson}', [\App\Http\Controllers\Admin\FitnessProgramController::class, 'updateLesson'])->name('update');
            Route::delete('{lesson}', [\App\Http\Controllers\Admin\FitnessProgramController::class, 'destroyLesson'])->name('destroy');
        });

        // FACE À TOI — 7 Portes Intérieures : textes des portes et étapes
        Route::resource('inner-gates', \App\Http\Controllers\Admin\InnerGateAdminController::class)->only(['index', 'show', 'edit', 'update']);
        Route::prefix('inner-gates/{innerGate}/steps')->name('inner-gates.steps.')->group(function () {
            Route::get('create', [\App\Http\Controllers\Admin\InnerGateAdminController::class, 'createStep'])->name('create');
            Route::post('/', [\App\Http\Controllers\Admin\InnerGateAdminController::class, 'storeStep'])->name('store');
            Route::get('{step}/edit', [\App\Http\Controllers\Admin\InnerGateAdminController::class, 'editStep'])->name('edit');
            Route::put('{step}', [\App\Http\Controllers\Admin\InnerGateAdminController::class, 'updateStep'])->name('update');
            Route::delete('{step}', [\App\Http\Controllers\Admin\InnerGateAdminController::class, 'destroyStep'])->name('destroy');
        });

        // ESPACE SACRÉ DES LOIS : catégories et tutoriels de rituels
        Route::resource('ritual-categories', \App\Http\Controllers\Admin\RitualCategoryController::class)->except(['show']);
        Route::resource('rituals', \App\Http\Controllers\Admin\RitualAdminController::class)->except(['show']);

        // ACTIVITÉS : catégories et exercices de respiration guidés
        Route::resource('activity-categories', \App\Http\Controllers\Admin\ActivityCategoryAdminController::class)->except(['show']);
        Route::resource('breathing-patterns', \App\Http\Controllers\Admin\BreathingPatternAdminController::class)->except(['show']);

        // Objectifs proposés à l'inscription dans l'app
        Route::resource('objectives', \App\Http\Controllers\Admin\ObjectiveAdminController::class)->except(['show']);
        // Compagnon : notifications de rappel et messages de « Mon compagnon »
        Route::post('companion/settings', [\App\Http\Controllers\Admin\CompanionMessageAdminController::class, 'settings'])->name('companion.settings');
        Route::post('companion/{companion}/toggle', [\App\Http\Controllers\Admin\CompanionMessageAdminController::class, 'toggle'])->name('companion.toggle');
        Route::resource('companion', \App\Http\Controllers\Admin\CompanionMessageAdminController::class)->except(['show']);

        // COMPAGNONS DE FORCE et LASÈV ART : contenus gérés par l'admin générique
        $catalog = \App\Http\Controllers\Admin\CatalogAdminController::class;
        $resources = implode('|', \App\Admin\CatalogResources::names());
        Route::get('catalog/settings/{group}', [$catalog, 'settings'])->name('catalog.settings')->whereIn('group', ['companions', 'art', 'fitness']);
        Route::post('catalog/settings/{group}', [$catalog, 'saveSettings'])->name('catalog.settings.save')->whereIn('group', ['companions', 'art', 'fitness']);
        Route::prefix('catalog/{resource}')->name('catalog.')->where(['resource' => $resources, 'id' => '[0-9]+'])->group(function () use ($catalog) {
            Route::get('/', [$catalog, 'index'])->name('index');
            Route::get('create', [$catalog, 'create'])->name('create');
            Route::post('/', [$catalog, 'store'])->name('store');
            Route::get('{id}/edit', [$catalog, 'edit'])->name('edit');
            Route::put('{id}', [$catalog, 'update'])->name('update');
            Route::delete('{id}', [$catalog, 'destroy'])->name('destroy');
        });

        // LASÈV ART : modération des œuvres, commentaires et signalements
        $artWorks = \App\Http\Controllers\Admin\ArtWorkAdminController::class;
        Route::get('art-works', [$artWorks, 'index'])->name('art-works.index');
        Route::get('art-works/{artWork}', [$artWorks, 'show'])->name('art-works.show');
        Route::post('art-works/{artWork}/status', [$artWorks, 'status'])->name('art-works.status');
        Route::post('art-works/{artWork}/feature', [$artWorks, 'feature'])->name('art-works.feature');
        Route::delete('art-works/{artWork}', [$artWorks, 'destroy'])->name('art-works.destroy');
        Route::post('art-comments/{comment}/toggle', [$artWorks, 'toggleComment'])->name('art-comments.toggle');
        Route::post('art-reports/{report}/resolve', [$artWorks, 'resolveReport'])->name('art-reports.resolve');

        // CMS - Gestion des paramètres de l'application
        Route::prefix('cms')->name('cms.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Admin\SettingsController::class, 'index'])->name('index');
            Route::post('/settings/{key}', [\App\Http\Controllers\Admin\SettingsController::class, 'update'])->name('update');
            Route::post('/settings/bulk', [\App\Http\Controllers\Admin\SettingsController::class, 'bulkUpdate'])->name('bulk-update');
            Route::delete('/settings/{key}/file', [\App\Http\Controllers\Admin\SettingsController::class, 'deleteFile'])->name('delete-file');
            Route::post('/settings/{key}/reset', [\App\Http\Controllers\Admin\SettingsController::class, 'reset'])->name('reset');
        });

        // Configuration des Paiements
        Route::prefix('payment-settings')->name('payment-settings.')->group(function () {
            Route::get('/', [PaymentSettingsController::class, 'index'])->name('index');
            Route::post('/', [PaymentSettingsController::class, 'update'])->name('update');
            Route::post('/test-stripe', [PaymentSettingsController::class, 'testStripe'])->name('test-stripe');
            Route::post('/test-paypal', [PaymentSettingsController::class, 'testPayPal'])->name('test-paypal');
        });
    });
});

// Fallback public : evite de rediriger les visiteurs vers l'admin
Route::fallback(function () {
    return redirect('/');
});
