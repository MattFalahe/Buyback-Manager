<?php

use Illuminate\Support\Facades\Route;
use BuybackManager\Http\Controllers\BuybackController;
use BuybackManager\Http\Controllers\AppraisalController;
use BuybackManager\Http\Controllers\SettingsController;
use BuybackManager\Http\Controllers\DiagnosticController;
use BuybackManager\Http\Controllers\WebhookController;
use BuybackManager\Http\Controllers\HelpController;
use BuybackManager\Http\Controllers\BuybackPublicController;
use BuybackManager\Http\Controllers\LocationController;
use BuybackManager\Http\Controllers\ProgrammeAccessController;
use BuybackManager\Http\Controllers\AnalyticsController;
use BuybackManager\Http\Controllers\MyBuybacksController;
use BuybackManager\Http\Middleware\ManagesProgrammes;
use BuybackManager\Http\Middleware\SeesProgrammes;
use BuybackManager\Http\Middleware\UsesBuyback;

Route::group([
    'prefix' => 'buyback-manager',
    'middleware' => ['web', 'auth', 'locale'],
], function () {

    // Appraisal: anyone holding a Buyback Manager permission may appraise
    // against any enabled corp. Throttle the POST endpoint to keep users from
    // hammering Manager Core's pricing service.
    Route::group([
        'middleware' => UsesBuyback::class,
        'prefix' => 'appraisal',
        'as' => 'buyback.appraisal.',
    ], function () {
        Route::get('/', [AppraisalController::class, 'index'])->name('index');
        Route::post('/create', [AppraisalController::class, 'create'])
            ->middleware('throttle:20,1')
            ->name('create');
        // Each throttle here has its own prefix: without one they share a
        // counter, and checking back on a wait would use up the quotes.
        Route::post('/prepare', [AppraisalController::class, 'prepare'])
            ->middleware('throttle:20,1,bb-prepare')
            ->name('prepare');
        Route::get('/prepare/{token}', [AppraisalController::class, 'waitFor'])
            ->where('token', '[A-Za-z0-9]{32}')
            ->middleware('throttle:60,1,bb-wait')
            ->name('wait');
    });

    // Appraisal history for the signed-in user. Guests keep their key via
    // the public appraisal URL instead; there is nothing to log in for.
    Route::group([
        'middleware' => UsesBuyback::class,
        'prefix' => 'appraisals',
        'as' => 'buyback-manager.appraisals.',
    ], function () {
        Route::get('/', [AppraisalController::class, 'mine'])->name('index');
    });

    // What the signed-in member sold, from every character on their account.
    Route::group([
        'middleware' => UsesBuyback::class,
        'prefix' => 'my-buybacks',
        'as' => 'buyback-manager.my-buybacks.',
    ], function () {
        Route::get('/', [MyBuybacksController::class, 'index'])->name('index');
    });

    // Contracts, Statistics and Analytics: view, settings or admin, and named
    // on a programme. Which programmes each one shows is the controllers' call.
    Route::group([
        'middleware' => SeesProgrammes::class,
        'prefix' => 'contracts',
        'as' => 'buyback-manager.contracts.',
    ], function () {
        Route::get('/', [BuybackController::class, 'index'])->name('index');
        // Register before the /{id} show route, or "export" is captured as a contract id.
        Route::get('/export', [BuybackController::class, 'export'])->name('export');
        Route::get('/{id}', [BuybackController::class, 'show'])->name('show');
        // Each press is a call to ESI on the user's own login.
        Route::post('/{id}/open-in-game', [BuybackController::class, 'openInGame'])
            ->middleware('throttle:20,1,bb-open-in-game')
            ->name('open-in-game');
    });

    // Analytics
    Route::group([
        'middleware' => SeesProgrammes::class,
        'prefix' => 'analytics',
        'as' => 'buyback-manager.analytics.',
    ], function () {
        Route::get('/', [AnalyticsController::class, 'index'])->name('index');
    });

    // Statistics
    Route::group([
        'middleware' => SeesProgrammes::class,
        'prefix' => 'statistics',
        'as' => 'buyback-manager.statistics.',
    ], function () {
        Route::get('/', [BuybackController::class, 'statistics'])->name('index');
    });

    Route::get('/help', [HelpController::class, 'index'])
        ->middleware(UsesBuyback::class)
        ->name('buyback-manager.help');

    // Settings: buyback-manager.settings for the programmes an admin named
    // someone a manager of, buyback-manager.admin for every programme.
    Route::group([
        'middleware' => ManagesProgrammes::class,
        'prefix' => 'settings',
        'as' => 'buyback-manager.settings.',
    ], function () {
        Route::get('/', [SettingsController::class, 'index'])->name('index');
        Route::post('/', [SettingsController::class, 'store'])->name('store');
        // Master switches for every programme (admin only).
        Route::post('/features', [SettingsController::class, 'updateFeature'])->name('features.update');
        Route::delete('/{id}', [SettingsController::class, 'destroy'])->name('destroy');

        // Live-test a pricing provider config (AJAX). Returns JSON.
        Route::post('/test-provider', [SettingsController::class, 'testProvider'])
            ->name('test-provider');

        // Public landing page editor
        Route::get('/{id}/public', [SettingsController::class, 'editPublic'])->name('public.edit');
        Route::post('/{id}/public', [SettingsController::class, 'updatePublic'])->name('public.update');

        // Buyback location restrictions (allow-list). The picker's lookups
        // are registered before the /{id}/locations routes; their URL shapes
        // don't overlap, but ordering them first is unambiguous.
        Route::get('/locations/search', [LocationController::class, 'search'])->name('locations.search');
        Route::get('/locations/structures', [LocationController::class, 'structures'])->name('locations.structures');
        Route::get('/locations/corporations', [LocationController::class, 'corporations'])->name('locations.corporations');
        Route::get('/{id}/locations', [LocationController::class, 'index'])->name('locations.index');
        Route::post('/{id}/locations', [LocationController::class, 'store'])->name('locations.store');
        Route::post('/{id}/locations/structures', [LocationController::class, 'storeStructures'])->name('locations.store-structures');
        Route::delete('/{id}/locations/{rule_id}', [LocationController::class, 'destroy'])->name('locations.destroy');

        // Who manages and who views each programme (admin only).
        Route::get('/access/accounts', [ProgrammeAccessController::class, 'accounts'])->name('access.accounts');
        Route::post('/{setting_id}/access', [ProgrammeAccessController::class, 'store'])->name('access.store');
        Route::delete('/{setting_id}/access/{access_id}', [ProgrammeAccessController::class, 'destroy'])->name('access.destroy');

        // Pricing rules. The finder takes no programme, like the location search.
        Route::get('/types/search', [SettingsController::class, 'searchTypes'])->name('types.search');
        Route::get('/{setting_id}/rules',[SettingsController::class, 'rules'])->name('rules');
        Route::post('/{setting_id}/rules/defaults', [SettingsController::class, 'updateRuleDefaults'])->name('rules.defaults');
        Route::post('/{setting_id}/rules', [SettingsController::class, 'storeRule'])->name('rules.store');
        Route::delete('/{setting_id}/rules/{rule_id}', [SettingsController::class, 'destroyRule'])->name('rules.destroy');

        // Webhooks: Discord notification destinations
        Route::group([
            'prefix' => 'webhooks',
            'as' => 'webhooks.',
        ], function () {
            Route::get('/', [WebhookController::class, 'index'])->name('index');
            Route::post('/', [WebhookController::class, 'store'])->name('store');
            Route::delete('/{id}', [WebhookController::class, 'destroy'])->name('destroy');
            Route::post('/{id}/test', [WebhookController::class, 'testFire'])->name('test');
            // JSON endpoint backing the role-picker modal
            Route::get('/roles', [WebhookController::class, 'listRoles'])->name('roles');
            Route::get('/members', [WebhookController::class, 'listMembers'])->name('members');
        });
    });

    // Diagnostic page: admin-only and left out of the sidebar, like every
    // plugin's diagnostics in this suite. Admins reach it by its URL,
    // /buyback-manager/diagnostic. It reads every corporation.
    Route::group([
        'middleware' => 'can:buyback-manager.admin',
        'prefix' => 'diagnostic',
        'as' => 'buyback-manager.diagnostic.',
    ], function () {
        Route::get('/', [DiagnosticController::class, 'index'])->name('index');
        Route::post('/sync-now', [DiagnosticController::class, 'syncNow'])->name('sync-now');
    });
});

// Public buyback landing pages - unauthenticated. Mirrors HR Manager's
// /recruit funnel: web + locale only, NO auth. The login CTA links into
// the auth-gated appraisal, where SeAT's own auth middleware handles SSO.
Route::group([
    'prefix' => 'buyback',
    'middleware' => ['web', 'locale'],
], function () {
    Route::get('/{ticker}', [BuybackPublicController::class, 'show'])
        ->name('buyback-manager.public.show');
    Route::get('/{ticker}/asset/{kind}', [BuybackPublicController::class, 'image'])
        ->name('buyback-manager.public.image');
    // No-login appraisal. Throttled, since it asks the pricing provider.
    Route::post('/{ticker}/estimate', [BuybackPublicController::class, 'estimate'])
        ->middleware('throttle:10,1')
        ->name('buyback-manager.public.estimate');
    Route::post('/{ticker}/estimate/prepare', [BuybackPublicController::class, 'prepare'])
        ->middleware('throttle:10,1,bb-prepare')
        ->name('buyback-manager.public.estimate.prepare');
    Route::get('/{ticker}/estimate/prepare/{token}', [BuybackPublicController::class, 'waitFor'])
        ->where('token', '[A-Za-z0-9]{32}')
        ->middleware('throttle:60,1,bb-wait')
        ->name('buyback-manager.public.estimate.wait');
    // The stored appraisal: its URL is the key the seller pastes into the
    // contract Description, and the page they share with a director.
    Route::get('/{ticker}/a/{key}', [BuybackPublicController::class, 'appraisal'])
        ->name('buyback-manager.public.appraisal');
});
