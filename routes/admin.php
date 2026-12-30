<?php

use AdminPhp\AdminPhp;
use AdminPhp\Http\Controllers\AccessTokenController;
use AdminPhp\Http\Controllers\AccountController;
use AdminPhp\Http\Controllers\ActivityController;
use AdminPhp\Http\Controllers\MediaController;
use AdminPhp\Http\Controllers\ModuleSchemaController;
use AdminPhp\Http\Controllers\PasswordController;
use AdminPhp\Http\Controllers\ReferenceController;
use AdminPhp\Http\Controllers\ResumeController;
use AdminPhp\Http\Controllers\SessionController;
use AdminPhp\Http\Controllers\SettingsController;
use AdminPhp\Http\Controllers\SpaController;
use AdminPhp\Http\Controllers\TwoFactorController;
use AdminPhp\Http\Controllers\UserController;
use AdminPhp\Http\Middleware\Authenticate;
use AdminPhp\Http\Middleware\Authorize;
use AdminPhp\Http\Middleware\RequireTwoFactor;
use AdminPhp\Routing\ModuleRoutes;
use Illuminate\Support\Facades\Route;

Route::prefix('api')->name('api.')->group(function () {
    Route::get('session/token', [SessionController::class, 'token'])->name('session.token');
    Route::post('session', [SessionController::class, 'store'])->name('session.store');
    Route::post('session/two-factor', [SessionController::class, 'storeTwoFactor'])->name('session.two-factor');
    Route::post('password/forgot', [PasswordController::class, 'forgot'])->middleware('throttle:5,1')->name('password.forgot');
    Route::post('password/reset', [PasswordController::class, 'reset'])->middleware('throttle:10,1')->name('password.reset');

    Route::middleware([Authenticate::using(app(AdminPhp::class)->guardName()), Authorize::class])->group(function () {
        Route::get('session', [SessionController::class, 'show'])->name('session.show');
        Route::delete('session', [SessionController::class, 'destroy'])->name('session.destroy');

        Route::prefix('account/two-factor')->name('account.two-factor.')->group(function () {
            Route::get('/', [TwoFactorController::class, 'show'])->name('show');
            Route::post('/', [TwoFactorController::class, 'store'])->middleware('throttle:10,1')->name('store');
            Route::put('/', [TwoFactorController::class, 'confirm'])->middleware('throttle:10,1')->name('confirm');
            Route::delete('/', [TwoFactorController::class, 'destroy'])->middleware('throttle:10,1')->name('destroy');
            Route::post('recovery-codes', [TwoFactorController::class, 'renewRecoveryCodes'])->middleware('throttle:10,1')->name('recovery-codes');
        });
    });

    // Out of reach for a user who must turn on two-factor authentication first.
    Route::middleware([Authenticate::using(app(AdminPhp::class)->guardName()), Authorize::class, RequireTwoFactor::class])->group(function () {
        Route::put('account', [AccountController::class, 'update'])->name('account.update');
        Route::put('account/password', [AccountController::class, 'updatePassword'])->middleware('throttle:10,1')->name('account.password');
        Route::get('account/tokens', [AccessTokenController::class, 'index'])->name('account.tokens.index');
        Route::post('account/tokens', [AccessTokenController::class, 'store'])->middleware('throttle:10,1')->name('account.tokens.store');
        Route::delete('account/tokens/{id}', [AccessTokenController::class, 'destroy'])->name('account.tokens.destroy');

        Route::get('activity', ActivityController::class)->name('activity');
        Route::get('resume', ResumeController::class)->name('resume');

        Route::middleware('can:'.AdminPhp::MANAGE_SETTINGS)->group(function () {
            Route::get('settings', [SettingsController::class, 'show'])->name('settings.show');
            Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
        });

        Route::middleware('can:'.AdminPhp::MANAGE_USERS)->group(function () {
            Route::get('users', [UserController::class, 'index'])->name('users.index');
            Route::post('users', [UserController::class, 'store'])->name('users.store');
            Route::put('users/{id}', [UserController::class, 'update'])->name('users.update');
            Route::post('users/{id}/invitation', [UserController::class, 'resendInvitation'])->name('users.invitation');
            Route::post('users/{id}/deactivate', [UserController::class, 'deactivate'])->name('users.deactivate');
            Route::post('users/{id}/activate', [UserController::class, 'activate'])->name('users.activate');
            Route::delete('users/{id}/two-factor', [UserController::class, 'resetTwoFactor'])->middleware('throttle:10,1')->name('users.two-factor');
        });

        Route::get('medias', [MediaController::class, 'index'])->name('medias.index');
        Route::post('medias', [MediaController::class, 'store'])->name('medias.store');
        Route::get('medias/{id}', [MediaController::class, 'show'])->name('medias.show');
        Route::put('medias/{id}', [MediaController::class, 'update'])->name('medias.update');
        Route::delete('medias/{id}', [MediaController::class, 'destroy'])->name('medias.destroy');

        Route::get('references', [ReferenceController::class, 'index'])->name('references.index');

        Route::get('modules', [ModuleSchemaController::class, 'index'])->name('modules.index');
        Route::get('modules/{module}', [ModuleSchemaController::class, 'show'])->name('modules.show');

        // The modules declared in the application's routes/adminphp.php, each with its controller,
        // then the item routes of every module, including those registered with AdminPhp::registerModules().
        $moduleRoutes = app(ModuleRoutes::class);
        $moduleRoutes->load();
        $moduleRoutes->defineRoutes();
    });
});

Route::get('{view?}', SpaController::class)->where('view', '^(?!api(/|$)).*')->name('spa');
