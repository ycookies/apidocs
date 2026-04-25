<?php

use DcatPlus\Apidocs\Http\DocsController;
use Illuminate\Support\Facades\Route;

Route::group([
    'middleware' => config('apidocs.middleware', config('apidocs.route.middleware', ['web'])),
], function () {
    Route::get(config('apidocs.ui_path', config('apidocs.route.docs', 'docs/apidocs')), [DocsController::class, 'ui']);
    Route::get(config('apidocs.json_path', config('apidocs.route.json', 'docs/apidocs.json')), [DocsController::class, 'json']);
});
