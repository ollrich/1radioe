<?php
/**
 * FLAC and WAV besides MP3 (1.34): reading length, quality and tags, importing under the
 * right file name, and Sonos: what it cannot play (over 48 kHz, WAV over 16 bit, more
 * than two channels) stays in the library and the app but is left out in Sonos.
 * The files are made here, a few bytes of audio each.
 */
declare(strict_types=1);

$dir = sys_get_temp_dir() . '/r1-formats-' . getmypid();
@mkdir($dir, 0700, true);
$put = static function (string $name, string $bytes) use ($dir): string {
    file_put_contents("$dir/$name", $bytes);
    return "$dir/$name";
};
$error = static function (callable $fn): string {
    try {
        $fn();
        return 'no error';
    } catch (InputError $e) {
        return $e->getMessage();
    }
};

/** A FLAC file: STREAMINFO, Vorbis comments, a picture, then stand-in audio. */
$flac = static function (int $rate, int $bits, int $channels, int $seconds, array $comments = [], ?string $picture = null): string {
    $block = static fn(int $type, string $data, bool $last) => chr(($last ? 0x80 : 0) | $type) . substr(pack('N', strlen($data)), 1) . $data;
    $info  = pack('nn', 4096, 4096) . "\0\0\0\0\0\0"
        . pack('J', ($rate << 44) | (($channels - 1) << 41) | (($bits - 1) << 36) | ($rate * $seconds)) . str_repeat("\0", 16);
    $vc = pack('V', 9) . 'reference' . pack('V', count($comments));
    foreach ($comments as $c) {
        $vc .= pack('V', strlen($c)) . $c;
    }
    $out = 'fLaC' . $block(0, $info, false) . $block(4, $vc, $picture === null);
    if ($picture !== null) {
        $out .= $block(6, pack('N', 3) . pack('N', 10) . 'image/jpeg' . pack('N', 0) . pack('NNNN', 120, 120, 24, 0) . pack('N', strlen($picture)) . $picture, true);
    }
    return $out . str_repeat("\xFF\xF8", 2000);
};

/** A WAV file: format chunk, INFO list, PCM data of $seconds. */
$wav = static function (int $rate, int $bits, int $channels, float $seconds, int $format = 1, array $info = []): string {
    $fmt  = pack('vvVVvv', $format, $channels, $rate, $rate * $channels * intdiv($bits, 8), $channels * intdiv($bits, 8), $bits);
    if ($format === 0xFFFE) {   // WAVE_FORMAT_EXTENSIBLE, sub format PCM
        $fmt .= pack('vvV', 22, $bits, 3) . pack('v', 1) . "\0\0\0\0\x10\0\x80\0\0\xAA\0\x38\x9B\x71";
    }
    $list = 'INFO';
    foreach ($info as $id => $value) {
        $value .= "\0";
        $list  .= $id . pack('V', strlen($value)) . $value . (strlen($value) & 1 ? "\0" : '');
    }
    $data = str_repeat("\0", (int) ($rate * $channels * intdiv($bits, 8) * $seconds));
    $body = 'WAVE' . 'fmt ' . pack('V', strlen($fmt)) . $fmt . ($info ? 'LIST' . pack('V', strlen($list)) . $list : '') . 'data' . pack('V', strlen($data)) . $data;
    return 'RIFF' . pack('V', strlen($body)) . $body;
};

/** An MP3: frames of MPEG-1 layer III, 128 kbit/s, 44.1 kHz, stereo. */
$mp3 = static fn(int $frames): string => str_repeat("\xFF\xFB\x90\x00" . str_repeat("\0", 413), $frames);

// reading
$cover = test_jpeg(200, 40, 40, 120, 120);
$f = flac_read($put('a.flac', $flac(44100, 16, 2, 3, ['TITLE=Nachtzug', 'ARTIST=Eins', 'artist=Zwei', 'ALBUM=Gleis 4', 'COMMENT=egal'], $cover)));
check('flac: format and quality', [$f['format'], $f['sample_rate'], $f['bits'], $f['channels'], $f['duration']], ['flac', 44100, 16, 2, 3]);
check('flac: tags, several artists', [$f['tags']['title'], $f['tags']['artist'], $f['tags']['album']], ['Nachtzug', 'Eins, Zwei', 'Gleis 4']);
check('flac: cover', $f['tags']['cover'], $cover);
check('flac behind an ID3 tag', flac_read($put('b.flac', "ID3\x03\0\0\0\0\0\x0A" . str_repeat("\0", 10) . $flac(48000, 24, 2, 1)))['sample_rate'] ?? null, 48000);
$w = wav_read($put('a.wav', $wav(44100, 16, 2, 2, 1, ['INAM' => 'Regen', 'IART' => 'Drei', 'IPRD' => 'Wetter'])));
check('wav: format and quality', [$w['format'], $w['sample_rate'], $w['bits'], $w['channels'], $w['duration'], $w['bitrate']], ['wav', 44100, 16, 2, 2, 1411]);
check('wav: tags from INFO', [$w['tags']['title'], $w['tags']['artist'], $w['tags']['album']], ['Regen', 'Drei', 'Wetter']);
$x = wav_read($put('x.wav', $wav(48000, 24, 2, 1, 0xFFFE)));
check('wav extensible with PCM', [$x['format'] ?? null, $x['bits'] ?? null, $x['duration'] ?? null], ['wav', 24, 1]);
check('wav floating point', wav_read($put('f.wav', $wav(44100, 32, 2, 1, 3))), ['error' => 'nur unkomprimiertes PCM']);
check('not flac, not wav', [flac_read($put('n.bin', 'hello world')), wav_read("$dir/n.bin")], [null, null]);
$m = track_probe($put('a.mp3', $mp3(60)));
check('mp3: still found', [$m['format'], $m['sample_rate'], $m['channels'], $m['bits']], ['mp3', 44100, 2, 0]);

// what Sonos plays
check('sonos: mp3', track_sonos_note(['format' => 'mp3', 'sample_rate' => 44100, 'bits' => 0, 'channels' => 2]), null);
check('sonos: flac 24/48', track_sonos_note(['format' => 'flac', 'sample_rate' => 48000, 'bits' => 24, 'channels' => 2]), null);
check('sonos: flac 96 kHz', track_sonos_note(['format' => 'flac', 'sample_rate' => 96000, 'bits' => 24, 'channels' => 2]), '96 kHz, Sonos spielt höchstens 48 kHz');
check('sonos: 88.2 kHz', track_sonos_note(['format' => 'flac', 'sample_rate' => 88200, 'bits' => 16, 'channels' => 2]), '88,2 kHz, Sonos spielt höchstens 48 kHz');
check('sonos: wav 24 bit', track_sonos_note(['format' => 'wav', 'sample_rate' => 48000, 'bits' => 24, 'channels' => 2]), '24 Bit, Sonos spielt WAV mit höchstens 16 Bit');
check('sonos: six channels', track_sonos_note(['format' => 'flac', 'sample_rate' => 48000, 'bits' => 16, 'channels' => 6]), '6 Kanäle, Sonos spielt nur Mono und Stereo');
check('sonos: rows from before 1.34', track_sonos_note(['format' => 'mp3', 'sample_rate' => 0, 'bits' => 0, 'channels' => 0]), null);
check('mime types', array_map(static fn($x) => track_mime(['format' => $x]), ['mp3', 'flac', 'wav']), ['audio/mpeg', 'audio/flac', 'audio/wav']);

// importing
$t1 = track_import($put('Nachtzug.flac', $flac(44100, 16, 2, 3, ['TITLE=Nachtzug'], $cover)), 'Nachtzug.flac');
check('import flac: file name', str_ends_with($t1['file'], '.flac'), true);
check('import flac: stored', [$t1['format'], (int) $t1['sample_rate'], (int) $t1['bits'], (int) $t1['channels'], $t1['title'], $t1['cover'] !== null], ['flac', 44100, 16, 2, 'Nachtzug', true]);
$t2 = track_import($put('hires.flac', $flac(96000, 24, 2, 2)), 'hires.flac');
check('import hi-res: taken, title from the name', [$t2['title'], track_public($t2)['sonos']], ['hires', '96 kHz, Sonos spielt höchstens 48 kHz']);
$t3 = track_import($put('Regen.wav', $wav(44100, 16, 2, 1, 1, ['INAM' => 'Regen'])), 'Regen.wav');
check('import wav', [str_ends_with($t3['file'], '.wav'), $t3['format'], track_public($t3)['sonos'], track_public($t3)['format']], [true, 'wav', null, 'wav']);
check('import float wav refused', $error(fn() => track_import($put('f2.wav', $wav(44100, 32, 2, 1, 3)), 'f2.wav')), '„f2.wav“: WAV-Dateien gehen nur unkomprimiertes PCM.');
check('import other refused', $error(fn() => track_import($put('x.ogg', 'OggS' . str_repeat("\0", 100)), 'x.ogg')), '„x.ogg“ ist keine MP3-, FLAC- oder WAV-Datei.');
check('import same flac again: duplicate', track_import($put('again.flac', $flac(44100, 16, 2, 3, ['TITLE=Nachtzug'], $cover)), 'again.flac')['duplicate'], true);

// Sonos leaves out what it cannot play; the app keeps everything
$save  = static fn(array $in): array => station_save($in + ['mime' => 'audio/mpeg', 'active' => 1]);
$mixed = $save(['kind' => 'playlist', 'title' => 'Gemischt']);
$hires = $save(['kind' => 'playlist', 'title' => 'Nur Hi-Res']);
playlist_set_tracks((int) $mixed['id'], [(int) $t1['id'], (int) $t2['id'], (int) $t3['id']]);
playlist_set_tracks((int) $hires['id'], [(int) $t2['id']]);
$stats = playlist_stats();
check('stats: all tracks, sonos tracks', [$stats[(int) $mixed['id']]['tracks'], $stats[(int) $mixed['id']]['sonos']], [3, 2]);
$visible = array_map(static fn($s) => $s['title'], sonos_visible(stations_all(true), $stats, null));
check('sonos: mixed playlist shown', in_array('Gemischt', $visible, true), true);
check('sonos: only hi-res playlist left out', in_array('Nur Hi-Res', $visible, true), false);
$app = [];
foreach (playlists_api('olli') as $p) {
    $app[$p['name']] = array_map(static fn($t) => $t['format'], $p['tracks']);
}
check('app: every track with its format', [$app['Gemischt'] ?? null, $app['Nur Hi-Res'] ?? null], [['flac', 'flac', 'wav'], ['flac']]);
check('inbox takes the three formats', array_map(static fn($n) => (bool) preg_match('~\.(mp3|flac|wav)$~i', $n), ['a.MP3', 'b.flac', 'c.WAV', 'd.ogg']), [true, true, true, false]);

// leave nothing for the other groups
foreach ([$mixed, $hires] as $p) {
    station_delete((int) $p['id']);
}
foreach ([$t1, $t2, $t3] as $t) {
    track_delete((int) $t['id']);
}
array_map('unlink', glob("$dir/*") ?: []);
@rmdir($dir);
