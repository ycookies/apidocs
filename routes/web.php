<?php

use DcatPlus\Apidocs\Http\DocsController;
use Illuminate\Support\Facades\Route;

Route::group([
    'middleware' => ['web'],
], function () {
    Route::get(config('apidocs.ui_path', config('apidocs.route.docs', 'docs/apidocs')).'/unlock', [DocsController::class, 'passwordForm'])
        ->name('apidocs.password.form');
    Route::post(config('apidocs.ui_path', config('apidocs.route.docs', 'docs/apidocs')).'/unlock', [DocsController::class, 'unlock'])
        ->name('apidocs.password.unlock');
});

Route::group([
    'middleware' => config('apidocs.middleware', config('apidocs.route.middleware', ['web'])),
], function () {
    Route::get(config('apidocs.ui_path', config('apidocs.route.docs', 'docs/apidocs')), [DocsController::class, 'ui']);
    Route::get(config('apidocs.json_path', config('apidocs.route.json', 'docs/apidocs.json')), [DocsController::class, 'json']);
});
