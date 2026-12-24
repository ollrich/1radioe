<?php
/** Addresses in playlists and redirects (net_absolute, RFC 3986), HTTPS detection. */
declare(strict_types=1);

$cases = [
    // base, reference, result
    ['https://example.org/live.pls', '?token=neu', 'https://example.org/live.pls?token=neu'],
    ['https://example.org/live.pls?old=1', '?token=neu', 'https://example.org/live.pls?token=neu'],
    ['https://example.org/live/', 'a.mp3', 'https://example.org/live/a.mp3'],
    ['https://example.org/live/x.pls', 'a.mp3', 'https://example.org/live/a.mp3'],
    ['https://example.org/a/b/c.pls', '../d.mp3', 'https://example.org/a/d.mp3'],
    ['https://example.org/a/b/c.pls', './d.mp3', 'https://example.org/a/b/d.mp3'],
    ['https://example.org/a/b/c.pls', '../../../d.mp3', 'https://example.org/d.mp3'],
    ['https://example.org/a/b/c.pls', '..', 'https://example.org/a/'],
    ['https://example.org/a/b/c.pls', '/x/./y/../z?q=1', 'https://example.org/x/z?q=1'],
    ['https://example.org:8443/a/b', 'c', 'https://example.org:8443/a/c'],
    ['https://example.org', 'c', 'https://example.org/c'],
    ['https://example.org', '?q', 'https://example.org/?q'],
    ['https://example.org/a?x=1', '', 'https://example.org/a?x=1'],
    ['https://example.org/a?x=1', '#frag', 'https://example.org/a?x=1'],
    ['https://example.org/a', 'b#frag', 'https://example.org/b'],
    ['https://example.org/a', '//cdn.example.net/s.mp3', 'https://cdn.example.net/s.mp3'],
    ['http://example.org/a', 'HTTPS://other.example/s', 'HTTPS://other.example/s'],
    ['https://example.org/a', 'ftp://x/y', 'ftp://x/y'],   // http_get() refuses it afterwards
    ['https://[2001:db8::1]/a/b', 'c', 'https://[2001:db8::1]/a/c'],
];
foreach ($cases as [$base, $ref, $want]) {
    check("net_absolute($base, $ref)", net_absolute($base, $ref), $want);
}

// HTTPS only as the web server sees it, never from a header anyone can send
$keep = $_SERVER;
foreach ([[[], false], [['HTTPS' => 'on'], true], [['HTTPS' => 'off'], false], [['HTTP_X_FORWARDED_PROTO' => 'https'], false]] as [$server, $want]) {
    $_SERVER = $keep;
    unset($_SERVER['HTTPS'], $_SERVER['HTTP_X_FORWARDED_PROTO']);
    $_SERVER = $server + $_SERVER;
    check('is_https ' . json_encode($server), is_https(), $want);
}
$_SERVER = $keep;

// internal addresses are refused on the server (allow_private_urls is off in the tests)
foreach (['127.0.0.1', '10.1.2.3', '172.16.0.1', '172.31.255.255', '192.168.0.1', '169.254.169.254', '0.0.0.0', '100.64.0.0', '100.64.0.1', '100.127.255.255',
    '192.0.0.1', '198.18.0.1', '198.19.255.255', '224.0.0.1', '239.255.255.250', '240.0.0.1', '255.255.255.255',
    '::', '::1', '[::1]', 'fd00::1', 'fe80::1', 'fec0::1', 'ff02::1', '::ffff:192.168.0.1', '::ffff:c0a8:1', '0:0:0:0:0:ffff:7f00:1',
    '::127.0.0.1', '::7f00:1', '64:ff9b::10.0.0.1', '64:ff9b::7f00:1', '64:ff9b:1::1', '2002:7f00:1::', '2001::1', '2001:db8::1'] as $ip) {
    check("internal address refused: $ip", net_resolve($ip), '!Interne Adressen sind nicht erlaubt.');
}
foreach (['8.8.8.8', '100.63.255.255', '100.128.0.1', '172.15.255.255', '172.32.0.1', '192.0.1.1', '198.17.255.255', '198.20.0.1', '223.255.255.255',
    '2001:4860:4860::8888', '2a00:1450:4001:80b::200e', '::ffff:8.8.8.8'] as $ip) {
    check("public address allowed: $ip", net_resolve($ip), $ip);
}
// a host PHP and cURL could read differently never gets as far as a connection
foreach (['good.example%2eevil.example', '%31%32%37.0.0.1', '::1%25lo0', 'ⓔvil.example', 'müller.example', 'a b.example', "good.example\n", ''] as $host) {
    check('host refused: ' . json_encode($host), str_starts_with(net_resolve($host), '!Ungültiger Hostname'), true);
}
check('a plain host is looked up', net_resolve('does-not-exist_1.invalid'), '!Host nicht gefunden: does-not-exist_1.invalid');
