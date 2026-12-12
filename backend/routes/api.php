<?php

use App\Http\Controllers\Api\AuthApiController;
use App\Http\Controllers\Api\AdminApiController;
use App\Http\Controllers\Api\AccountApiController;
use App\Http\Controllers\Api\AddressApiController;
use App\Http\Controllers\Api\BrandApiController;
use App\Http\Controllers\Api\CategoryApiController;
use App\Http\Controllers\Api\CartApiController;
use App\Http\Controllers\Api\CommentApiController;
use App\Http\Controllers\Api\ModerationApiController;
use App\Http\Controllers\Api\OrderApiController;
use App\Http\Controllers\Api\ProductApiController;
use App\Http\Controllers\Api\ProductAttributesApiController;
use App\Http\Controllers\Api\UserApiController;
use Illuminate\Support\Facades\Route;

Route::name('api.')->group(function () {
    Route::get('/status', fn () => response()->json(['status' => 'ok', 'message' => 'REST API działa']));
    Route::post('/page-views', function (\Illuminate\Http\Request $request) {
        $data = $request->validate(['visit_id' => ['required', 'uuid']]);
        if (\Illuminate\Support\Facades\Schema::hasTable('site_page_views') && !\Illuminate\Support\Facades\DB::table('site_page_views')->where('session_id', $data['visit_id'])->exists()) {
            \Illuminate\Support\Facades\DB::table('site_page_views')->insert([
                'page_path' => '/', 'session_id' => $data['visit_id'], 'user_id' => null,
                'ip_address' => $request->ip(), 'user_agent' => substr((string) $request->userAgent(), 0, 1000), 'viewed_at' => now(),
            ]);
        }
        return response()->json(['status' => 'ok']);
    })->middleware('throttle:20,1');
    Route::post('/login', [AuthApiController::class, 'login'])->middleware('throttle:5,1');
    Route::post('/login/totp', [AuthApiController::class, 'verifyTotp'])->middleware('throttle:10,1');
    Route::post('/register', [AccountApiController::class, 'register'])->middleware('throttle:10,1');
    Route::post('/password/forgot', [AccountApiController::class, 'forgotPassword'])->middleware('throttle:5,1');
    Route::post('/password/reset', [AccountApiController::class, 'resetPassword'])->middleware('throttle:5,1');
    Route::apiResource('products', ProductApiController::class)->only(['index', 'show']);
    Route::apiResource('categories', CategoryApiController::class)->only(['index', 'show']);
    Route::get('/brands', [BrandApiController::class, 'index']);
    Route::get('/shipping-methods', [OrderApiController::class, 'shippingMethods']);
    Route::get('/products/{product}/attributes', [ProductAttributesApiController::class, 'index']);
    Route::get('/products/{product}/comments', [CommentApiController::class, 'index']);
    Route::get('/products/{product}/comments/{comment}', [CommentApiController::class, 'show'])->whereNumber('comment');

    Route::middleware(['auth:api', 'api.active'])->group(function () {
        Route::get('/admin/statistics', [AdminApiController::class, 'statistics']);
        Route::patch('/users/{user}/status', [AdminApiController::class, 'setUserStatus'])->whereNumber('user');
        Route::post('/products/{product}/restore', [AdminApiController::class, 'restoreProduct'])->whereNumber('product');
        Route::post('/shipping-methods', [AdminApiController::class, 'storeShipping']);
        Route::patch('/shipping-methods/{method}', [AdminApiController::class, 'updateShipping'])->whereNumber('method');
        Route::patch('/orders/{order}', [AdminApiController::class, 'updateOrder'])->whereNumber('order');
        Route::get('/attributes', [AdminApiController::class, 'attributes']);
        Route::post('/attributes', [AdminApiController::class, 'storeAttribute']);
        Route::patch('/attributes/{attribute}', [AdminApiController::class, 'updateAttribute'])->whereNumber('attribute');
        Route::get('/me', [AuthApiController::class, 'me']);
        Route::patch('/me', [AccountApiController::class, 'updateProfile']);
        Route::get('/me/comments', [CommentApiController::class, 'mine']);
        Route::delete('/me/comments/{comment}', [CommentApiController::class, 'deleteMine'])->whereNumber('comment');
        Route::get('/me/penalties', [CommentApiController::class, 'penalties']);
        Route::get('/me/addresses', [AddressApiController::class, 'index']);
        Route::post('/me/addresses', [AddressApiController::class, 'store']);
        Route::patch('/me/addresses/{address}', [AddressApiController::class, 'update'])->whereNumber('address');
        Route::delete('/me/addresses/{address}', [AddressApiController::class, 'destroy'])->whereNumber('address');
        Route::post('/totp/setup', [AccountApiController::class, 'startTotp'])->middleware('throttle:5,1');
        Route::post('/totp/confirm', [AccountApiController::class, 'confirmTotp'])->middleware('throttle:5,1');
        Route::post('/totp/disable', [AccountApiController::class, 'disableTotp'])->middleware('throttle:5,1');
        Route::get('/moderation/penalty-settings', [ModerationApiController::class, 'penaltySettings']);
        Route::put('/moderation/penalty-settings', [ModerationApiController::class, 'updatePenaltySettings']);
        Route::get('/moderation/reviews', [ModerationApiController::class, 'index']);
        Route::get('/moderation/audits', [ModerationApiController::class, 'audits']);
        Route::post('/moderation/reviews/{review}/decision', [ModerationApiController::class, 'decide'])->whereNumber('review');
        Route::post('/logout', [AuthApiController::class, 'logout']);
        Route::get('/cart', [CartApiController::class, 'index']);
        Route::delete('/cart', [CartApiController::class, 'clear']);
        Route::put('/cart/items/{product}', [CartApiController::class, 'put'])->whereNumber('product');
        Route::delete('/cart/items/{product}', [CartApiController::class, 'delete'])->whereNumber('product');
        Route::get('/orders', [OrderApiController::class, 'index']);
        Route::post('/orders', [OrderApiController::class, 'store'])->middleware('throttle:10,1');
        Route::get('/orders/{order}', [OrderApiController::class, 'show'])->whereNumber('order');
        Route::get('/users', [UserApiController::class, 'index']);
        Route::get('/users/{user}', [UserApiController::class, 'show'])->whereNumber('user');
        Route::post('/users', [UserApiController::class, 'store']);
        Route::patch('/users/{user}', [UserApiController::class, 'update'])->whereNumber('user');
        Route::delete('/users/{user}', [UserApiController::class, 'destroy'])->whereNumber('user');
        Route::post('/categories', [CategoryApiController::class, 'store']);
        Route::put('/categories/{category}/attributes', [ProductAttributesApiController::class, 'assignToCategory']);
        Route::post('/brands', [BrandApiController::class, 'store']);
        Route::post('/products', [ProductApiController::class, 'store']);
        Route::post('/products/{product}/image', [ProductApiController::class, 'uploadImage']);
        Route::patch('/products/{product}', [ProductApiController::class, 'update']);
        Route::put('/products/{product}/attributes', [ProductAttributesApiController::class, 'update']);
        Route::delete('/products/{product}', [ProductApiController::class, 'destroy']);
        Route::post('/products/{product}/comments', [CommentApiController::class, 'store']);
        Route::patch('/products/{product}/comments/{comment}', [CommentApiController::class, 'update'])->whereNumber('comment');
        Route::delete('/products/{product}/comments/{comment}', [CommentApiController::class, 'destroy'])->whereNumber('comment');
    });
});
