<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\MeditationController;
use App\Http\Controllers\Api\GratitudeJournalController;
use App\Http\Controllers\Api\AffirmationController;
use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\BlogController;
use App\Http\Controllers\Api\RetreatPlanController;
use App\Http\Controllers\Api\FoodComfortFormController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PublicPaymentController;
use App\Http\Controllers\Api\UserApiController;

// Route d'enregistrement temporaire (onboarding mobile)
Route::post('/auth/register-temporary', [AuthController::class, 'registerTemporary']);

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// Auth routes (login, logout)
Route::post('login', [UserApiController::class, 'login']);
Route::post('logout', [UserApiController::class, 'logout'])->middleware('auth:sanctum');

// Routes publiques en lecture (doivent être définies AVANT les routes protégées)
Route::get('blogs', [BlogController::class, 'index']);
Route::get('blogs/{id}', [BlogController::class, 'show']);
Route::get('events', [EventController::class, 'index']);
Route::get('events/{id}', [EventController::class, 'show']);
Route::post('events/{event}/register', [EventController::class, 'register'])->middleware('throttle:10,1');
Route::get('affirmations', [AffirmationController::class, 'index']);
Route::get('affirmations/{id}', [AffirmationController::class, 'show']);
Route::get('meditations', [MeditationController::class, 'index']);
Route::get('meditations/{id}', [MeditationController::class, 'show']);

// Routes protégées (admin only) - création/modification
Route::middleware(['auth:sanctum', 'admin'])->group(function () {
    Route::post('blogs', [BlogController::class, 'store']);
    Route::put('blogs/{blog}', [BlogController::class, 'update']);
    Route::delete('blogs/{blog}', [BlogController::class, 'destroy']);
    
    Route::post('events', [EventController::class, 'store']);
    Route::put('events/{event}', [EventController::class, 'update']);
    Route::delete('events/{event}', [EventController::class, 'destroy']);
    
    Route::post('affirmations', [AffirmationController::class, 'store']);
    Route::put('affirmations/{affirmation}', [AffirmationController::class, 'update']);
    Route::delete('affirmations/{affirmation}', [AffirmationController::class, 'destroy']);
    
    Route::post('meditations', [MeditationController::class, 'store']);
    Route::put('meditations/{meditation}', [MeditationController::class, 'update']);
    Route::delete('meditations/{meditation}', [MeditationController::class, 'destroy']);
});

// Journaux de gratitude (auth user only)
Route::middleware('auth:sanctum')->group(function () {
    Route::get('gratitude-journals', [GratitudeJournalController::class, 'index']);
    Route::post('gratitude-journals', [GratitudeJournalController::class, 'store']);
    Route::get('gratitude-journals/{id}', [GratitudeJournalController::class, 'show']);
    Route::put('gratitude-journals/{id}', [GratitudeJournalController::class, 'update']);
    Route::delete('gratitude-journals/{id}', [GratitudeJournalController::class, 'destroy']);
});

// CRUD Retreat Plans
Route::apiResource('retreat-plans', RetreatPlanController::class);

// Phrase du jour
Route::get('daily-quote', [\App\Http\Controllers\Api\DailyQuoteController::class, 'getCurrentQuote'])->name('daily-quote.current');
Route::get('daily-quote/today', [\App\Http\Controllers\Api\DailyQuoteController::class, 'getTodayQuotes'])->name('daily-quote.today');

// Soumettre ou mettre à jour la fiche food comfort
Route::post('food-comfort-form', [FoodComfortFormController::class, 'storeOrUpdate']);

// Route pour paiement et création/connexion utilisateur
Route::post('retreat-plans/{plan}/pay', [PaymentController::class, 'payAndRegisterOrLogin']);

// Paramètres de l'application (publics - pour Flutter)
Route::get('settings', [\App\Http\Controllers\Api\SettingsController::class, 'index']);
Route::get('settings/{key}', [\App\Http\Controllers\Api\SettingsController::class, 'show']);
Route::get('settings/group/{group}', [\App\Http\Controllers\Api\SettingsController::class, 'getByGroup']);

// Objectifs disponibles (pour l'onboarding)
Route::get('objectives', [\App\Http\Controllers\Api\ObjectiveController::class, 'index']);

// Cuisine : plats et chefs (page Cuisine de l'app)
Route::get('dishes', [\App\Http\Controllers\Api\CuisineController::class, 'dishes']);
Route::get('chefs', [\App\Http\Controllers\Api\CuisineController::class, 'chefs']);

// Menus page d'accueil (Affirmation, Meditation, etc. avec nom + image)
Route::get('home-menu-items', [\App\Http\Controllers\Api\HomeMenuItemController::class, 'index']);

// Listes de référence gérées dans l'admin : catégories Activités, exercices de respiration
Route::get('activity-categories', [\App\Http\Controllers\Api\CatalogController::class, 'activityCategories']);
Route::get('breathing-patterns', [\App\Http\Controllers\Api\CatalogController::class, 'breathingPatterns']);

// Routes de paiement (authentifiées)
Route::middleware('auth:sanctum')->group(function () {
    // Stripe payment routes
    Route::post('payments/stripe/create-payment-intent', [PaymentController::class, 'createStripePaymentIntent']);
    Route::post('payments/stripe/confirm', [PaymentController::class, 'confirmStripePayment']);
    
    // PayPal payment routes
    Route::post('payments/paypal/create-order', [PaymentController::class, 'createPayPalOrder']);
    Route::post('payments/paypal/capture', [PaymentController::class, 'capturePayPalOrder']);
    
    // Payment history routes
    Route::get('payments/history', [PaymentController::class, 'getPaymentHistory']);
    Route::get('payments/{paymentId}', [PaymentController::class, 'getPayment']);
    
    // User payment statistics
    Route::get('user/payments', [UserApiController::class, 'getPayments']);
    Route::get('user/payment-stats', [UserApiController::class, 'getPaymentStats']);
});

// Routes de paiement publiques (Stripe & PayPal in-app)
Route::post('create-stripe-payment-intent', [PublicPaymentController::class, 'createStripePaymentIntent']);
Route::post('capture-stripe-payment', [PublicPaymentController::class, 'captureStripePayment']);
Route::post('create-paypal-order', [PublicPaymentController::class, 'createPayPalOrder']);
Route::post('approve-paypal-order', [PublicPaymentController::class, 'approvePayPalOrder']);
Route::post('record-payment', [PublicPaymentController::class, 'recordPayment']);

/*
|--------------------------------------------------------------------------
| Nouvelle architecture fonctionnelle LASÈV
|--------------------------------------------------------------------------
*/

// 5. ESPACE SACRÉ DES LOIS : bibliothèque de rituels (contenu public)
Route::get('rituals/categories', [\App\Http\Controllers\Api\RitualController::class, 'categories']);
Route::get('rituals', [\App\Http\Controllers\Api\RitualController::class, 'index']);
Route::get('rituals/{ritual}', [\App\Http\Controllers\Api\RitualController::class, 'show'])->whereNumber('ritual');

// Session mobile (identifiant d'appareil) et transfert vers un nouveau téléphone
Route::middleware('throttle:20,1')->group(function () {
    Route::post('auth/device', [\App\Http\Controllers\Api\DeviceAuthController::class, 'session']);
    Route::post('auth/transfer', [\App\Http\Controllers\Api\DeviceAuthController::class, 'transfer']);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('auth/transfer-code', [\App\Http\Controllers\Api\DeviceAuthController::class, 'transferCode']);

    // 1. ORACLES
    Route::get('oracle/status', [\App\Http\Controllers\Api\OracleController::class, 'status']);
    Route::get('oracle/history', [\App\Http\Controllers\Api\OracleController::class, 'history']);
    Route::post('oracle/draw', [\App\Http\Controllers\Api\OracleController::class, 'draw'])->middleware('throttle:10,1');

    // 3. FITNESS CENTER
    Route::get('fitness/overview', [\App\Http\Controllers\Api\FitnessController::class, 'overview']);
    Route::get('fitness/programs', [\App\Http\Controllers\Api\FitnessController::class, 'programs']);
    Route::get('fitness/programs/{program}', [\App\Http\Controllers\Api\FitnessController::class, 'program']);
    Route::get('fitness/sessions', [\App\Http\Controllers\Api\FitnessController::class, 'sessions']);
    Route::post('fitness/sessions', [\App\Http\Controllers\Api\FitnessController::class, 'storeSession']);

    // 6. DÉFIS DU MOIS
    Route::get('challenges', [\App\Http\Controllers\Api\ChallengeController::class, 'index']);
    Route::get('challenges-summary', [\App\Http\Controllers\Api\ChallengeController::class, 'summary']);
    Route::get('challenges/{challenge}', [\App\Http\Controllers\Api\ChallengeController::class, 'show']);
    Route::post('challenges/{challenge}/join', [\App\Http\Controllers\Api\ChallengeController::class, 'join']);
    Route::post('challenges/{challenge}/checkin', [\App\Http\Controllers\Api\ChallengeController::class, 'checkin']);

    // FACE À TOI — Les 7 Portes Intérieures
    Route::get('inner-gates', [\App\Http\Controllers\Api\InnerGateController::class, 'index']);
    Route::get('inner-gates/{gate}', [\App\Http\Controllers\Api\InnerGateController::class, 'show'])->whereNumber('gate');
    Route::post('inner-gates/steps/{step}/complete', [\App\Http\Controllers\Api\InnerGateController::class, 'completeStep'])
        ->whereNumber('step')->middleware('throttle:60,1');

    // 7. COMPAGNON (sans IA : messages et rappels écrits dans l'admin)
    Route::middleware('throttle:30,1')->group(function () {
        Route::post('assistant/greeting', [\App\Http\Controllers\Api\AssistantController::class, 'greeting']);
        Route::post('assistant/checkin', [\App\Http\Controllers\Api\AssistantController::class, 'checkin']);
        Route::get('companion/notifications', [\App\Http\Controllers\Api\AssistantController::class, 'notifications']);
    });

    // COMPAGNONS DE FORCE : les 7 Loas, compagnon actif, missions et suggestion
    Route::prefix('companions')->controller(\App\Http\Controllers\Api\ForceCompanionController::class)->group(function () {
        Route::get('/', 'index');
        Route::get('quiz', 'quiz');
        Route::get('today', 'today');
        Route::post('suggest', 'suggest')->middleware('throttle:30,1');
        Route::post('missions/{mission}/complete', 'complete')->whereNumber('mission')->middleware('throttle:60,1');
        Route::get('{slug}', 'show');
        Route::post('{slug}/activate', 'activate')->middleware('throttle:30,1');
    });

    // LASÈV ART : galerie, défis créatifs, communauté et profils créatifs
    Route::prefix('art')->controller(\App\Http\Controllers\Api\ArtController::class)->group(function () {
        Route::get('home', 'home');
        Route::get('categories', 'categories');
        Route::get('inspiration', 'inspiration');
        Route::get('works', 'works');
        Route::post('works', 'store')->middleware('throttle:20,1');
        Route::get('works/{work}', 'show')->whereNumber('work');
        Route::post('works/{work}', 'update')->whereNumber('work')->middleware('throttle:30,1');
        Route::delete('works/{work}', 'destroy')->whereNumber('work');
        Route::post('works/{work}/leave', 'leave')->whereNumber('work');
        Route::post('works/{work}/like', 'like')->whereNumber('work')->middleware('throttle:120,1');
        Route::post('works/{work}/favorite', 'favorite')->whereNumber('work')->middleware('throttle:120,1');
        Route::post('works/{work}/comments', 'comment')->whereNumber('work')->middleware('throttle:20,1');
        Route::post('works/{work}/report', 'report')->whereNumber('work')->middleware('throttle:10,1');
        Route::delete('comments/{comment}', 'deleteComment')->whereNumber('comment');
        Route::post('comments/{comment}/report', 'reportComment')->whereNumber('comment')->middleware('throttle:10,1');
        Route::get('creators', 'creators');
        Route::get('creators/{user}', 'creator')->whereNumber('user');
        Route::post('creators/{user}/follow', 'follow')->whereNumber('user')->middleware('throttle:60,1');
        Route::get('me', 'me');
        Route::post('me', 'updateMe')->middleware('throttle:20,1');
        Route::get('challenges', 'challenges');
        Route::get('challenges/{challenge}', 'challenge')->whereNumber('challenge');
    });
});

