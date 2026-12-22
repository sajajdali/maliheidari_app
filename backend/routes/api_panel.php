<?php

use App\Http\Controllers\Panel\PanelArticleController;
use App\Http\Controllers\Panel\PanelAuthController;
use App\Http\Controllers\Panel\PanelAutoRuleController;
use App\Http\Controllers\Panel\PanelBroadcastController;
use App\Http\Controllers\Panel\PanelBodyEstimateController;
use App\Http\Controllers\Panel\PanelCareController;
use App\Http\Controllers\Panel\PanelChatController;
use App\Http\Controllers\Panel\PanelClientController;
use App\Http\Controllers\Panel\PanelContactRequestController;
use App\Http\Controllers\Panel\PanelDashboardController;
use App\Http\Controllers\Panel\PanelDietTemplateController;
use App\Http\Controllers\Panel\PanelFoodLogController;
use App\Http\Controllers\Panel\PanelInBodyController;
use App\Http\Controllers\Panel\PanelLoggingMonitorController;
use App\Http\Controllers\Panel\PanelProgramController;
use App\Http\Controllers\Panel\PanelPushController;
use App\Http\Controllers\Panel\PanelQuestionnaireController;
use App\Http\Controllers\Panel\PanelSettingsController;
use App\Http\Controllers\Panel\PanelStaffController;
use App\Http\Controllers\Panel\PanelUsageController;
use App\Http\Controllers\ClientAvatarController;
use Illuminate\Support\Facades\Route;

// Public staff login
Route::post('/auth/login', [PanelAuthController::class, 'login']);

// Authenticated staff endpoints
Route::middleware(['auth:staff'])->group(function () {
    Route::get('/auth/me', [PanelAuthController::class, 'me']);
    Route::post('/auth/change-password', [PanelAuthController::class, 'changePassword']);
    Route::post('/auth/logout', [PanelAuthController::class, 'logout']);

    Route::get('/dashboard', [PanelDashboardController::class, 'index'])
        ->middleware('staff.perm:dashboard.view');

    // Clients & Dossier
    Route::get('/clients', [PanelClientController::class, 'index'])
        ->middleware('staff.perm:clients.view,clients.view.own');
    Route::get('/clients/form-fields', [PanelClientController::class, 'formFields'])
        ->middleware('staff.perm:clients.create,clients.view,clients.view.own');
    Route::post('/clients', [PanelClientController::class, 'store'])
        ->middleware('staff.perm:clients.create');
    Route::get('/clients/{client}', [PanelClientController::class, 'show'])
        ->middleware('staff.perm:clients.view,clients.view.own');
    Route::get('/clients/{client}/latest-otp', [PanelClientController::class, 'latestOtp'])
        ->middleware('staff.perm:clients.view,clients.view.own,chat.reply,chat.reply.own');
    Route::patch('/clients/{client}', [PanelClientController::class, 'update'])
        ->middleware('staff.perm:clients.edit,clients.edit.own');
    Route::delete('/clients/{client}', [PanelClientController::class, 'destroy'])
        ->middleware('staff.perm:clients.delete');
    Route::post('/clients/{client}/chat-toggle', [PanelClientController::class, 'toggleChat'])
        ->middleware('staff.perm:chat.toggle');
    Route::post('/clients/{client}/avatar', [ClientAvatarController::class, 'panelStore'])
        ->middleware('staff.perm:clients.edit,clients.edit.own');
    Route::delete('/clients/{client}/avatar', [ClientAvatarController::class, 'panelDestroy'])
        ->middleware('staff.perm:clients.edit,clients.edit.own');
    Route::get('/clients/{client}/push', [PanelPushController::class, 'client'])
        ->middleware('staff.perm:clients.view,clients.view.own');
    Route::post('/clients/{client}/push/test', [PanelPushController::class, 'testClient'])
        ->middleware('staff.perm:clients.view,clients.view.own');
    Route::delete('/clients/{client}/push/devices/{subscription}', [PanelPushController::class, 'removeDevice'])
        ->middleware('staff.perm:clients.edit,clients.edit.own');
    // «تحلیل InBody ندارم»: body profile + estimated nutrition targets
    Route::post('/clients/{client}/body-estimate', [PanelBodyEstimateController::class, 'store'])
        ->middleware('staff.perm:clients.create,clients.edit,clients.edit.own');
    Route::post('/clients/{client}/body-estimate/confirm', [PanelBodyEstimateController::class, 'confirm'])
        ->middleware('staff.perm:clients.create,clients.edit,clients.edit.own');

    // Follow-up (care): sessions, body sizes, timeline
    Route::get('/clients/{client}/care', [PanelCareController::class, 'show'])
        ->middleware('staff.perm:clients.view,clients.view.own');
    Route::post('/clients/{client}/sessions', [PanelCareController::class, 'storeSession'])
        ->middleware('staff.perm:clients.edit,clients.edit.own');
    Route::patch('/clients/{client}/sessions/{session}', [PanelCareController::class, 'updateSession'])
        ->middleware('staff.perm:clients.edit,clients.edit.own');
    Route::delete('/clients/{client}/sessions/{session}', [PanelCareController::class, 'destroySession'])
        ->middleware('staff.perm:clients.edit,clients.edit.own');
    Route::post('/clients/{client}/session-requests/{sessionRequest}/dismiss', [PanelCareController::class, 'dismissRequest'])
        ->middleware('staff.perm:clients.edit,clients.edit.own');
    Route::post('/clients/{client}/measurements', [PanelCareController::class, 'storeMeasurements'])
        ->middleware('staff.perm:clients.edit,clients.edit.own');
    Route::delete('/clients/{client}/measurements/{date}', [PanelCareController::class, 'destroyMeasurementDay'])
        ->middleware('staff.perm:clients.edit,clients.edit.own');
    Route::patch('/clients/{client}/water-target', [PanelCareController::class, 'updateWaterTarget'])
        ->middleware('staff.perm:clients.edit,clients.edit.own');
    Route::post('/clients/{client}/care/aftercare', [PanelCareController::class, 'sendAftercare'])
        ->middleware('staff.perm:clients.edit,clients.edit.own');
    Route::get('/clients/{client}/food-days', [PanelFoodLogController::class, 'days'])
        ->middleware('staff.perm:clients.view,clients.view.own');
    Route::get('/clients/{client}/food-days/{day}', [PanelFoodLogController::class, 'day'])
        ->middleware('staff.perm:clients.view,clients.view.own');
    Route::post('/clients/{client}/notes', [PanelClientController::class, 'storeNote'])
        ->middleware('staff.perm:clients.view,clients.view.own');
    Route::post('/clients/{client}/weights', [PanelClientController::class, 'storeWeight'])
        ->middleware('staff.perm:clients.edit,clients.edit.own');
    Route::post('/clients/{client}/progress-photos', [PanelClientController::class, 'storeProgressPhoto'])
        ->middleware('staff.perm:clients.edit,clients.edit.own');

    // Questionnaire
    Route::get('/questions', [PanelQuestionnaireController::class, 'questions'])
        ->middleware('staff.perm:clients.create,clients.view,clients.view.own');
    Route::post('/clients/{client}/questionnaire', [PanelQuestionnaireController::class, 'saveResponse'])
        ->middleware('staff.perm:clients.edit,clients.edit.own,clients.create');

    // InBody
    Route::post('/clients/{client}/inbody', [PanelInBodyController::class, 'upload'])
        ->middleware('staff.perm:inbody.upload,clients.edit.own');
    Route::get('/inbody/{scan}', [PanelInBodyController::class, 'show'])
        ->middleware('staff.perm:clients.view,clients.view.own');
    Route::post('/inbody/{scan}/reextract', [PanelInBodyController::class, 'reextract'])
        ->middleware('staff.perm:inbody.upload,clients.edit.own');
    Route::post('/inbody/{scan}/confirm', [PanelInBodyController::class, 'confirm'])
        ->middleware('staff.perm:inbody.upload,clients.edit.own');
    Route::delete('/inbody/{scan}', [PanelInBodyController::class, 'destroy'])
        ->middleware('staff.perm:inbody.upload,clients.edit.own');

    // Programs & Monitoring
    Route::get('/programs', [PanelProgramController::class, 'index'])
        ->middleware('staff.perm:clients.view,clients.view.own');
    Route::get('/programs/expired-clients', [PanelProgramController::class, 'expiredClients'])
        ->middleware('staff.perm:clients.view,clients.view.own');
    Route::post('/clients/{client}/programs/suggest', [PanelProgramController::class, 'suggest'])
        ->middleware('staff.perm:programs.manage,programs.manage.own');
    Route::post('/clients/{client}/programs/activate', [PanelProgramController::class, 'activate'])
        ->middleware('staff.perm:programs.manage,programs.manage.own');
    Route::get('/logging/today', [PanelLoggingMonitorController::class, 'today'])
        ->middleware('staff.perm:clients.view,clients.view.own');

    // Chat
    Route::get('/contact-requests', [PanelContactRequestController::class, 'index'])
        ->middleware('staff.perm:clients.view,clients.view.own');
    Route::patch('/contact-requests/{contactRequest}', [PanelContactRequestController::class, 'update'])
        ->middleware('staff.perm:clients.view,clients.view.own');

    // this staff member's devices for chat notifications
    Route::get('/me/push', [\App\Http\Controllers\Panel\PanelStaffPushController::class, 'config']);
    Route::post('/me/push/subscribe', [\App\Http\Controllers\Panel\PanelStaffPushController::class, 'subscribe']);
    Route::post('/me/push/unsubscribe', [\App\Http\Controllers\Panel\PanelStaffPushController::class, 'unsubscribe']);
    Route::get('/chat/conversations', [PanelChatController::class, 'index'])
        ->middleware('staff.perm:chat.reply,chat.reply.own');
    Route::get('/chat/conversations/{conversation}', [PanelChatController::class, 'show'])
        ->middleware('staff.perm:chat.reply,chat.reply.own');
    Route::post('/chat/conversations/{conversation}/messages', [PanelChatController::class, 'sendMessage'])
        ->middleware('staff.perm:chat.reply,chat.reply.own');
    Route::patch('/chat/messages/{message}', [PanelChatController::class, 'updateMessage'])
        ->middleware('staff.perm:chat.reply,chat.reply.own');
    Route::delete('/chat/messages/{message}', [PanelChatController::class, 'destroyMessage'])
        ->middleware('staff.perm:chat.reply,chat.reply.own');

    // Auto-rules & Broadcasts
    Route::get('/auto-rules', [PanelAutoRuleController::class, 'index'])
        ->middleware('staff.perm:auto_rules.manage');
    Route::post('/auto-rules', [PanelAutoRuleController::class, 'store'])
        ->middleware('staff.perm:auto_rules.manage');
    Route::post('/auto-rules/estimate', [PanelAutoRuleController::class, 'estimate'])
        ->middleware('staff.perm:auto_rules.manage');
    Route::post('/auto-rules/test-send', [PanelAutoRuleController::class, 'testSend'])
        ->middleware('staff.perm:auto_rules.manage');
    Route::get('/auto-rules/{autoRule}', [PanelAutoRuleController::class, 'show'])
        ->middleware('staff.perm:auto_rules.manage');
    Route::patch('/auto-rules/{autoRule}', [PanelAutoRuleController::class, 'update'])
        ->middleware('staff.perm:auto_rules.manage');
    Route::delete('/auto-rules/{autoRule}', [PanelAutoRuleController::class, 'destroy'])
        ->middleware('staff.perm:auto_rules.manage');
    Route::post('/auto-rules/run-now', [PanelAutoRuleController::class, 'runNow'])
        ->middleware('staff.perm:auto_rules.manage');

    Route::get('/broadcasts', [PanelBroadcastController::class, 'index'])
        ->middleware('staff.perm:broadcasts.send');
    Route::post('/broadcasts', [PanelBroadcastController::class, 'store'])
        ->middleware('staff.perm:broadcasts.send');

    // Diet Templates & Packages
    Route::get('/diet-templates', [PanelDietTemplateController::class, 'index'])
        ->middleware('staff.perm:diets.manage,programs.manage,programs.manage.own');
    Route::post('/diet-templates', [PanelDietTemplateController::class, 'store'])
        ->middleware('staff.perm:diets.manage');
    Route::patch('/diet-templates/{dietTemplate}', [PanelDietTemplateController::class, 'update'])
        ->middleware('staff.perm:diets.manage');
    Route::delete('/diet-templates/{dietTemplate}', [PanelDietTemplateController::class, 'destroy'])
        ->middleware('staff.perm:diets.manage');

    Route::get('/packages', [PanelDietTemplateController::class, 'packagesIndex'])
        ->middleware('staff.perm:packages.manage,programs.manage,programs.manage.own');
    Route::post('/packages', [PanelDietTemplateController::class, 'packageStore'])
        ->middleware('staff.perm:packages.manage');
    Route::patch('/packages/{package}', [PanelDietTemplateController::class, 'packageUpdate'])
        ->middleware('staff.perm:packages.manage');
    Route::delete('/packages/{package}', [PanelDietTemplateController::class, 'packageDestroy'])
        ->middleware('staff.perm:packages.manage');

    // Articles
    Route::get('/articles', [PanelArticleController::class, 'index'])
        ->middleware('staff.perm:articles.manage');
    Route::post('/articles', [PanelArticleController::class, 'store'])
        ->middleware('staff.perm:articles.manage');
    Route::post('/article-categories', [PanelArticleController::class, 'storeCategory'])
        ->middleware('staff.perm:articles.manage');
    Route::get('/articles/{article}', [PanelArticleController::class, 'show'])
        ->middleware('staff.perm:articles.manage');
    Route::patch('/articles/{article}', [PanelArticleController::class, 'update'])
        ->middleware('staff.perm:articles.manage');
    Route::post('/articles/{article}/feature', [PanelArticleController::class, 'toggleFeatured'])
        ->middleware('staff.perm:articles.manage');
    Route::delete('/articles/{article}', [PanelArticleController::class, 'destroy'])
        ->middleware('staff.perm:articles.manage');

    // Staff & Permissions
    Route::get('/staff', [PanelStaffController::class, 'index'])
        ->middleware('staff.perm:staff.manage');
    Route::post('/staff', [PanelStaffController::class, 'store'])
        ->middleware('staff.perm:staff.manage');
    Route::patch('/staff/{staffMember}', [PanelStaffController::class, 'update'])
        ->middleware('staff.perm:staff.manage');

    // Usage & Billing (OpenAI USD Spend + SHSMS Usage)
    Route::get('/usage/overview', [PanelUsageController::class, 'overview'])
        ->middleware('staff.perm:usage.view,settings.manage');
    Route::get('/usage/ai', [PanelUsageController::class, 'ai'])
        ->middleware('staff.perm:usage.view,settings.manage');
    Route::get('/usage/sms', [PanelUsageController::class, 'sms'])
        ->middleware('staff.perm:usage.view,settings.manage');

    // Settings
    Route::get('/settings/care', [PanelCareController::class, 'settings'])
        ->middleware('staff.perm:settings.manage');
    Route::put('/settings/care', [PanelCareController::class, 'updateSettings'])
        ->middleware('staff.perm:settings.manage');
    Route::get('/settings/push', [PanelPushController::class, 'overview'])
        ->middleware('staff.perm:settings.manage');
    Route::get('/settings', [PanelSettingsController::class, 'index'])
        ->middleware('staff.perm:settings.manage');
    Route::patch('/settings/{group}', [PanelSettingsController::class, 'updateGroup'])
        ->middleware('staff.perm:settings.manage');
    Route::post('/settings/sms-templates', [PanelSettingsController::class, 'storeSmsTemplate'])
        ->middleware('staff.perm:settings.manage');
    Route::patch('/settings/sms-templates/{smsTemplate}', [PanelSettingsController::class, 'updateSmsTemplate'])
        ->middleware('staff.perm:settings.manage');
    Route::post('/settings/sms-test', [PanelSettingsController::class, 'testSms'])
        ->middleware('staff.perm:settings.manage');
    Route::post('/settings/meal-types', [PanelSettingsController::class, 'storeMealType'])
        ->middleware('staff.perm:settings.manage');
    Route::patch('/settings/meal-types/{mealType}', [PanelSettingsController::class, 'updateMealType'])
        ->middleware('staff.perm:settings.manage');
    Route::post('/settings/form-fields', [PanelSettingsController::class, 'storeFormField'])
        ->middleware('staff.perm:settings.manage');
    Route::patch('/settings/form-fields/{field}', [PanelSettingsController::class, 'updateFormField'])
        ->middleware('staff.perm:settings.manage');
});
