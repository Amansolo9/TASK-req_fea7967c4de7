<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AlbumController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BehaviorController;
use App\Http\Controllers\DisciplineController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PlaylistController;
use App\Http\Controllers\ResultController;
use App\Http\Controllers\SongController;
use Illuminate\Support\Facades\Route;

// Public
Route::post('/auth/login', [AuthController::class, 'login']);

// Authenticated
Route::middleware(['auth:api', 'svc.throttle', 'scope.data'])->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::post('/auth/logout-all', [AuthController::class, 'logoutAll']);
    Route::get('/auth/me', [AuthController::class, 'me']);

    // Catalog reads
    Route::get('/catalog/songs', [SongController::class, 'index']);
    Route::get('/catalog/songs/{id}', [SongController::class, 'show']);
    Route::get('/catalog/albums', [AlbumController::class, 'index']);
    Route::get('/catalog/playlists', [PlaylistController::class, 'index']);
    Route::get('/catalog/playlists/{id}', [PlaylistController::class, 'show']);

    // Catalog mutations
    Route::middleware(['permission:catalog.create', 'audit.admin'])->group(function () {
        Route::post('/catalog/songs', [SongController::class, 'store']);
        Route::post('/catalog/albums', [AlbumController::class, 'store']);
        Route::post('/catalog/playlists', [PlaylistController::class, 'store']);
    });
    Route::middleware(['permission:catalog.update', 'audit.admin'])->group(function () {
        Route::put('/catalog/songs/{id}', [SongController::class, 'update']);
        Route::put('/catalog/albums/{id}', [AlbumController::class, 'update']);
        Route::put('/catalog/playlists/{id}', [PlaylistController::class, 'update']);
    });
    // Album/Playlist read-by-id parity with songs.
    Route::get('/catalog/albums/{id}', [AlbumController::class, 'show']);
    Route::middleware(['permission:catalog.publish', 'audit.admin'])->group(function () {
        Route::post('/catalog/songs/{id}/publish', [SongController::class, 'publish']);
        Route::post('/catalog/songs/{id}/unpublish', [SongController::class, 'unpublish']);
        Route::post('/catalog/albums/{id}/publish', [AlbumController::class, 'publish']);
        Route::post('/catalog/albums/{id}/unpublish', [AlbumController::class, 'unpublish']);
        Route::post('/catalog/playlists/{id}/publish', [PlaylistController::class, 'publish']);
        Route::post('/catalog/playlists/{id}/unpublish', [PlaylistController::class, 'unpublish']);
    });

    // Behavior — every analytics-triggering route is permission-guarded.
    Route::middleware('permission:behavior.ingest')->group(function () {
        Route::post('/behavior/events', [BehaviorController::class, 'ingest']);
    });
    Route::middleware('permission:behavior.analytics.view')->group(function () {
        Route::get('/behavior/timeline', [BehaviorController::class, 'timeline']);
        Route::post('/behavior/profile/recompute', [BehaviorController::class, 'recompute']);
        Route::get('/behavior/recommendations', [BehaviorController::class, 'recommendations']);
    });

    // Notifications
    Route::middleware('permission:notifications.template.manage')->group(function () {
        Route::get('/notifications/templates', [NotificationController::class, 'templates']);
        Route::post('/notifications/templates', [NotificationController::class, 'createTemplate']);
    });
    Route::middleware('permission:notifications.send')->group(function () {
        Route::post('/notifications/send', [NotificationController::class, 'send']);
    });
    Route::get('/notifications/inbox', [NotificationController::class, 'inbox']);
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markRead']);

    // Subscriptions / Task Center (per-user)
    Route::get('/notifications/subscriptions', [NotificationController::class, 'listSubscriptions']);
    Route::post('/notifications/subscriptions', [NotificationController::class, 'createSubscription']);
    Route::patch('/notifications/subscriptions/{id}', [NotificationController::class, 'updateSubscription']);
    Route::delete('/notifications/subscriptions/{id}', [NotificationController::class, 'deleteSubscription']);

    // Discipline
    Route::get('/discipline/types', [DisciplineController::class, 'types']);
    Route::middleware('permission:discipline.manage')->group(function () {
        Route::post('/discipline/types', [DisciplineController::class, 'createType']);
        Route::post('/discipline/records', [DisciplineController::class, 'store']);
        Route::post('/discipline/records/{id}/transition', [DisciplineController::class, 'transition']);
    });
    Route::get('/discipline/records', [DisciplineController::class, 'index']);
    Route::get('/discipline/records/{id}', [DisciplineController::class, 'show']);
    Route::get('/discipline/stats', [DisciplineController::class, 'stats']);

    // Results
    Route::middleware('permission:results.entry')->group(function () {
        Route::post('/results', [ResultController::class, 'store']);
        Route::post('/results/import-csv', [ResultController::class, 'importCsv']);
    });
    Route::get('/results', [ResultController::class, 'index']);
    Route::get('/results/{id}', [ResultController::class, 'show']);
    Route::middleware('permission:results.review')->group(function () {
        Route::post('/results/{id}/review', [ResultController::class, 'review']);
    });

    // Exports
    Route::middleware('permission:exports.run')->group(function () {
        Route::post('/exports', [ExportController::class, 'run']);
    });

    // Admin — every action is audited at the route layer.
    Route::middleware(['permission:admin.all', 'audit.admin'])->prefix('admin')->group(function () {
        Route::post('/users', [AdminController::class, 'createUser']);
        Route::post('/service-accounts', [AdminController::class, 'createServiceAccount']);
        Route::post('/service-accounts/{id}/rotate', [AdminController::class, 'rotateServiceAccount']);
        Route::get('/audit', [AdminController::class, 'audit']);
        Route::get('/backups', [AdminController::class, 'backups']);
        Route::get('/permissions', [AdminController::class, 'permissions']);
    });
});
