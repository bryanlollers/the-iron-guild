<?php

use App\Http\Controllers\AchievementController;
use App\Http\Controllers\AdventurerController;
use App\Http\Controllers\DocumentationController;
use App\Http\Controllers\ExpeditionController;
use App\Http\Controllers\GuildController;
use App\Http\Controllers\GuildNotificationController;
use App\Http\Controllers\HallController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\PartyController;
use App\Http\Controllers\QuestController;
use App\Http\Controllers\ResearchController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\WorkshopController;
use App\Http\Controllers\GuildNewsController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::view('/', 'app');
Route::view('/login', 'app')->name('login');
Route::view('/register', 'app');
Route::view('/forgot-password', 'app')->name('password.request');
Route::view('/reset-password/{token}', 'app', headers: ['Referrer-Policy' => 'no-referrer', 'Cache-Control' => 'no-store'])
    ->name('password.reset');
if (app()->isLocal()) {
    Route::view('/docs', 'app')->name('docs.index');

    Route::get('/docs/assets/veyrland-continent.png', [
        DocumentationController::class, 'worldMap',
    ])->name('docs.world-map');

    Route::view('/docs/{document}', 'app')
        ->whereIn('document', array_map(
            static fn (string $file): string => preg_quote($file, '#'),
            array_keys(DocumentationController::DOCUMENT_PATHS),
        ))
        ->name('docs.show');
}
Route::view('/guild', 'app');
Route::view('/achievements', 'app');
Route::view('/contract-board', 'app');
Route::view('/quests', 'app');
Route::view('/dungeon-raids', 'app');
Route::view('/expeditions', 'app');
Route::view('/expeditions/{id}', 'app')->whereNumber('id');
Route::view('/expeditions/{id}/replay', 'app')->whereNumber('id');
Route::view('/guild/hall', 'app');
Route::view('/adventurers', 'app');
Route::view('/roster', 'app');
Route::view('/inventory', 'app');
Route::view('/workshop', 'app')->name('workshop');
Route::get('/crafting', function (Request $request) {
    $query = $request->getQueryString();

    return redirect(route('workshop', absolute: false).($query === null ? '' : '?'.$query), 301);
});
Route::view('/recruitment', 'app');
Route::view('/roster/{id}', 'app')->whereNumber('id');
Route::view('/parties', 'app');
Route::view('/parties/{id}', 'app')->whereNumber('id');

// Keep the same-origin API on the web middleware stack for every request.
Route::prefix('api/v1')->group(function (): void {
    // Documentation
    if (app()->isLocal()) {
        Route::get('/docs/{document}', [
            DocumentationController::class, 'show',
        ])->where('document', '[A-Za-z0-9_-]+\.md')
            ->name('docs.api.show');
    }
    Route::post('/auth/register', [SessionController::class, 'register'])->middleware('throttle:5,1');
    Route::post('/auth/login', [SessionController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/auth/forgot-password', [SessionController::class, 'forgotPassword'])->middleware('throttle:5,1,password-link:');
    Route::post('/auth/reset-password', [SessionController::class, 'resetPassword'])->middleware('throttle:10,1,password-reset:');
    Route::get('/guild-news', [GuildNewsController::class, 'show']);

    Route::middleware('auth:web')->group(function (): void {
        Route::get('/auth/me', [SessionController::class, 'show']);
        Route::post('/auth/logout', [SessionController::class, 'logout']);
        Route::get('/guild', [GuildController::class, 'show']);
        Route::get('/guild/achievements', [AchievementController::class, 'index']);
        Route::put('/guild/achievements/title', [AchievementController::class, 'selectTitle']);
        Route::get('/guild/activity', [GuildController::class, 'activity']);
        Route::get('/guild/notifications', [GuildNotificationController::class, 'index']);
        Route::put('/guild/notifications/read', [GuildNotificationController::class, 'markRead']);
        Route::get('/quests', [QuestController::class, 'index']);
        Route::get('/dungeon-raids', [QuestController::class, 'raids']);
        Route::get('/siege', [QuestController::class, 'siege']);
        Route::get('/expeditions', [ExpeditionController::class, 'index']);
        Route::post('/expeditions', [ExpeditionController::class, 'store']);
        Route::get('/expeditions/{id}', [ExpeditionController::class, 'show'])->whereNumber('id');
        Route::get('/expeditions/{id}/journal', [ExpeditionController::class, 'journal'])->whereNumber('id');
        Route::get('/expeditions/{id}/replay', [ExpeditionController::class, 'replay'])->whereNumber('id');
        Route::get('/guild/hall', [HallController::class, 'show']);
        Route::get('/guild/hall/research', [ResearchController::class, 'index']);
        Route::post('/guild/hall/research', [ResearchController::class, 'store']);
        Route::post('/guild/hall/upgrades', [HallController::class, 'upgrade']);
        Route::get('/recruitment-offers', [AdventurerController::class, 'offers']);
        Route::post('/recruitment-offers/refresh', [AdventurerController::class, 'refreshOffers']);
        Route::put('/recruitment-offers/{id}/lock', [AdventurerController::class, 'lockOffer'])->whereNumber('id');
        Route::delete('/recruitment-offers/{id}/lock', [AdventurerController::class, 'unlockOffer'])->whereNumber('id');
        Route::get('/inventory/items', [InventoryController::class, 'index']);
        Route::get('/inventory/items/{id}/salvage', [InventoryController::class, 'previewSalvage'])->whereNumber('id');
        Route::post('/inventory/items/{id}/salvage', [InventoryController::class, 'salvage'])->whereNumber('id');
        Route::delete('/inventory/equipment', [InventoryController::class, 'unequipAll']);
        Route::get('/inventory/equipment/auto-equip', [InventoryController::class, 'previewAutoEquip']);
        Route::post('/inventory/equipment/auto-equip', [InventoryController::class, 'autoEquip']);
        Route::get('/inventory/gear-sources', [InventoryController::class, 'gearSources']);
        Route::get('/workshop', [WorkshopController::class, 'index']);
        Route::get('/workshop/sigil-exchange', [WorkshopController::class, 'sigilExchange']);
        Route::post('/workshop/sigil-exchange', [WorkshopController::class, 'exchangeSigils']);
        Route::get('/workshop/material-sources', [WorkshopController::class, 'materialSources']);
        Route::post('/workshop/jobs', [WorkshopController::class, 'store']);
        Route::post('/workshop/jobs/{job}/move-up', [WorkshopController::class, 'moveUp'])->whereNumber('job');
        Route::delete('/workshop/jobs/{job}', [WorkshopController::class, 'cancel'])->whereNumber('job');
        Route::get('/inventory/materials', [InventoryController::class, 'materials']);
        Route::put('/adventurers/{id}/equipment/{slot}', [InventoryController::class, 'equip'])->whereNumber('id');
        Route::get('/adventurers/{id}/equipment/{slot}/preview', [InventoryController::class, 'preview'])->whereNumber('id');
        Route::get('/adventurers/{id}/equipment/{slot}/options', [InventoryController::class, 'options'])
            ->whereNumber('id')->whereIn('slot', ['weapon', 'body', 'charm']);
        Route::delete('/adventurers/{id}/equipment/{slot}', [InventoryController::class, 'unequip'])->whereNumber('id');
        Route::get('/adventurers', [AdventurerController::class, 'index']);
        Route::post('/adventurers', [AdventurerController::class, 'store']);
        Route::get('/adventurers/{id}', [AdventurerController::class, 'show'])->whereNumber('id');
        Route::delete('/adventurers/{id}', [AdventurerController::class, 'destroy'])->whereNumber('id');
        Route::get('/parties', [PartyController::class, 'index']);
        Route::post('/parties', [PartyController::class, 'store']);
        Route::get('/parties/{id}', [PartyController::class, 'show'])->whereNumber('id');
        Route::put('/parties/{id}', [PartyController::class, 'update'])->whereNumber('id');
        Route::delete('/parties/{id}', [PartyController::class, 'destroy'])->whereNumber('id');
    });
});
