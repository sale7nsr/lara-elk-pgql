<?php

use App\Http\Controllers\ArticleController;
use App\Http\Controllers\AuthorController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\SearchController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::get('/articles',         [ArticleController::class, 'index'])->name('articles.index');
Route::get('/articles/{slug}',  [ArticleController::class, 'show'])->name('articles.show');

Route::get('/authors',          [AuthorController::class, 'index'])->name('authors.index');
Route::get('/authors/{id}',     [AuthorController::class, 'show'])->whereNumber('id')->name('authors.show');

Route::get('/categories',        [CategoryController::class, 'index'])->name('categories.index');
Route::get('/categories/{slug}', [CategoryController::class, 'show'])->name('categories.show');

Route::get('/search', [SearchController::class, 'page'])->name('search');

Route::prefix('api')->group(function () {
    Route::get('/search',         [SearchController::class, 'global']);
    Route::get('/search/{type}',  [SearchController::class, 'model']);
});
