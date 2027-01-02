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
        $router->addRoute('admin/kelola-akun', 'Admin:userManagement');
        $router->addRoute('admin/profil', 'Admin:profile');
        $router->addRoute('admin/notifikasi', 'Admin:notification');
        $router->addRoute('admin/laporan-kerja-bakti', 'Admin:communityServiceReport');
        $router->addRoute('admin/laporan-kebutuhan', 'Admin:necessityReport');
        $router->addRoute('admin/peralatan-perlengkapan', 'Admin:toolEquipment');
        $router->addRoute('admin/program-kerja', 'Admin:workProgram');
        $router->addRoute('admin/ruang-area', 'Admin:roomArea');
        $router->addRoute('admin/sub-bidang', 'Admin:division');
        $router->addRoute('admin/pengurus-peran', 'Admin:administratorRole');
        // Admin Form Pages
        $router->addRoute('admin/laporan-kerja-bakti/tulis[/<id \d+>]', 'AdminForms:communityServiceReport');
        $router->addRoute('admin/laporan-kebutuhan/tulis', 'AdminForms:necessityReport');
        $router->addRoute('admin/peralatan-perlengkapan/tambah', 'AdminForms:toolEquipment');
        $router->addRoute('admin/ruang-area/tambah', 'AdminForms:roomArea');
        $router->addRoute('admin/sub-bidang/tambah', 'AdminForms:division');

        // Front Pages
        $router->addRoute('', 'Front:default');
        $router->addRoute('blog-kerja-bakti', 'Front:communityService');
        $router->addRoute('struktur-kepengurusan', 'Front:organizationalStructure');

        // Catch All Routes
        $router->addRoute('<presenter>/<action>[/<id>]', 'Front:default');

        return $router;
    }
}
