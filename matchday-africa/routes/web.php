<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LeagueController;
use App\Http\Controllers\MatchController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\PredictionController;
use App\Http\Controllers\SocialSharingController;
use Illuminate\Support\Facades\Route;

Route::get('/images/social-default.png', function () {
    return response()->file(public_path('images/social-default.png'), [
        'Cache-Control' => 'public, max-age=86400',
        'Content-Type' => 'image/png',
    ]);
})->name('images.social-default');
use App\Http\Controllers\War\WarController;
use App\Http\Controllers\War\WarFixtureController;
use App\Http\Controllers\War\WarRoomController;
use App\Http\Controllers\War\WarGrowthController;
use App\Http\Controllers\War\WarAdminController;
use App\Http\Controllers\ExperienceController;
use App\Http\Controllers\DiscoveryController;
use App\Http\Controllers\SupporterController;
use App\Http\Controllers\CreatorController;
use App\Http\Controllers\CommerceController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\SponsorController;

// ============================================================================
// PUBLIC ROUTES
// ============================================================================

// Home page
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/api/matchday-pulse', [HomeController::class, 'pulse'])->name('home.pulse');

Route::view('/app', 'app-install')->name('app.install');
Route::permanentRedirect('/signup', '/register');
Route::view('/terms', 'terms')->name('terms');
Route::view('/privacy', 'legal.privacy')->name('privacy');
Route::view('/cookies', 'legal.cookies')->name('cookies');
Route::permanentRedirect('/privacy-policy', '/privacy');
Route::permanentRedirect('/cookie-policy', '/cookies');
Route::get('/community', [App\Http\Controllers\CommunityController::class, 'index'])->name('community');
Route::get('/sitemap.xml', App\Http\Controllers\SitemapController::class)->name('sitemap');
Route::post('/subscribe', [App\Http\Controllers\EmailSubscriptionController::class, 'store'])->middleware('throttle:6,1')->name('subscribe');
Route::get('/subscribe/confirm/{token}', [App\Http\Controllers\EmailSubscriptionController::class, 'showConfirm'])->where('token', '[A-Za-z0-9]{20,64}')->middleware('throttle:30,1')->name('subscribe.confirm');
Route::post('/subscribe/confirm/{token}', [App\Http\Controllers\EmailSubscriptionController::class, 'confirm'])->where('token', '[A-Za-z0-9]{20,64}')->middleware('throttle:30,1')->name('subscribe.confirm.store');
Route::get('/unsubscribe/{token}', [App\Http\Controllers\EmailSubscriptionController::class, 'unsubscribe'])->where('token', '[A-Za-z0-9]{20,64}')->name('unsubscribe');

// /start: the one landing page for social bios (see StartController); old bio links redirect with their UTM tags.
Route::get('/start', [App\Http\Controllers\StartController::class, 'show'])->name('start');
Route::get('/warriors', [App\Http\Controllers\WarriorsController::class, 'show'])->name('warriors');
Route::post('/warriors', [App\Http\Controllers\WarriorsController::class, 'store'])->middleware('throttle:6,1')->name('warriors.signup');
Route::get('/tiktok', [App\Http\Controllers\StartController::class, 'alias']);
Route::get('/watch', [App\Http\Controllers\StartController::class, 'alias']);

Route::get('/listen', [App\Http\Controllers\RadioController::class, 'index'])->name('radio.index');
// Matchday Live: the vertical screen YouTube/TikTok live streams show (STREAM_PAGE).
Route::get('/stream', [App\Http\Controllers\StreamController::class, 'show'])->name('stream.show');
Route::get('/stream/feed', [App\Http\Controllers\StreamController::class, 'feed'])->name('stream.feed');
// Check readiness before implicit binding can query a table that is not migrated yet.
Route::bind('bulletin', function ($id) {
    abort_unless(\App\Models\RadioBulletin::available(), 404);

    return \App\Models\RadioBulletin::findOrFail($id);
});
Route::get('/listen/feed.xml', [App\Http\Controllers\RadioController::class, 'feed'])->name('radio.feed');
// An extensionless URL avoids the host's static MP3 cache, which strips range requests.
Route::get('/listen/{bulletin}/audio', [App\Http\Controllers\RadioController::class, 'audio'])->name('radio.audio');
Route::get('/listen/{bulletin}/audio.mp3', [App\Http\Controllers\RadioController::class, 'audio'])->name('radio.audio.legacy');
Route::get('/listen/{bulletin}', [App\Http\Controllers\RadioController::class, 'show'])->name('radio.show');

Route::middleware(['auth', 'admin'])->prefix('admin/radio')->name('admin.radio.')->group(function () {
    Route::get('/', [App\Http\Controllers\Admin\RadioController::class, 'index'])->name('index');
    Route::post('/queue', [App\Http\Controllers\Admin\RadioController::class, 'queue'])->name('queue');
    Route::put('/{bulletin}', [App\Http\Controllers\Admin\RadioController::class, 'update'])->name('update');
    Route::post('/{bulletin}/action', [App\Http\Controllers\Admin\RadioController::class, 'action'])->name('action');
    Route::get('/{bulletin}/audio.mp3', [App\Http\Controllers\Admin\RadioController::class, 'audio'])->name('audio');
});

// Matchday War — native subdirectory experience
Route::prefix('war')->name('war.')->group(function () {
    Route::get('/', [WarController::class, 'index'])->name('index');
    Route::get('/arena', fn () => view('war.arena', ['arena' => app(\App\Services\ArenaService::class)->headline(now())]))->name('arena');
    Route::get('/match/{match}', [WarController::class, 'match'])->name('match');
    Route::get('/challenge/{match}', [WarController::class, 'challenge'])->name('challenge');
    Route::get('/api/fixtures', [WarFixtureController::class, 'index'])->name('api.fixtures');
    Route::get('/api/fixtures/{match}', [WarFixtureController::class, 'show'])->name('api.fixtures.show');
    Route::post('/api/rooms', [WarRoomController::class, 'store'])->name('api.rooms.store');
    Route::get('/api/rooms/{room}', [WarRoomController::class, 'show'])->name('api.rooms.show');
    Route::post('/api/rooms/{room}/join', [WarRoomController::class, 'join'])->name('api.rooms.join');
    Route::post('/api/rooms/{room}/start', [WarRoomController::class, 'start'])->name('api.rooms.start');
    Route::post('/api/rooms/{room}/action', [WarRoomController::class, 'action'])->name('api.rooms.action');
    Route::post('/api/growth/referral', [WarGrowthController::class, 'referral'])->name('api.growth.referral');
    Route::post('/api/growth/subscribe', [WarGrowthController::class, 'subscribe'])->middleware('throttle:6,1')->name('api.growth.subscribe');
    Route::middleware(['auth','admin'])->prefix('api/admin')->name('api.admin.')->group(function () {
        Route::get('/campaigns', [WarGrowthController::class, 'campaigns'])->name('campaigns');
        Route::post('/campaigns/generate', [WarGrowthController::class, 'generate'])->name('campaigns.generate');
        Route::post('/campaigns/{campaign}', [WarGrowthController::class, 'update'])->name('campaigns.update');
    });
});

Route::middleware(['auth','admin'])->get('/admin/war', [WarAdminController::class, 'index'])->name('admin.war');

// League routes
Route::get('/leagues', [LeagueController::class, 'index'])->name('leagues.index');
Route::get('/leagues/{league}', [LeagueController::class, 'show'])->name('leagues.show');
Route::get('/leagues/{league}/standings', [LeagueController::class, 'standings'])->name('leagues.standings');

// Match routes
Route::get('/matches', [MatchController::class, 'index'])->name('matches.index');
Route::get('/matches/{match}/chronicle', [MatchController::class, 'chronicle'])->name('matches.chronicle');
Route::get('/matches/{match}/live', [MatchController::class, 'live'])->name('matches.live');
Route::get('/matches/{match}/card.png', [App\Http\Controllers\MomentCardController::class, 'fixture'])->name('matches.card');
Route::get('/matches/{match}/banter/{side}/{voice}.png', [App\Http\Controllers\MomentCardController::class, 'banter'])
    ->where(['side' => 'home|away', 'voice' => 'en|pcm|sw|za'])->name('matches.banter');
// Beat the Griot (GRIOT_CHALLENGE).
Route::get('/beat-the-griot', [App\Http\Controllers\GriotChallengeController::class, 'show'])->name('griot.challenge');
Route::post('/beat-the-griot', [App\Http\Controllers\GriotChallengeController::class, 'store'])->middleware('throttle:20,1')->name('griot.calls');
Route::get('/beat-the-griot/claim/{code}', [App\Http\Controllers\GriotChallengeController::class, 'showClaim'])->middleware('auth')->name('griot.claim');
Route::post('/beat-the-griot/claim/{code}', [App\Http\Controllers\GriotChallengeController::class, 'storeClaim'])->middleware(['auth', 'throttle:20,1'])->name('griot.claim.store');
Route::get('/beat-the-griot/{challenge}/{kind}.png',[App\Http\Controllers\GriotChallengeController::class, 'card'])->where('kind', 'calls|verdict')->name('griot.card');
Route::redirect('/griot', '/beat-the-griot');
// An extensionless URL avoids the host's static MP4 cache, which strips range requests: iPhones
// then can't play the reel and Buffer can't read it.
Route::get('/matches/{match}/reel', [App\Http\Controllers\ReelController::class, 'show'])->name('matches.reel');
Route::get('/matches/{match}/reel.mp4', [App\Http\Controllers\ReelController::class, 'show'])->name('matches.reel.legacy');
Route::get('/matches/{match}/reel.jpg', [App\Http\Controllers\ReelController::class, 'poster'])->name('matches.reel-poster');
Route::get('/reels', [App\Http\Controllers\ReelPageController::class, 'index'])->name('reels.index');
Route::get('/slideshows/{slideshow}', [App\Http\Controllers\SlideshowPageController::class, 'show'])->whereNumber('slideshow')->name('slideshows.show');
Route::get('/reels/videos/{video}', [App\Http\Controllers\SocialVideoPageController::class, 'show'])->whereNumber('video')->name('reels.video');
Route::get('/reels/{match}', [App\Http\Controllers\ReelPageController::class, 'show'])->name('reels.show');
Route::get('/reels/{match}/props', [App\Http\Controllers\ReelController::class, 'props'])->middleware('signed')->name('reels.props');
Route::get('/moments/{moment}/card/{voice}/{format}.png', [App\Http\Controllers\MomentCardController::class, 'show'])
    ->where(['voice' => 'en|pcm|sw|za', 'format' => 'story|feed|og'])->name('moments.card');
Route::get('/matches/{match}', [MatchController::class, 'show'])->name('matches.show');
Route::get('/matches/enhanced', [App\Http\Controllers\EnhancedMatchController::class, 'index'])->name('matches.enhanced');
Route::get('/matches/enhanced/{match}', [App\Http\Controllers\EnhancedMatchController::class, 'show'])->name('matches.enhanced.show');

// Team routes
Route::get('/teams', [TeamController::class, 'index'])->name('teams.index');
Route::get('/teams/{team}', [TeamController::class, 'show'])->name('teams.show');
Route::get('/teams/{team}/squad', [TeamController::class, 'squad'])->name('teams.squad');

// Blog routes
Route::get('/blogs', [\App\Http\Controllers\BlogController::class, 'index'])->name('blogs.index');
Route::get('/media/blog/{filename}', [\App\Http\Controllers\BlogController::class, 'image'])
    ->where('filename', '[A-Za-z0-9._-]+')
    ->name('blogs.image');
Route::get('/blogs/{blog:slug}', [\App\Http\Controllers\BlogController::class, 'show'])->name('blogs.show');
Route::get('/african-players', [DiscoveryController::class, 'index'])->name('discovery.index');
Route::get('/african-players/history', [DiscoveryController::class, 'history'])->name('discovery.history');
Route::get('/african-players/premier-league', [DiscoveryController::class, 'roster'])->name('discovery.roster');
Route::get('/african-players/league/{code}', [DiscoveryController::class, 'roster'])->where('code', '[A-Za-z0-9._-]+')->name('discovery.league');
Route::get('/african-players/{player}/photo.jpg', [DiscoveryController::class, 'photoFile'])->whereNumber('player')->name('discovery.photo');
Route::get('/african-players/{player}', [DiscoveryController::class, 'show'])->whereNumber('player')->name('discovery.show');
Route::get('/supporters/{user}', [SupporterController::class, 'show'])->name('supporters.show');
Route::get('/creators/{creator:slug}', [CreatorController::class, 'show'])->name('creators.show');
Route::get('/shop', [CommerceController::class, 'shop'])->name('shop.index');
Route::get('/premium', [CommerceController::class, 'premium'])->name('premium.index');
Route::get('/sponsors/{sponsor}/go', [SponsorController::class, 'click'])->name('sponsors.click');
Route::post('/stripe/webhook', StripeWebhookController::class)->name('stripe.webhook');

// Predictions: open to visitors too (a guest pick is saved and moves onto the account at signup).
Route::post('/matches/{match}/prediction', [App\Http\Controllers\MatchPredictionController::class, 'store'])->middleware('throttle:20,1')->name('matches.prediction.store');
Route::get('/predictions/history', [PredictionController::class, 'history'])->middleware('auth')->name('predictions.history');
// The old prediction rounds are gone: /predictions (and old round links) go to Beat the Griot.
Route::get('/predictions', [PredictionController::class, 'index'])->name('predictions.index');
Route::get('/predictions/{any}', [PredictionController::class, 'index'])->where('any', '.*');
Route::get('/prediction-leagues/{any?}', [PredictionController::class, 'index'])->where('any', '.*');

// Chat routes (viewing is public)
Route::get('/matches/{match}/chats', [ChatController::class, 'getMessages'])->name('matches.chats');

// GIF routes (public for browsing)
Route::get('/gifs/search', [ChatController::class, 'searchGifs'])->name('gifs.search');
Route::get('/gifs/trending', [ChatController::class, 'getTrendingGifs'])->name('gifs.trending');
Route::get('/gifs/football', [ChatController::class, 'getFootballGifs'])->name('gifs.football');
Route::get('/users/search', [ChatController::class, 'searchUsers'])->name('users.search');

// Social Sharing routes
Route::get('/share/{type}/{id}/{platform}', [SocialSharingController::class, 'share'])->name('social.share');
Route::get('/api/share-counts/{type}/{id}', [SocialSharingController::class, 'getShareCounts'])->name('social.share-counts');
Route::get('/api/popular-content', [SocialSharingController::class, 'getPopularContent'])->name('social.popular-content');

// ============================================================================
// AUTHENTICATED USER ROUTES
// ============================================================================

Route::middleware('auth')->group(function () {
    Route::get('/checkout/success', [CommerceController::class, 'success'])->name('commerce.success');
    Route::post('/checkout/{product:slug}', [CommerceController::class, 'checkout'])->name('commerce.checkout');
    Route::get('/library', [CommerceController::class, 'library'])->name('library.index');
    Route::get('/library/{product:slug}/download', [CommerceController::class, 'download'])->name('library.download');
    Route::patch('/supporter-identity', [SupporterController::class, 'updateIdentity'])->name('supporter.identity');
    Route::post('/supporter/daily-flame', [SupporterController::class, 'claimDaily'])->name('supporter.daily');
    Route::post('/creator/apply', [SupporterController::class, 'applyCreator'])->name('creator.apply');
    Route::get('/creator-studio', [CreatorController::class, 'studio'])->name('creator.studio');
    Route::post('/creator-studio', [CreatorController::class, 'submit'])->name('creator.submit');
    Route::get('/onboarding', [ExperienceController::class, 'onboarding'])->name('onboarding');
    Route::post('/onboarding/teams', [ExperienceController::class, 'saveTeams'])->name('onboarding.teams');
    Route::post('/teams/{team}/follow', [ExperienceController::class, 'toggleTeam'])->name('teams.follow');
    Route::get('/notification-settings', [ExperienceController::class, 'settings'])->name('notification-settings');
    Route::put('/notification-settings', [ExperienceController::class, 'saveSettings'])->name('notification-settings.update');
    // Inbox, "Alert me" and web push (accounts only).
    Route::get('/notifications', [App\Http\Controllers\AlertController::class, 'inbox'])->name('notifications.index');
    Route::post('/notifications/read', [App\Http\Controllers\AlertController::class, 'read'])->name('notifications.read');
    Route::get('/notifications/{id}', [App\Http\Controllers\AlertController::class, 'open'])->name('notifications.open');
    Route::post('/matches/{match}/alert', [App\Http\Controllers\AlertController::class, 'follow'])->middleware('throttle:30,1')->name('matches.alert');
    Route::post('/push/subscriptions', [App\Http\Controllers\AlertController::class, 'subscribe'])->middleware('throttle:20,1')->name('push.subscribe');
    Route::delete('/push/subscriptions', [App\Http\Controllers\AlertController::class, 'unsubscribe'])->middleware('throttle:20,1')->name('push.unsubscribe');
    // User dashboard
    Route::get('/dashboard', [App\Http\Controllers\UserDashboardController::class, 'dashboard'])
        ->middleware('verified')
        ->name('dashboard');
    
    // Profile management
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    
    // Chat posting (requires auth)
    Route::post('/matches/{match}/chats', [ChatController::class, 'storeMessage'])->middleware('throttle:10,1')->name('matches.chats.store');
    
});

Route::post('/api/analytics', [ExperienceController::class, 'track'])->name('analytics.track');

// ============================================================================
// ADMIN ROUTES
// ============================================================================

require __DIR__.'/admin.php';

// ============================================================================
// AUTHENTICATION ROUTES
// ============================================================================

require __DIR__.'/auth.php';

// ============================================================================
// API ROUTES
// ============================================================================

// OAuth Configuration API
Route::get('/api/oauth-config', function () {
    return response()->json([
        'google_client_id' => config('services.google.client_id'),
        'twitter_client_id' => config('services.twitter.client_id'),
        'app_url' => config('app.url'),
    ]);
});

// CSRF Token API
Route::get('/api/csrf-token', function () {
    return response()->json([
        'csrf_token' => csrf_token()
    ]);
});

// OAuth Callback Route
Route::get('/oauth-callback', function () {
    return view('oauth-callback');
});

// Odds routes
Route::get('/odds', function () {
    return view('odds.index');
})->name('odds.index');

// Odds API routes
Route::prefix('api/odds')->group(function () {
    Route::get('/epl/weekend', [App\Http\Controllers\OddsController::class, 'eplWeekend'])->name('odds.epl.weekend');
    Route::get('/epl/upcoming', [App\Http\Controllers\OddsController::class, 'upcoming'])->name('odds.epl.upcoming');
    Route::get('/match/{eventId}', [App\Http\Controllers\OddsController::class, 'matchOdds'])->name('odds.match');
});

// Twitter OAuth 2.0 routes
Route::get('/twitter/oauth/authorize', [App\Http\Controllers\TwitterOAuthController::class, 'authorize'])->name('twitter.oauth.authorize');
Route::get('/auth/twitter/callback', [App\Http\Controllers\TwitterOAuthController::class, 'callback'])->name('twitter.oauth.callback');
Route::post('/twitter/oauth/revoke', [App\Http\Controllers\TwitterOAuthController::class, 'revoke'])->name('twitter.oauth.revoke');

// Messages to users (admin only)
Route::middleware(['auth', 'admin'])->prefix('admin/messages')->group(function () {
    Route::get('/', [App\Http\Controllers\Admin\AnnouncementController::class, 'index'])->name('admin.messages.index');
    Route::post('/', [App\Http\Controllers\Admin\AnnouncementController::class, 'store'])->name('admin.messages.store');
});

// Reel desk (admin only)
Route::middleware(['auth', 'admin'])->prefix('admin/reels')->group(function () {
    Route::get('/', [App\Http\Controllers\Admin\ReelController::class, 'index'])->name('admin.reels.index');
    Route::post('/queue', [App\Http\Controllers\Admin\ReelController::class, 'queueRange'])->name('admin.reels.queue-range');
    Route::post('/{match}/queue', [App\Http\Controllers\Admin\ReelController::class, 'queue'])->name('admin.reels.queue');
});

// Twitter admin routes (admin only)
Route::middleware(['auth', 'admin'])->prefix('admin/twitter')->group(function () {
    Route::get('/', [App\Http\Controllers\Admin\TwitterController::class, 'index'])->name('admin.twitter.index');
    Route::post('/generate', [App\Http\Controllers\Admin\TwitterController::class, 'generate'])->name('admin.twitter.generate');
    Route::post('/posts', [App\Http\Controllers\Admin\TwitterController::class, 'store'])->name('admin.twitter.posts.store');
    Route::put('/posts/{post}', [App\Http\Controllers\Admin\TwitterController::class, 'update'])->name('admin.twitter.posts.update');
    Route::post('/posts/{post}/posted', [App\Http\Controllers\Admin\TwitterController::class, 'posted'])->name('admin.twitter.posts.posted');
    Route::post('/posts/{post}/queue', [App\Http\Controllers\Admin\TwitterController::class, 'queue'])->name('admin.twitter.posts.queue');
    Route::delete('/posts/{post}', [App\Http\Controllers\Admin\TwitterController::class, 'destroy'])->name('admin.twitter.posts.destroy');
});
