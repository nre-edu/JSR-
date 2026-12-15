<?php
declare(strict_types=1);

use Jsr\Http;
use Jsr\Lang;

/** Escape for HTML text and attribute values. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Translated interface string (not escaped). */
function t(string $key, array $params = []): string
{
    return Lang::t($key, $params);
}

/** Site-relative URL including the base folder. */
function url(string $path = '/'): string
{
    return Http::basePath() . '/' . ltrim($path, '/');
}

/** URL in a language: lurl('/paper/x') -> /ar/paper/x */
function lurl(string $path = '/', ?string $lang = null): string
{
    $lang ??= Lang::current();
    return url($lang . '/' . ltrim($path, '/'));
}

/** Static file URL with a cache-busting version. */
function asset(string $path): string
{
    $file = (defined('JSR_PUBLIC') ? JSR_PUBLIC : JSR_ROOT . '/public') . '/' . ltrim($path, '/');
    $v = is_file($file) ? (string) filemtime($file) : '1';
    return url($path) . '?v=' . $v;
}

/** Bilingual column: loc($paper, 'title') -> title_ar or title_en, falling back to the other language. */
function loc(array $row, string $field, ?string $lang = null): string
{
    $lang ??= Lang::current();
    $other = $lang === 'ar' ? 'en' : 'ar';
    $v = $row[$field . '_' . $lang] ?? '';
    return (string) ($v !== '' && $v !== null ? $v : ($row[$field . '_' . $other] ?? ''));
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(Http::csrfToken()) . '">';
}

function nonce(): string
{
    return Http::nonce();
}

/** Localised date, e.g. 5 ديسمبر 2026 / 5 December 2026. */
function fmt_date(?string $date): string
{
    if (!$date) {
        return '';
    }
    $ts = strtotime($date);
    if ($ts === false) {
        return '';
    }
    if (class_exists(IntlDateFormatter::class)) {
        $locale = Lang::current() === 'ar' ? 'ar-u-nu-latn' : 'en-GB';
        $f = new IntlDateFormatter($locale, IntlDateFormatter::LONG, IntlDateFormatter::NONE, 'UTC');
        $s = $f->format($ts);
        if ($s !== false) {
            return $s;
        }
    }
    return gmdate('Y-m-d', $ts);
}
