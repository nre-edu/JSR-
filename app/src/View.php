<?php
declare(strict_types=1);

namespace Jsr;

/** Plain PHP templates in templates/. Escape every value with e() in the template. */
final class View
{
    public static function render(string $template, array $vars = [], ?string $layout = 'layout'): string
    {
        $content = self::capture($template, $vars);
        if ($layout === null) {
            return $content;
        }
        return self::capture($layout, $vars + ['content' => $content]);
    }

    private static function capture(string $template, array $vars): string
    {
        if (!preg_match('/^[a-z0-9_\/-]+$/', $template)) {
            throw new \InvalidArgumentException('Bad template name');
        }
        $file = JSR_ROOT . '/templates/' . $template . '.php';
        extract($vars, EXTR_SKIP);
        ob_start();
        try {
            require $file;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }
}
