<?php
declare(strict_types=1);

namespace Jsr;

use PDO;

/**
 * Applies database/migrations/NNN_*.sql in order and records each one in schema_migrations.
 * Used by bin/jsr.php (command line) and by /install (web, guarded by install_token).
 */
final class Installer
{
    public const MIN_PASSWORD = 12;

    public function __construct(private PDO $pdo, private string $dir = JSR_ROOT . '/database/migrations')
    {
    }

    public function ensureMigrationsTable(): void
    {
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (
            version VARCHAR(100) NOT NULL PRIMARY KEY,
            applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }

    /** @return string[] file names, sorted */
    public function allMigrations(): array
    {
        $files = glob($this->dir . '/[0-9][0-9][0-9]_*.sql') ?: [];
        $names = array_map('basename', $files);
        sort($names, SORT_STRING);
        return $names;
    }

    /** @return string[] */
    public function applied(): array
    {
        $this->ensureMigrationsTable();
        return $this->pdo->query('SELECT version FROM schema_migrations ORDER BY version')->fetchAll(PDO::FETCH_COLUMN);
    }

    /** @return string[] */
    public function pending(): array
    {
        return array_values(array_diff($this->allMigrations(), $this->applied()));
    }

    /**
     * Apply every pending migration. MySQL commits DDL implicitly, so a failure part-way through a file
     * can leave that file half-applied; the error names the file so it can be fixed by hand.
     * @return string[] applied file names
     */
    public function migrate(): array
    {
        $done = [];
        foreach ($this->pending() as $name) {
            $sql = (string) file_get_contents($this->dir . '/' . $name);
            foreach (self::splitSql($sql) as $i => $statement) {
                try {
                    $this->pdo->exec($statement);
                } catch (\PDOException $e) {
                    throw new \RuntimeException(sprintf('Migration %s failed at statement %d: %s', $name, $i + 1, $e->getMessage()), 0, $e);
                }
            }
            $st = $this->pdo->prepare('INSERT INTO schema_migrations (version) VALUES (?)');
            $st->execute([$name]);
            $done[] = $name;
        }
        return $done;
    }

    public function adminExists(): bool
    {
        $tables = $this->pdo->query("SHOW TABLES LIKE 'users'")->fetchAll();
        if (!$tables) {
            return false;
        }
        return (int) $this->pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn() > 0;
    }

    /** @return string[] error keys (empty when valid) */
    public static function validateAdmin(string $name, string $email, string $password): array
    {
        $errors = [];
        if (trim($name) === '' || mb_strlen($name) > 120) {
            $errors[] = 'install.err_name';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            $errors[] = 'install.err_email';
        }
        if (mb_strlen($password) < self::MIN_PASSWORD) {
            $errors[] = 'install.err_password';
        }
        return $errors;
    }

    public function createAdmin(string $name, string $email, string $password): int
    {
        $errors = self::validateAdmin($name, $email, $password);
        if ($errors) {
            throw new \InvalidArgumentException(implode(', ', $errors));
        }
        $st = $this->pdo->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, 'admin')");
        $st->execute([trim($name), strtolower(trim($email)), password_hash($password, PASSWORD_DEFAULT)]);
        return (int) $this->pdo->lastInsertId();
    }

    /** Fictional papers for local development only. */
    public function loadDemo(string $file = JSR_ROOT . '/database/demo/demo_papers.sql'): int
    {
        if ((int) $this->pdo->query('SELECT COUNT(*) FROM papers')->fetchColumn() > 0) {
            throw new \RuntimeException('The papers table is not empty; demo data is only loaded into an empty database.');
        }
        $n = 0;
        $this->pdo->beginTransaction();
        try {
            foreach (self::splitSql((string) file_get_contents($file)) as $statement) {
                $this->pdo->exec($statement);
                $n++;
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
        return $n;
    }

    /**
     * Split a SQL script into statements on ';' outside quotes and comments.
     * Handles '...', "...", `...`, -- and # line comments and block comments. No DELIMITER support,
     * and MySQL executable comments (slash-star-bang) are dropped like ordinary comments: do not use them in migrations.
     * @return string[]
     */
    public static function splitSql(string $sql): array
    {
        $out = [];
        $buf = '';
        $len = strlen($sql);
        $quote = null;
        for ($i = 0; $i < $len; $i++) {
            $c = $sql[$i];
            $next = $i + 1 < $len ? $sql[$i + 1] : '';
            if ($quote !== null) {
                $buf .= $c;
                if ($c === '\\' && $quote !== '`') {
                    $buf .= $next;
                    $i++;
                } elseif ($c === $quote) {
                    if ($next === $quote) { // doubled quote = escaped
                        $buf .= $next;
                        $i++;
                    } else {
                        $quote = null;
                    }
                }
                continue;
            }
            if ($c === "'" || $c === '"' || $c === '`') {
                $quote = $c;
                $buf .= $c;
                continue;
            }
            if (($c === '-' && $next === '-' && ($i + 2 >= $len || ctype_space($sql[$i + 2]))) || $c === '#') {
                $end = strpos($sql, "\n", $i);
                $i = $end === false ? $len : $end;
                $buf .= "\n";
                continue;
            }
            if ($c === '/' && $next === '*') {
                $end = strpos($sql, '*/', $i + 2);
                $i = $end === false ? $len : $end + 1;
                $buf .= ' ';
                continue;
            }
            if ($c === ';') {
                if (trim($buf) !== '') {
                    $out[] = trim($buf);
                }
                $buf = '';
                continue;
            }
            $buf .= $c;
        }
        if (trim($buf) !== '') {
            $out[] = trim($buf);
        }
        return $out;
    }
}
