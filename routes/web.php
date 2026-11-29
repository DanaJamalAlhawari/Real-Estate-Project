<?php

use App\Http\Controllers\AdminCommissionController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\AgentEarningsController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BookingRequestController;
use App\Http\Controllers\ConversationMessageController;
use App\Http\Controllers\DiscoverController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\MakanAssistantController;
use App\Http\Controllers\MockPaymentController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PropertyController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\SeekerPropertyController;
use App\Http\Controllers\TenantProfileController;
use App\Http\Controllers\VerificationController;
use App\Http\Middleware\ModerateChatMessage;
use Illuminate\Support\Facades\Route;

Route::get('/', [PageController::class, 'show'])
    ->defaults('page', 'home.index')->name('home');
Route::get('/index.html', [PageController::class, 'legacy'])
    ->defaults('target', 'home');

Route::post('/assistant/chat', MakanAssistantController::class)
    ->middleware(['auth', 'throttle:10,1'])->name('assistant.chat');

// Tenant pages
Route::middleware(['auth', 'role:tenant'])->group(function () {
    Route::get('/seeker/favorites', [FavoriteController::class, 'index'])
        ->name('seeker.favorites');

    Route::post('/seeker/favorites/{property}', [FavoriteController::class, 'store'])
        ->name('seeker.favorites.store');

    Route::delete('/seeker/favorites/{property}', [FavoriteController::class, 'destroy'])
        ->name('seeker.favorites.destroy');

    Route::get('/seeker/properties/{property}/reviews', [ReviewController::class, 'index'])
        ->name('seeker.reviews.index');

    Route::post('/seeker/properties/{property}/reviews', [ReviewController::class, 'store'])
        ->name('seeker.reviews.store');

    Route::get('/seeker/reviews/{review}/edit', [ReviewController::class, 'edit'])
        ->name('seeker.reviews.edit');

    Route::put('/seeker/reviews/{review}', [ReviewController::class, 'update'])
        ->name('seeker.reviews.update');

    Route::delete('/seeker/reviews/{review}', [ReviewController::class, 'destroy'])
        ->name('seeker.reviews.destroy');

    Route::get('/seeker/bookings', [BookingRequestController::class, 'tenantBookings'])
        ->name('seeker.bookings');
    Route::patch('/seeker/bookings/{booking}/cancel', [BookingRequestController::class, 'cancel'])
        ->whereNumber('booking')->name('seeker.bookings.cancel');
    Route::get('/seeker/cart', [MockPaymentController::class, 'cart'])->name('payments.mock.cart');
    Route::post('/seeker/cart', [MockPaymentController::class, 'payCart'])->name('payments.mock.cart.pay');
    Route::get('/seeker/bookings.html', [PageController::class, 'legacy'])
        ->defaults('target', 'seeker.bookings');

    Route::get('/seeker/chat', [ConversationMessageController::class, 'index'])
        ->name('seeker.chat');
    Route::get('/seeker/chat.html', [PageController::class, 'legacy'])
        ->defaults('target', 'seeker.chat');

    // Route::get('/seeker/profile', [PageController::class, 'show'])
    //     ->defaults('page', 'seeker.profile')->name('seeker.profile');
    Route::get('/seeker/profile', [TenantProfileController::class, 'show'])
        ->name('seeker.profile');

    Route::put('/seeker/profile', [TenantProfileController::class, 'update'])
        ->name('seeker.profile.update');

    Route::get('/seeker/profile.html', [PageController::class, 'legacy'])
        ->defaults('target', 'seeker.profile');

    Route::get('/seeker/property', [SeekerPropertyController::class, 'show'])->name('seeker.property');
    Route::get('/seeker/property.html', [PageController::class, 'legacy'])
        ->defaults('target', 'seeker.property');
    Route::get('/seeker/property/details', [SeekerPropertyController::class, 'show'])
        ->name('seeker.property.details');
    Route::post('/seeker/property/{property}/bookings', [BookingRequestController::class, 'store'])
        ->whereNumber('property')->name('seeker.bookings.store');
    Route::post('/seeker/property/{property}/conversation', [SeekerPropertyController::class, 'startConversation'])
        ->middleware('auth')
        ->whereNumber('property')
        ->name('seeker.property.conversation');

    Route::get('/seeker/search', [DiscoverController::class, 'index'])
        ->name('seeker.search');
    Route::get('/seeker/search.html', [PageController::class, 'legacy'])
        ->defaults('target', 'seeker.search');

    Route::get('/seeker/bookings/{booking}/payment', [MockPaymentController::class, 'show'])
        ->whereNumber('booking')->name('payments.mock.show');
    Route::post('/seeker/bookings/{booking}/payment', [MockPaymentController::class, 'pay'])
        ->whereNumber('booking')->name('payments.mock.pay');

    // Legacy payment confirmation uses the same checkout transaction.
    Route::post('/payments/{payment}/mock-confirm', [MockPaymentController::class, 'confirm'])
        ->name('payments.mock.confirm');
});

// Agent pages
Route::middleware(['auth', 'role:agent'])->group(function () {
    Route::get('/owner/account', [TenantProfileController::class, 'show'])->name('owner.account');
    Route::put('/owner/account', [TenantProfileController::class, 'update'])->name('owner.account.update');
    Route::get('/owner/account.html', [PageController::class, 'legacy'])
        ->defaults('target', 'owner.account');
    Route::get('/owner/chat', [ConversationMessageController::class, 'index'])
        ->name('owner.chat');
    Route::get('/owner/chat.html', [PageController::class, 'legacy'])
        ->defaults('target', 'owner.chat');

    Route::get('/owner/dashboard', [PageController::class, 'show'])
        ->defaults('page', 'owner.dashboard')->name('owner.dashboard');
    Route::get('/owner/dashboard.html', [PageController::class, 'legacy'])
        ->defaults('target', 'owner.dashboard');

    Route::get('/owner/properties', [PropertyController::class, 'index'])
        ->name('owner.properties');
    Route::get('/owner/properties.html', [PageController::class, 'legacy'])
        ->defaults('target', 'owner.properties');

    Route::get('/owner/property-form', [PropertyController::class, 'create'])->name('owner.property-form');
    Route::get('/owner/property-form.html', [PageController::class, 'legacy'])
        ->defaults('target', 'owner.property-form');

    Route::get('/owner/properties/{property}/edit', [PropertyController::class, 'edit'])
        ->whereNumber('property')->name('owner.properties.edit');
    Route::post('/owner/properties', [PropertyController::class, 'store'])->name('properties.store');
    Route::put('/owner/properties/{id}', [PropertyController::class, 'update'])->whereNumber('id')->name('properties.update');
    Route::patch('/owner/properties/{id}/visibility', [PropertyController::class, 'toggleVisibility'])
        ->whereNumber('id')->name('properties.visibility');
    Route::delete('/properties/{id}', [PropertyController::class, 'destroy'])->whereNumber('id')->name('properties.destroy');
    Route::post('/properties/verification', [VerificationController::class, 'store'])
        ->name('properties.verification.store');

    Route::get('/owner/requests', [BookingRequestController::class, 'index'])->name('owner.requests');
    Route::patch('/owner/requests/{booking}/accept', [BookingRequestController::class, 'accept'])->name('owner.requests.accept');
    Route::patch('/owner/requests/{booking}/reject', [BookingRequestController::class, 'reject'])->name('owner.requests.reject');
    Route::get('/owner/requests.html', [PageController::class, 'legacy'])
        ->defaults('target', 'owner.requests');

    Route::get('/owner/earnings', [AgentEarningsController::class, 'index'])
        ->name('owner.earnings');
});

// Admin pages and commission management
Route::middleware(['auth', 'role:admin'])->group(function () {
    Route::get('/admin/account', [TenantProfileController::class, 'show'])->name('admin.account');
    Route::put('/admin/account', [TenantProfileController::class, 'update'])->name('admin.account.update');
    Route::get('/admin/chat', [ConversationMessageController::class, 'index'])->name('admin.chat');
    Route::post('/admin/chat', [ConversationMessageController::class, 'startSupport'])->name('admin.chat.start');
    Route::get('/admin/chat.html', [PageController::class, 'legacy'])
        ->defaults('target', 'admin.chat');

    Route::get('/admin/dashboard', [PageController::class, 'adminDashboard'])
        ->name('admin.dashboard');
    Route::get('/admin/dashboard.html', [PageController::class, 'legacy'])
        ->defaults('target', 'admin.dashboard');

    Route::get('/admin/users', [AdminUserController::class, 'index'])
        ->name('admin.users');
    Route::get('/admin/users.html', [AdminUserController::class, 'index']);
    Route::get('/admin/users/{user}', [AdminUserController::class, 'show'])
        ->whereNumber('user')->name('admin.users.show');
    Route::get('/admin/users/{user}/identity', [AdminUserController::class, 'identity'])->whereNumber('user')->name('admin.users.identity');
    Route::patch('/admin/users/{user}/verification', [AdminUserController::class, 'verify'])->whereNumber('user')->name('admin.users.verify');

    Route::resource('admin/verifications', VerificationController::class)
        ->only(['index', 'update'])
        ->names([
            'index' => 'admin.verifications',
            'update' => 'admin.verifications.update',
        ]);
    Route::get('/admin/verifications.html', [PageController::class, 'legacy'])
        ->defaults('target', 'admin.verifications');
    Route::get('/admin/verifications/{verification}/document', [VerificationController::class, 'document'])
        ->whereNumber('verification')->name('admin.verifications.document');

    Route::get('/admin/commissions', [AdminCommissionController::class, 'index'])
        ->name('admin.commissions');
    Route::put('/admin/commissions/properties/{property}', [AdminCommissionController::class, 'updateProperty'])->whereNumber('property')->name('admin.commissions.properties.update');
});

// Existing non-auth pages remain as they were.
Route::get('/auth/forgot-password', [PageController::class, 'show'])
    ->defaults('page', 'auth.forgot-password')->name('auth.forgot-password');
Route::get('/auth/forgot-password.html', [PageController::class, 'legacy'])
    ->defaults('target', 'auth.forgot-password');
Route::middleware('guest')->group(function () {
    Route::get('/auth/login', [AuthController::class, 'showLogin'])
        ->name('auth.login');
    Route::post('/auth/login', [AuthController::class, 'login'])
        ->name('auth.login.store');

    Route::get('/auth/register', [AuthController::class, 'showRegister'])
        ->name('auth.register');
    Route::post('/auth/register', [AuthController::class, 'register'])
        ->middleware('throttle:3,1')->name('auth.register.store');
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')->name('logout');

Route::get('/auth/login.html', [PageController::class, 'legacy'])
    ->defaults('target', 'auth.login');
Route::get('/auth/onboarding', [PageController::class, 'show'])
    ->defaults('page', 'auth.onboarding')->name('auth.onboarding');
Route::get('/auth/onboarding.html', [PageController::class, 'legacy'])
    ->defaults('target', 'auth.onboarding');
Route::get('/auth/register.html', [PageController::class, 'legacy'])
    ->defaults('target', 'auth.register');
Route::get('/auth/reset-password', [PageController::class, 'show'])
    ->defaults('page', 'auth.reset-password')->name('auth.reset-password');
Route::get('/auth/reset-password.html', [PageController::class, 'legacy'])
    ->defaults('target', 'auth.reset-password');
Route::get('/auth/verify-email', [PageController::class, 'show'])
    ->defaults('page', 'auth.verify-email')->name('auth.verify-email');
Route::get('/auth/verify-email.html', [PageController::class, 'legacy'])
    ->defaults('target', 'auth.verify-email');

Route::post('/demo/notice', [PageController::class, 'demoNotice'])->name('demo.notice');

// Discover Page

Route::post('/conversations/{conversation}/messages', [ConversationMessageController::class, 'store'])
    ->middleware(['auth', ModerateChatMessage::class])
    ->name('conversations.messages.store');

Route::get('/conversations/{conversation}', [ConversationMessageController::class, 'show'])
    ->middleware('auth')
    ->name('conversations.show');
Route::delete('/conversations/{conversation}', [ConversationMessageController::class, 'hide'])
    ->middleware('auth')->name('conversations.hide');
Route::post('/conversations/{conversation}/read', [ConversationMessageController::class, 'markRead'])
    ->middleware('auth')
    ->name('conversations.read');
Route::post('/conversations/{conversation}/messages/{messageId}/reaction', [ConversationMessageController::class, 'toggleReaction'])
    ->middleware('auth')
    ->whereNumber('messageId')
    ->name('conversations.messages.reaction');
