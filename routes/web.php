<?php

/** @var \Illuminate\Routing\Router $router */

use Laravolt\Platform\Controllers\DumpRequestController;
use Laravolt\Platform\Enums\Permission;

/** @var \Illuminate\Support\Facades\Route $router */
$router = app('router');

$router->group(
    [
        'middleware' => config('laravolt.platform.middleware'),
        'prefix' => 'platform',
        'as' => 'platform::',
    ],
    function (\Illuminate\Routing\Router $router) {
        $router->group(['prefix' => 'playground'], function (\Illuminate\Routing\Router $router) {
            $router->view('ui', 'laravolt::playground.ui')->name('playground.ui');
            $router->view('form', 'laravolt::playground.form')->name('playground.form');
            $router->view('article', 'laravolt::playground.article')->name('playground.article');
        });
        $router->get('settings', [\Laravolt\Platform\Controllers\SettingsController::class, 'edit'])
            ->middleware('can:'.Permission::MANAGE_SETTINGS)
            ->name('settings.edit');
        $router->put('settings', [\Laravolt\Platform\Controllers\SettingsController::class, 'update'])
            ->middleware('can:'.Permission::MANAGE_SETTINGS)
            ->name('settings.update');

        $router->view('check', 'laravolt::platform.check')->name('check');
        $router->any('dump', DumpRequestController::class)->name('dump');
    }
);
