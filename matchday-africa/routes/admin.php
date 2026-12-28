<?php

use App\Http\Controllers\Admin\BlogController;
use App\Http\Controllers\Admin\MatchController;
use App\Http\Controllers\Admin\MatchPreviewController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\Admin\CreatorController;
use App\Http\Controllers\Admin\CommerceController;

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    
    // ============================================================================
    // DASHBOARD
    // ============================================================================
    Route::get('/', function() {
        return redirect()->route('admin.dashboard');
    })->name('index');
    
    Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('dashboard');
    Route::get('/users', [\App\Http\Controllers\Admin\UserController::class, 'index'])->name('users.index');
    Route::get('/users/export.csv', [\App\Http\Controllers\Admin\UserController::class, 'export'])->name('users.export');
    Route::get('/griot', [\App\Http\Controllers\Admin\GriotChallengeController::class, 'index'])->name('griot.index');
    Route::post('/griot/winners/{winner}/credit', [\App\Http\Controllers\Admin\GriotChallengeController::class, 'credit'])->name('griot.credit');
    Route::post('/griot/winners/{winner}/resend-email', [\App\Http\Controllers\Admin\GriotChallengeController::class, 'resendEmail'])->name('griot.resend-email');
    Route::get('/player-photos', [\App\Http\Controllers\Admin\PlayerPhotoController::class, 'index'])->name('player-photos.index');
    Route::get('/youtube', [\App\Http\Controllers\Admin\YouTubeController::class, 'index'])->name('youtube.index');
    Route::get('/youtube/connect', [\App\Http\Controllers\Admin\YouTubeController::class, 'connect'])->name('youtube.connect');
    Route::get('/youtube/callback', [\App\Http\Controllers\Admin\YouTubeController::class, 'callback'])->name('youtube.callback');
    Route::post('/youtube/disconnect', [\App\Http\Controllers\Admin\YouTubeController::class, 'disconnect'])->name('youtube.disconnect');
    Route::post('/youtube/schedule', [\App\Http\Controllers\Admin\YouTubeController::class, 'schedule'])->name('youtube.schedule');
    Route::post('/youtube/test', [\App\Http\Controllers\Admin\YouTubeController::class, 'test'])->name('youtube.test');
    Route::get('/social-media', [\App\Http\Controllers\Admin\SocialMediaController::class, 'index'])->name('social-media.index');
    Route::post('/social-media', [\App\Http\Controllers\Admin\SocialMediaController::class, 'store'])->name('social-media.store');
    Route::get('/warriors', [\App\Http\Controllers\Admin\WarriorSignupController::class, 'index'])->name('warriors.index');
    Route::get('/warriors/export.csv', [\App\Http\Controllers\Admin\WarriorSignupController::class, 'export'])->name('warriors.export');
    Route::get('/slideshows', [\App\Http\Controllers\Admin\SlideshowController::class, 'index'])->name('slideshows.index');
    Route::post('/slideshows/music', [\App\Http\Controllers\Admin\SlideshowController::class, 'music'])->name('slideshows.music');
    Route::post('/slideshows/photo', [\App\Http\Controllers\Admin\SlideshowController::class, 'photo'])->name('slideshows.photo');
    Route::post('/slideshows/{slideshow}/approve', [\App\Http\Controllers\Admin\SlideshowController::class, 'approve'])->name('slideshows.approve');
    Route::post('/slideshows/{slideshow}/unapprove', [\App\Http\Controllers\Admin\SlideshowController::class, 'unapprove'])->name('slideshows.unapprove');
    Route::post('/slideshows/{slideshow}/regenerate', [\App\Http\Controllers\Admin\SlideshowController::class, 'regenerate'])->name('slideshows.regenerate');
    Route::get('/videos', [\App\Http\Controllers\Admin\VideoController::class, 'index'])->name('videos.index');
    Route::post('/videos', [\App\Http\Controllers\Admin\VideoController::class, 'store'])->name('videos.store');
    Route::post('/videos/pin', [\App\Http\Controllers\Admin\VideoController::class, 'pin'])->name('videos.pin');
    Route::post('/videos/{video}', [\App\Http\Controllers\Admin\VideoController::class, 'update'])->whereNumber('video')->name('videos.update');
    Route::post('/videos/{video}/status', [\App\Http\Controllers\Admin\VideoController::class, 'status'])->whereNumber('video')->name('videos.status');
    Route::post('/videos/{video}/feature', [\App\Http\Controllers\Admin\VideoController::class, 'feature'])->whereNumber('video')->name('videos.feature');
    Route::get('/studio', [\App\Http\Controllers\Admin\StudioController::class, 'index'])->name('studio.index');
    Route::post('/studio/render', [\App\Http\Controllers\Admin\StudioController::class, 'render'])->name('studio.render');
    Route::post('/studio/{story}', [\App\Http\Controllers\Admin\StudioController::class, 'update'])->whereNumber('story')->name('studio.update');
    Route::get('/settings', [\App\Http\Controllers\Admin\SettingsController::class, 'index'])->name('settings.index');
    Route::post('/settings', [\App\Http\Controllers\Admin\SettingsController::class, 'update'])->name('settings.update');
    Route::get('/agent', [\App\Http\Controllers\Admin\AgentAccessController::class, 'index'])->name('agent.index');
    Route::post('/agent', [\App\Http\Controllers\Admin\AgentAccessController::class, 'store'])->name('agent.store');
    Route::post('/agent/{user}/token', [\App\Http\Controllers\Admin\AgentAccessController::class, 'token'])->whereNumber('user')->name('agent.token');
    Route::post('/agent/tokens/{token}/revoke', [\App\Http\Controllers\Admin\AgentAccessController::class, 'revoke'])->whereNumber('token')->name('agent.revoke');
    Route::get('/breaking', [\App\Http\Controllers\Admin\BreakingNewsController::class, 'index'])->name('breaking.index');
    Route::post('/breaking', [\App\Http\Controllers\Admin\BreakingNewsController::class, 'store'])->name('breaking.store');
    Route::put('/breaking/{breaking}', [\App\Http\Controllers\Admin\BreakingNewsController::class, 'update'])->whereNumber('breaking')->name('breaking.update');
    Route::post('/breaking/{breaking}/end', [\App\Http\Controllers\Admin\BreakingNewsController::class, 'end'])->whereNumber('breaking')->name('breaking.end');
    Route::get('/social-queue', [\App\Http\Controllers\Admin\SocialQueueController::class, 'index'])->name('social-queue.index');
    Route::post('/social-queue/posted', [\App\Http\Controllers\Admin\SocialQueueController::class, 'posted'])->name('social-queue.posted');
    Route::post('/social-queue/undo', [\App\Http\Controllers\Admin\SocialQueueController::class, 'undo'])->name('social-queue.undo');
    Route::get('/youtube/uploads', [\App\Http\Controllers\Admin\YouTubeController::class, 'uploads'])->name('youtube.uploads');
    Route::post('/youtube/uploads/{match}/retry', [\App\Http\Controllers\Admin\YouTubeController::class, 'retry'])->name('youtube.uploads.retry');
    Route::post('/griot/message', [\App\Http\Controllers\Admin\GriotChallengeController::class, 'message'])->name('griot.message');
    Route::post('/griot/{challenge}/message', [\App\Http\Controllers\Admin\GriotChallengeController::class, 'message'])->name('griot.message.round');
    Route::get('/commerce', [CommerceController::class, 'index'])->name('commerce.index');
    Route::post('/commerce/sponsors', [CommerceController::class, 'sponsor'])->name('commerce.sponsors');
    Route::post('/commerce/products/{product}/toggle', [CommerceController::class, 'toggleProduct'])->name('commerce.products.toggle');
    Route::post('/commerce/earnings/{earning}/pay', [CommerceController::class, 'pay'])->name('commerce.earnings.pay');
    Route::get('/creators', [CreatorController::class, 'index'])->name('creators.index');
    Route::post('/creators/{creator}/approve', [CreatorController::class, 'approve'])->name('creators.approve');
    Route::post('/creators/{creator}/reject', [CreatorController::class, 'reject'])->name('creators.reject');
    Route::post('/creator-posts/{blog}/publish', [CreatorController::class, 'publish'])->name('creator-posts.publish');
    Route::post('/creator-posts/{blog}/return', [CreatorController::class, 'returnDraft'])->name('creator-posts.return');
    
    // ============================================================================
    // CONTENT MANAGEMENT
    // ============================================================================
    
    // Blog Management
    Route::prefix('blogs')->name('blogs.')->group(function () {
        Route::get('/', [BlogController::class, 'index'])->name('index');
        Route::get('/create', [BlogController::class, 'create'])->name('create');
        Route::post('/', [BlogController::class, 'store'])->name('store');
        Route::get('/{blog}', [BlogController::class, 'show'])->name('show');
        Route::get('/{blog}/edit', [BlogController::class, 'edit'])->name('edit');
        Route::put('/{blog}', [BlogController::class, 'update'])->name('update');
        Route::delete('/{blog}', [BlogController::class, 'destroy'])->name('destroy');
        Route::post('/{blog}/toggle-status', [BlogController::class, 'toggleStatus'])->name('toggle-status');
        Route::get('/{blog}/preview', [BlogController::class, 'preview'])->name('preview');
    });
    
    // Match Preview Management
    Route::prefix('match-previews')->name('match-previews.')->group(function () {
        Route::get('/', [MatchPreviewController::class, 'index'])->name('index');
        Route::post('/generate-daily', [MatchPreviewController::class, 'generateDaily'])->name('generate-daily');
        Route::post('/regenerate/{match}', [MatchPreviewController::class, 'regenerate'])->name('regenerate');
        Route::post('/toggle-featured/{preview}', [MatchPreviewController::class, 'toggleFeatured'])->name('toggle-featured');
        Route::delete('/{preview}', [MatchPreviewController::class, 'destroy'])->name('destroy');
        Route::get('/stats', [MatchPreviewController::class, 'stats'])->name('stats');
        Route::get('/available-dates', [MatchPreviewController::class, 'getAvailableDates'])->name('available-dates');
        Route::post('/force-regenerate-all', [MatchPreviewController::class, 'forceRegenerateAll'])->name('force-regenerate-all');
    });
    
    // ============================================================================
    // MATCH MANAGEMENT
    // ============================================================================
    
    // Match Management
    Route::prefix('matches')->name('matches.')->group(function () {
        Route::get('/', [MatchController::class, 'index'])->name('index');
        Route::post('/{match}/events', [MatchController::class, 'storeEvent'])->name('events.store');
        Route::delete('/{match}/events/{event}', [MatchController::class, 'destroyEvent'])->name('events.destroy');
        Route::get('/{match}', [MatchController::class, 'show'])->name('show');
        Route::post('/{match}/update-score', [MatchController::class, 'updateScore'])->name('update-score');
        Route::post('/{match}/force-score', [MatchController::class, 'forceScore'])->name('force-score');
        Route::post('/bulk-update-status', [MatchController::class, 'bulkUpdateStatus'])->name('bulk-update-status');
        Route::post('/auto-update-scores', [MatchController::class, 'autoUpdateScores'])->name('auto-update-scores');
        Route::post('/verify-all-scores', [MatchController::class, 'verifyAllScores'])->name('verify-all-scores');
        Route::get('/api/matches', [MatchController::class, 'getMatches'])->name('api.matches');
        Route::get('/api/stats', [MatchController::class, 'getStats'])->name('api.stats');
    });
    
    // ============================================================================
    // DATA MANAGEMENT
    // ============================================================================
    
    // Data Synchronization
    Route::prefix('sync')->name('sync.')->group(function () {
        Route::get('/', [AdminController::class, 'syncIndex'])->name('index');
        Route::post('/leagues', [AdminController::class, 'syncLeagues'])->name('leagues');
        Route::post('/matches', [AdminController::class, 'syncMatches'])->name('matches');
        Route::post('/standings', [AdminController::class, 'syncStandings'])->name('standings');
        Route::post('/players', [AdminController::class, 'syncPlayers'])->name('players');
    });
    
    // ============================================================================
    // SYSTEM MANAGEMENT
    // ============================================================================
    
    // System Utilities
    Route::prefix('system')->name('system.')->group(function () {
        Route::post('/cache/clear', [AdminController::class, 'clearCache'])->name('cache.clear');
        Route::get('/api/status', [AdminController::class, 'apiStatus'])->name('api.status');
    });
    
    // Legacy routes for backward compatibility
    Route::post('/cache/clear', [AdminController::class, 'clearCache'])->name('cache.clear');
    Route::get('/api/status', [AdminController::class, 'apiStatus'])->name('api.status');
});
