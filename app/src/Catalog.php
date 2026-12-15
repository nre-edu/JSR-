<?php
declare(strict_types=1);

namespace Jsr;

/** Read-only queries for public pages. Only papers with status 'approved' and a publish date are public. */
final class Catalog
{
    public const PUBLIC_WHERE = "p.status = 'approved' AND p.published_at IS NOT NULL";

    public static function categories(): array
    {
        return Db::all(
            'SELECT c.id, c.slug, c.name_ar, c.name_en,
                    (SELECT COUNT(*) FROM papers p WHERE p.category_id = c.id AND ' . self::PUBLIC_WHERE . ') AS papers
             FROM categories c
             WHERE c.is_active = 1
             ORDER BY c.sort_order, c.id'
        );
    }

    public static function latest(int $limit = 20): array
    {
        $limit = max(1, min(100, $limit));
        return Db::all(
            'SELECT p.ref_code, p.track, p.language, p.title_ar, p.title_en, p.abstract_ar, p.abstract_en,
                    p.idea_sentence, p.published_at, c.slug AS cat_slug, c.name_ar AS cat_ar, c.name_en AS cat_en
             FROM papers p JOIN categories c ON c.id = p.category_id
             WHERE ' . self::PUBLIC_WHERE . '
             ORDER BY p.published_at DESC, p.id DESC
             LIMIT ' . $limit
        );
    }

    public static function counts(): array
    {
        $row = Db::one(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(p.track = 'rejected'), 0) AS rejected,
                    COALESCE(SUM(p.track = 'idea'), 0) AS idea
             FROM papers p WHERE " . self::PUBLIC_WHERE
        );
        return array_map('intval', $row ?? ['total' => 0, 'rejected' => 0, 'idea' => 0]);
    }
}
