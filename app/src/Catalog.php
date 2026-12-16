<?php
declare(strict_types=1);

namespace Jsr;

/** Read-only queries for public pages. Only papers with status 'approved' and a publish date are public. */
final class Catalog
{
    public const PUBLIC_WHERE = "p.status = 'approved' AND p.published_at IS NOT NULL";
    public const PER_PAGE = 20;
    /** Columns a public paper page may show. Never add emails, IPs, file paths or the signature here. */
    private const PUBLIC_COLUMNS = 'p.id, p.ref_code, p.track, p.why_publish, p.title_ar, p.title_en, p.language,
        p.abstract_ar, p.abstract_en, p.keywords, p.research_type, p.ai_level, p.ai_tools, p.ai_logs_kept,
        p.venue_type, p.venue_name, p.hide_venue, p.rejection_stage, p.rejection_summary,
        p.idea_sentence, p.core_idea, p.expected_rejection, p.limitations, p.test_plan, p.lessons,
        p.ethics_ref, p.coi, p.data_url, p.license, p.show_author, p.extra_notice, p.editor_note,
        p.published_at, p.updated_at, p.views, p.is_demo, (p.file_path IS NOT NULL) AS has_pdf';
    public const REF_PATTERN = '/^JSR-\d{4}-\d{4,6}$/';

    public static function categories(): array
    {
        return Db::all(
            'SELECT c.id, c.slug, c.name_ar, c.name_en, c.needs_chief_approval,
                    (SELECT COUNT(*) FROM papers p WHERE p.category_id = c.id AND ' . self::PUBLIC_WHERE . ') AS papers
             FROM categories c
             WHERE c.is_active = 1
             ORDER BY c.sort_order, c.id'
        );
    }

    /** Normalise filters from the query string. Unknown values are dropped. */
    public static function filters(array $q, array $categorySlugs): array
    {
        $f = [
            'track' => in_array($q['track'] ?? '', ['rejected', 'idea'], true) ? $q['track'] : '',
            'plang' => in_array($q['plang'] ?? '', ['ar', 'en', 'other'], true) ? $q['plang'] : '',
            'cat' => in_array($q['cat'] ?? '', $categorySlugs, true) ? $q['cat'] : '',
            'q' => (is_string($q['q'] ?? null) && mb_check_encoding($q['q'], 'UTF-8'))
                ? mb_substr(trim((string) preg_replace('/\s+/u', ' ', $q['q'])), 0, 100) : '',
            'page' => max(1, min(1000, (int) ($q['page'] ?? 1))),
        ];
        return $f;
    }

    /** @return array{0:string,1:array} WHERE clause and params */
    private static function where(array $f): array
    {
        $sql = self::PUBLIC_WHERE;
        $params = [];
        if ($f['track'] !== '') {
            $sql .= ' AND p.track = ?';
            $params[] = $f['track'];
        }
        if ($f['plang'] !== '') {
            $sql .= ' AND p.language = ?';
            $params[] = $f['plang'];
        }
        if ($f['cat'] !== '') {
            $sql .= ' AND c.slug = ?';
            $params[] = $f['cat'];
        }
        if ($f['q'] !== '') {
            // LIKE rather than FULLTEXT: short Arabic words fall under the FULLTEXT minimum token size,
            // and the catalogue is small. Revisit when it passes a few thousand papers.
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            $sql .= ' AND (p.title_ar LIKE ? OR p.title_en LIKE ? OR p.abstract_ar LIKE ? OR p.abstract_en LIKE ? OR p.keywords LIKE ? OR p.idea_sentence LIKE ?)';
            array_push($params, $like, $like, $like, $like, $like, $like);
        }
        return [$sql, $params];
    }

    /** @return array{items:array,total:int,pages:int,page:int} */
    public static function search(array $f): array
    {
        [$where, $params] = self::where($f);
        $total = (int) Db::value('SELECT COUNT(*) FROM papers p JOIN categories c ON c.id = p.category_id WHERE ' . $where, $params);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($f['page'], $pages);
        $offset = ($page - 1) * self::PER_PAGE;
        $items = Db::all(
            'SELECT p.id, p.ref_code, p.track, p.language, p.title_ar, p.title_en, p.abstract_ar, p.abstract_en,
                    p.idea_sentence, p.published_at, p.is_demo, c.slug AS cat_slug, c.name_ar AS cat_ar, c.name_en AS cat_en
             FROM papers p JOIN categories c ON c.id = p.category_id
             WHERE ' . $where . '
             ORDER BY p.published_at DESC, p.id DESC
             LIMIT ' . self::PER_PAGE . ' OFFSET ' . $offset,
            $params
        );
        self::attachReasons($items);
        return ['items' => $items, 'total' => $total, 'pages' => $pages, 'page' => $page];
    }

    /** Adds 'reasons' => [[code,label_ar,label_en], ...] to each paper row. */
    private static function attachReasons(array &$items): void
    {
        if (!$items) {
            return;
        }
        $ids = array_map(static fn ($p) => (int) $p['id'], $items);
        $rows = Db::all(
            'SELECT pr.paper_id, r.code, r.label_ar, r.label_en FROM paper_reasons pr
             JOIN rejection_reasons r ON r.id = pr.reason_id
             WHERE pr.paper_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')
             ORDER BY r.sort_order',
            $ids
        );
        $by = [];
        foreach ($rows as $r) {
            $by[(int) $r['paper_id']][] = $r;
        }
        foreach ($items as &$p) {
            $p['reasons'] = $by[(int) $p['id']] ?? [];
        }
    }

    public static function paper(string $ref): ?array
    {
        if (!preg_match(self::REF_PATTERN, $ref)) {
            return null;
        }
        $p = Db::one(
            'SELECT ' . self::PUBLIC_COLUMNS . ', c.slug AS cat_slug, c.name_ar AS cat_ar, c.name_en AS cat_en, c.needs_chief_approval AS cat_health
             FROM papers p JOIN categories c ON c.id = p.category_id
             WHERE p.ref_code = ? AND ' . self::PUBLIC_WHERE,
            [$ref]
        );
        if ($p === null) {
            return null;
        }
        $items = [$p];
        self::attachReasons($items);
        $p = $items[0];
        $p['author_names'] = $p['show_author']
            // co-authors appear only after they confirm (consent link)
            ? Db::all('SELECT name, affiliation FROM authors WHERE paper_id = ? AND (is_corresponding = 1 OR consented_at IS NOT NULL)
                       ORDER BY is_corresponding DESC, sort_order, id', [$p['id']])
            : [];
        return $p;
    }

    /** Stored PDF path of a paper (kept out of PUBLIC_COLUMNS on purpose). */
    public static function filePath(int $id): ?string
    {
        $v = Db::value('SELECT file_path FROM papers WHERE id = ?', [$id]);
        return is_string($v) ? $v : null;
    }

    /** Counts a view; skips obvious bots. Best effort, never breaks the page. */
    public static function countView(int $id, string $userAgent): void
    {
        if ($userAgent === '' || preg_match('/bot|crawl|spider|slurp|curl|wget|python|headless|preview/i', $userAgent)) {
            return;
        }
        try {
            Db::run('UPDATE papers SET views = views + 1 WHERE id = ?', [$id]);
        } catch (\PDOException $e) {
            App::log('countView failed', ['error' => $e->getMessage()]);
        }
    }

    /** For the sitemap. Demo papers (fictional examples) are left out, like their pages are noindex. */
    public static function allPublic(): array
    {
        return Db::all('SELECT p.ref_code, GREATEST(p.published_at, p.updated_at) AS lastmod FROM papers p WHERE ' . self::PUBLIC_WHERE . ' AND p.is_demo = 0 ORDER BY p.published_at DESC LIMIT 45000');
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
