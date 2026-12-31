<?php

use App\Http\Controllers\Admin\StaffLanguageController;
use App\Http\Controllers\Site\AdsTxtController;
use App\Http\Controllers\Site\ArticleController;
use App\Http\Controllers\Site\CategoryController;
use App\Http\Controllers\Site\FeedController;
use App\Http\Controllers\Site\HomeController;
use App\Http\Controllers\Site\LiveController;
use App\Http\Controllers\Site\NewsletterController;
use App\Http\Controllers\Site\NewsSitemapController;
use App\Http\Controllers\Site\PageController;
use App\Http\Controllers\Site\RootRedirectController;
use App\Http\Controllers\Site\SearchController;
use App\Http\Controllers\Site\SeenController;
use App\Http\Controllers\Site\SitemapController;
use App\Http\Controllers\Site\TagController;
use App\Http\Controllers\Site\WriterController;
use App\Models\Page;
use Illuminate\Support\Facades\Route;

// Public site. No reader accounts in v1: the only login is the staff panel at /admin.
// Every public page lives under /ar or /en; "/" just picks one.
Route::get('/', RootRedirectController::class)->name('root');
// Staff panel language (user menu and login page); the panel itself is Filament's, under /admin.
Route::get('/admin/language/{locale}', StaffLanguageController::class)
    ->where('locale', 'ar|en')
    ->middleware('throttle:30,1')
    ->name('admin.language');
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
// Authorized digital sellers (AdSense), built from the configured publisher id; 404 without one.
Route::get('/ads.txt', AdsTxtController::class)->name('ads-txt');
// Google News: the last two days' stories only (the main sitemap above lists all of them).
Route::get('/news-sitemap.xml', NewsSitemapController::class)->name('news-sitemap');
Route::post('/newsletter', [NewsletterController::class, 'subscribe'])
    ->middleware('throttle:newsletter')
    ->name('newsletter.subscribe');
Route::get('/newsletter/unsubscribe/{token}', [NewsletterController::class, 'unsubscribe'])
    ->where('token', '[A-Za-z0-9]{40}')
    ->name('newsletter.unsubscribe');
Route::post('/newsletter/unsubscribe/{token}', [NewsletterController::class, 'confirmUnsubscribe'])
    ->middleware('throttle:newsletter')
    ->where('token', '[A-Za-z0-9]{40}')
    ->name('newsletter.unsubscribe.confirm');

Route::prefix('{locale}')
    ->where(['locale' => 'ar|en'])
    // page-cache: anonymous readers get a saved copy of the page (App\Http\Middleware\CachePublicPages).
    ->middleware(['locale', 'page-cache'])
    ->group(function () {
        Route::get('/', HomeController::class)->name('home');
        // The page's script reports that a person opened it: page views, visitors and story reads are counted here only.
        Route::post('/seen', SeenController::class)->middleware('throttle:seen')->name('seen');
        Route::get('/category/{slug}', CategoryController::class)->name('category');
        // Every story with one keyword (tag), newest first: the home page's "top event" banner leads here.
        Route::get('/tag/{slug}', TagController::class)->name('tag');
        // {idSlug} = "12-some-headline". The numeric id is the identity; the slug is cosmetic.
        Route::get('/news/{idSlug}', ArticleController::class)
            ->where('idSlug', '[0-9]+(?:-.*)?')
            ->name('article');
        // Search scans article bodies with LIKE: cap it per IP so one client cannot pin the shared CPU.
        // All of one writer's stories. {idSlug} = "7-writer-name": the user id is the identity, the name is cosmetic.
        Route::get('/writer/{idSlug}', WriterController::class)
            ->where('idSlug', '[0-9]+(?:-.*)?')
            ->name('writer');
        Route::get('/search', SearchController::class)->middleware('throttle:30,1')->name('search');
        Route::get('/feed.xml', FeedController::class)->name('feed');
        // Static pages (About, Privacy...). The slug shape is the one the staff form enforces.
        Route::get('/page/{slug}', PageController::class)->where('slug', Page::SLUG_PATTERN)->name('page');
        // Embedded YouTube/Vimeo broadcasts by governorate; optional ?g=<governorate slug>.
        Route::get('/live', LiveController::class)->name('live');
    });
