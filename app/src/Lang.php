<?php
declare(strict_types=1);

namespace Jsr;

/**
 * Interface language. Strings live in lang/ar.php and lang/en.php (same keys in both).
 * Every public URL starts with the language: /ar/... or /en/...
 */
final class Lang
{
    public const SUPPORTED = ['ar', 'en'];
    public const COOKIE = 'jsr_lang';

    private static string $current = 'ar';
    private static array $strings = [];

    public static function set(string $code): void
    {
        self::$current = self::isSupported($code) ? $code : self::fallback();
    }

    public static function current(): string
    {
        return self::$current;
    }

    public static function other(): string
    {
        return self::$current === 'ar' ? 'en' : 'ar';
    }

    public static function dir(?string $code = null): string
    {
        return ($code ?? self::$current) === 'ar' ? 'rtl' : 'ltr';
    }

    public static function isSupported(string $code): bool
    {
        return in_array($code, self::SUPPORTED, true);
    }

    public static function fallback(): string
    {
        $d = (string) App::config('default_lang', 'ar');
        return self::isSupported($d) ? $d : 'ar';
    }

    /** Saved choice first, then the browser's Accept-Language, then the configured default. */
    public static function detect(array $cookies, string $acceptLanguage): string
    {
        $saved = $cookies[self::COOKIE] ?? '';
        if (is_string($saved) && self::isSupported($saved)) {
            return $saved;
        }
        $best = null;
        $bestQ = -1.0;
        foreach (explode(',', $acceptLanguage) as $i => $part) {
            $bits = explode(';', trim($part));
            $code = strtolower(substr(trim($bits[0]), 0, 2));
            $q = 1.0;
            foreach (array_slice($bits, 1) as $b) {
                if (str_starts_with(trim($b), 'q=')) {
                    $q = (float) substr(trim($b), 2);
                }
            }
            $q -= $i * 0.0001; // keep header order on ties
            if ($q <= 0) {
                continue; // q=0 means "not acceptable"
            }
            if (self::isSupported($code) && $q > $bestQ) {
                $best = $code;
                $bestQ = $q;
            }
        }
        return $best ?? self::fallback();
    }

    /** All strings for a language (cached). */
    public static function strings(string $code): array
    {
        if (!isset(self::$strings[$code])) {
            $file = JSR_ROOT . '/lang/' . $code . '.php';
            self::$strings[$code] = is_file($file) ? (require $file) : [];
        }
        return self::$strings[$code];
    }

    /** Translate a key. {name} placeholders are replaced from $params (not escaped; escape on output). */
    public static function t(string $key, array $params = [], ?string $code = null): string
    {
        $code ??= self::$current;
        $s = self::strings($code)[$key] ?? self::strings(self::otherOf($code))[$key] ?? null;
        if ($s === null) {
            if (App::isDev()) {
                App::log('missing translation', ['key' => $key, 'lang' => $code]);
            }
            $s = $key;
        }
        if ($params) {
            $s = strtr($s, array_combine(array_map(static fn ($k) => '{' . $k . '}', array_keys($params)), array_map('strval', $params)));
        }
        return $s;
    }

    private static function otherOf(string $code): string
    {
        return $code === 'ar' ? 'en' : 'ar';
    }
}
