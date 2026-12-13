<?php

use App\Http\Controllers\Api\AdminArtistController;
use App\Http\Controllers\Api\AdminLabelController;
use App\Http\Controllers\Api\AdminLabelReportController;
use App\Http\Controllers\Api\AdminSettingsController;
use App\Http\Controllers\Api\AdminSuspensionAppealController;
use App\Http\Controllers\Api\ApplicationDashboardController;
use App\Http\Controllers\Api\ArtistDiscoveryController;
use App\Http\Controllers\Api\ArtistProfileController;
use App\Http\Controllers\Api\ArtistSocialVisibilityController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\EmailVerificationController;
use App\Http\Controllers\Api\GoogleAuthController;
use App\Http\Controllers\Api\LabelApplicationController;
use App\Http\Controllers\Api\LabelCertificationController;
use App\Http\Controllers\Api\LabelDiscoveryController;
use App\Http\Controllers\Api\LabelInvitationController;
use App\Http\Controllers\Api\LabelProfileController;
use App\Http\Controllers\Api\LabelReportController;
use App\Http\Controllers\Api\MessageNotificationController;
use App\Http\Controllers\Api\PointPurchaseController;
use App\Http\Controllers\Api\PublicProfileController;
use App\Http\Controllers\Api\SuspensionAppealController;
use App\Http\Controllers\Api\TrackController;
use App\Http\Controllers\Api\TrackDiscoveryController;
use App\Http\Controllers\Api\TrackEngagementController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public Authentication Routes
|--------------------------------------------------------------------------
*/

Route::post('/register', [
    AuthController::class,
    'register',
])->middleware('throttle:5,1');

Route::post('/login', [
    AuthController::class,
    'login',
])->middleware('throttle:5,1');

Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1');

Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:5,1');

Route::post('/auth/google/exchange', [GoogleAuthController::class, 'exchange'])->middleware('throttle:10,1');


/*
|--------------------------------------------------------------------------
| Authenticated User Routes
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', [
        AuthController::class,
        'me',
    ]);

    Route::post('/logout', [
        AuthController::class,
        'logout',
    ]);
});

/*
|--------------------------------------------------------------------------
| Email Verification Routes
|--------------------------------------------------------------------------
*/

// Verify an email using a signed link.
Route::get('/email/verify/{id}/{hash}', [
    EmailVerificationController::class,
    'verify',
])->middleware([
    'signed',
    'throttle:6,1',
])->name('verification.verify');

// Resend the verification email.
Route::post('/email/verification-notification', [
    EmailVerificationController::class,
    'resend',
])->middleware([
    'auth:sanctum',
    'throttle:6,1',
])->name('verification.send');

/*
|--------------------------------------------------------------------------
| Approved Label Routes
|--------------------------------------------------------------------------
*/

Route::middleware([
    'auth:sanctum',
    'email.verified',
    'account.active',
    'label.approved',
])->prefix('label')->group(function () {
    Route::get(
        '/dashboard',
        [ApplicationDashboardController::class, 'labelDashboard']
    );

    Route::patch(
        '/applications/{application}/status',
        [ApplicationDashboardController::class, 'reviewApplication']
    );
});

/*
|--------------------------------------------------------------------------
| Administrator Routes
|--------------------------------------------------------------------------
*/

Route::middleware([
    'auth:sanctum',
    'email.verified',
    'account.active',
    'admin',
])->prefix('admin')->group(function () {

    // Label management
    Route::get('/labels', [AdminLabelController::class, 'index']);

    Route::patch(
        '/labels/{user}/status',
        [AdminLabelController::class, 'updateStatus']
    );

    Route::patch(
        '/labels/{user}/certification/revoke',
        [AdminLabelController::class, 'revokeCertification']
    );

    // Suspension appeal management.
    Route::get(
        '/suspension-appeals',
        [AdminSuspensionAppealController::class, 'index']
    );

    Route::get(
        '/suspension-appeals/{appeal}',
        [AdminSuspensionAppealController::class, 'show']
    );

    Route::patch(
        '/suspension-appeals/{appeal}',
        [AdminSuspensionAppealController::class, 'update']
    );

    // Label reports and moderation.
    Route::get('/label-reports', [AdminLabelReportController::class, 'index']);

    Route::get('/label-reports/{report}', [AdminLabelReportController::class, 'show']);

    Route::patch('/label-reports/{report}', [AdminLabelReportController::class, 'update']);

    // Suspend or restore a label account.
    Route::patch('/labels/{user}/suspend', [AdminLabelController::class, 'suspend']);

    Route::patch('/labels/{user}/restore', [AdminLabelController::class, 'restore']);

    // Artist management
    Route::get('/artists', [AdminArtistController::class, 'index']);

    Route::get('/artists/{user}', [AdminArtistController::class, 'show']);

    // Admin account settings
    Route::get('/settings', [AdminSettingsController::class, 'index']);

    Route::put('/settings/profile', [AdminSettingsController::class, 'updateProfile']);

    Route::put('/settings/password', [AdminSettingsController::class, 'updatePassword']);
});

/*
|--------------------------------------------------------------------------
| Label Suspension Appeals
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')
    ->prefix('label')
    ->group(function () {

        Route::post(
            '/suspension-appeals',
            [SuspensionAppealController::class, 'store']
        )->middleware('throttle:5,1');

        Route::get(
            '/suspension-appeals',
            [SuspensionAppealController::class, 'index']
        );
    });

// Artist label reporting.
Route::middleware(['auth:sanctum', 'email.verified', 'account.active'])
    ->prefix('artist')
    ->group(function () {
        Route::post(
            '/labels/{labelProfile}/report',
            [LabelReportController::class, 'store']
        )->middleware('throttle:5,1');

        Route::get(
            '/label-reports',
            [LabelReportController::class, 'myReports']
        );
    });

// Artist Profile routes

Route::middleware([
    'auth:sanctum',
    'email.verified',
    'account.active',
])->prefix('artist/profile')->group(function () {

    Route::get('/', [ArtistProfileController::class, 'show']);

    Route::put('/', [ArtistProfileController::class, 'save']);
});

Route::middleware(['auth:sanctum', 'email.verified', 'account.active'])->prefix('label/profile')->group(function () {
    Route::get('/', [LabelProfileController::class, 'show']);
    Route::put('/', [LabelProfileController::class, 'save']);
});

Route::middleware([
    'auth:sanctum',
    'email.verified',
    'account.active',
])->prefix('artist')->group(function () {

    Route::get(
        '/dashboard',
        [ApplicationDashboardController::class, 'artistDashboard']
    );
});

// Public profile routes

Route::middleware(['auth:sanctum', 'email.verified', 'account.active'])->prefix('public')->group(function () {
    Route::get('/artists/{artistProfile}', [PublicProfileController::class, 'showArtist']);

    Route::get('/labels/{labelProfile}', [PublicProfileController::class, 'showLabel']);
});


// Artist track management routes
Route::middleware([
    'auth:sanctum',
    'email.verified',
    'account.active',
])->prefix('artist')->group(function () {

    Route::get('/tracks', [TrackController::class, 'index'])->middleware('throttle:60,1');

    Route::post('/tracks', [TrackController::class, 'store']);

    Route::patch(
        '/tracks/{track}/publish',
        [TrackController::class, 'publish']
    )->middleware('throttle:5,1');
});

Route::middleware(['auth:sanctum', 'email.verified', 'account.active'])->get('/tracks/{track}/stream', [TrackController::class, 'stream'])->middleware('throttle:60,1');

Route::middleware(['auth:sanctum', 'email.verified', 'account.active'])->group(function () {
    Route::post('/tracks/{track}/like', [TrackEngagementController::class, 'toggleLike'])->middleware('throttle:30,1');

    Route::post('/tracks/{track}/play', [TrackEngagementController::class, 'recordPlay'])->middleware('throttle:30,1');
});

Route::get('/public/discovery/tracks', [TrackDiscoveryController::class, 'previews'])->middleware('throttle:30,1');

Route::middleware(['auth:sanctum', 'email.verified', 'account.active'])->get('/discovery/tracks', [TrackDiscoveryController::class, 'index'])->middleware('throttle:60,1');

// Label dicovery routes

Route::middleware(['auth:sanctum', 'email.verified', 'account.active'])->get('/discovery/labels', [LabelDiscoveryController::class, 'index']);

//Artist discovery route

Route::middleware(['auth:sanctum', 'email.verified', 'account.active'])->get('/discovery/artists', [ArtistDiscoveryController::class, 'index']);

// Artist Application to Labels routes
Route::middleware(['auth:sanctum', 'email.verified', 'account.active'])->post('/labels/{labelProfile}/applications', [LabelApplicationController::class, 'store'])->middleware('throttle:10,1');

// Label invitations to artist route
Route::middleware(['auth:sanctum', 'email.verified', 'account.active', 'label.approved'])->post('/label/invitations', [LabelInvitationController::class, 'invite'])->middleware('throttle:10,1');

Route::middleware(['auth:sanctum', 'email.verified', 'account.active'])->group(function () {
    Route::get('/conversations', [ChatController::class, 'index'])->middleware('throttle:60,1');
    Route::get('/notifications', [MessageNotificationController::class, 'index'])->middleware('throttle:60,1');
    Route::patch('/notifications/{notificationId}/read', [MessageNotificationController::class, 'markRead'])->middleware('throttle:60,1');

    Route::post('/artist/invitations/{invitation}/accept', [LabelInvitationController::class, 'accept'])->middleware('throttle:30,1');

    Route::post('/artist/invitations/{invitation}/decline', [LabelInvitationController::class, 'decline'])->middleware('throttle:30,1');

    Route::post(
        '/invitations/{invitation}/conversation',
        [ChatController::class, 'start']
    )->middleware('throttle:30,1');

    Route::get('conversations/{conversation}/messages', [ChatController::class, 'messages'])->middleware('throttle:60,1');
    Route::patch('/conversations/{conversation}/read', [ChatController::class, 'markConversationRead'])->middleware('throttle:60,1');

    Route::post('/conversations/{conversation}/messages', [ChatController::class, 'send'])->middleware('throttle:30,1');
});

// Points purchase route

Route::middleware([
    'auth:sanctum',
    'email.verified',
    'account.active',
])->group(function () {
    Route::get('/points/transactions', [PointPurchaseController::class, 'transactions']);

    Route::post('/points/purchase', [PointPurchaseController::class, 'initialize'])->middleware('throttle:10,1');

    Route::post('/points/verify', [PointPurchaseController::class, 'verify'])->middleware('throttle:10,1');
});

// Artist social visibility routes
Route::middleware([
    'auth:sanctum',
    'email.verified',
    'account.active',
])->prefix('artist/social-visibility')->group(function () {

    Route::post(
        '/purchase',
        [ArtistSocialVisibilityController::class, 'initialize']
    )->middleware('throttle:10,1');

    Route::post(
        '/verify',
        [ArtistSocialVisibilityController::class, 'verify']
    )->middleware('throttle:10,1');

    Route::get(
        '/status',
        [ArtistSocialVisibilityController::class, 'status']
    );
});

// Annual label certification payment routes

Route::middleware(['auth:sanctum', 'email.verified', 'account.active', 'label.approved'])->group(function () {
    Route::post('/label/certification/purchase', [LabelCertificationController::class, 'initialize'])->middleware('throttle:10,1');

    Route::post('/label/certification/verify', [LabelCertificationController::class, 'verify'])->middleware('throttle:10,1');

});

/*
|--------------------------------------------------------------------------
| Label Suspension Appeals
|--------------------------------------------------------------------------
*/
