<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CardScanController;
use App\Http\Controllers\Api\V1\CollectionController;
use App\Http\Controllers\Api\V1\ConversationController;
use App\Http\Controllers\Api\V1\EntitlementWebhookController;
use App\Http\Controllers\Api\V1\InformationRequestController;
use App\Http\Controllers\Api\V1\PackController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\SetController;
use App\Http\Controllers\Api\V1\TrendsController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:6,1')->name('auth.login');
    Route::post('auth/register', [AuthController::class, 'register'])->middleware('throttle:5,60')->name('auth.register');
    Route::post('webhooks/entitlements', EntitlementWebhookController::class)->name('webhooks.entitlements');
    Route::get('trends/recent-returns', [TrendsController::class, 'recentReturns'])->name('trends.recent-returns');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::post('auth/push-token', [AuthController::class, 'pushToken'])->name('auth.push-token');
        Route::get('me', [AuthController::class, 'me'])->name('me');
        Route::get('me/mail', [ProfileController::class, 'mail'])->name('me.mail');
        Route::post('me/mail/{mail}/pin', [ProfileController::class, 'togglePin'])->name('me.mail.pin');
        Route::get('me/stats', [ProfileController::class, 'stats'])->name('me.stats');

        Route::post('cards/scan', CardScanController::class)->middleware('throttle:60,1')->name('cards.scan');

        Route::get('collection/export.csv', [CollectionController::class, 'export'])->name('collection.export');
        Route::get('collection/duplicates', [CollectionController::class, 'duplicates'])->name('collection.duplicates');
        Route::post('collection/duplicates/list', [CollectionController::class, 'listDuplicates'])->name('collection.duplicates.list');
        Route::get('collection', [CollectionController::class, 'index'])->name('collection.index');
        Route::post('collection', [CollectionController::class, 'store'])->name('collection.store');
        Route::get('collection/{card}', [CollectionController::class, 'show'])->name('collection.show');
        Route::patch('collection/{card}', [CollectionController::class, 'update'])->name('collection.update');
        Route::delete('collection/{card}', [CollectionController::class, 'destroy'])->name('collection.destroy');

        Route::get('requests', [InformationRequestController::class, 'index'])->name('requests.index');
        Route::post('requests/players', [InformationRequestController::class, 'storePlayer'])->middleware('throttle:20,1')->name('requests.players.store');
        Route::delete('requests/{informationRequest}', [InformationRequestController::class, 'destroy'])->whereNumber('informationRequest')->name('requests.destroy');
        Route::get('players/{player}/address-request', [InformationRequestController::class, 'showAddress'])->name('players.address-request.show');
        Route::post('players/{player}/address-request', [InformationRequestController::class, 'storeAddress'])->middleware('throttle:20,1')->name('players.address-request.store');

        Route::get('sets', [SetController::class, 'index'])->name('sets.index');
        Route::get('sets/{set}', [SetController::class, 'show'])->name('sets.show');
        Route::post('sets/{set}/track', [SetController::class, 'track'])->name('sets.track');
        Route::delete('sets/{set}/track', [SetController::class, 'untrack'])->name('sets.untrack');
        Route::post('sets/{set}/duplicate', [SetController::class, 'duplicate'])->name('sets.duplicate');
        Route::post('sets/{set}/checklist-items', [SetController::class, 'storeChecklistItem'])->name('sets.checklist-items.store');

        Route::get('packs', [PackController::class, 'index'])->name('packs.index');
        Route::get('packs/{pack}', [PackController::class, 'show'])->name('packs.show');
        Route::post('packs/{pack}/copy', [PackController::class, 'copy'])->name('packs.copy');
        Route::post('packs/{pack}/items', [PackController::class, 'storeItem'])->name('packs.items.store');

        Route::get('conversations', [ConversationController::class, 'index'])->name('conversations.index');
        Route::post('conversations', [ConversationController::class, 'store'])->middleware('throttle:30,1')->name('conversations.store');
        Route::get('conversations/{conversation}', [ConversationController::class, 'show'])->name('conversations.show');
        Route::post('conversations/{conversation}/messages', [ConversationController::class, 'sendMessage'])->middleware('throttle:60,1')->name('conversations.messages.store');
        Route::post('conversations/{conversation}/offers', [ConversationController::class, 'makeOffer'])->middleware('throttle:30,1')->name('conversations.offers.store');
        Route::post('offers/{offer}/review', [ConversationController::class, 'review'])->name('offers.review');
        Route::post('offers/{offer}/{action}', [ConversationController::class, 'respond'])
            ->whereIn('action', ['accept', 'decline', 'withdraw', 'complete'])
            ->name('offers.respond');

        Route::get('trends/most-likely-returns', [TrendsController::class, 'mostLikelyReturns'])
            ->middleware('pro')
            ->name('trends.most-likely-returns');
    });
});
