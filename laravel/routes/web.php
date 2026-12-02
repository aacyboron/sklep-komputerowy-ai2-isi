<?php
use App\Http\Controllers\AuthController;
use App\Http\Controllers\TotpController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\StartowaController;
use App\Http\Controllers\ProductPageController;
use App\Http\Controllers\WyszukajWitrynaController;
use App\Http\Controllers\KoszykController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\ModerationController;
use App\Livewire\Admin\ProductForm;

// Interaktywna dokumentacja korzysta z kopii specyfikacji dołączonej do obrazu aplikacji.
Route::get('/api-docs', fn () => view('api-docs'))->name('api.docs');
Route::get('/api-docs/openapi.yaml', fn () => response()->file(resource_path('dokumentacjaAPI.yaml'), [
    'Content-Type' => 'application/yaml; charset=UTF-8',
]))->name('api.docs.spec');
        //Strona startowa
    Route::get('/', [StartowaController::class, 'startowa'])->middleware('throttle:120,1')->name('home');
    Route::post('/statystyki/wyswietlenie', [StartowaController::class, 'recordPageView'])
        ->middleware('throttle:20,1')
        ->name('home.views.record');


        // Strona Produktu
    Route::get('/produkt', [ProductPageController::class, 'show'])->name('product.show');
    Route::get('/produkt/{id}', [ProductPageController::class, 'show'])->whereNumber('id')->name('products.show');
    Route::post('/produkt/{id}/opinie', [ProductPageController::class, 'storeReview'])->whereNumber('id')->middleware(['auth', 'throttle:10,1'])->name('products.reviews.store');
    Route::patch('/produkt/{id}/opinie/{review}', [ProductPageController::class, 'updateReview'])->whereNumber(['id', 'review'])->middleware(['auth', 'throttle:10,1'])->name('products.reviews.update');
    Route::delete('/produkt/{id}/opinie/{review}', [ProductPageController::class, 'deleteReview'])->whereNumber(['id', 'review'])->middleware(['auth', 'throttle:10,1'])->name('products.reviews.delete');

        //Wyszukiwarka
    Route::get('/wyszukiwanie/podpowiedzi', [WyszukajWitrynaController::class, 'suggestions'])
    ->middleware('throttle:30,1')
    ->name('wyszukaj.suggestions');

    Route::get('/wyszukiwanie', [WyszukajWitrynaController::class, 'PrzeniesNaStrone'])
    ->middleware('throttle:60,1')
    ->name('wyszukaj');



        // Koszyk
    Route::get('/koszyk', [KoszykController::class, 'index'])->name('cart.index');
    Route::post('/koszyk/dodaj', [KoszykController::class, 'add'])->name('cart.add');
    Route::post('/koszyk/usun', [KoszykController::class, 'remove'])->name('cart.remove');
    Route::post('/koszyk/aktualizuj', [KoszykController::class, 'update'])->name('cart.update');
    Route::post('/koszyk/wyczysc', [KoszykController::class, 'clear'])->name('cart.clear');
    Route::get('/koszyk/transakcje', [KoszykController::class, 'Transakcje'])->name('transakcje');
    Route::post('/koszyk/transakcje/zapisz', [KoszykController::class, 'storeTransaction'])->name('transakcje.store');




     // Admin
     Route::middleware(['auth', 'admin', 'throttle:120,1'])->group(function () {
         Route::get('/admin', [AdminController::class, 'index'])->name('admin');
         Route::get('/admin/moderacja', [ModerationController::class, 'index'])->name('admin.moderation');
         Route::post('/admin/moderacja/{id}', [ModerationController::class, 'decide'])->whereNumber('id')->name('admin.moderation.decide');
         Route::get('/admin/products/create', ProductForm::class)->name('admin.products.create');
         Route::post('/admin/users/{user}/suspend', [AdminController::class, 'suspend'])->middleware('throttle:30,1')->whereNumber('user')->name('admin.users.suspend');
         Route::post('/admin/users/{user}/ban', [AdminController::class, 'ban'])->middleware('throttle:30,1')->whereNumber('user')->name('admin.users.ban');
         Route::post('/admin/users/{user}/unban', [AdminController::class, 'unban'])->middleware('throttle:30,1')->whereNumber('user')->name('admin.users.unban');
         Route::post('/admin/products/{product}/archive', [AdminController::class, 'archiveProduct'])->middleware('throttle:30,1')->whereNumber('product')->name('admin.products.archive');
         Route::post('/admin/products/{product}/restore', [AdminController::class, 'restoreProduct'])->middleware('throttle:30,1')->whereNumber('product')->name('admin.products.restore');
         Route::post('/admin/attribute-categories', [AdminController::class, 'storeAttributeCategory'])->middleware('throttle:30,1')->name('admin.attribute-categories.store');
         Route::patch('/admin/attribute-categories/{attribute}', [AdminController::class, 'updateAttributeCategory'])->middleware('throttle:30,1')->whereNumber('attribute')->name('admin.attribute-categories.update');
         Route::post('/admin/shipping-methods', [AdminController::class, 'storeShippingMethod'])->middleware('throttle:30,1')->name('admin.shipping-methods.store');
         Route::patch('/admin/shipping-methods/{method}', [AdminController::class, 'updateShippingMethod'])->middleware('throttle:30,1')->whereNumber('method')->name('admin.shipping-methods.update');
         Route::patch('/admin/users/{user}/edit', [AdminController::class, 'updateUser'])->middleware('throttle:30,1')->whereNumber('user')->name('admin.users.update');
         Route::patch('/admin/orders/{order}', [AdminController::class, 'updateOrder'])->middleware('throttle:30,1')->whereNumber('order')->name('admin.orders.update');
     });

     // Logowanie / Rejestracja
    Route::middleware('guest')->group(function () {
        Route::get('/forgot-password', [PasswordResetController::class, 'requestForm'])->name('password.request');
        Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])->middleware('throttle:5,1')->name('password.email');
        Route::get('/reset-password/{token}', [PasswordResetController::class, 'resetForm'])->name('password.reset');
        Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:5,1')->name('password.update');
        Route::get('/logowanie/kod', [AuthController::class, 'twoFactorForm'])->name('totp.challenge');
        Route::post('/logowanie/kod', [AuthController::class, 'twoFactorVerify'])->middleware('throttle:5,1')->name('totp.verify');
        Route::get('/log_in', [AuthController::class, 'showLoginForm'])->name('log_in');
        Route::post('/log_in', [AuthController::class, 'login'])->middleware('throttle:5,1');

        Route::get('/sing_in', [AuthController::class, 'showSinginForm'])->name('sing_in');
        Route::post('/sing_in', [AuthController::class, 'register'])->middleware('throttle:10,1');
    });

    Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth');

    // Profil
    Route::middleware(['auth'])->group(function () {
        Route::get('/profil/totp', [TotpController::class, 'show'])->name('totp.settings');
        Route::post('/profil/totp/start', [TotpController::class, 'start'])->middleware('throttle:5,1')->name('totp.start');
        Route::post('/profil/totp/confirm', [TotpController::class, 'confirm'])->middleware('throttle:5,1')->name('totp.confirm');
        Route::post('/profil/totp/disable', [TotpController::class, 'disable'])->middleware('throttle:5,1')->name('totp.disable');
        Route::get('/profil', [ProfileController::class, 'index'])->name('profil');
        Route::get('/profil/usuniete-komentarze', [ProductPageController::class, 'rejectedReviews'])->name('profile.rejected-reviews');
        Route::delete('/profil/usuniete-komentarze/{review}', [ProductPageController::class, 'deleteRejectedReview'])->whereNumber('review')->middleware('throttle:10,1')->name('profile.rejected-reviews.delete');
        Route::post('/profil', [ProfileController::class, 'update'])->middleware('throttle:10,1')->name('profil.update');
        });
