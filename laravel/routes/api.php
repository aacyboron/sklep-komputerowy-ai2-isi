<?php

use App\Http\Controllers\Api\AuthApiController;
use App\Http\Controllers\Api\BrandApiController;
use App\Http\Controllers\Api\CategoryApiController;
use App\Http\Controllers\Api\CommentApiController;
use App\Http\Controllers\Api\ModerationApiController;
use App\Http\Controllers\Api\OrderApiController;
use App\Http\Controllers\Api\ProductApiController;
use App\Http\Controllers\Api\UserApiController;
use Illuminate\Support\Facades\Route;

Route::name('api.')->group(function () {
    Route::get('/status', fn () => response()->json(['status' => 'ok', 'message' => 'REST API działa']));
    Route::post('/login', [AuthApiController::class, 'login'])->middleware('throttle:5,1');
    Route::apiResource('products', ProductApiController::class)->only(['index', 'show']);
    Route::apiResource('categories', CategoryApiController::class)->only(['index', 'show']);
    Route::get('/brands', [BrandApiController::class, 'index']);
    Route::get('/products/{product}/comments', [CommentApiController::class, 'index']);
    Route::get('/products/{product}/comments/{comment}', [CommentApiController::class, 'show'])->whereNumber('comment');

    Route::middleware(['auth:api', 'api.active'])->group(function () {
        Route::get('/me', [AuthApiController::class, 'me']);
        Route::get('/moderation/reviews', [ModerationApiController::class, 'index']);
        Route::get('/moderation/audits', [ModerationApiController::class, 'audits']);
        Route::post('/moderation/reviews/{review}/decision', [ModerationApiController::class, 'decide'])->whereNumber('review');
        Route::post('/logout', [AuthApiController::class, 'logout']);
        Route::get('/orders', [OrderApiController::class, 'index']);
        Route::get('/orders/{order}', [OrderApiController::class, 'show'])->whereNumber('order');
        Route::get('/users', [UserApiController::class, 'index']);
        Route::get('/users/{user}', [UserApiController::class, 'show'])->whereNumber('user');
        Route::post('/users', [UserApiController::class, 'store']);
        Route::patch('/users/{user}', [UserApiController::class, 'update'])->whereNumber('user');
        Route::delete('/users/{user}', [UserApiController::class, 'destroy'])->whereNumber('user');
        Route::post('/products', [ProductApiController::class, 'store']);
        Route::post('/products/{product}/image', [ProductApiController::class, 'uploadImage']);
        Route::patch('/products/{product}', [ProductApiController::class, 'update']);
        Route::delete('/products/{product}', [ProductApiController::class, 'destroy']);
        Route::post('/products/{product}/comments', [CommentApiController::class, 'store']);
        Route::patch('/products/{product}/comments/{comment}', [CommentApiController::class, 'update'])->whereNumber('comment');
        Route::delete('/products/{product}/comments/{comment}', [CommentApiController::class, 'destroy'])->whereNumber('comment');
    });
});
