<?php
/**
 * One login in a process of its own, for tests/auth.test.php: waits for the given moment,
 * so that many of them try at once. Arguments: wrong|right, start time. Prints "in",
 * "braked" or "checked". Uses the test config from R1_CONFIG and nothing without it.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || !getenv('R1_CONFIG')) {
    exit;
}
$_SERVER['REMOTE_ADDR'] = '203.0.113.200';
require dirname(__DIR__) . '/app/bootstrap.php';
require dirname(__DIR__) . '/app/auth.php';

db();
$code = totp_code((string) cfg('admin.totp_secret'), intdiv((int) (float) $argv[2], 30));
while (microtime(true) < (float) $argv[2]) {
    usleep(200);
}
$r = $argv[1] === 'right' ? login_check('test', 'test-password', $code) : login_check('test', 'wrong', '000000');
echo $r === null ? 'in' : (str_starts_with($r, 'Zu viele') ? 'braked' : 'checked');
