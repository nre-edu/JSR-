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
$keysUsed = array_filter($keysUsed, static fn ($k) => !str_ends_with($k, '.') && !str_ends_with($k, '_')); // skip dynamic prefixes like 'track.'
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
        'db' => $db, 'storage_path' => $tmp, 'install_token' => $token, 'open_all_sections' => true, 'submit_min_seconds' => 2,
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
            $multipart = (bool) array_filter($post, static fn ($v) => $v instanceof CURLFile);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $multipart ? $post : http_build_query($post));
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
        check('migrations recorded', (int) $pdo->query('SELECT COUNT(*) FROM schema_migrations')->fetchColumn() === count(glob(JSR_ROOT . '/database/migrations/*.sql')));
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
        check('demo rows flagged is_demo on load', (int) $pdo->query('SELECT COUNT(*) FROM papers WHERE is_demo = 1')->fetchColumn() === 7);
        check('every demo card carries the stamp', substr_count($b, 'class="demo-stamp"') === 6 && substr_count($b, '>Fictional example<') === 6);
        // Migration 006's UPDATE (demo ref codes + @example.invalid corresponding author) finds the same rows again
        $mark006 = array_values(array_filter(Installer::splitSql((string) file_get_contents(JSR_ROOT . '/database/migrations/006_demo_flag.sql')), static fn ($q) => str_starts_with($q, 'UPDATE')));
        $pdo->exec('UPDATE papers SET is_demo = 0');
        $pdo->exec($mark006[0]);
        check('migration 006 marks exactly the 7 demo papers', count($mark006) === 1 && (int) $pdo->query('SELECT COUNT(*) FROM papers WHERE is_demo = 1')->fetchColumn() === 7);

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
        [$c, , $b] = $http('GET', '/ar/');
        check('Arabic demo cards carry the stamp', $c === 200 && substr_count($b, '<span class="demo-stamp">بحث وهمي للمثال</span>') === 6);
        [$c, , $b] = $http('GET', '/ar/paper/JSR-2026-0001');
        check('demo paper page: stamp and note near the title', $c === 200 && str_contains($b, '<p class="demo-stamp big">بحث وهمي للمثال</p>') && str_contains($b, 'class="demo-note"') && strpos($b, 'demo-stamp big') < strpos($b, '<h1'));
        check('demo paper page is noindex, no canonical', str_contains($b, '<meta name="robots" content="noindex,nofollow">') && !str_contains($b, 'rel="canonical"'));
        [$c, $h, $b] = $http('GET', '/sitemap.xml');
        check('sitemap leaves out the 6 published demo papers', $c === 200 && str_contains($h, 'application/xml') && substr_count($b, '/paper/JSR-') === 0 && substr_count($b, '<url>') === 2 * 2);
        [$c, , $b] = $http('GET', '/robots.txt');
        check('robots.txt with absolute sitemap', $c === 200 && str_contains($b, "Sitemap: http://127.0.0.1:$port/sitemap.xml"));


        // Phase 3: submission form, uploads, PDF download, reader reports
        file_put_contents($tmp . '/paper.pdf', "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
        file_put_contents($tmp . '/fake.pdf', "<?php echo 'x'; ?>");
        file_put_contents($tmp . '/proof.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
        $words = static fn (int $n, string $w = 'word'): string => implode(' ', array_fill(0, $n, $w));
        [$c, , $b] = $http('GET', '/en/submit');
        check('submit form renders', $c === 200 && str_contains($b, 'enctype="multipart/form-data"') && str_contains($b, 'name="website"'), "code $c");
        check('submit link in nav', str_contains($b, 'href="/en/submit"'));
        $declIds = $pdo->query("SELECT id, track FROM declarations")->fetchAll(PDO::FETCH_KEY_PAIR);
        $stamp = static fn (string $html): string => preg_match('/name="form_stamp" value="([^"]+)"/', $html, $m) ? $m[1] : '';
        $form = static function (string $track, array $over = []) use ($csrf, &$b, $stamp, $declIds, $words, $tmp): array {
            $f = ['_csrf' => $csrf($b), 'form_stamp' => $stamp($b), 'track' => $track, 'why_publish' => 'Readers learn how a small sample misleads.',
                'title_ar' => 'عنوان تجريبي', 'title_en' => 'A test title', 'category' => 'med', 'language' => 'en',
                'abstract_ar' => $words(160, 'كلمة'), 'abstract_en' => $words(160), 'keywords' => 'one, two, three',
                'research_type' => 'review', 'ai_level' => 'assist', 'ai_tools' => 'Some assistant',
                'author_name' => 'Test Author', 'affiliation' => 'Test University', 'author_email' => 'Author@Example.invalid',
                'orcid' => '0000-0002-1825-0097', 'show_author' => '1', 'coauthors' => "Co One | Uni | co1@example.invalid",
                'human_subjects' => '0', 'coi' => 'None', 'license' => 'CC BY 4.0', 'signature' => 'test  author',
                'file' => new CURLFile($tmp . '/paper.pdf', 'application/pdf', 'paper.pdf')];
            if ($track === 'rejected') {
                $f += ['venue_type' => 'journal', 'venue_name' => 'Some Journal', 'rejected_on' => '2025-05-01',
                    'rejection_stage' => 'review', 'reasons[0]' => 'method', 'rejection_summary' => $words(120),
                    'proof' => new CURLFile($tmp . '/proof.png', 'image/png', 'proof.png')];
            } else {
                $f += ['idea_sentence' => 'One line idea', 'core_idea' => 'The idea', 'expected_rejection' => 'No data', 'limitations' => 'Many'];
            }
            $i = 0;
            foreach ($declIds as $id => $t) {
                if ($t === 'all' || $t === $track) {
                    $f['decl[' . $i++ . ']'] = (string) $id;
                }
            }
            return array_merge($f, $over);
        };
        [$c, , $b2] = $http('POST', '/en/submit', $form('rejected'));
        check('posting at once is treated as a bot', $c === 400 && str_contains($b2, t('v.bot')), "code $c");
        check('forged form stamp is a bot', $http('POST', '/en/submit', $form('rejected', ['form_stamp' => '1700000000.' . str_repeat('a', 32)]))[0] === 400);
        sleep(2);
        [$c, , $b2] = $http('POST', '/en/submit', $form('rejected', ['website' => 'http://spam']));
        check('honeypot refused', $c === 400);
        [$c, , $b2] = $http('POST', '/en/submit', $form('rejected', ['_csrf' => 'bad']));
        check('submit bad CSRF refused, files asked again', $c === 400 && str_contains($b2, e(t('v.files_again'))));
        check('expired form keeps its original stamp', $stamp($b2) === $stamp($b));
        [$c, , $b2] = $http('POST', '/en/submit', $form('rejected', ['decl[x][0]' => '1', 'reasons[y][0]' => 'z', 'coauthors' => "A | U | author@example.invalid"]));
        check('nested arrays and duplicate co-author: clean 422', $c === 422 && str_contains($b2, e(t('v.coauthor_dup', ['n' => 1]))), "code $c");
        $before = (int) $pdo->query('SELECT COUNT(*) FROM papers')->fetchColumn();
        [$c, , $b2] = $http('POST', '/en/submit', $form('rejected', ['abstract_en' => $words(20), 'reasons[0]' => 'nope', 'signature' => 'Someone Else',
            'file' => new CURLFile($tmp . '/fake.pdf', 'application/pdf', 'fake.pdf')]));
        check('invalid submission: 422 with messages', $c === 422 && str_contains($b2, 'aria-invalid="true"') && str_contains($b2, 'role="alert"'), "code $c");
        check('invalid submission keeps typed text', str_contains($b2, 'Readers learn how a small sample misleads.'));
        check('fake PDF refused by content', str_contains($b2, e(t('v.file_type', ['field' => rtrim(t('sub.file'), ' *'), 'mb' => 10]))));
        check('nothing saved on error', (int) $pdo->query('SELECT COUNT(*) FROM papers')->fetchColumn() === $before);
        [$c, $h] = $http('POST', '/en/submit', $form('rejected'));
        check('valid rejected submission redirects to done', $c === 303 && str_contains($h, '/en/submit/done'), "code $c");
        $new = $pdo->query("SELECT * FROM papers ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        check('saved unconfirmed with next reference', $new['status'] === 'incomplete' && strlen((string) $new['confirm_hash']) === 64 && $new['ref_code'] === 'JSR-' . gmdate('Y') . '-' . sprintf('%04d', $before + 1), $new['ref_code']);
        check('idea fields cleared on rejected track', $new['idea_sentence'] === null && $new['venue_name'] === 'Some Journal');
        check('files stored outside the web root', is_file($tmp . '/uploads/' . $new['file_path']) && is_file($tmp . '/uploads/' . $new['proof_path']) && str_ends_with($new['proof_path'], '.png'));
        $auth = $pdo->query("SELECT email, is_corresponding, consent_token FROM authors WHERE paper_id = {$new['id']} ORDER BY sort_order")->fetchAll(PDO::FETCH_ASSOC);
        check('author + co-author saved, email lower-cased, consent token', count($auth) === 2 && $auth[0]['email'] === 'author@example.invalid' && strlen((string) $auth[1]['consent_token']) === 64);
        check('reasons and declarations saved', (int) $pdo->query("SELECT COUNT(*) FROM paper_reasons WHERE paper_id = {$new['id']}")->fetchColumn() === 1
            && (int) $pdo->query("SELECT COUNT(*) FROM paper_declarations WHERE paper_id = {$new['id']}")->fetchColumn() === count(array_filter($declIds, static fn ($t) => $t !== 'idea')));
        [$c, $h] = $http('POST', '/en/submit', $form('rejected'));
        check('double submit stores nothing new, same receipt', $c === 303 && (int) $pdo->query('SELECT COUNT(*) FROM papers')->fetchColumn() === $before + 1);
        [$c, , $b2] = $http('GET', '/en/submit/done');
        check('done page shows reference', $c === 200 && str_contains($b2, $new['ref_code']));
        check('done page asks to confirm by email', str_contains($b2, e(t('sub.thanks', ['ref' => $new['ref_code']]))));
        $linkOf = static function (int $paperId) use ($pdo): string {
            $body = (string) $pdo->query("SELECT body FROM mail_outbox WHERE paper_id = $paperId AND subject LIKE '%" . 'Confirm' . "%' ORDER BY id DESC LIMIT 1")->fetchColumn();
            return preg_match('#(/en/submit/confirm/[a-f0-9]{64})#', $body, $m) ? $m[1] : '';
        };
        $mailsNew = $pdo->query("SELECT to_email, status FROM mail_outbox WHERE paper_id = {$new['id']}")->fetchAll(PDO::FETCH_ASSOC);
        check('confirmation email written once (no resend within 10 minutes)', count($mailsNew) === 1 && $mailsNew[0]['to_email'] === 'author@example.invalid' && $mailsNew[0]['status'] === 'manual');
        $confirm = $linkOf((int) $new['id']);
        check('only the latest confirmation link works', $confirm !== '' && $pdo->query("SELECT confirm_hash FROM papers WHERE id = {$new['id']}")->fetchColumn() === hash('sha256', substr($confirm, -64)));
        $pdo->exec("UPDATE mail_outbox SET created_at = UTC_TIMESTAMP() - INTERVAL 11 MINUTE WHERE paper_id = {$new['id']}");
        [, , $bx] = $http('GET', '/en/submit');
        sleep(2);
        $http('POST', '/en/submit', $form('rejected'));
        check('duplicate after 10 minutes re-sends a fresh link, old one dies', (int) $pdo->query("SELECT COUNT(*) FROM mail_outbox WHERE paper_id = {$new['id']}")->fetchColumn() === 2
            && $linkOf((int) $new['id']) !== $confirm);
        $confirm = $linkOf((int) $new['id']);
        [$c, , $b2] = $http('GET', '/en/editor?status=pending');
        check('unconfirmed paper not in any editor queue', !str_contains((string) $pdo->query("SELECT status FROM papers WHERE id = {$new['id']}")->fetchColumn(), 'pending'));
        [$c, $h, $b2] = $http('GET', $confirm);
        check('confirm page shows a button, GET changes nothing', $c === 200 && str_contains($b2, 'name="_csrf"') && $pdo->query("SELECT status FROM papers WHERE id = {$new['id']}")->fetchColumn() === 'incomplete');
        [$c, $h] = $http('POST', $confirm, ['_csrf' => $csrf($b2)]);
        check('confirmed: now pending for the editor', $c === 303 && $pdo->query("SELECT status FROM papers WHERE id = {$new['id']}")->fetchColumn() === 'pending'
            && $pdo->query("SELECT confirm_hash FROM papers WHERE id = {$new['id']}")->fetchColumn() === null);
        [$c, , $b2] = $http('GET', $confirm . '?ok=1');
        check('thank-you after confirming', $c === 200 && str_contains($b2, e(t('sub.confirm_done'))));
        check('used link no longer works', $http('GET', $confirm)[0] === 404 && $http('POST', $confirm, ['_csrf' => $csrf($b2)])[0] === 404);
        check('bad link 404', $http('GET', '/en/submit/confirm/' . str_repeat('a', 64))[0] === 404);
        check('pending submission not public', $http('GET', '/en/paper/' . $new['ref_code'])[0] === 404);
        // Old unconfirmed submissions are purged with their files on the next submission
        $pdo->exec("INSERT INTO papers (ref_code, track, why_publish, title_ar, title_en, category_id, language, abstract_ar, abstract_en, file_path, keywords, research_type, ai_level, human_subjects, coi, signature, status, submitted_at)
                    SELECT 'JSR-1999-0001', track, why_publish, title_ar, title_en, category_id, language, abstract_ar, abstract_en, '1999/01/" . str_repeat('b', 32) . ".pdf', keywords, research_type, ai_level, human_subjects, coi, signature, 'incomplete', UTC_TIMESTAMP() - INTERVAL 8 DAY FROM papers WHERE id = {$new['id']}");
        @mkdir($tmp . '/uploads/1999/01', 0777, true);
        file_put_contents($tmp . '/uploads/1999/01/' . str_repeat('b', 32) . '.pdf', '%PDF-');

        [$c, , $b] = $http('GET', '/en/submit');
        sleep(2);
        [$c, $h] = $http('POST', '/en/submit', $form('idea', ['venue_name' => 'should be dropped']));
        check('valid idea submission', $c === 303, "code $c");
        $idea = $pdo->query("SELECT * FROM papers ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        check('idea saved without proof or venue', $idea['track'] === 'idea' && $idea['proof_path'] === null && $idea['venue_name'] === null);
        check('old unconfirmed submission purged with its file', (int) $pdo->query("SELECT COUNT(*) FROM papers WHERE ref_code = 'JSR-1999-0001'")->fetchColumn() === 0
            && !is_file($tmp . '/uploads/1999/01/' . str_repeat('b', 32) . '.pdf'));
        [$c, , $b] = $http('GET', '/en/submit');
        sleep(2);
        [$c, , $b2] = $http('POST', '/en/submit', $form('idea', ['title_en' => 'Another idea']));
        check('unconfirmed idea does not use up the monthly slot', $c === 303, "code $c");
        $pdo->exec("DELETE FROM papers WHERE title_en = 'Another idea'");
        $c2 = $linkOf((int) $idea['id']);
        [, , $b2] = $http('GET', $c2);
        $http('POST', $c2, ['_csrf' => $csrf($b2)]);
        $idea['status'] = $pdo->query("SELECT status FROM papers WHERE id = {$idea['id']}")->fetchColumn();
        check('idea confirmed', $idea['status'] === 'pending');
        [$c, , $b] = $http('GET', '/en/submit');
        sleep(2);
        [$c, , $b2] = $http('POST', '/en/submit', $form('idea', ['title_en' => 'Another idea']));
        check('second idea in the same month refused', $c === 422 && str_contains($b2, e(t('v.idea_limit'))), "code $c");
        $pdo->exec("UPDATE papers SET submitter_ip = INET6_ATON('127.0.0.1'), submitted_at = UTC_TIMESTAMP() WHERE status <> 'approved'");
        $pdo->exec("UPDATE papers SET submitter_ip = INET6_ATON('127.0.0.1'), submitted_at = UTC_TIMESTAMP() WHERE status = 'approved' LIMIT 3");
        [$c, , $b] = $http('GET', '/en/submit');
        sleep(2);
        [$c] = $http('POST', '/en/submit', $form('rejected'));
        check('IP daily limit', $c === 429, "code $c");
        $pdo->exec("UPDATE papers SET submitter_ip = NULL");

        // PDF download: only for published papers with a file
        $pdo->exec("UPDATE papers SET file_path = " . $pdo->quote($new['file_path']) . " WHERE ref_code = 'JSR-2026-0001'");
        [$c, $h, $b2] = $http('GET', '/en/paper/JSR-2026-0001/pdf');
        check('PDF served for published paper', $c === 200 && str_contains($h, 'application/pdf') && str_starts_with($b2, '%PDF-'), "code $c");
        check('PDF has strict CSP', str_contains($h, "default-src 'none'"));
        [$c] = $http('GET', '/en/paper/' . $new['ref_code'] . '/pdf');
        check('PDF of pending paper is 404', $c === 404);
        [$c] = $http('GET', '/en/paper/JSR-2026-0002/pdf');
        check('paper without file: 404', $c === 404);
        [, , $b2] = $http('GET', '/en/paper/JSR-2026-0001');
        check('paper page links PDF and report', str_contains($b2, '/en/paper/JSR-2026-0001/pdf') && str_contains($b2, '/en/paper/JSR-2026-0001/report'));

        // Reader report
        [$c, , $b] = $http('GET', '/ar/paper/JSR-2026-0001/report');
        check('report form', $c === 200 && str_contains($b, 'name="reason"') && str_contains($b, 'noindex'), "code $c");
        [$c] = $http('POST', '/ar/paper/JSR-2026-0001/report', ['_csrf' => $csrf($b), 'reason' => 'bogus', 'details' => '']);
        check('invalid report 422', $c === 422);
        [$c, $h] = $http('POST', '/ar/paper/JSR-2026-0001/report', ['_csrf' => $csrf($b), 'reason' => 'copyright', 'details' => 'Copied from my book', 'email' => 'Me@Example.invalid']);
        check('report saved and redirected', $c === 303 && (int) $pdo->query("SELECT COUNT(*) FROM reports WHERE reason='copyright' AND reporter_email='me@example.invalid' AND reporter_ip IS NOT NULL")->fetchColumn() === 1, "code $c");
        [$c, , $b2] = $http('GET', '/en/paper/JSR-2026-0001/report?sent=1');
        check('report thank-you shown', $c === 200 && str_contains($b2, e(t('rep.thanks'))));
        [$c] = $http('GET', '/ar/paper/' . $new['ref_code'] . '/report');
        check('no report form for unpublished paper', $c === 404);
        for ($i = 0; $i < 5; $i++) {
            [$c] = $http('POST', '/ar/paper/JSR-2026-0001/report', ['_csrf' => $csrf($b), 'reason' => 'other', 'details' => "x$i"]);
        }
        check('report IP limit', $c === 429, "code $c");

        // Phase 4: editor area
        [$c, $h] = $http('GET', '/en/editor');
        check('editor area needs sign-in', $c === 302 && str_contains($h, '/en/editor/login'), "code $c");
        [$c, $h, $b] = $http('GET', '/en/editor/login');
        check('login page, noindex, no-store', $c === 200 && str_contains($b, 'name="password"') && str_contains($h, 'no-store') && str_contains($h, 'X-Robots-Tag: noindex'));
        [$c] = $http('POST', '/en/editor/login', ['_csrf' => $csrf($b), 'email' => 'admin@example.invalid', 'password' => 'wrong password!!']);
        check('wrong password 401', $c === 401, "code $c");
        [$c, $h] = $http('POST', '/en/editor/login', ['_csrf' => $csrf($b), 'email' => 'ADMIN@example.invalid', 'password' => 'a long enough password']);
        check('admin signs in', $c === 303 && str_contains($h, '/en/editor'), "code $c");
        check('failed attempts cleared on success', (int) $pdo->query("SELECT COUNT(*) FROM login_attempts WHERE email='admin@example.invalid'")->fetchColumn() === 0);
        [$c, , $b] = $http('GET', '/en/editor?status=pending');
        check('queue lists pending papers', $c === 200 && str_contains($b, $new['ref_code']) && str_contains($b, 'JSR-2026-0004'), "code $c");
        check('editor nav and sign-out', str_contains($b, '/en/editor/users') && str_contains($b, '/en/editor/logout'));
        [$c, , $b] = $http('GET', '/en/editor/paper/' . $new['id']);
        check('review page shows private data', $c === 200 && str_contains($b, 'author@example.invalid') && str_contains($b, 'Readers learn how a small sample misleads.') && str_contains($b, 'Some Journal'));
        [$c, $h, $b2] = $http('GET', '/en/editor/paper/' . $new['id'] . '/file/proof');
        check('proof downloads as attachment', $c === 200 && str_contains($h, 'image/png') && str_contains($h, 'attachment'));
        [$c] = $http('GET', '/en/editor/paper/' . $new['id'] . '/file/../../x');
        check('bad file kind 404', $c === 404);
        $decide = static fn (array $f) => $http('POST', '/en/editor/paper/' . $new['id'], $f + ['_csrf' => $csrf($b)]);
        [$c] = $http('POST', '/en/editor/paper/' . $new['id'], ['_csrf' => 'bad', 'action' => 'approved']);
        check('decision needs CSRF', $c === 400);
        [$c, , $b2] = $decide(['action' => 'approved', 'checklist' => ['c1', 'c2']]);
        check('cannot publish without required checklist', $c === 422 && str_contains($b2, e(t('ed.err_checklist'))), "code $c");
        $checks = ['checklist[0]' => 'c1', 'checklist[1]' => 'c2', 'checklist[2]' => 'c3', 'checklist[3]' => 'c4', 'checklist[4]' => 'c5'];
        [$c] = $decide(['action' => 'approved', 'editor_note' => 'PUBLIC NOTE for readers', 'internal_note' => 'SECRET INTERNAL NOTE', 'extra_notice' => 'medical'] + $checks);
        check('publish decision saved', $c === 303, "code $c");
        $row = $pdo->query("SELECT status, published_at, editor_note, editor_internal_note, extra_notice FROM papers WHERE id = {$new['id']}")->fetch(PDO::FETCH_ASSOC);
        check('paper approved with both notes', $row['status'] === 'approved' && $row['published_at'] !== null && $row['editor_note'] === 'PUBLIC NOTE for readers' && $row['editor_internal_note'] === 'SECRET INTERNAL NOTE' && $row['extra_notice'] === 'medical');
        check('decision logged with checklist', $pdo->query("SELECT checklist FROM editorial_log WHERE paper_id = {$new['id']} AND action = 'approved'")->fetchColumn() === '["c1","c2","c3","c4","c5"]');
        $mails = $pdo->query("SELECT to_email, status, body FROM mail_outbox WHERE paper_id = {$new['id']} AND subject NOT LIKE '%Confirm your submission%' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
        check('author email + co-author consent email waiting (sending off)', count($mails) === 2 && $mails[0]['to_email'] === 'author@example.invalid' && $mails[1]['to_email'] === 'co1@example.invalid' && $mails[0]['status'] === 'manual');
        check('internal note never in emails', !str_contains($mails[0]['body'] . $mails[1]['body'], 'SECRET'));
        [$c, , $b2] = $http('GET', '/en/paper/' . $new['ref_code']);
        check('published: public page shows public note only', $c === 200 && str_contains($b2, 'PUBLIC NOTE for readers') && !str_contains($b2, 'SECRET INTERNAL NOTE'));
        check('co-author hidden before consent', !str_contains($b2, 'Co One'));
        check('real paper: no stamp, indexable', !str_contains($b2, 'demo-stamp') && !str_contains($b2, 'noindex') && str_contains($b2, 'rel="canonical"'));
        $pdo->exec($mark006[0]); // the test author is @example.invalid too, but the ref code is not a demo code
        check('migration 006 leaves a real paper alone', (int) $pdo->query("SELECT is_demo FROM papers WHERE id = {$new['id']}")->fetchColumn() === 0);
        [, , $b3] = $http('GET', '/sitemap.xml');
        check('sitemap lists the real paper x 2 languages', substr_count($b3, '/paper/JSR-') === 1 * 2 * 3 && str_contains($b3, '/paper/' . $new['ref_code']));
        $tok = (string) $pdo->query("SELECT consent_token FROM authors WHERE paper_id = {$new['id']} AND is_corresponding = 0")->fetchColumn();
        [$c, , $b2] = $http('GET', '/en/consent/' . $tok);
        check('consent page', $c === 200 && str_contains($b2, 'Co One') && str_contains($b2, 'noindex'));
        [$c] = $http('POST', '/en/consent/' . $tok, ['_csrf' => $csrf($b2)]);
        check('consent saved', $c === 303 && $pdo->query("SELECT consented_at FROM authors WHERE consent_token = " . $pdo->quote($tok))->fetchColumn() !== null);
        check('co-author shown after consent', str_contains($http('GET', '/en/paper/' . $new['ref_code'])[2], 'Co One'));
        check('bad consent token 404', $http('GET', '/en/consent/' . str_repeat('0', 64))[0] === 404);
        [$c, , $b] = $http('GET', '/en/editor/paper/' . $new['id']);
        [$c] = $decide(['action' => 'removed']);
        check('remove needs a note', $c === 422);
        [$c] = $decide(['action' => 'removed', 'internal_note' => 'Takedown: copyright report']);
        check('removed paper is offline', $c === 303 && $http('GET', '/en/paper/' . $new['ref_code'])[0] === 404);
        [$c] = $decide(['action' => 'approved'] + $checks);
        check('cannot publish a removed paper directly', $c === 422);

        // Reports, outbox
        [$c, , $b] = $http('GET', '/en/editor/reports');
        check('reports list', $c === 200 && str_contains($b, 'Copied from my book') && str_contains($b, 'me@example.invalid'));
        $rid = (int) $pdo->query("SELECT id FROM reports WHERE reason = 'copyright'")->fetchColumn();
        [$c] = $http('POST', '/en/editor/report/' . $rid, ['_csrf' => $csrf($b), 'status' => 'resolved', 'note' => 'Checked']);
        check('report resolved', $c === 303 && $pdo->query("SELECT status FROM reports WHERE id = $rid")->fetchColumn() === 'resolved');
        [$c, , $b] = $http('GET', '/en/editor/outbox');
        check('outbox shows manual emails', $c === 200 && str_contains($b, 'co1@example.invalid'));
        $mid = (int) $pdo->query("SELECT id FROM mail_outbox WHERE to_email = 'co1@example.invalid'")->fetchColumn();
        $http('POST', '/en/editor/outbox/' . $mid, ['_csrf' => $csrf($b)]);
        check('email marked as sent', $pdo->query("SELECT status FROM mail_outbox WHERE id = $mid")->fetchColumn() === 'done');

        // Admin creates a section editor; the invitation link sets the password
        [$c, , $b] = $http('GET', '/en/editor/users');
        check('users page (admin)', $c === 200 && str_contains($b, 'name="op" value="sections"'));
        [$c] = $http('POST', '/en/editor/users', ['_csrf' => $csrf($b), 'op' => 'create', 'name' => 'Section Ed', 'email' => 'ed@example.invalid', 'role' => 'section_editor']);
        [, , $b] = $http('GET', '/en/editor/users');
        check('invitation link shown once', $c === 303 && preg_match('#/en/editor/password/([a-f0-9]{64})#', $b, $m) === 1);
        $invite = $m[1] ?? '';
        check('token stored only as hash', (int) $pdo->query("SELECT COUNT(*) FROM password_tokens WHERE token_hash = " . $pdo->quote(hash('sha256', $invite)))->fetchColumn() === 1
            && (int) $pdo->query("SELECT COUNT(*) FROM password_tokens WHERE token_hash = " . $pdo->quote($invite))->fetchColumn() === 0);
        check('link not shown again', !str_contains($http('GET', '/en/editor/users')[2], $invite));
        [, , $b] = $http('GET', '/en/editor');
        $http('POST', '/en/editor/logout', ['_csrf' => $csrf($b)]);
        check('signed out', $http('GET', '/en/editor')[0] === 302);
        [$c, , $b] = $http('GET', '/en/editor/password/' . $invite);
        check('invitation page', $c === 200 && str_contains($b, 'ed@example.invalid'));
        [$c] = $http('POST', '/en/editor/password/' . $invite, ['_csrf' => $csrf($b), 'password' => 'short', 'confirm' => 'short']);
        check('short password refused', $c === 422);
        [$c] = $http('POST', '/en/editor/password/' . $invite, ['_csrf' => $csrf($b), 'password' => 'section editor password', 'confirm' => 'section editor password']);
        check('password set, signed in', $c === 303 && $http('GET', '/en/editor')[0] === 200);
        check('invitation link used up', $http('GET', '/en/editor/password/' . $invite)[0] === 404);
        $ideaId = (int) $idea['id'];
        check('section editor cannot see other sections', $http('GET', "/en/editor/paper/$ideaId")[0] === 404 && $http('GET', '/en/editor/users')[0] === 404);
        $edId = (int) $pdo->query("SELECT id FROM users WHERE email = 'ed@example.invalid'")->fetchColumn();
        $pdo->exec("UPDATE categories SET editor_id = $edId, needs_chief_approval = 1 WHERE slug = 'med'");
        [$c, , $b] = $http('GET', "/en/editor/paper/$ideaId");
        check('assigned section visible; health needs chief: no publish button', $c === 200 && !str_contains($b, 'value="approved"') && str_contains($b, 'value="escalated"'));
        [$c] = $http('POST', "/en/editor/paper/$ideaId", ['_csrf' => $csrf($b), 'action' => 'approved'] + $checks);
        check('section editor cannot force publish', $c === 422);
        [$c] = $http('POST', "/en/editor/paper/$ideaId", ['_csrf' => $csrf($b), 'action' => 'escalated', 'internal_note' => 'Health topic']);
        check('section editor escalates', $c === 303 && $pdo->query("SELECT status FROM papers WHERE id = $ideaId")->fetchColumn() === 'escalated');
        check('after referral only the chief decides', !str_contains($http('GET', "/en/editor/paper/$ideaId")[2], 'name="action"'));
        check('consent link dead once paper is offline', $http('GET', '/en/consent/' . $tok)[0] === 404);
        $pdo->exec("UPDATE users SET is_active = 0 WHERE id = $edId");
        check('deactivated editor is signed out at once', $http('GET', '/en/editor')[0] === 302);

        // Sign-in throttling
        [, , $b] = $http('GET', '/en/editor/login');
        for ($i = 0; $i < 5; $i++) {
            $http('POST', '/en/editor/login', ['_csrf' => $csrf($b), 'email' => 'admin@example.invalid', 'password' => "wrong $i wrong wrong"]);
        }
        [$c] = $http('POST', '/en/editor/login', ['_csrf' => $csrf($b), 'email' => 'admin@example.invalid', 'password' => 'a long enough password']);
        check('locked after 5 failures, even with the right password', $c === 429, "code $c");
        $pdo->exec('DELETE FROM login_attempts');
        check('robots.txt hides editor area', str_contains($http('GET', '/robots.txt')[2], 'Disallow: /en/editor'));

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
