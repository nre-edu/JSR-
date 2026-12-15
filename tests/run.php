<?php
declare(strict_types=1);

/*
 * JSR tests, no framework needed:  php tests/run.php
 *
 * Unit tests always run. Integration tests (fresh database + web installer + pages over HTTP)
 * run only when JSR_TEST_DB is set, e.g.
 *   JSR_TEST_DB="mysql://user:pass@127.0.0.1:3306/jsr_ci" php tests/run.php
 * WARNING: the integration tests DROP and recreate every table in that database.
 */

define('JSR_ROOT', dirname(__DIR__));
spl_autoload_register(static function (string $c): void {
    if (str_starts_with($c, 'Jsr\\')) {
        $f = JSR_ROOT . '/app/src/' . str_replace('\\', '/', substr($c, 4)) . '.php';
        if (is_file($f)) {
            require $f;
        }
    }
});
require JSR_ROOT . '/app/helpers.php';

use Jsr\App;
use Jsr\Installer;
use Jsr\Lang;
use Jsr\Router;

$failures = 0;
$count = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $failures, $count;
    $count++;
    if ($ok) {
        echo "  ok   $name\n";
    } else {
        $failures++;
        echo "  FAIL $name" . ($detail !== '' ? " — $detail" : '') . "\n";
    }
}

App::boot(['env' => 'production', 'default_lang' => 'ar', 'base_url' => 'https://jsr.example', 'storage_path' => sys_get_temp_dir()]);

echo "Language files\n";
$ar = require JSR_ROOT . '/lang/ar.php';
$en = require JSR_ROOT . '/lang/en.php';
check('ar and en have the same keys', array_keys($ar) == array_keys($en) || (!array_diff_key($ar, $en) && !array_diff_key($en, $ar)),
    'missing in en: ' . implode(',', array_keys(array_diff_key($ar, $en))) . ' / missing in ar: ' . implode(',', array_keys(array_diff_key($en, $ar))));
check('no empty strings', !in_array('', $ar, true) && !in_array('', $en, true));
$keysUsed = [];
foreach (array_merge(glob(JSR_ROOT . '/templates/*.php'), glob(JSR_ROOT . '/app/src/*/*.php'), glob(JSR_ROOT . '/app/src/*.php')) as $f) {
    preg_match_all("/\\bt\\('([a-z0-9_.]+)'/", (string) file_get_contents($f), $m);
    preg_match_all("/'((?:install|error|home|track|paper)\\.[a-z0-9_]+)'/", (string) file_get_contents($f), $m2);
    $keysUsed = array_merge($keysUsed, $m[1], $m2[1]);
}
$keysUsed = array_filter($keysUsed, static fn ($k) => !str_ends_with($k, '.')); // skip dynamic prefixes like 'track.'
$missing = array_diff(array_unique($keysUsed), array_keys($ar));
check('every literal key used in code exists', !$missing, implode(', ', $missing));

echo "Language detection\n";
check('saved cookie wins', Lang::detect(['jsr_lang' => 'en'], 'ar') === 'en');
check('bad cookie ignored', Lang::detect(['jsr_lang' => 'fr'], 'en-US,en;q=0.9') === 'en');
check('accept-language q values', Lang::detect([], 'fr;q=1, ar;q=0.4, en;q=0.8') === 'en');
check('default when nothing matches', Lang::detect([], 'fr, de') === 'ar');
check('empty header -> default', Lang::detect([], '') === 'ar');
Lang::set('xx');
check('unsupported set() falls back', Lang::current() === 'ar');
Lang::set('en');
check('t() with params', Lang::t('install.applied', ['list' => 'a, b']) === 'Applied: a, b');
check('t() unknown key returns key', Lang::t('nope.key') === 'nope.key');
check('dir', Lang::dir('ar') === 'rtl' && Lang::dir('en') === 'ltr');

echo "Helpers\n";
check('e() escapes', e('<a href="x">\'') === '&lt;a href=&quot;x&quot;&gt;&#039;');
check('loc() picks language', loc(['title_ar' => 'ع', 'title_en' => 'E'], 'title', 'ar') === 'ع');
check('loc() falls back', loc(['title_ar' => '', 'title_en' => 'E'], 'title', 'ar') === 'E');
check('lurl()', lurl('/x', 'ar') === '/ar/x');

echo "Router\n";
$r = new Router();
$r->get('/{lang}/', static fn (array $p) => 'home:' . $p['lang']);
$r->get('/{lang}/paper/{ref}', static fn (array $p) => 'paper:' . $p['ref']);
$r->post('/install', static fn (array $p) => 'post');
[$s, $h, $p] = $r->match('GET', '/en/');
check('match lang route', $s === 200 && $h($p) === 'home:en');
[$s] = $r->match('GET', '/fr/');
check('unknown lang is 404', $s === 404);
[$s, $h, $p] = $r->match('GET', '/ar/paper/JSR-2026-0001');
check('param route', $s === 200 && $h($p) === 'paper:JSR-2026-0001');
[$s] = $r->match('GET', '/install');
check('wrong method is 405', $s === 405);
[$s] = $r->match('GET', '/ar/paper/a/b');
check('param does not cross /', $s === 404);

echo "SQL splitter\n";
$parts = Installer::splitSql("-- c;\nCREATE TABLE a (x INT); /* b; */ INSERT INTO a VALUES ('x;y'), ('it''s'), ('a\\';b');\n# hash; comment\nSELECT 1");
check('statement count', count($parts) === 3, json_encode($parts));
check('quote with ; kept', str_contains($parts[1] ?? '', "'x;y'") && str_contains($parts[1] ?? '', "'a\\';b'"));
check('migrations parse', count(Installer::splitSql((string) file_get_contents(JSR_ROOT . '/database/migrations/001_initial_schema.sql'))) === 11);
check('admin validation', Installer::validateAdmin('A', 'a@b.co', 'short') === ['install.err_password'] && Installer::validateAdmin('A', 'a@b.co', str_repeat('x', 12)) === []);

// ---------------------------------------------------------------- integration
$dsn = getenv('JSR_TEST_DB');
if (!$dsn) {
    echo "\nIntegration tests skipped (set JSR_TEST_DB).\n";
} else {
    echo "Integration (database + HTTP)\n";
    $u = parse_url($dsn);
    $db = ['host' => $u['host'], 'port' => $u['port'] ?? 3306, 'name' => ltrim($u['path'], '/'), 'user' => urldecode($u['user'] ?? ''), 'pass' => urldecode($u['pass'] ?? '')];
    $pdo = new PDO("mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset=utf8mb4", $db['user'], $db['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $tbl) {
        $pdo->exec('DROP TABLE `' . str_replace('`', '', $tbl) . '`');
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');

    $tmp = sys_get_temp_dir() . '/jsr-test-' . bin2hex(random_bytes(4));
    mkdir($tmp . '/logs', 0777, true);
    $token = bin2hex(random_bytes(20));
    $port = 8100 + random_int(0, 800);
    $cfgFile = $tmp . '/config.php';
    file_put_contents($cfgFile, '<?php return ' . var_export([
        'env' => 'production', 'base_url' => "http://127.0.0.1:$port", 'default_lang' => 'ar',
        'db' => $db, 'storage_path' => $tmp, 'install_token' => $token,
    ], true) . ';');

    $cmd = sprintf('JSR_CONFIG=%s exec php -S 127.0.0.1:%d -t %s %s', escapeshellarg($cfgFile), $port, escapeshellarg(JSR_ROOT . '/public'), escapeshellarg(JSR_ROOT . '/public/index.php'));
    $proc = proc_open($cmd, [1 => ['file', '/dev/null', 'w'], 2 => ['file', $tmp . '/server.log', 'w']], $pipes);
    usleep(400000);

    $jar = $tmp . '/cookies';
    $http = static function (string $method, string $path, array $post = [], array $headers = []) use ($port, $jar): array {
        $ch = curl_init("http://127.0.0.1:$port$path");
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar,
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers, CURLOPT_TIMEOUT => 20]);
        if ($post) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
        }
        $raw = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $hs = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        return [$code, substr($raw, 0, $hs), substr($raw, $hs)];
    };
    $csrf = static fn (string $html): string => preg_match('/name="_csrf" value="([^"]+)"/', $html, $m) ? html_entity_decode($m[1]) : '';

    try {
        [$c, $h, $b] = $http('GET', '/ar/');
        check('home before install answers 503, not a crash', $c === 503 && str_contains($b, 'تعذر الاتصال'), "code $c");

        [$c, $h, $b] = $http('GET', '/install');
        check('installer page shows 2 pending migrations', $c === 200 && str_contains($b, '001_initial_schema.sql') && str_contains($b, '002_reference_data.sql'), "code $c");
        check('installer is noindex', str_contains($b, 'noindex'));
        $t = $csrf($b);

        [$c, , $b] = $http('POST', '/install', ['_csrf' => $t, 'token' => 'wrong', 'admin_name' => 'A', 'admin_email' => 'a@example.invalid', 'admin_password' => str_repeat('p', 14)]);
        check('wrong token refused', $c === 403);
        [$c, , $b] = $http('POST', '/install', ['_csrf' => 'bad', 'token' => $token]);
        check('bad CSRF refused', $c === 400);
        [$c, , $b] = $http('POST', '/install', ['_csrf' => $t, 'token' => $token, 'admin_name' => 'A', 'admin_email' => 'a@example.invalid', 'admin_password' => 'short']);
        check('short password refused before any change', $c === 422 && (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'papers'")->fetchColumn() === 0);
        [$c, , $b] = $http('POST', '/install', ['_csrf' => $t, 'token' => $token, 'admin_name' => 'Admin', 'admin_email' => 'Admin@Example.invalid', 'admin_password' => 'a long enough password']);
        check('install succeeds', $c === 200 && str_contains($b, '001_initial_schema.sql') && str_contains($b, 'install_token'), "code $c");

        check('9 categories', (int) $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn() === 9);
        check('9 rejection reasons', (int) $pdo->query('SELECT COUNT(*) FROM rejection_reasons')->fetchColumn() === 9);
        check('11 declarations, 1 per track-specific', (int) $pdo->query("SELECT COUNT(*) FROM declarations")->fetchColumn() === 11
            && (int) $pdo->query("SELECT COUNT(*) FROM declarations WHERE track <> 'all'")->fetchColumn() === 2);
        $admin = $pdo->query("SELECT email, password_hash, role FROM users")->fetchAll(PDO::FETCH_ASSOC);
        check('one admin, email lower-cased, password hashed', count($admin) === 1 && $admin[0]['email'] === 'admin@example.invalid' && password_verify('a long enough password', $admin[0]['password_hash']) && $admin[0]['role'] === 'admin');
        check('migrations recorded', (int) $pdo->query('SELECT COUNT(*) FROM schema_migrations')->fetchColumn() === 2);
        check('Arabic stored intact', $pdo->query("SELECT name_ar FROM categories WHERE slug='nurs'")->fetchColumn() === 'التمريض');

        [$c, , $b] = $http('GET', '/install');
        check('after install: nothing pending, no form', $c === 200 && str_contains($b, 'محدّثة') && !str_contains($b, 'name="token"'));

        [$c, $h, $b] = $http('GET', '/ar/');
        check('empty home in Arabic', $c === 200 && str_contains($b, 'lang="ar" dir="rtl"') && str_contains($b, 'لم يُنشر أي بحث بعد'), "code $c");
        check('security headers', str_contains($h, 'Content-Security-Policy:') && str_contains($h, 'X-Frame-Options: DENY'));
        check('language cookie saved', str_contains((string) file_get_contents($jar), "jsr_lang\tar"));

        // Demo papers, then the list shows only approved + published ones
        $inst = new Installer($pdo);
        $inst->loadDemo();
        [$c, , $b] = $http('GET', '/en/');
        check('English home lists 6 published papers', $c === 200 && substr_count($b, 'class="pc"') === 6 && str_contains($b, 'lang="en" dir="ltr"'));
        check('pending paper is hidden', !str_contains($b, 'JSR-2026-0004'));
        check('idea badge shown', str_contains($b, 'badge idea') && str_contains($b, 'Unreviewed idea'));
        check('English titles used', str_contains($b, 'Dating Arabic manuscripts'));
        check('category counts', str_contains($b, 'Medicine and Health Sciences <b>2</b>'));
        check('switch link to Arabic', str_contains($b, 'id="langBtn" href="/ar/"'));

        // Phase 2: filters, search, paper page, disclaimer, sitemap
        [$c, , $b] = $http('GET', '/en/?track=idea');
        check('track filter', $c === 200 && substr_count($b, 'class="pc"') === 1 && str_contains($b, 'noindex'));
        [$c, , $b] = $http('GET', '/en/?cat=med&plang=ar');
        check('category + language filter', substr_count($b, 'class="pc"') === 2);
        [$c, , $b] = $http('GET', '/ar/?q=' . rawurlencode('التمريض'));
        check('Arabic search', substr_count($b, 'class="pc"') === 1 && str_contains($b, 'JSR-2026-0005'));
        [$c, , $b] = $http('GET', '/en/?q=' . rawurlencode('<script>x'));
        check('search escaped, no results', $c === 200 && !str_contains($b, '<script>x') && str_contains($b, 'No published papers match'));
        [$c, , $b] = $http('GET', '/en/?cat=nope&track=zzz&page=-4');
        check('bad filters ignored', $c === 200 && substr_count($b, 'class="pc"') === 6);
        [$c, , $b] = $http('GET', '/en/?q=' . rawurlencode('%'));
        check('% is literal in search', $c === 200 && substr_count($b, 'class="pc"') < 6);
        $v0 = (int) $pdo->query("SELECT views FROM papers WHERE ref_code='JSR-2026-0005'")->fetchColumn();
        [$c, , $b] = $http('GET', '/ar/paper/JSR-2026-0005', [], ['User-Agent: Mozilla/5.0 test']);
        check('paper page (Arabic)', $c === 200 && str_contains($b, 'تنبيه صحي') && str_contains($b, 'id="ack"') && str_contains($b, 'Hourly nursing rounds'));
        check('view counted', (int) $pdo->query("SELECT views FROM papers WHERE ref_code='JSR-2026-0005'")->fetchColumn() === $v0 + 1);
        $http('GET', '/ar/paper/JSR-2026-0005', [], ['User-Agent: Googlebot/2.1']);
        $http('GET', '/ar/paper/JSR-2026-0005', [], ['User-Agent: Mozilla/5.0 test']);
        check('reload not counted again', (int) $pdo->query("SELECT views FROM papers WHERE ref_code='JSR-2026-0005'")->fetchColumn() === $v0 + 1);
        [$c] = $http('GET', '/en/?q=%ff%fe');
        check('invalid UTF-8 search does not crash', $c === 200);
        check('bot view not counted', (int) $pdo->query("SELECT views FROM papers WHERE ref_code='JSR-2026-0005'")->fetchColumn() === $v0 + 1);
        check('author email never shown', !str_contains($b, 'example.invalid'));
        [$c, , $b] = $http('GET', '/en/paper/JSR-2026-0003');
        check('hidden author', $c === 200 && str_contains($b, 'Author not disclosed'));
        [$c, , $b] = $http('GET', '/en/paper/JSR-2026-0007');
        check('idea paper page', $c === 200 && str_contains($b, 'Core idea') && str_contains($b, 'never submitted for publication'));
        [$c] = $http('GET', '/en/paper/JSR-2026-0004');
        check('pending paper is 404', $c === 404);
        [$c, $h] = $http('GET', '/en/paper/jsr-2026-0001');
        check('lower-case ref redirects', $c === 301 && str_contains($h, '/en/paper/JSR-2026-0001'));
        [$c] = $http('GET', '/en/paper/../../etc');
        check('junk ref is 404', $c === 404);
        [$c, , $b] = $http('GET', '/ar/disclaimer');
        check('disclaimer', $c === 200 && str_contains($b, 'حدود المسؤولية'));
        [$c, $h, $b] = $http('GET', '/sitemap.xml');
        check('sitemap lists 6 papers x 2 languages', $c === 200 && str_contains($h, 'application/xml') && substr_count($b, '/paper/JSR-') === 6 * 2 * 3);
        [$c, , $b] = $http('GET', '/robots.txt');
        check('robots.txt with absolute sitemap', $c === 200 && str_contains($b, "Sitemap: http://127.0.0.1:$port/sitemap.xml"));

        $http('GET', '/en/'); // last language visited = en
        [$c, $h] = $http('GET', '/', [], ['Accept-Language: fr']);
        check('/ redirects to saved language (cookie en)', $c === 302 && preg_match('#Location: /en/#i', $h) === 1, $h);

        [$c, , $b] = $http('GET', '/en/missing');
        check('404 page in English', $c === 404 && str_contains($b, 'Page not found'));

        [$c] = $http('POST', '/en/');
        check('POST on page is 405', $c === 405);

        $html = '<form>' . $b;
        check('no PHP warnings leaked', !preg_match('/(Warning|Notice|Deprecated|Fatal error)/', $html));

        // Turning the token off hides the installer
        file_put_contents($cfgFile, str_replace($token, '', (string) file_get_contents($cfgFile)));
        sleep(3); // opcache re-reads changed files after opcache.revalidate_freq (2 s by default)
        [$c] = $http('GET', '/install');
        check('installer 404 when token is empty', $c === 404);
    } finally {
        proc_terminate($proc);
        proc_close($proc);
        $log = @file_get_contents($tmp . '/server.log');
        if ($log && preg_match('/(PHP (Warning|Notice|Deprecated|Fatal))/', $log)) {
            check('no PHP errors in server log', false, $log);
        }
    }
}

echo "\n$count checks, $failures failed\n";
exit($failures ? 1 : 0);
