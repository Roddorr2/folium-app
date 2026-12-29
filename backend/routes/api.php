<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\LanguageController;
use App\Http\Controllers\LoanController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\TransferController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WemiCatalogController;
use App\Http\Controllers\WorkController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — Folium Web Application (IFLA LRM WEMI)
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->group(function () {
    // OPTIONS Preflight handling for CORS
    Route::options('/{any}', [WorkController::class, 'options'])->where('any', '.*');

    // Public Auth & Registration Endpoints
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:register');

    // Public Catalog & Works REST Endpoints
    Route::get('/works', [WorkController::class, 'index']);
    Route::get('/works/{id}', [WorkController::class, 'show']);

    // Branch REST Endpoints
    Route::get('/branches', [BranchController::class, 'index']);
    Route::get('/branches/{id}', [BranchController::class, 'show']);

    // Languages Endpoint
    Route::get('/languages', [LanguageController::class, 'index']);

    // Protected Routes (Sanctum Auth Required)
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);

        // Works & WEMI Sub-Entity mutation routes (RF1.1–RF1.4)
        Route::post('/works', [WorkController::class, 'store']);
        Route::put('/works/{id}', [WorkController::class, 'update']);
        Route::patch('/works/{id}', [WorkController::class, 'patch']);
        Route::delete('/works/{id}', [WorkController::class, 'destroy']);

        Route::post('/works/{workId}/expressions', [WemiCatalogController::class, 'storeExpression']);
        Route::put('/expressions/{id}', [WemiCatalogController::class, 'updateExpression']);
        Route::delete('/expressions/{id}', [WemiCatalogController::class, 'destroyExpression']);

        Route::post('/expressions/{expressionId}/manifestations', [WemiCatalogController::class, 'storeManifestation']);
        Route::put('/manifestations/{id}', [WemiCatalogController::class, 'updateManifestation']);
        Route::delete('/manifestations/{id}', [WemiCatalogController::class, 'destroyManifestation']);

        Route::post('/manifestations/{manifestationId}/items', [WemiCatalogController::class, 'storeItem']);
        Route::post('/manifestations/{manifestationId}/items/batch', [WemiCatalogController::class, 'batchStoreItems']);
        Route::put('/items/{id}', [WemiCatalogController::class, 'updateItem']);
        Route::delete('/items/{id}', [WemiCatalogController::class, 'destroyItem']);

        // Branches mutation routes
        Route::post('/branches', [BranchController::class, 'store']);
        Route::put('/branches/{id}', [BranchController::class, 'update']);
        Route::delete('/branches/{id}', [BranchController::class, 'destroy']);

        // Users & Roles Management (Admin Policy Protected)
        Route::get('/users', [UserController::class, 'index']);
        Route::post('/users', [UserController::class, 'store']);
        Route::put('/users/{id}', [UserController::class, 'update']);
        Route::delete('/users/{id}', [UserController::class, 'destroy']);
        Route::get('/roles', [UserController::class, 'roles']);

        Route::post('/loans', [LoanController::class, 'store']);
        Route::post('/loans/return', [LoanController::class, 'returnByBarcode']);
        Route::get('/reservations', [ReservationController::class, 'index']);
        Route::post('/reservations', [ReservationController::class, 'store']);
        Route::delete('/reservations/{id}', [ReservationController::class, 'destroy']);
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead']);
        Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead']);
        Route::get('/transfers', [TransferController::class, 'index']);
        Route::post('/transfers', [TransferController::class, 'store']);
        Route::post('/transfers/{id}/receive', [TransferController::class, 'receive']);
        Route::post('/transfers/{id}/mark-lost', [TransferController::class, 'markLost']);
    });
});
