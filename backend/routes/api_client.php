<?php

use App\Http\Controllers\Client\ClientArticleController;
use App\Http\Controllers\Client\ClientAuthController;
use App\Http\Controllers\Client\ClientBillingController;
use App\Http\Controllers\Client\ClientCareController;
use App\Http\Controllers\Client\ClientChatController;
use App\Http\Controllers\Client\ClientContactRequestController;
use App\Http\Controllers\Client\ClientFoodLogController;
use App\Http\Controllers\Client\ClientHomeController;
use App\Http\Controllers\Client\ClientInboxController;
use App\Http\Controllers\Client\ClientProfileController;
use App\Http\Controllers\Client\ClientPushController;
use App\Http\Controllers\ClientAvatarController;
use Illuminate\Support\Facades\Route;

// Public endpoints
Route::post('/auth/request-otp', [ClientAuthController::class, 'requestOtp']);
Route::post('/auth/verify-otp', [ClientAuthController::class, 'verifyOtp']);
Route::get('/clinic/info', [ClientAuthController::class, 'clinicInfo']);
Route::post('/push/resubscribe', [ClientPushController::class, 'resubscribe'])->middleware('throttle:20,1');
Route::post('/push/ack', [ClientPushController::class, 'ack'])->middleware('throttle:120,1');
Route::post('/contact-requests', [ClientContactRequestController::class, 'store']);
Route::match(['get', 'post'], '/payments/callback/{gateway}', [ClientBillingController::class, 'callback']);

// Authenticated client endpoints (accessible even if subscription is expired so client can renew or logout)
Route::middleware(['auth:client', 'client.last_seen'])->group(function () {
    Route::get('/me', [ClientAuthController::class, 'me']);
    Route::post('/auth/logout', [ClientAuthController::class, 'logout']);
    // Profile + logout stay reachable without a package.
    Route::get('/profile', [ClientProfileController::class, 'show']);
    Route::patch('/profile', [ClientProfileController::class, 'update']);
    Route::post('/profile/avatar', [ClientAvatarController::class, 'clientStore']);
    Route::delete('/profile/avatar', [ClientAvatarController::class, 'clientDestroy']);
    // Phone notifications work even when the subscription has expired (renew reminders).
    Route::get('/push/config', [ClientPushController::class, 'config']);
    Route::post('/push/subscribe', [ClientPushController::class, 'subscribe']);
    Route::post('/push/unsubscribe', [ClientPushController::class, 'unsubscribe']);
    Route::patch('/push/prefs', [ClientPushController::class, 'updatePrefs']);
    Route::post('/push/test', [ClientPushController::class, 'test'])->middleware('throttle:6,1');
    Route::post('/push/test-status', [ClientPushController::class, 'testStatus'])->middleware('throttle:60,1');
    Route::get('/packages', [ClientBillingController::class, 'packages']);
    Route::post('/orders', [ClientBillingController::class, 'createOrder']);

    // Subscription-locked endpoints (return 402 Payment Required when expired / no active program)
    Route::middleware(['client.active_sub'])->group(function () {
        Route::get('/home/today', [ClientHomeController::class, 'today']);
        Route::get('/calendar/month', [ClientHomeController::class, 'calendarMonth']);

        // Follow-up: water, walk, check-ins, sizes/InBody, clinic sessions
        Route::post('/care/water', [ClientCareController::class, 'water'])->middleware('throttle:60,1');
        Route::post('/care/walk', [ClientCareController::class, 'walk']);
        Route::post('/care/checkins/{run}', [ClientCareController::class, 'answerCheckin']);
        Route::get('/care/progress', [ClientCareController::class, 'progress']);
        Route::get('/care/sessions', [ClientCareController::class, 'sessions']);
        Route::post('/care/session-requests', [ClientCareController::class, 'requestSession'])->middleware('throttle:10,1');
        Route::delete('/care/session-requests/{sessionRequest}', [ClientCareController::class, 'cancelSessionRequest']);

        Route::post('/food-logs', [ClientFoodLogController::class, 'storeText']);
        Route::post('/food-logs/photo', [ClientFoodLogController::class, 'storePhoto']);
        Route::get('/food-logs/{foodLog}', [ClientFoodLogController::class, 'show']);
        Route::post('/food-logs/{foodLog}/confirm', [ClientFoodLogController::class, 'confirm']);
        Route::delete('/food-logs/{foodLog}', [ClientFoodLogController::class, 'destroy']);
        Route::get('/food-catalog/search', [ClientFoodLogController::class, 'searchCatalog']);

        Route::get('/inbox', [ClientInboxController::class, 'index']);
        Route::get('/inbox/popups', [ClientInboxController::class, 'popups']);
        Route::post('/inbox/{message}/read', [ClientInboxController::class, 'markRead']);

        Route::get('/chat', [ClientChatController::class, 'show']);
        Route::post('/chat/messages', [ClientChatController::class, 'storeMessage']);
        Route::patch('/chat/messages/{message}', [ClientChatController::class, 'updateMessage']);
        Route::delete('/chat/messages/{message}', [ClientChatController::class, 'destroyMessage']);

        Route::get('/articles', [ClientArticleController::class, 'index']);
        Route::get('/articles/{slug}', [ClientArticleController::class, 'show']);

    });
});
