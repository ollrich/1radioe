<?php
/**
 * Deleting posts again (1.33): automatic posts older than the set days go on Bluesky and
 * Mastodon, test posts and young posts stay. Already deleted counts as deleted, a post of
 * another account is marked and left alone, errors of the account wait for the next run.
 * The networks are stand-ins, no request leaves.
 */
declare(strict_types=1);

$station = station_save(['kind' => 'stream', 'title' => 'Post FM', 'stream_url' => 'https://post.example/live.mp3', 'mime' => 'audio/mpeg', 'active' => 1]);
$s = social_settings();
$s['enabled']        = true;
$s['delete_after']   = 2;
$s['masto']          = array_replace($s['masto'], ['enabled' => true, 'instance' => 'https://masto.test', 'secret' => social_seal('masto-token-0123456789')]);
$s['bsky']           = array_replace($s['bsky'], ['enabled' => true, 'pds' => 'https://pds.test', 'handle' => 'me.bsky.test', 'secret' => social_seal('abcd-efgh-ijkl-mnop')]);
social_store($s);

$now = time();
$day = 86400;
/** A log entry as social_run() writes it, $age days old. */
$post = static function (float $age, string $kind = 'auto', array $urls = [], array $ids = [], string $outcome = 'posted') use ($station, $now, $day): int {
    $e = social_log($station, $kind, $outcome, '', 'text', $urls, [], $ids);
    q('UPDATE r1_social_posts SET created_at = ? WHERE id = ?', [$now - (int) ($age * $day), $e['id']]);
    return $e['id'];
};
$row = static fn(int $id): array => q('SELECT * FROM r1_social_posts WHERE id = ?', [$id])->fetch();

// what the stand-in networks answer, by method and path; every request is kept
$calls   = [];
$answers = [];
$net = static function (string $method, string $url, array $headers = [], ?string $body = null) use (&$calls, &$answers): array {
    $calls[] = $method . ' ' . $url . ($body !== null ? ' ' . $body : '');
    foreach ($answers as $match => $answer) {
        if (str_contains($method . ' ' . $url . ' ' . $body, $match)) {
            if ($answer instanceof Throwable) {
                throw $answer;
            }
            return $answer;
        }
    }
    if (str_contains($url, 'createSession')) {
        return ['status' => 200, 'json' => ['accessJwt' => 'jwt', 'did' => 'did:plc:me', 'handle' => 'me.bsky.test']];
    }
    return ['status' => 200, 'json' => []];
};

$old    = $post(3, 'auto', ['masto' => 'https://masto.test/@me/1001', 'bsky' => 'https://bsky.app/profile/me.bsky.test/post/3kold'],
    ['masto' => '1001', 'bsky' => 'at://did:plc:me/app.bsky.feed.post/3kold']);
$legacy = $post(10, 'auto', ['masto' => 'https://masto.test/@me/2002', 'bsky' => 'https://bsky.app/profile/me.bsky.test/post/3klegacy']);   // before 1.33: no ids
$young  = $post(1, 'auto', ['masto' => 'https://masto.test/@me/3003']);
$test   = $post(5, 'test', ['masto' => 'https://masto.test/@me/4004']);
$skip   = $post(5, 'auto', [], [], 'skipped');
$half   = $post(4, 'auto', ['masto' => 'https://masto.test/@me/5005'], ['masto' => '5005'], 'partial');
$other  = $post(6, 'auto', ['masto' => 'https://other.test/@me/6006'], ['masto' => '6006']);
$hand   = $post(7, 'auto', ['masto' => 'https://masto.test/@me/7007', 'bsky' => 'https://bsky.app/profile/me.bsky.test/post/3khand'],
    ['masto' => '7007', 'bsky' => 'at://did:plc:me/app.bsky.feed.post/3khand']);
$answers = [
    'statuses/7007' => ['status' => 404, 'json' => ['error' => 'Record not found']],
    '"rkey":"3khand"' => ['status' => 400, 'json' => ['error' => 'InvalidRequest', 'message' => 'Could not locate record']],
];

// switched off: nothing happens
social_store(['delete_after' => 0] + $s);
check('off: nothing', social_cleanup($now, $net), []);
check('off: no request', $calls, []);
social_store($s);

$done = social_cleanup($now, $net);
check('deleted: old, both', $done[$old] ?? null, ['bsky' => 'deleted', 'masto' => 'deleted']);
check('deleted: before 1.33, ids from the addresses', $done[$legacy] ?? null, ['bsky' => 'deleted', 'masto' => 'deleted']);
check('deleted: partial post, Mastodon only', $done[$half] ?? null, ['masto' => 'deleted']);
check('deleted by hand counts', $done[$hand] ?? null, ['bsky' => 'gone', 'masto' => 'gone']);
check('another instance: not deletable', $done[$other] ?? null, ['masto' => 'foreign']);
check('young, test and skipped posts stay', array_intersect_key($done, array_flip([$young, $test, $skip])), []);
check('Mastodon request', in_array('DELETE https://masto.test/api/v1/statuses/2002', $calls, true), true);
check('Bluesky request', in_array('POST https://pds.test/xrpc/com.atproto.repo.deleteRecord {"repo":"did:plc:me","collection":"app.bsky.feed.post","rkey":"3klegacy"}', $calls, true), true);
check('one Bluesky session per run', count(array_filter($calls, static fn($c) => str_contains($c, 'createSession'))), 1);
check('oldest first', array_keys($done), [$legacy, $hand, $other, $half, $old]);
check('stored: deleted at', (int) $row($old)['masto_deleted'], $now);
check('stored: not deletable is 0', (int) $row($other)['masto_deleted'], 0);
check('young post open', $row($young)['masto_deleted'], null);
check('log: deleted', social_log_public($row($old))['masto']['deleted'], 'gelöscht am ' . date('d.m.Y H:i', $now));
check('log: not deletable', social_log_public($row($other))['masto']['deleted'], 'nicht löschbar, gehört zu einem anderen Konto');
check('log: young post still there', social_log_public($row($young))['masto']['deleted'], null);

$calls = [];
check('second run: nothing left', social_cleanup($now, $net), []);
check('second run: no request', $calls, []);

// errors: the account (token, rate limit, connection) waits without counting, the post's own count
$a = $post(3, 'auto', ['masto' => 'https://masto.test/@me/8008'], ['masto' => '8008']);
$b = $post(3, 'auto', ['masto' => 'https://masto.test/@me/9009'], ['masto' => '9009']);
$answers = ['statuses/' => ['status' => 401, 'json' => ['error' => 'The access token is invalid']]];
$calls   = [];
social_cleanup($now, $net);
check('token refused: one request, then the network waits', count($calls), 1);
check('token refused: not counted', (int) $row($a)['delete_tries'], 0);
check('token refused: shown at the posts', str_contains((string) social_log_public($row($b))['delete_error'], 'Token ungültig'), true);
$answers = ['statuses/' => new SocialError('Keine Verbindung zu masto.test')];
social_cleanup($now, $net);
check('no connection: not counted', (int) $row($a)['delete_tries'], 0);
$answers = ['statuses/8008' => ['status' => 422, 'json' => ['error' => 'odd']]];
social_cleanup($now, $net);
check('own error: counted', (int) $row($a)['delete_tries'], 1);
check('the other one went', $row($b)['masto_deleted'] !== null, true);
for ($i = 0; $i < SOCIAL_CLEAN_TRIES; $i++) {
    social_cleanup($now, $net);
}
check('given up after the tries', (int) $row($a)['delete_tries'], SOCIAL_CLEAN_TRIES);
$calls = [];
social_cleanup($now, $net);
check('given up: no more requests', $calls, []);
check('given up: error stays visible', str_contains((string) social_log_public($row($a))['delete_error'], 'odd'), true);

// a network that is switched off waits: its posts stay open
$c = $post(3, 'auto', ['bsky' => 'https://bsky.app/profile/me.bsky.test/post/3kwait'], ['bsky' => 'at://did:plc:me/app.bsky.feed.post/3kwait']);
social_store(array_replace_recursive($s, ['bsky' => ['enabled' => false]]));
$answers = [];
$calls   = [];
social_cleanup($now, $net);
check('Bluesky off: post waits', $row($c)['bsky_deleted'], null);
check('Bluesky off: no request', $calls, []);
social_store($s);
social_cleanup($now, $net);
check('Bluesky on again: deleted', (int) $row($c)['bsky_deleted'], $now);
// a stored URI of another account is not touched
$d = $post(3, 'auto', ['bsky' => 'https://bsky.app/profile/old.bsky.test/post/3kother'], ['bsky' => 'at://did:plc:other/app.bsky.feed.post/3kother']);
$calls = [];
check('other Bluesky account: not deletable', social_cleanup($now, $net)[$d] ?? null, ['bsky' => 'foreign']);
check('other Bluesky account: no deleteRecord', count(array_filter($calls, static fn($x) => str_contains($x, 'deleteRecord'))), 0);

// one run per quarter of an hour, also with parallel requests
q("DELETE FROM r1_settings WHERE k = 'social_cleanup_at'");
check('claim: first', social_cleanup_claim($now), true);
check('claim: right after', social_cleanup_claim($now + 60), false);
check('claim: after a quarter of an hour', social_cleanup_claim($now + SOCIAL_CLEAN_EVERY), true);

// the setting
check('setting: saved', social_save(['delete_after' => '2', 'bsky' => ['template' => '{sender}', 'lang' => 'en'], 'masto' => ['template' => '{sender}', 'lang' => 'de'],
    'delay' => 3, 'cooldown' => 6, 'daily' => 4])['delete_after'], 2);
$refused = null;
try {
    social_save(['delete_after' => '31', 'bsky' => ['template' => '{sender}', 'lang' => 'en'], 'masto' => ['template' => '{sender}', 'lang' => 'de'], 'delay' => 3, 'cooldown' => 6, 'daily' => 4]);
} catch (InputError $e) {
    $refused = array_keys($e->fields);
}
check('setting: at most 30 days', $refused, ['delete_after']);

// leave nothing for the other groups: no posting, no station, no log
q("DELETE FROM r1_settings WHERE k IN ('social', 'social_cleanup_at')");
q('DELETE FROM r1_social_posts');
station_delete((int) $station['id']);
