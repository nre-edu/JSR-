<?php
declare(strict_types=1);

namespace Jsr\Controller;

use Jsr\App;
use Jsr\Db;
use Jsr\Http;
use Jsr\Installer;
use Jsr\View;

/**
 * Web installer and migration runner for hosting without SSH.
 * It does not exist (404) unless config 'install_token' holds at least 32 characters.
 */
final class InstallController
{
    public static function enabled(): bool
    {
        return strlen((string) App::config('install_token', '')) >= 32;
    }

    public static function form(array $params = []): string
    {
        if (!self::enabled()) {
            return ErrorController::notFound();
        }
        return self::page([]);
    }

    public static function submit(array $params = []): string
    {
        if (!self::enabled()) {
            return ErrorController::notFound();
        }
        if (!Http::checkCsrf($_POST['_csrf'] ?? null)) {
            http_response_code(400);
            return self::page(['errors' => ['install.err_csrf']]);
        }
        if (!hash_equals((string) App::config('install_token'), (string) ($_POST['token'] ?? ''))) {
            App::log('install: wrong token', ['ip' => $_SERVER['REMOTE_ADDR'] ?? '']);
            http_response_code(403);
            return self::page(['errors' => ['install.err_token']]);
        }

        $name = trim((string) ($_POST['admin_name'] ?? ''));
        $email = trim((string) ($_POST['admin_email'] ?? ''));
        $password = (string) ($_POST['admin_password'] ?? '');

        try {
            $installer = new Installer(Db::pdo());
            $needAdmin = !$installer->adminExists();
            // Validate the admin fields before touching the database, so a typo changes nothing.
            if ($needAdmin && ($errors = Installer::validateAdmin($name, $email, $password))) {
                http_response_code(422);
                return self::page(['errors' => $errors, 'old' => compact('name', 'email')]);
            }
            $applied = $installer->migrate();
            $adminCreated = false;
            if ($needAdmin) {
                $installer->createAdmin($name, $email, $password);
                $adminCreated = true;
            }
            App::log('install: run', ['applied' => $applied, 'admin_created' => $adminCreated]);
            return self::page([
                'done' => true,
                'applied' => $applied,
                'adminCreated' => $adminCreated,
            ]);
        } catch (\Throwable $e) {
            App::log('install: failed', ['error' => $e->getMessage()]);
            http_response_code(500);
            return self::page(['errors' => ['install.err_failed'], 'detail' => App::isDev() ? $e->getMessage() : null]);
        }
    }

    private static function page(array $vars): string
    {
        header('Cache-Control: no-store');
        $state = ['pending' => [], 'adminExists' => false, 'dbOk' => true];
        try {
            $i = new Installer(Db::pdo());
            $state = ['pending' => $i->pending(), 'adminExists' => $i->adminExists(), 'dbOk' => true];
        } catch (\Throwable $e) {
            $state['dbOk'] = false;
            App::log('install: database unavailable', ['error' => $e->getMessage()]);
        }
        return View::render('install', $vars + $state + [
            'title' => t('install.title'),
            'page' => 'install',
            'noindex' => true,
        ]);
    }
}
