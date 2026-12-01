<?php

use App\Http\Controllers\Admin\AdminAuthController;
use App\Http\Controllers\Admin\AdminDataSyncController;
use App\Http\Controllers\Admin\AdminPortfolioController;
use App\Http\Controllers\AgentDiscoveryController;
use App\Http\Controllers\CredentialArchiveController;
use App\Http\Controllers\GitHubActivityController;
use App\Http\Controllers\GuestbookController;
use App\Http\Controllers\InquiryController;
use App\Http\Controllers\PortfolioThumbnailController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ServicesController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\ViewerPresenceController;
use App\Http\Controllers\VisitorConnectionController;
use App\Http\Middleware\AddNoIndexHeader;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\PreventVersionedContentMutation;
use Illuminate\Support\Facades\Route;

Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('/llms.txt', AgentDiscoveryController::class)->name('agent-discovery');
Route::get('/media/thumbnail', PortfolioThumbnailController::class)->name('portfolio-thumbnail');
Route::get('/visitor-connection', VisitorConnectionController::class)
    ->withoutMiddleware(HandleInertiaRequests::class)
    ->name('visitor-connection');

Route::get('/', ProfileController::class)->name('profile.show');
Route::get('/github-activity', GitHubActivityController::class)
    ->withoutMiddleware(HandleInertiaRequests::class)
    ->middleware(['throttle:20,1', AddNoIndexHeader::class])
    ->name('github-activity');
Route::get('/services', ServicesController::class)->name('services.index');
Route::get('/badges', [CredentialArchiveController::class, 'badges'])->name('badges.index');
Route::get('/certifications', [CredentialArchiveController::class, 'certificates'])->name('certifications.index');
Route::redirect('/designs', '/#designs')->name('designs.index');
Route::get('/viewer-presence', ViewerPresenceController::class)
    ->middleware('throttle:20,1')
    ->name('viewer-presence');
Route::post('/guestbook', [GuestbookController::class, 'store'])
    ->middleware('throttle:4,1')
    ->name('guestbook.store');
Route::post('/inquiry', [InquiryController::class, 'store'])
    ->middleware('throttle:4,1')
    ->name('inquiry.store');

Route::prefix('admin')->name('admin.')->middleware(AddNoIndexHeader::class)->group(function (): void {
    Route::get('/login', [AdminAuthController::class, 'create'])->name('login');
    Route::post('/login', [AdminAuthController::class, 'store'])->middleware('throttle:6,1')->name('login.store');

    Route::middleware('portfolio.admin')->group(function (): void {
        Route::get('/', [AdminPortfolioController::class, 'index'])->name('index');
        Route::post('/logout', [AdminAuthController::class, 'destroy'])->name('logout');
        Route::put('/profile', [AdminPortfolioController::class, 'updateProfile'])->middleware(PreventVersionedContentMutation::class)->name('profile.update');

        Route::post('/sync/certificates', [AdminDataSyncController::class, 'certificates'])->middleware('throttle:6,1')->middleware(PreventVersionedContentMutation::class)->name('sync.certificates');
        Route::post('/sync/badges', [AdminDataSyncController::class, 'badges'])->middleware('throttle:6,1')->middleware(PreventVersionedContentMutation::class)->name('sync.badges');
        Route::post('/sync/github', [AdminDataSyncController::class, 'github'])->middleware('throttle:6,1')->name('sync.github');

        Route::post('/achievements', [AdminPortfolioController::class, 'storeAchievement'])->middleware(PreventVersionedContentMutation::class)->name('achievements.store');
        Route::put('/achievements/{achievement}', [AdminPortfolioController::class, 'updateAchievement'])->middleware(PreventVersionedContentMutation::class)->name('achievements.update');
        Route::delete('/achievements/{achievement}', [AdminPortfolioController::class, 'destroyAchievement'])->middleware(PreventVersionedContentMutation::class)->name('achievements.destroy');

        Route::post('/projects', [AdminPortfolioController::class, 'storeProject'])->middleware(PreventVersionedContentMutation::class)->name('projects.store');
        Route::put('/projects/{project}', [AdminPortfolioController::class, 'updateProject'])->middleware(PreventVersionedContentMutation::class)->name('projects.update');
        Route::delete('/projects/{project}', [AdminPortfolioController::class, 'destroyProject'])->middleware(PreventVersionedContentMutation::class)->name('projects.destroy');

        Route::post('/design-media', [AdminPortfolioController::class, 'storeDesignMedia'])->middleware(PreventVersionedContentMutation::class)->name('design-media.store');
        Route::put('/design-media/{designMedia}', [AdminPortfolioController::class, 'updateDesignMedia'])->middleware(PreventVersionedContentMutation::class)->name('design-media.update');
        Route::delete('/design-media/{designMedia}', [AdminPortfolioController::class, 'destroyDesignMedia'])->middleware(PreventVersionedContentMutation::class)->name('design-media.destroy');

        Route::post('/portfolio-tools', [AdminPortfolioController::class, 'storePortfolioTool'])->middleware(PreventVersionedContentMutation::class)->name('portfolio-tools.store');
        Route::put('/portfolio-tools/{portfolioTool}', [AdminPortfolioController::class, 'updatePortfolioTool'])->middleware(PreventVersionedContentMutation::class)->name('portfolio-tools.update');
        Route::delete('/portfolio-tools/{portfolioTool}', [AdminPortfolioController::class, 'destroyPortfolioTool'])->middleware(PreventVersionedContentMutation::class)->name('portfolio-tools.destroy');

        Route::post('/published-works', [AdminPortfolioController::class, 'storePublishedWork'])->middleware(PreventVersionedContentMutation::class)->name('published-works.store');
        Route::put('/published-works/{publishedWork}', [AdminPortfolioController::class, 'updatePublishedWork'])->middleware(PreventVersionedContentMutation::class)->name('published-works.update');
        Route::delete('/published-works/{publishedWork}', [AdminPortfolioController::class, 'destroyPublishedWork'])->middleware(PreventVersionedContentMutation::class)->name('published-works.destroy');

        Route::post('/work-experiences', [AdminPortfolioController::class, 'storeWorkExperience'])->middleware(PreventVersionedContentMutation::class)->name('work-experiences.store');
        Route::put('/work-experiences/{workExperience}', [AdminPortfolioController::class, 'updateWorkExperience'])->middleware(PreventVersionedContentMutation::class)->name('work-experiences.update');
        Route::delete('/work-experiences/{workExperience}', [AdminPortfolioController::class, 'destroyWorkExperience'])->middleware(PreventVersionedContentMutation::class)->name('work-experiences.destroy');

        Route::post('/education', [AdminPortfolioController::class, 'storeEducation'])->middleware(PreventVersionedContentMutation::class)->name('education.store');
        Route::put('/education/{education}', [AdminPortfolioController::class, 'updateEducation'])->middleware(PreventVersionedContentMutation::class)->name('education.update');
        Route::delete('/education/{education}', [AdminPortfolioController::class, 'destroyEducation'])->middleware(PreventVersionedContentMutation::class)->name('education.destroy');

        Route::post('/credential-badges', [AdminPortfolioController::class, 'storeCredentialBadge'])->middleware(PreventVersionedContentMutation::class)->name('credential-badges.store');
        Route::put('/credential-badges/{credentialBadge}', [AdminPortfolioController::class, 'updateCredentialBadge'])->middleware(PreventVersionedContentMutation::class)->name('credential-badges.update');
        Route::delete('/credential-badges/{credentialBadge}', [AdminPortfolioController::class, 'destroyCredentialBadge'])->middleware(PreventVersionedContentMutation::class)->name('credential-badges.destroy');

        Route::post('/certificates', [AdminPortfolioController::class, 'storeCertificate'])->middleware(PreventVersionedContentMutation::class)->name('certificates.store');
        Route::put('/certificates/{certificate}', [AdminPortfolioController::class, 'updateCertificate'])->middleware(PreventVersionedContentMutation::class)->name('certificates.update');
        Route::delete('/certificates/{certificate}', [AdminPortfolioController::class, 'destroyCertificate'])->middleware(PreventVersionedContentMutation::class)->name('certificates.destroy');

        Route::put('/guestbook/{guestbookEntry}', [AdminPortfolioController::class, 'updateGuestbookEntry'])->name('guestbook.update');
        Route::post('/guestbook/{guestbookEntry}/notification', [AdminPortfolioController::class, 'retryGuestbookNotification'])->middleware('throttle:6,1')->name('guestbook.notification.retry');
        Route::delete('/guestbook/{guestbookEntry}', [AdminPortfolioController::class, 'destroyGuestbookEntry'])->name('guestbook.destroy');
    });
});
