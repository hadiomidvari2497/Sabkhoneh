<?php

use App\Http\Controllers\Auth\InvitationController;
use App\Http\Controllers\Auth\OtpLoginController;
use App\Http\Controllers\Auth\PasswordLoginController;
use App\Http\Controllers\Auth\ProfileController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\Auth\BaleConnectionController;
use App\Http\Controllers\NotificationChannelPreferencesController;
use App\Http\Middleware\EnsureAdminTwoFactor;
use App\Http\Middleware\RecordAdminActivity;
use Illuminate\Support\Facades\Route;

// مهمان
Route::middleware('guest')->group(function () {
    Route::get('/login', [OtpLoginController::class, 'show'])->name('login');
    Route::post('/login/otp', [OtpLoginController::class, 'send'])->middleware('throttle:otp-send')->name('login.otp');
    Route::post('/login/otp/verify', [OtpLoginController::class, 'verify'])->middleware('throttle:otp-verify')->name('login.otp.verify');
    Route::post('/login/reset', [OtpLoginController::class, 'reset'])->name('login.reset');
    Route::post('/login/password', [PasswordLoginController::class, 'store'])->middleware('throttle:otp-verify')->name('login.password');

    Route::get('/two-factor/challenge', [TwoFactorController::class, 'challenge'])->name('two-factor.challenge');
    Route::post('/two-factor/challenge', [TwoFactorController::class, 'verifyChallenge'])->middleware('throttle:otp-verify');
    Route::post('/two-factor/challenge/sms', [TwoFactorController::class, 'requestSmsCode'])->middleware('throttle:otp-send')->name('two-factor.challenge.sms');
    Route::post('/two-factor/challenge/sms/verify', [TwoFactorController::class, 'verifySmsCode'])->middleware('throttle:otp-verify')->name('two-factor.challenge.sms.verify');
});

// لینک دعوت (برای مهمان و کاربر واردشده)
Route::get('/invite/{token}', [InvitationController::class, 'show'])->name('invite.show');

// کاربر واردشده (بدون نیاز به ساختمان)
Route::middleware('auth')->group(function () {
    Route::get('/my/invitations', [InvitationController::class, 'index'])->name('invitations.index');
    Route::post('/my/invitations/{invitationId}/accept', [InvitationController::class, 'acceptExisting'])->whereNumber('invitationId')->name('invitations.accept');
    Route::post('/my/invitations/{invitationId}/reject', [InvitationController::class, 'rejectExisting'])->whereNumber('invitationId')->name('invitations.reject');
    Route::post('/logout', [OtpLoginController::class, 'logout'])->name('logout');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::get('/profile/bale', [BaleConnectionController::class, 'show'])->name('profile.bale');
    Route::post('/profile/bale/connect', [BaleConnectionController::class, 'connect'])->middleware('throttle:10,1')->name('profile.bale.connect');
    Route::delete('/profile/bale', [BaleConnectionController::class, 'disconnect'])->name('profile.bale.disconnect');
    Route::get('/profile/notification-channels', [NotificationChannelPreferencesController::class, 'showUser'])->name('profile.notification-channels.edit');
    Route::post('/profile/notification-channels', [NotificationChannelPreferencesController::class, 'user'])->name('profile.notification-channels');
    Route::post('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/login-destination', [ProfileController::class, 'updateLoginDestination'])->name('profile.login-destination');
    Route::get('/profile/two-factor', [TwoFactorController::class, 'setup'])->name('profile.two-factor');
    Route::post('/profile/two-factor', [TwoFactorController::class, 'confirm'])->name('profile.two-factor.confirm');
    Route::delete('/profile/two-factor', [TwoFactorController::class, 'disable'])->name('profile.two-factor.disable');
});

Route::prefix('admin')->name('admin.')->middleware(['admin', EnsureAdminTwoFactor::class, RecordAdminActivity::class])->group(function () {
    Route::get('/account/notification-channels', [NotificationChannelPreferencesController::class, 'showAdmin'])->name('account.notification-channels');
    Route::post('/account/notification-channels', [NotificationChannelPreferencesController::class, 'admin'])->name('account.notification-channels.update');
});

// دعوت عضو یا پرسنل (داخل ساختمان فعال)
Route::middleware(['auth', 'profile.complete', 'building'])->group(function () {
    Route::post('/members/invite', [InvitationController::class, 'store'])->name('members.invite');
});
