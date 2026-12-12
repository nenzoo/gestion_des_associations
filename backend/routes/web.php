<?php

use App\Services\CoverImageStorageService;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/storage/{folder}/{filename}', function (string $folder, string $filename) {
    if (str_contains($filename, '..')) {
        abort(404);
    }

    $relativePath = "{$folder}/{$filename}";

    if (! Storage::disk(CoverImageStorageService::DISK)->exists($relativePath)) {
        abort(404);
    }

    return Storage::disk(CoverImageStorageService::DISK)->response($relativePath, null, [
        'Cache-Control' => 'public, max-age=86400',
    ]);
})
    ->whereIn('folder', [
        CoverImageStorageService::DIRECTORY_EVENEMENTS,
        CoverImageStorageService::DIRECTORY_ANNONCES,
    ])
    ->where('filename', '[A-Za-z0-9._-]+');
