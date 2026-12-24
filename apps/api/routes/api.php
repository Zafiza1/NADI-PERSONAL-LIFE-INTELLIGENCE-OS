<?php

use App\Modules\Capture\CaptureController;
use App\Modules\Finance\FinanceController;
use App\Modules\Finance\Import\ImportController;
use App\Modules\Finance\RecurringController;
use App\Modules\Growth\GrowthController;
use App\Modules\Identity\AuthController;
use App\Modules\Identity\SettingsController;
use App\Modules\Intelligence\AiController;
use App\Modules\Intelligence\DashboardController;
use App\Modules\LifeGraph\LifeGraphController;
use App\Modules\Memory\MemoryController;
use App\Modules\Notifications\PushController;
use App\Modules\Planning\CalendarController;
use App\Modules\Projects\GoalController;
use App\Modules\Projects\ProjectController;
use App\Modules\Simulation\ImpactController;
use App\Modules\Synchronization\SyncController;
use App\Modules\Tasks\TaskController;
use App\Modules\Timeline\TimelineController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->controller(AuthController::class)->group(function () {
    Route::get('status', 'status');
    Route::middleware('throttle:auth')->group(function () {
        Route::post('register', 'register');
        Route::post('login', 'login');
    });
});

Route::middleware('auth:sanctum')->group(function () {
    Route::controller(AuthController::class)->prefix('auth')->group(function () {
        Route::post('logout', 'logout');
        Route::get('me', 'me');
        Route::patch('me', 'updateProfile');
        Route::put('password', 'updatePassword')->middleware('throttle:auth');
    });
    Route::controller(SettingsController::class)->group(function () {
        Route::get('settings', 'show');
        Route::patch('settings', 'update');
        Route::get('account/export', 'export')->middleware('throttle:10,1');
        Route::delete('account', 'destroyAccount')->middleware('throttle:auth');
    });

    Route::get('dashboard', [DashboardController::class, 'show']);
    Route::get('dashboard/review', [DashboardController::class, 'review']);
    Route::get('timeline', [TimelineController::class, 'index']);

    Route::controller(LifeGraphController::class)->group(function () {
        Route::get('search', 'search');
        Route::get('nodes/{node}/context', 'context');
        Route::post('relationships', 'store');
        Route::delete('relationships/{relationship}', 'destroy');
    });

    Route::controller(CaptureController::class)->prefix('captures')->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::get('{capture}', 'show');
        Route::post('{capture}/interpret', 'interpret')->middleware('throttle:ai');
        Route::post('{capture}/dismiss', 'dismiss');
        Route::delete('{capture}', 'destroy');
    });
    Route::post('sync', [SyncController::class, 'store']);

    Route::apiResource('tasks', TaskController::class);
    Route::apiResource('goals', GoalController::class);
    Route::get('life-areas', [GoalController::class, 'areas']);
    Route::apiResource('projects', ProjectController::class);
    Route::post('projects/{project}/milestones', [ProjectController::class, 'storeMilestone']);
    Route::patch('milestones/{milestone}', [ProjectController::class, 'updateMilestone']);
    Route::delete('milestones/{milestone}', [ProjectController::class, 'destroyMilestone']);
    Route::apiResource('calendar', CalendarController::class)->parameters(['calendar' => 'event']);

    Route::apiResource('finance/recurring', RecurringController::class)->except('show');
    Route::post('finance/recurring/{recurring}/record', [RecurringController::class, 'record']);
    Route::post('finance/recurring/{recurring}/skip', [RecurringController::class, 'skip']);
    Route::controller(FinanceController::class)->prefix('finance')->group(function () {
        Route::get('summary', 'summary');
        Route::get('accounts', 'accounts');
        Route::post('accounts', 'storeAccount');
        Route::patch('accounts/{account}', 'updateAccount');
        Route::delete('accounts/{account}', 'destroyAccount');
        Route::get('categories', 'categories');
        Route::post('categories', 'storeCategory');
        Route::delete('categories/{category}', 'destroyCategory');
        Route::get('transactions', 'transactions');
        Route::post('transactions', 'storeTransaction');
        Route::get('transactions/{transaction}', 'showTransaction');
        Route::patch('transactions/{transaction}', 'updateTransaction');
        Route::delete('transactions/{transaction}', 'destroyTransaction');
        Route::get('budgets', 'budgets');
        Route::post('budgets', 'storeBudget');
        Route::delete('budgets/{budget}', 'destroyBudget');
    });

    Route::post('finance/import/preview', [ImportController::class, 'preview']);
    Route::post('finance/import', [ImportController::class, 'store']);

    Route::apiResource('memories', MemoryController::class);
    Route::get('tags', [MemoryController::class, 'tags']);

    Route::controller(GrowthController::class)->group(function () {
        Route::get('habits', 'habits');
        Route::post('habits', 'storeHabit');
        Route::patch('habits/{habit}', 'updateHabit');
        Route::delete('habits/{habit}', 'destroyHabit');
        Route::put('habits/{habit}/log', 'logHabit');
        Route::get('routines', 'routines');
        Route::post('routines', 'storeRoutine');
        Route::patch('routines/{routine}', 'updateRoutine');
        Route::delete('routines/{routine}', 'destroyRoutine');
        Route::get('skills', 'skills');
        Route::post('skills', 'storeSkill');
        Route::patch('skills/{skill}', 'updateSkill');
        Route::delete('skills/{skill}', 'destroySkill');
    });

    Route::controller(PushController::class)->prefix('push/subscriptions')->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::delete('{subscription}', 'destroy');
        Route::post('{subscription}/test', 'test')->middleware('throttle:5,1');
    });

    Route::controller(ImpactController::class)->prefix('intelligence')->group(function () {
        Route::get('impact', 'overview');
        Route::get('scenarios', 'scenarios');
        Route::post('simulate', 'simulate');
        Route::delete('scenarios/{scenario}', 'destroy');
    });

    Route::controller(AiController::class)->prefix('ai')->group(function () {
        Route::get('conversations', 'conversations');
        Route::get('conversations/{conversation}', 'messages');
        Route::delete('conversations/{conversation}', 'destroyConversation');
        Route::get('briefing', 'briefing');
        Route::middleware('throttle:ai')->group(function () {
            Route::post('chat', 'send');
            Route::post('conversations/{conversation}/messages', 'send');
            Route::post('briefing', 'briefing');
        });
        Route::get('proposals', 'pending');
        Route::post('proposals/{proposal}/approve', 'approve');
        Route::post('proposals/{proposal}/reject', 'reject');
    });
});
