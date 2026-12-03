<?php
/**
 * Shared setup for admin pages and the admin API: security headers, HTTPS,
 * session, database migration and the HTML page frame.
 */
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/auth.php';

/** Prepares an admin request. Returns null if ready, otherwise the name of a blocking problem. */
function admin_boot(): ?string
{
    $media = media_origin(1);
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:$media; media-src 'self'$media; style-src 'self'; script-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Cache-Control: no-store');

    $host  = strtolower((string) parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST));
    $local = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
    if (!is_https() && !$local) {
        // the host as in called_endpoint(): letters, digits, dots and dashes, maybe a port
        if (!preg_match('~^[a-z0-9.-]{1,100}(:\d{1,5})?$~i', (string) ($_SERVER['HTTP_HOST'] ?? ''))) {
            http_response_code(400);
            exit;
        }
        header('Location: https://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'], true, 301);
        exit;
    }
    if (config_path() === null) {
        return 'config';
    }
    try {
        db_migrate();
    } catch (PDOException) {
        return 'db';
    }
    storage_prepare();
    session_begin();
    return null;
}

/** Rules for the public media folder: files only, never scripts, no listing. */
const MEDIA_HTACCESS = <<<'HT'
# 1radiœ media (logos, covers, tracks). Created by the app.
Options -Indexes -ExecCGI
<FilesMatch "\.(?i:php\d?|phtml|phar|pht|cgi|pl|py|sh|htm|html|svg)$">
    Require all denied
</FilesMatch>
<IfModule mod_headers.c>
    Header set X-Content-Type-Options "nosniff"
    # file names are random and never reused, so caches may keep files for a year
    <FilesMatch "\.(?i:jpg|png|mp3|flac|wav|m4a)$">
        Header set Cache-Control "public, max-age=31536000, immutable"
    </FilesMatch>
</IfModule>
<IfModule mod_mime.c>
    AddType audio/mpeg .mp3
    AddType audio/flac .flac
    AddType audio/wav .wav
    AddType audio/mp4 .m4a
</IfModule>

HT;

/**
 * Creates the storage folders and keeps the rules file of the media folder current.
 * The media folder is untracked, so the app writes its .htaccess itself.
 */
function storage_prepare(): void
{
    foreach ([media_dir(), track_dir(), inbox_dir(), upload_dir()] as $dir) {
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
    }
    $rules = media_dir() . '/.htaccess';
    if (is_dir(media_dir()) && @file_get_contents($rules) !== MEDIA_HTACCESS) {
        @file_put_contents($rules, MEDIA_HTACCESS);
    }
}

/** Status line for a storage folder on the system page. */
function storage_state(string $dir): string
{
    return $dir . (is_dir($dir) ? (is_writable($dir) ? ' ✓' : ' (nicht beschreibbar)') : ' (fehlt)');
}

/**
 * Files the database refers to but the media folder lacks, e.g. after moving to a
 * new server before all media were copied. Returns counts for the system page.
 */
function media_missing(): array
{
    $missing = ['Logos' => 0, 'Tracks' => 0, 'Cover' => 0];
    foreach (q('SELECT logo FROM r1_stations WHERE logo IS NOT NULL AND logo <> \'\'')->fetchAll(PDO::FETCH_COLUMN) as $file) {
        $missing['Logos'] += is_file(media_dir() . '/' . basename((string) $file)) ? 0 : 1;
    }
    foreach (q('SELECT file, cover FROM r1_tracks')->fetchAll() as $t) {
        $missing['Tracks'] += is_file(track_dir() . '/' . basename((string) $t['file'])) ? 0 : 1;
        if ($t['cover']) {
            $missing['Cover'] += is_file(media_dir() . '/' . basename((string) $t['cover'])) ? 0 : 1;
        }
    }
    return $missing;
}

/**
 * Outputs a complete HTML page. $scripts are file names in assets/. app.js is the admin
 * itself, ES modules with the version in the path (www/.htaccess maps assets/v…/ to
 * assets/): its parts in assets/app/ load relative to it and carry the version too, and
 * are preloaded to save the round trips of the imports. The rest are classic scripts.
 */
function render_page(string $title, string $body, array $scripts = [], string $bodyClass = ''): never
{
    $csrf = session_status() === PHP_SESSION_ACTIVE ? csrf_token() : '';
    $js   = '';
    foreach ($scripts as $file) {
        if ($file === 'app.js') {
            $base = 'assets/v' . h(APP_VERSION) . '/';
            $js  .= '<script type="module" src="' . $base . 'app.js"></script>';
            foreach (glob(WEB_ROOT . '/admin/assets/app/*.js') ?: [] as $mod) {
                $js .= '<link rel="modulepreload" href="' . $base . 'app/' . h(basename($mod)) . '">';
            }
            continue;
        }
        $js .= '<script src="assets/' . h($file) . '?v=' . APP_VERSION . '" defer></script>';
    }
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="csrf-token" content="' . h($csrf) . '">'
        . '<meta name="robots" content="noindex, nofollow">'
        . '<meta name="theme-color" content="#0b1328">'
        . '<title>' . h($title) . ' · ' . h(APP_NAME) . '</title>'
        . '<link rel="icon" href="assets/favicon.png?v=' . APP_VERSION . '" sizes="128x128" type="image/png">'
        . '<link rel="icon" href="assets/favicon.svg?v=' . APP_VERSION . '" type="image/svg+xml">'
        . '<link rel="apple-touch-icon" href="assets/apple-touch-icon.png?v=' . APP_VERSION . '">'
        . '<link rel="stylesheet" href="assets/vendor/cropper.min.css?v=' . APP_VERSION . '">'
        . '<link rel="stylesheet" href="assets/app.css?v=' . APP_VERSION . '">'
        . $js . '</head><body class="' . h($bodyClass) . '">' . $body . '</body></html>';
    exit;
}

/** A centered card page (login, setup, errors). */
function render_card(string $title, string $content, array $scripts = []): never
{
    render_page($title, '<main class="card-page"><div class="card">'
        . '<div class="brand-wrap"><span class="sr">' . h(APP_NAME) . '</span>' . brand_wordmark('brand') . '</div>'
        . $content . '</div><p class="card-foot">' . h(APP_NAME) . ' ' . h(APP_VERSION) . '</p></main>', $scripts, 'is-card');
}
