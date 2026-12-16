<?php
/**
 * JSR configuration template.
 *
 * Copy this file to config/config.php (git-ignored) and fill it in.
 * On Hostinger the app folder lives OUTSIDE public_html, so config.php is never reachable from the web.
 * You can also point to a config file elsewhere with the environment variable JSR_CONFIG.
 */
return [
    // 'production' hides errors from visitors and logs them to storage/logs. 'development' shows them.
    'env' => 'production',

    // Full public address, no trailing slash. Example: https://jsr.a-eso.com
    'base_url' => 'https://jsr.a-eso.com',

    // Language used when the visitor has no saved choice and the browser does not ask for English.
    'default_lang' => 'ar',

    // MySQL / MariaDB. On Hostinger shared hosting PHP connects to localhost (or 127.0.0.1).
    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => '',
        'user' => '',
        'pass' => '',
    ],

    // Where uploads, logs and the install lock live. null = <app>/storage. Must not be inside public_html.
    'storage_path' => null,

    // Submissions are open only for sections that have an editor. true opens every section (preview / testing only).
    'open_all_sections' => false,

    // Emails (decisions, co-author confirmations, editor invitations). Every email is kept in the outbox.
    // enabled = false: nothing is sent; editors send them by hand from "Emails" in the editor area.
    // enabled = true: sent with PHP mail(). On Hostinger create the mailbox first and use it as 'from'.
    'mail' => [
        'enabled' => false,
        'transport' => 'smtp',              // 'smtp' (Hostinger mailbox, best delivery) or 'mail' (PHP mail())
        'from' => '',                       // e.g. jsr@a-eso.com, an existing mailbox
        'from_name' => 'JSR',
        'smtp' => ['host' => 'smtp.hostinger.com', 'port' => 465, 'user' => '', 'pass' => ''],
    ],

    // Optional key for signing form stamps. Empty = derived from the private database settings.
    'app_secret' => '',

    // Web installer (/install). Leave EMPTY normally.
    // To install or apply new database migrations: put a long random value here (at least 32 characters),
    // open https://<site>/install, enter it, then set it back to ''.
    'install_token' => '',
];
