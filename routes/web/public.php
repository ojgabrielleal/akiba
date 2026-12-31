<?php

use App\Http\Controllers\Api\External\OAuthAccount\OAuthAccountCallbackController;

// Public controllers
use App\Http\Controllers\Api\External\OAuthAccount\OAuthAccountLogoutController;
use App\Http\Controllers\Api\External\OAuthAccount\OAuthAccountRedirectController;
use App\Http\Controllers\Public\AuthController;
use App\Http\Controllers\Public\BadgeAssignmentController;
use App\Http\Controllers\Public\ChatController;
use App\Http\Controllers\Public\ContactController;
use App\Http\Controllers\Public\EasterEggController;
use App\Http\Controllers\Public\EditorialController;
use App\Http\Controllers\Public\HomeController;
use App\Http\Controllers\Public\InstagramController;
use App\Http\Controllers\Public\MediaController;
use App\Http\Controllers\Public\PlayerController;
use App\Http\Controllers\Public\PodcastController;
use App\Http\Controllers\Public\PostShortLinkController;
use App\Http\Controllers\Public\PostSocialImageController;
use App\Http\Controllers\Public\PresenceController;
use App\Http\Controllers\Public\ProfileController;
use App\Http\Controllers\Public\PushNotificationController;
use App\Http\Controllers\Public\RadioController;
use App\Http\Controllers\Public\ReadController;
use App\Http\Controllers\Public\SearchController;
use App\Http\Controllers\Public\TeamController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public routes
|--------------------------------------------------------------------------
*/

Route::get('/oauth/{provider}/redirect', OAuthAccountRedirectController::class)
    ->middleware('oauth.resolve')
    ->name('oauth.redirect');

Route::get('/oauth/{provider}/callback', OAuthAccountCallbackController::class)
    ->name('oauth.callback');

Route::post('/oauth/logout', OAuthAccountLogoutController::class)
    ->middleware('oauth.resolve')
    ->name('oauth.logout');

Route::post('/push-notification', [PushNotificationController::class, 'storePushNotification'])
    ->middleware(['oauth.resolve', 'throttle:presence'])
    ->name('push-notification.store');

Route::post('/presence', [PresenceController::class, 'store'])
    ->middleware(['oauth.resolve', 'throttle:presence'])
    ->name('presence.store');

Route::prefix('chat')->middleware('oauth.resolve')->group(function () {
    Route::get('/messages', [ChatController::class, 'index'])
        ->middleware('throttle:60,1')
        ->name('chat.messages.index');

    Route::post('/messages', [ChatController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('chat.messages.store');

    Route::delete('/messages/{chatMessage}', [ChatController::class, 'destroy'])
        ->middleware('throttle:30,1')
        ->name('chat.messages.destroy');

    Route::post('/clear', [ChatController::class, 'clear'])
        ->middleware('throttle:10,1')
        ->name('chat.messages.clear');

    Route::post('/moderation/mute', [ChatController::class, 'mute'])
        ->middleware('throttle:30,1')
        ->name('chat.moderation.mute');

    Route::post('/moderation/ban', [ChatController::class, 'ban'])
        ->middleware('throttle:30,1')
        ->name('chat.moderation.ban');
});

Route::match(['post', 'patch'], '/badge-assignment/{assignment:uuid}/seen', [BadgeAssignmentController::class, 'markAsSeen'])
    ->middleware('oauth.resolve')
    ->name('badge-assignment.seen');

Route::get('/easter-eggs/catalog', [EasterEggController::class, 'catalog'])
    ->name('easter-eggs.catalog');

Route::get('/home/content-version', [HomeController::class, 'contentVersion'])
    ->name('home.content-version');

Route::get('/social/post/{post:uuid}.jpg', PostSocialImageController::class)
    ->name('post.social-image');

Route::get('/l/{post:short_code}', PostShortLinkController::class)
    ->where('post', '[a-z0-9]{8}')
    ->name('post.short');

Route::get('/materia/{post:uuid}', [InstagramController::class, 'redirect'])
    ->whereUuid('post')
    ->name('stories.post.redirect');

Route::post('/easter-eggs/{easterEgg}/unlock', [EasterEggController::class, 'unlock'])
    ->middleware(['oauth.resolve', 'throttle:easter-eggs'])
    ->name('easter-eggs.unlock');

Route::middleware(['oauth.resolve', 'inertia'])->group(function () {
    Route::post('/song-request', [PlayerController::class, 'storeSongRequest'])
        ->middleware(['oauth', 'throttle:song-request'])
        ->name('player.song-request.store');
});

Route::middleware(['oauth.resolve', 'inertia', 'page-view'])->group(function () {
    Route::get('/', [HomeController::class, 'render'])
        ->name('home');

    Route::get('/entrar', [AuthController::class, 'render'])
        ->name('auth.continue');

    Route::get('/perfil', [ProfileController::class, 'render'])
        ->name('profile');

    Route::get('/contato', [ContactController::class, 'render'])
        ->name('contact');

    Route::get('/stories', [InstagramController::class, 'render'])
        ->name('stories');

    Route::post('/form-submissions', [ContactController::class, 'storeFormSubmission'])
        ->middleware('throttle:forms')
        ->name('form-submissions.store');

    Route::get('/news', [EditorialController::class, 'news'])
        ->name('news');

    Route::get('/colunas', [EditorialController::class, 'columns'])
        ->name('columns');

    Route::get('/equipe', [TeamController::class, 'render'])
        ->name('team');

    Route::get('/radio', [RadioController::class, 'render'])
        ->name('radio');

    Route::patch('/radio/listener-month/{listenerMonth:uuid}/top-anime', [RadioController::class, 'updateListenerMonthTopAnime'])
        ->middleware(['oauth', 'throttle:profile-update'])
        ->name('radio.listener-month.top-anime.update');

    Route::get('/midias', [MediaController::class, 'render'])
        ->name('media');

    Route::get('/podcasts', [PodcastController::class, 'render'])
        ->name('podcasts');

    Route::get('/podcast/{podcast:slug}', [PodcastController::class, 'read'])
        ->name('podcast.read');

    Route::post('/podcast/{podcast:slug}/listen', [PodcastController::class, 'markAsListened'])
        ->middleware(['oauth', 'throttle:interactions'])
        ->name('podcast.listen.store');

    Route::post('/podcast/{podcast:slug}/comment', [PodcastController::class, 'storeComment'])
        ->middleware(['oauth', 'throttle:comments'])
        ->name('podcast.comment.store');

    Route::patch('/podcast/{podcast:slug}/comment/{comment}', [PodcastController::class, 'updateComment'])
        ->middleware(['oauth', 'throttle:comment-actions'])
        ->name('podcast.comment.update');

    Route::delete('/podcast/{podcast:slug}/comment/{comment}', [PodcastController::class, 'deleteComment'])
        ->middleware(['oauth', 'throttle:comment-actions'])
        ->name('podcast.comment.delete');

    Route::patch('/podcast/{podcast:slug}/comment/{comment}/approve', [PodcastController::class, 'approveComment'])
        ->middleware('auth')
        ->name('podcast.comment.approve');

    Route::patch('/podcast/{podcast:slug}/comment/{comment}/hide', [PodcastController::class, 'hideComment'])
        ->middleware('auth')
        ->name('podcast.comment.hide');

    Route::patch('/podcast/{podcast:slug}/comment/{comment}/restore', [PodcastController::class, 'restoreComment'])
        ->middleware('auth')
        ->name('podcast.comment.restore');

    Route::delete('/podcast/{podcast:slug}/comment/{comment}/moderate', [PodcastController::class, 'destroyComment'])
        ->middleware('auth')
        ->name('podcast.comment.destroy');

    Route::get('/buscar', [SearchController::class, 'render'])
        ->name('search');

    Route::get('/materia/{slug}', [ReadController::class, 'render'])
        ->name('post.read');

    Route::post('/materia/{post:slug}/reaction', [ReadController::class, 'storeReaction'])
        ->middleware(['oauth', 'throttle:interactions'])
        ->name('post.reaction.store');

    Route::post('/materia/{post:slug}/like', [ReadController::class, 'toggleLike'])
        ->middleware('throttle:interactions')
        ->name('post.like.toggle');

    Route::post('/materia/{post:slug}/comment', [ReadController::class, 'storeComment'])
        ->middleware(['oauth', 'throttle:comments'])
        ->name('post.comment.store');

    Route::patch('/materia/{post:slug}/comment/{comment}', [ReadController::class, 'updateComment'])
        ->middleware(['oauth', 'throttle:comment-actions'])
        ->name('post.comment.update');

    Route::delete('/materia/{post:slug}/comment/{comment}', [ReadController::class, 'deleteComment'])
        ->middleware(['oauth', 'throttle:comment-actions'])
        ->name('post.comment.delete');

    Route::patch('/materia/{post:slug}/comment/{comment}/approve', [ReadController::class, 'approveComment'])
        ->middleware('auth')
        ->name('post.comment.approve');

    Route::patch('/materia/{post:slug}/comment/{comment}/hide', [ReadController::class, 'hideComment'])
        ->middleware('auth')
        ->name('post.comment.hide');

    Route::patch('/materia/{post:slug}/comment/{comment}/restore', [ReadController::class, 'restoreComment'])
        ->middleware('auth')
        ->name('post.comment.restore');

    Route::delete('/materia/{post:slug}/comment/{comment}/moderate', [ReadController::class, 'destroyComment'])
        ->middleware('auth')
        ->name('post.comment.destroy');

    Route::post('/poll/option/{option:uuid}/vote', [MediaController::class, 'votePollOption'])
        ->middleware('throttle:interactions')
        ->name('poll.option.vote');

    Route::post('/midias/enigma/{enigmagame:uuid}/interaction', [MediaController::class, 'storeEnigmaGameInteraction'])
        ->middleware(['oauth', 'throttle:interactions'])
        ->name('enigmagame.interaction.store');

    Route::get('/review/{slug}', [ReadController::class, 'render'])
        ->name('review.read');

    Route::get('/event/{slug}', [ReadController::class, 'render'])
        ->name('event.read');

    Route::get('/evento/{slug}', [ReadController::class, 'render'])
        ->name('event.read.legacy');
});

Route::middleware(['oauth.resolve', 'inertia'])->group(function () {
    Route::patch('profile', [HomeController::class, 'updateOAuthAccountProfile'])
        ->middleware(['oauth', 'throttle:profile-update'])
        ->name('oauth.profile.update');
});

Route::middleware(['oauth.resolve', 'inertia'])->group(function () {
    Route::patch('member-profile', [HomeController::class, 'updateMemberProfile'])
        ->middleware('throttle:profile-update')
        ->name('member.profile.update');

    Route::post('member-logout', [HomeController::class, 'logoutMemberProfile'])
        ->name('member.profile.logout');
});
