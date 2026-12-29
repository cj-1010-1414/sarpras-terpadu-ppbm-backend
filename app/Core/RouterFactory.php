<?php

declare(strict_types=1);

namespace App\Core;

use Nette;
use Nette\Application\Routers\RouteList;

final class RouterFactory
{
    use Nette\StaticClass;

    public static function createRouter(): RouteList
    {
        $router = new RouteList;

        // Auth Pages
        $router->addRoute('masuk', 'Sign:in');
        $router->addRoute('daftar', 'Sign:up');
        $router->addRoute('lupa-password', 'Sign:forgotPassword');
        $router->addRoute('keluar', 'Sign:out');

        // Admin Pages
        $router->addRoute('admin', 'Admin:default');
        $router->addRoute('admin/kelola-akun', 'UserManagement:default');
        $router->addRoute('admin/profil', 'Admin:profile');
        $router->addRoute('admin/notifikasi', 'Admin:notification');
        $router->addRoute('admin/laporan-kerja-bakti', 'Admin:communityServiceReport');

        $router->addRoute('<presenter>/<action>[/<id>]', 'Home:default');

        return $router;
    }
}
