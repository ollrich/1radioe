<?php
/**
 * Outgoing HTTP: playlist downloads, stream tests and logo downloads.
 *
 * Only public http(s) addresses are allowed (no localhost or private networks),
 * the checked IP is pinned for the connection and every redirect is checked again.
 * For local testing, set 'allow_private_urls' => true in config.php.
 */
declare(strict_types=1);

/** Networks that are not the public internet, in addition to what net_public() says about IPv6. */
const NET_INTERNAL = [
    '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12',
    '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '192.168.0.0/16', '198.18.0.0/15',
    '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4',   // the last two: multicast, reserved
    '2001::/23', '2001:db8::/32', '2002::/16', '3fff::/20',              // Teredo and the like, examples, 6to4
];

/** True if an IP address is inside a network such as "10.0.0.0/8" (both IPv4 or both IPv6). */
function net_in(string $ip, string $network): bool
{
    [$net, $bits] = explode('/', $network);
    $a = (string) @inet_pton($ip);
    $b = (string) inet_pton($net);
    if (strlen($a) !== strlen($b)) {
        return false;
    }
    $bytes = intdiv((int) $bits, 8);
    $rest  = (int) $bits % 8;
    if (substr($a, 0, $bytes) !== substr($b, 0, $bytes)) {
        return false;
    }
    return $rest === 0 || (ord($a[$bytes]) >> (8 - $rest)) === (ord($b[$bytes]) >> (8 - $rest));
}

/**
 * True for an address on the public internet. Compared in binary, so no notation gets
 * around it. IPv6: only 2000::/3 is given out, everything else (local, multicast, NAT64,
 * IPv4 written as IPv6) is refused; ::ffff:a.b.c.d counts as the IPv4 address in it.
 */
function net_public(string $ip): bool
{
    $bin = @inet_pton($ip);
    if ($bin === false) {
        return false;
    }
    if (strlen($bin) === 16) {
        if (str_starts_with($bin, str_repeat("\0", 10) . "\xFF\xFF")) {
            $ip = (string) inet_ntop(substr($bin, 12));
        } elseif (!net_in($ip, '2000::/3')) {
            return false;
        }
    }
    foreach (NET_INTERNAL as $network) {
        if (net_in($ip, $network)) {
            return false;
        }
    }
    return true;
}

/** Returns the IP to connect to, or an error message string prefixed with "!". */
function net_resolve(string $host): string
{
    $host = trim($host, '[]');
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        $ips = [$host];
    } elseif (!preg_match('~^[a-z0-9._-]{1,253}$~iD', $host)) {
        // cURL decodes "%31" and umlauts, the lookup here does not: both must see the same host
        return '!Ungültiger Hostname (Umlaute bitte als xn--…): ' . $host;
    } else {
        $ips = @gethostbynamel($host) ?: [];
        if (!$ips) {
            foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $r) {
                $ips[] = $r['ipv6'];
            }
        }
    }
    if (!$ips) {
        return '!Host nicht gefunden: ' . $host;
    }
    if (!cfg('allow_private_urls', false)) {
        foreach ($ips as $ip) {
            if (!net_public($ip)) {
                return '!Interne Adressen sind nicht erlaubt.';
            }
        }
    }
    return $ips[0];
}

/**
 * Resolves a (possibly relative) redirect target against the current URL, the way
 * browsers do (RFC 3986, 5.2): "?x" keeps the path and swaps the query, "a" goes next
 * to the current file or into the current folder ("/live/" and "a" give "/live/a"),
 * "./" and "../" are folded. http_get() checks the result again like any address
 * (http or https only, no private networks).
 */
function net_absolute(string $base, string $location): string
{
    $location = explode('#', $location, 2)[0];   // a fragment never goes to the server
    if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $location)) {
        return $location;
    }
    $p = parse_url($base);
    if (str_starts_with($location, '//')) {
        return $p['scheme'] . ':' . $location;
    }
    $origin = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
    $path   = ($p['path'] ?? '') === '' ? '/' : $p['path'];
    if ($location === '') {
        return $origin . $path . (isset($p['query']) ? '?' . $p['query'] : '');
    }
    if ($location[0] === '?') {
        return $origin . $path . $location;
    }
    [$ref, $query] = array_pad(explode('?', $location, 2), 2, null);
    if ($ref[0] !== '/') {
        $ref = substr($path, 0, (int) strrpos($path, '/') + 1) . $ref;
    }
    return $origin . net_dot_segments($ref) . ($query !== null ? '?' . $query : '');
}

/** Folds "." and ".." in an absolute path: "/a/b/../c" becomes "/a/c", "/a/b/.." becomes "/a/". */
function net_dot_segments(string $path): string
{
    $segments = explode('/', substr($path, 1));
    $last     = count($segments) - 1;
    $out      = [];
    foreach ($segments as $i => $segment) {
        if ($segment === '.' || $segment === '..') {
            if ($segment === '..') {
                array_pop($out);
            }
            if ($i === $last) {
                $out[] = '';   // ends in a folder, keep its slash
            }
            continue;
        }
        $out[] = $segment;
    }
    return '/' . implode('/', $out);
}

/**
 * GET request that reads at most $maxBytes (enough for headers and the start of a stream).
 * $icy requests ICY metadata (song titles), $done($body, $headers) can end the read early.
 * Returns ['ok', 'status', 'headers' (lowercase keys), 'body', 'url' (final), 'error'].
 */
function http_get(string $url, int $maxBytes, int $timeout, int $redirects = 3, bool $icy = false, ?Closure $done = null): array
{
    $fail = static fn(string $error): array => ['ok' => false, 'status' => 0, 'headers' => [], 'body' => '', 'url' => $url, 'error' => $error];
    if (!function_exists('curl_init')) {
        return $fail('PHP-Erweiterung cURL fehlt.');
    }
    for ($hop = 0; $hop <= $redirects; $hop++) {
        $p = parse_url($url);
        if (!$p || !in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true) || empty($p['host'])) {
            return $fail('Ungültige Adresse.');
        }
        $ip = net_resolve($p['host']);
        if ($ip[0] === '!') {
            return $fail(substr($ip, 1));
        }
        $port    = $p['port'] ?? (strtolower($p['scheme']) === 'https' ? 443 : 80);
        $status  = 0;
        $headers = [];
        $body    = '';
        $ch      = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_USERAGENT      => '1radioe/' . APP_VERSION,
            // $icy asks Shoutcast/Icecast to mix the song titles into the stream
            CURLOPT_HTTPHEADER     => ['Accept: */*', 'Icy-MetaData: ' . ($icy ? '1' : '0')],
            // connect to the checked address only (no second DNS lookup that could differ)
            CURLOPT_RESOLVE        => filter_var(trim($p['host'], '[]'), FILTER_VALIDATE_IP) ? []
                : [$p['host'] . ':' . $port . ':' . (str_contains($ip, ':') ? '[' . $ip . ']' : $ip)],
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$status, &$headers): int {
                $len  = strlen($line);
                $line = trim($line);
                if (preg_match('~^(?:HTTP/\S+|ICY)\s+(\d{3})~i', $line, $m)) {
                    $status  = (int) $m[1];
                    $headers = [];
                } elseif (str_contains($line, ':')) {
                    [$k, $v] = explode(':', $line, 2);
                    $headers[strtolower(trim($k))] = trim($v);
                }
                return $len;
            },
            CURLOPT_WRITEFUNCTION  => static function ($ch, string $chunk) use (&$body, &$headers, &$status, $maxBytes, $done): int {
                $body .= $chunk;
                // -1 stops after enough data; $done may stop earlier, e.g. once a song title arrived
                $redirect = $status >= 300 && $status < 400;
                return strlen($body) >= $maxBytes || (!$redirect && $done !== null && $done($body, $headers)) ? -1 : strlen($chunk);
            },
        ]);
        curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        // 23 = we stopped reading on purpose; 28 = timeout, fine for endless streams that sent data
        $enough = $errno === 0 || $errno === 23 || ($errno === 28 && strlen($body) >= 1024);
        if (!$enough) {
            return $fail($errno === 28 ? 'Zeitüberschreitung, der Server antwortet nicht.' : 'Verbindung fehlgeschlagen: ' . $error);
        }
        if (in_array($status, [301, 302, 303, 307, 308], true) && !empty($headers['location'])) {
            $url = net_absolute($url, $headers['location']);
            continue;
        }
        $ok = $status >= 200 && $status < 300;
        return ['ok' => $ok, 'status' => $status, 'headers' => $headers, 'body' => $body, 'url' => $url, 'error' => $ok ? '' : 'HTTP-Status ' . $status];
    }
    return $fail('Zu viele Weiterleitungen.');
}

/** First stream address of a PLS (FileN=...) or M3U playlist, or null. */
function playlist_first_url(string $text): ?string
{
    $text = (string) preg_replace('~^\xEF\xBB\xBF~', '', $text);
    foreach (preg_split('~\R~', $text) ?: [] as $line) {
        if (preg_match('~^\s*(?:File\d+\s*=\s*)?(https?://\S+)~i', $line, $m)) {
            return $m[1];
        }
    }
    return null;
}

/**
 * Tests a stream address: reachable? which format? Follows playlists once.
 * Returns ['ok', 'mime', 'is_playlist', 'info', 'name', 'description', 'resolved'].
 */
function probe_stream(string $url, int $depth = 0): array
{
    $result = ['ok' => false, 'mime' => null, 'is_playlist' => false, 'info' => '', 'name' => '', 'description' => '', 'resolved' => null];
    $res    = http_get($url, 32768, 8);
    if (!$res['ok']) {
        $result['info'] = $res['error'];
        return $result;
    }
    $body  = $res['body'];
    $ctype = strtolower(trim(explode(';', $res['headers']['content-type'] ?? '')[0]));
    $head  = ltrim(substr($body, 0, 512), "\xEF\xBB\xBF \t\r\n");
    $result['name']        = trim($res['headers']['icy-name'] ?? '');
    $result['description'] = trim($res['headers']['icy-description'] ?? '');

    // HLS
    if (str_starts_with($head, '#EXTM3U') && str_contains($body, '#EXT-X-')) {
        return ['ok' => true, 'mime' => 'application/vnd.apple.mpegURL', 'info' => 'HLS-Stream'] + $result;
    }
    // PLS or M3U playlist: test the first stream inside
    $isPls = str_starts_with(strtolower($head), '[playlist]') || $ctype === 'audio/x-scpls';
    $isM3u = str_starts_with($head, '#EXTM3U') || in_array($ctype, ['audio/x-mpegurl', 'audio/mpegurl', 'application/x-mpegurl'], true)
        || (looks_like_playlist($url) && preg_match('~^https?://~mi', $body));
    if ($isPls || $isM3u) {
        $inner = playlist_first_url($body);
        if ($inner === null || $depth > 0) {
            $result['info'] = 'Playlist ohne gültige Stream-Adresse.';
            return $result;
        }
        $sub = probe_stream($inner, $depth + 1);
        $sub['is_playlist'] = true;
        $sub['resolved']    = $inner;
        $sub['info']        = 'Playlist, erster Stream: ' . $sub['info'];
        return $sub;
    }

    $bitrate = isset($res['headers']['icy-br']) ? ', ' . (int) $res['headers']['icy-br'] . ' kbit/s' : '';
    $name    = $result['name'] !== '' ? ', „' . $result['name'] . '“' : '';

    // Ogg: Vorbis is supported, Opus and FLAC in Ogg are not
    if (str_starts_with($body, 'OggS')) {
        if (str_contains($body, 'OpusHead')) {
            $result['info'] = 'Ogg Opus wird von Sonos nicht unterstützt. Der Sender bietet vielleicht MP3 oder AAC an.';
            return $result;
        }
        if (str_contains($body, "\x01vorbis")) {
            return ['ok' => true, 'mime' => 'application/ogg', 'info' => 'Ogg Vorbis' . $bitrate . $name] + $result;
        }
        $result['info'] = 'Unbekanntes Ogg-Format, Sonos unterstützt nur Ogg Vorbis.';
        return $result;
    }
    if (str_starts_with($body, 'fLaC') || $ctype === 'audio/flac') {
        return ['ok' => true, 'mime' => 'audio/flac', 'info' => 'FLAC' . $bitrate . $name] + $result;
    }

    // MP3 or AAC: check the frame header, use the Content-Type as a hint
    $frame = audio_frame_type($body);
    if ($frame === 'aac' || ($frame === null && in_array($ctype, ['audio/aac', 'audio/aacp', 'audio/x-aac', 'audio/mp4a-latm'], true))) {
        return ['ok' => true, 'mime' => 'audio/aac', 'info' => 'AAC' . $bitrate . $name] + $result;
    }
    if ($frame === 'mp3' || ($frame === null && in_array($ctype, ['audio/mpeg', 'audio/mp3', 'audio/mpeg3'], true))) {
        return ['ok' => true, 'mime' => 'audio/mpeg', 'info' => 'MP3' . $bitrate . $name] + $result;
    }
    $result['info'] = 'Format nicht erkannt' . ($ctype !== '' ? ' (Content-Type: ' . $ctype . ')' : '') . '.';
    return $result;
}

/**
 * Can a browser on an HTTPS page play this stream? Browsers block plain HTTP audio
 * there. Decisive is the address that is actually played, for a playlist its first
 * stream. For an http:// address the same address with https:// is tried as well.
 *
 * $probe: the result of probe_stream($url).
 * Returns ['https' => true|false|null (unknown), 'https_url' => an https address that
 * works and could replace the stored one, or null].
 */
function probe_https(string $url, array $probe): array
{
    if (empty($probe['ok'])) {
        return ['https' => null, 'https_url' => null];
    }
    $played = (string) ($probe['resolved'] ?? $url);
    if (str_starts_with(strtolower($played), 'https://')) {
        return ['https' => true, 'https_url' => null];
    }
    if (str_starts_with(strtolower($url), 'http://')) {
        $variant = 'https://' . substr($url, 7);
        $alt     = probe_stream($variant);
        if ($alt['ok'] && str_starts_with(strtolower((string) ($alt['resolved'] ?? $variant)), 'https://')) {
            return ['https' => false, 'https_url' => $variant];
        }
    }
    return ['https' => false, 'https_url' => null];
}

/** Looks for MPEG audio frame headers: 'aac' (ADTS), 'mp3', or null. */
function audio_frame_type(string $data): ?string
{
    if (str_starts_with($data, 'ID3') && strlen($data) > 10) {
        $size = (ord($data[6]) << 21) | (ord($data[7]) << 14) | (ord($data[8]) << 7) | ord($data[9]);
        $data = substr($data, 10 + $size);
    }
    $len = min(strlen($data) - 4, 16384);
    for ($i = 0; $i < $len; $i++) {
        if ($data[$i] !== "\xFF") {
            continue;
        }
        $b1 = ord($data[$i + 1]);
        if (($b1 & 0xF6) === 0xF0) {
            // ADTS: confirm with the frame length pointing at the next sync word
            $flen = ((ord($data[$i + 3]) & 0x03) << 11) | (ord($data[$i + 4]) << 3) | (ord($data[$i + 5] ?? "\0") >> 5);
            if ($flen > 7 && isset($data[$i + $flen + 1]) && $data[$i + $flen] === "\xFF" && (ord($data[$i + $flen + 1]) & 0xF6) === 0xF0) {
                return 'aac';
            }
        } elseif (($b1 & 0xE0) === 0xE0 && ($b1 & 0x06) !== 0) {
            // MPEG audio layer I to III: confirm with a second frame
            $b2      = ord($data[$i + 2]);
            $version = ($b1 >> 3) & 0x03;   // 3 = MPEG1, 2 = MPEG2, 0 = MPEG2.5
            $layer   = ($b1 >> 1) & 0x03;   // 1 = layer III
            $brIndex = $b2 >> 4;
            $srIndex = ($b2 >> 2) & 0x03;
            if ($layer !== 1 || $version === 1 || $brIndex === 0 || $brIndex === 15 || $srIndex === 3) {
                continue;
            }
            $rates   = $version === 3 ? [0, 32, 40, 48, 56, 64, 80, 96, 112, 128, 160, 192, 224, 256, 320] : [0, 8, 16, 24, 32, 40, 48, 56, 64, 80, 96, 112, 128, 144, 160];
            $samples = [3 => [44100, 48000, 32000], 2 => [22050, 24000, 16000], 0 => [11025, 12000, 8000]][$version][$srIndex];
            $flen    = intdiv(($version === 3 ? 144000 : 72000) * $rates[$brIndex], $samples) + (($b2 >> 1) & 1);
            if (isset($data[$i + $flen + 1]) && $data[$i + $flen] === "\xFF" && (ord($data[$i + $flen + 1]) & 0xE0) === 0xE0) {
                return 'mp3';
            }
        }
    }
    return null;
}
