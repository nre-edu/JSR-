<?php
declare(strict_types=1);

/*
 * JSR command line tool.
 *   php bin/jsr.php status               show applied and pending migrations
 *   php bin/jsr.php migrate              apply pending migrations
 *   php bin/jsr.php create-admin EMAIL "NAME"   password read from JSR_ADMIN_PASSWORD or typed in
 *   php bin/jsr.php demo                 load fictional demo papers (env = development only)
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

use Jsr\App;
use Jsr\Db;
use Jsr\Installer;

$cmd = $argv[1] ?? 'help';

try {
    $installer = new Installer(Db::pdo());
    switch ($cmd) {
        case 'status':
            echo "Applied:\n";
            foreach ($installer->applied() as $m) {
                echo "  $m\n";
            }
            echo "Pending:\n";
            foreach ($installer->pending() as $m) {
                echo "  $m\n";
            }
            echo 'Admin account: ' . ($installer->adminExists() ? 'yes' : 'no') . "\n";
            break;

        case 'migrate':
            $done = $installer->migrate();
            echo $done ? 'Applied: ' . implode(', ', $done) . "\n" : "Nothing to apply.\n";
            break;

        case 'create-admin':
            $email = $argv[2] ?? '';
            $name = $argv[3] ?? '';
            $password = getenv('JSR_ADMIN_PASSWORD') ?: '';
            if ($password === '') {
                fwrite(STDOUT, 'Password (min ' . Installer::MIN_PASSWORD . ' chars): ');
                if (DIRECTORY_SEPARATOR === '/') {
                    shell_exec('stty -echo');
                }
                $password = rtrim((string) fgets(STDIN), "\r\n");
                if (DIRECTORY_SEPARATOR === '/') {
                    shell_exec('stty echo');
                }
                echo "\n";
            }
            $id = $installer->createAdmin($name, $email, $password);
            echo "Admin created (id $id).\n";
            break;

        case 'demo':
            if (!App::isDev()) {
                throw new RuntimeException("Refused: demo data loads only when config env = 'development'.");
            }
            $n = $installer->loadDemo();
            echo "Demo data loaded ($n statements).\n";
            break;

        default:
            echo "Usage: php bin/jsr.php status|migrate|create-admin EMAIL \"NAME\"|demo\n";
            exit($cmd === 'help' ? 0 : 1);
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Error: ' . $e->getMessage() . "\n");
    exit(1);
}
