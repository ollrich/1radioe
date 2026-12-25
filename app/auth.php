<?php
/**
 * Admin authentication: session, login with password and TOTP, CSRF protection,
 * brute force limits. Credentials come from config.php (password as hash only).
 */
declare(strict_types=1);

const SESSION_IDLE     = 2 * 3600;    // logout after 2 hours without activity
const SESSION_MAX      = 12 * 3600;   // and at the latest after 12 hours
const LOGIN_WINDOW     = 15 * 60;
const LOGIN_MAX_IP     = 5;           // failed logins per address or known device within the window
const LOGIN_MAX_GLOBAL = 30;          // failed logins of all unknown devices within the window

const LOGIN_DEVICE_COOKIE = 'r1device';   // a device that has logged in before, see "Login limits"
const LOGIN_DEVICE_DAYS   = 365;

function session_begin(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $path = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/') . '/';
    session_name('r1admin');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => $path,
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_start();

    if (!empty($_SESSION['user'])) {
        $now = time();
        if ($now - ($_SESSION['seen_at'] ?? 0) > SESSION_IDLE || $now - ($_SESSION['login_at'] ?? 0) > SESSION_MAX) {
            $_SESSION = [];
            session_regenerate_id(true);
        } else {
            $_SESSION['seen_at'] = $now;
        }
    }
}

function is_logged_in(): bool
{
    return !empty($_SESSION['user']);
}

/** True while password hash or TOTP secret are missing in config.php. */
function setup_needed(): bool
{
    return trim((string) cfg('admin.password_hash', '')) === '' || trim((string) cfg('admin.totp_secret', '')) === '';
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/** $token as it arrived: anything but the right string (also csrf[]=1) is refused. */
function csrf_valid(mixed $token): bool
{
    return is_string($token) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token);
}

/* ---------- Login limits ----------
 * Every attempt is counted before the password is checked, so parallel attempts cannot
 * slip past the limit. Counted per address (IPv6: per /64 network, one connection has
 * many addresses there) and for all addresses together. A device that has logged in
 * before carries a signed cookie and gets a counter of its own: failed attempts of
 * strangers never lock it out, and it never counts for the others.
 */

/** The address the attempts of an IP are counted under: IPv4 as it is, IPv6 as its /64 network. */
function login_network(string $ip): string
{
    $bin = @inet_pton($ip);
    if ($bin === false || strlen($bin) === 4) {
        return substr($ip, 0, 45);
    }
    if (str_starts_with($bin, str_repeat("\0", 10) . "\xFF\xFF")) {
        return (string) inet_ntop(substr($bin, 12));   // ::ffff:192.0.2.1 is an IPv4 address
    }
    return inet_ntop(substr($bin, 0, 8) . str_repeat("\0", 8)) . '/64';
}

/** Signature of a device id. Made from password hash and TOTP secret: changing one ends all device cookies. */
function login_device_mac(string $id): string
{
    return hash_hmac('sha256', 'login-device:' . $id, cfg('admin.password_hash', '') . "\0" . cfg('admin.totp_secret', ''));
}

/** Value of the device cookie for a device id. */
function login_device_token(string $id): string
{
    return $id . '.' . login_device_mac($id);
}

/** The device id of a genuine device cookie, or null. The cookie never replaces password or code. */
function login_device_id(mixed $token): ?string
{
    if (setup_needed() || !is_string($token) || !preg_match('~^([0-9a-f]{32})\.([0-9a-f]{64})$~D', $token, $m)) {
        return null;
    }
    return hash_equals(login_device_mac($m[1]), $m[2]) ? $m[1] : null;
}

/** Keeps this device's cookie for another LOGIN_DEVICE_DAYS after a successful login. */
function login_device_remember(): void
{
    $id = login_device_id($_COOKIE[LOGIN_DEVICE_COOKIE] ?? null) ?? bin2hex(random_bytes(16));
    setcookie(LOGIN_DEVICE_COOKIE, login_device_token($id), [
        'expires'  => time() + LOGIN_DEVICE_DAYS * 86400,
        'path'     => session_get_cookie_params()['path'],
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
}

/**
 * Counts one attempt for $key (login_network(), or "device:<id>") if the limit allows it.
 * A lock makes counting and adding one step. Returns the seconds to wait, 0 = go ahead.
 */
function login_claim(string $key): int
{
    $device = str_starts_with($key, 'device:');
    // one lock per database: other installations on the same server have their own
    $lock = 'r1_login_' . substr(sha1((string) cfg('db.name', '')), 0, 16);
    if ((int) q('SELECT GET_LOCK(?, 10)', [$lock])->fetchColumn() !== 1) {
        return 60;   // never check a password uncounted
    }
    try {
        $now   = time();
        $since = $now - LOGIN_WINDOW;
        q('DELETE FROM r1_login_attempts WHERE at < ?', [$since]);
        [$count, $first] = q('SELECT COUNT(*), MIN(at) FROM r1_login_attempts WHERE ip = ?', [$key])->fetch(PDO::FETCH_NUM);
        if ((int) $count >= LOGIN_MAX_IP) {
            return max(1, (int) $first + LOGIN_WINDOW - $now);
        }
        if (!$device && (int) q("SELECT COUNT(*) FROM r1_login_attempts WHERE ip NOT LIKE 'device:%'")->fetchColumn() >= LOGIN_MAX_GLOBAL) {
            return 60;
        }
        q('INSERT INTO r1_login_attempts (ip, at) VALUES (?, ?)', [$key, $now]);
        return 0;
    } finally {
        q('SELECT RELEASE_LOCK(?)', [$lock]);
    }
}

/** Uses up a TOTP time step: true once per code, also for parallel logins; older codes are refused. */
function totp_claim(int $step): bool
{
    q("INSERT IGNORE INTO r1_settings (k, v) VALUES ('totp_last_step', '0')");
    return q("UPDATE r1_settings SET v = ? WHERE k = 'totp_last_step' AND CAST(v AS UNSIGNED) < ?", [(string) $step, $step])->rowCount() === 1;
}

/**
 * Checks user, password and TOTP code within the limits. Returns null if they are right,
 * or an error message. The session is up to login_attempt().
 */
function login_check(string $user, string $password, string $code): ?string
{
    $device = login_device_id($_COOKIE[LOGIN_DEVICE_COOKIE] ?? null);
    $key    = $device !== null ? 'device:' . $device : login_network(client_ip());
    $wait   = (int) ceil(login_claim($key) / 60);
    if ($wait > 0) {
        return 'Zu viele Fehlversuche. Bitte in ' . ($wait === 1 ? 'einer Minute' : $wait . ' Minuten') . ' erneut versuchen.';
    }
    $userOk = hash_equals((string) cfg('admin.user', ''), $user);
    $passOk = password_verify($password, (string) cfg('admin.password_hash', ''));
    $step   = ($userOk && $passOk) ? totp_verify((string) cfg('admin.totp_secret', ''), $code) : null;
    if ($step === null || !totp_claim($step)) {   // codes can be used only once
        return 'Anmeldung fehlgeschlagen. Bitte Benutzer, Passwort und Code prüfen.';
    }
    q('DELETE FROM r1_login_attempts WHERE ip = ?', [$key]);
    return null;
}

/**
 * Logs in. On success the session is renewed and the device remembered for its own
 * counter. Returns null on success or an error message.
 */
function login_attempt(string $user, string $password, string $code): ?string
{
    $error = login_check($user, $password, $code);
    if ($error !== null) {
        return $error;
    }
    session_regenerate_id(true);
    $_SESSION = ['user' => $user, 'login_at' => time(), 'seen_at' => time(), 'csrf' => bin2hex(random_bytes(32))];
    login_device_remember();
    return null;
}

function logout(): void
{
    $_SESSION = [];
    session_regenerate_id(true);
    session_destroy();
}

/* ---------- TOTP (RFC 6238: 30 seconds, 6 digits, SHA1) ---------- */

function base32_encode(string $data): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits     = '';
    foreach (str_split($data) as $c) {
        $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 5) as $chunk) {
        $out .= $alphabet[bindec(str_pad($chunk, 5, '0'))];
    }
    return $out;
}

function base32_decode(string $text): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $text     = strtoupper((string) preg_replace('~[^A-Za-z2-7]~', '', $text));
    $bits     = '';
    foreach (str_split($text) as $c) {
        $bits .= str_pad(decbin(strpos($alphabet, $c)), 5, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 8) as $byte) {
        if (strlen($byte) === 8) {
            $out .= chr(bindec($byte));
        }
    }
    return $out;
}

function totp_new_secret(): string
{
    return base32_encode(random_bytes(20));
}

function totp_code(string $secret, int $step): string
{
    $hash   = hash_hmac('sha1', pack('J', $step), base32_decode($secret), true);
    $offset = ord($hash[19]) & 0x0F;
    $value  = ((ord($hash[$offset]) & 0x7F) << 24) | (ord($hash[$offset + 1]) << 16) | (ord($hash[$offset + 2]) << 8) | ord($hash[$offset + 3]);
    return str_pad((string) ($value % 1_000_000), 6, '0', STR_PAD_LEFT);
}

/** Returns the matching time step (allowing 30 seconds of clock drift) or null. */
function totp_verify(string $secret, string $code): ?int
{
    $code = preg_replace('~\s+~', '', $code);
    if ($secret === '' || !preg_match('~^\d{6}$~', (string) $code)) {
        return null;
    }
    $now = intdiv(time(), 30);
    for ($step = $now - 1; $step <= $now + 1; $step++) {
        if (hash_equals(totp_code($secret, $step), $code)) {
            return $step;
        }
    }
    return null;
}

function totp_uri(string $secret, string $user): string
{
    $label = rawurlencode(APP_NAME) . ':' . rawurlencode($user);
    return 'otpauth://totp/' . $label . '?secret=' . $secret . '&issuer=' . rawurlencode(APP_NAME) . '&algorithm=SHA1&digits=6&period=30';
}
