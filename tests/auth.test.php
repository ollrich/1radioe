<?php
/**
 * Login limits (app/auth.php, 1.36): every attempt counts before the password is checked,
 * also when many arrive at once (tests/login-child.php, real processes); a known device has
 * its own counter, so strangers cannot lock it out; IPv6 counts per /64; a code works once.
 * login_attempt() itself only adds session and cookie, both need a browser.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/auth.php';

$keep   = [$_SERVER, $_COOKIE];
$secret = (string) cfg('admin.totp_secret');
$reset  = static function (): void {
    q('DELETE FROM r1_login_attempts');
    q("DELETE FROM r1_settings WHERE k = 'totp_last_step'");
    $_COOKIE = [];
};
$from   = static function (string $ip): void {
    $_SERVER['REMOTE_ADDR'] = $ip;
};
$right  = static fn(): ?string => login_check('test', 'test-password', totp_code($secret, intdiv(time(), 30)));
$wrong  = static fn(): ?string => login_check('test', 'wrong', '000000');
$kind   = static fn(?string $r): string => $r === null ? 'in' : (str_starts_with($r, 'Zu viele') ? 'braked' : 'checked');
$rows   = static fn(): int => (int) q('SELECT COUNT(*) FROM r1_login_attempts')->fetchColumn();

// csrf: only the right string, never an error for something else (csrf[]=1)
$_SESSION = ['csrf' => 'abc'];
check('csrf', [csrf_valid('abc'), csrf_valid('abd'), csrf_valid(null), csrf_valid(['abc']), csrf_valid('')], [true, false, false, false, false]);
$_SESSION = [];
check('csrf without a session', csrf_valid(''), false);

// where an address counts
check('network IPv4', login_network('192.0.2.7'), '192.0.2.7');
check('network IPv6 is the /64', [login_network('2001:db8:1:2:3:4:5:6'), login_network('2001:db8:1:2::ff')], ['2001:db8:1:2::/64', '2001:db8:1:2::/64']);
check('network IPv4 in IPv6', login_network('::ffff:192.0.2.7'), '192.0.2.7');

// five wrong ones, then the brake, also for the right password
$reset();
$from('192.0.2.1');
check('5 wrong, then braked', array_map(static fn() => $kind($wrong()), range(1, 7)), ['checked', 'checked', 'checked', 'checked', 'checked', 'braked', 'braked']);
check('braked attempts do not add up', $rows(), 5);
check('braked with the right password too', $kind($right()), 'braked');
check('the wait in the message', $wrong(), 'Zu viele Fehlversuche. Bitte in 15 Minuten erneut versuchen.');
q('UPDATE r1_login_attempts SET at = at - ?', [LOGIN_WINDOW + 1]);
check('free again after the window', $kind($right()), 'in');
check('a login clears its attempts', $rows(), 0);

// one IPv6 connection is one visitor, whatever address it takes
$reset();
$out = [];
for ($i = 1; $i <= 6; $i++) {
    $from('2001:db8:aa:bb::' . dechex($i * 4099));
    $out[] = $kind($wrong());
}
check('IPv6 /64 braked together', array_count_values($out), ['checked' => 5, 'braked' => 1]);
$from('2001:db8:aa:bc::1');
check('the next /64 is not', $kind($wrong()), 'checked');

// a code works once
$reset();
$from('192.0.2.2');
$now = intdiv(time(), 30);
check('code: once', [totp_claim($now), totp_claim($now), totp_claim($now - 1), totp_claim($now + 1)], [true, false, false, true]);

// device cookie: genuine, forged, altered, not a string
$id    = str_repeat('ab', 16);
$token = login_device_token($id);
check('device cookie', login_device_id($token), $id);
check('device cookie forged', [
    login_device_id($id . '.' . str_repeat('0', 64)), login_device_id(str_repeat('cd', 16) . substr($token, 32)),
    login_device_id($token . "\n"), login_device_id([$token]), login_device_id(null), login_device_id(''),
], [null, null, null, null, null, null]);

// strangers from everywhere: unknown devices wait, the known one logs in
$reset();
for ($i = 1; $i <= 40; $i++) {
    $from('198.51.100.' . $i);
    $out[$i] = $kind($wrong());
}
check('all strangers together: 30', array_count_values(array_slice($out, -40)), ['checked' => 30, 'braked' => 10]);
$from('192.0.2.3');
check('an unknown device waits', $kind($right()), 'braked');
$_COOKIE = [LOGIN_DEVICE_COOKIE => $id . '.' . str_repeat('0', 64)];
check('a forged cookie does not help', $kind($right()), 'braked');
$_COOKIE = [LOGIN_DEVICE_COOKIE => $token];
$from('198.51.100.1');
check('the known device logs in, even from a blocked address', $kind($right()), 'in');
check('and leaves the attempts of the strangers', $rows(), 30);
// the cookie is no way around the limit
$reset();
$_COOKIE = [LOGIN_DEVICE_COOKIE => $token];
$out = [];
for ($i = 1; $i <= 7; $i++) {
    $from('203.0.113.' . $i);
    $out[] = $kind($wrong());
}
check('a known device has 5 attempts too', $out, ['checked', 'checked', 'checked', 'checked', 'checked', 'braked', 'braked']);
$_COOKIE = [];
check('its attempts do not count for others', $kind($wrong()), 'checked');

// at the same moment: separate processes, as in the audit (all 40 got through before 1.36)
$parallel = static function (string $mode, int $n): array {
    $at    = microtime(true) + 1.0;
    $procs = [];
    for ($i = 0; $i < $n; $i++) {
        $procs[] = popen(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/login-child.php') . " $mode " . sprintf('%.3F', $at), 'r');
    }
    $out = [];
    foreach ($procs as $p) {
        $r       = trim((string) stream_get_contents($p));
        $out[$r] = ($out[$r] ?? 0) + 1;
        pclose($p);
    }
    ksort($out);
    return $out;
};
$reset();
check('20 wrong logins at once', $parallel('wrong', 20), ['braked' => 15, 'checked' => 5]);
$reset();
check('5 right logins at once with one code', $parallel('right', 5)['in'] ?? 0, 1);

$reset();
[$_SERVER, $_COOKIE] = $keep;
