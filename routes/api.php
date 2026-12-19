<?php

use App\Http\Controllers\Api\BibleController;
use App\Http\Controllers\Api\BookController;
use App\Http\Controllers\Api\ChapterController;
use App\Http\Controllers\Api\SearchController;
use App\Http\Controllers\Api\VerseController;
use Illuminate\Support\Facades\Route;

// =======================================
// BIBLE API ROUTES
// =======================================

// Search endpoints
Route::get('/search', [SearchController::class, 'search'])->middleware('throttle:search')->name('api.search');

// General Bible endpoints
Route::get('/capabilities', [BibleController::class, 'capabilities'])->name('api.capabilities');
Route::get('/verses', VerseController::class)->name('api.verses.index');
Route::get('/chapters', [ChapterController::class, 'index'])->name('api.chapters.index');

// Books API
Route::get('/books', [BookController::class, 'index'])->name('api.books.index');
Route::get('/books/{bookOsisId}', [BookController::class, 'show'])->name('api.books.show');
Route::get('/books/{bookOsisId}/chapters', [BookController::class, 'chapters'])->name('api.books.chapters');

// Chapters API (nested under books)
Route::get('/books/{bookOsisId}/chapters/{chapterNumber}', [ChapterController::class, 'show'])->where('chapterNumber', '[1-9][0-9]{0,2}')->name('api.chapters.show');
Route::get('/books/{bookOsisId}/chapters/{chapterNumber}/verses', [ChapterController::class, 'verses'])->whereNumber('chapterNumber')->name('api.chapters.verses');
Route::get('/books/{bookOsisId}/chapters/{chapterNumber}/verses/{verseNumber}', [ChapterController::class, 'verse'])->whereNumber(['chapterNumber', 'verseNumber'])->name('api.chapters.verse');
