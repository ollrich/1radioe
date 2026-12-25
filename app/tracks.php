<?php
/**
 * Track library (MP3, FLAC, WAV, M4A) and playlists.
 *
 * Tracks are stored once in www/media/tracks/ under random, unguessable file names
 * (Sonos speakers download them directly). Playlists are rows in r1_stations with
 * kind = 'playlist'; r1_playlist_tracks holds their tracks in order. A track can be
 * part of several playlists.
 *
 * Imports read title, artist, album and cover from ID3 tags (v1, v2.2, v2.3, v2.4), from
 * FLAC's Vorbis comments and pictures, from a WAV's INFO list or its ID3 chunk, from the
 * iTunes tags of an M4A. The duration comes from the MPEG frames (Xing/Info/VBRI header or
 * constant bitrate), from FLAC's STREAMINFO, from the size of a WAV's PCM data or from
 * the M4A's track header.
 *
 * Sonos plays at most 48 kHz, FLAC and ALAC with up to 24 bit, WAV with 16 bit, mono or
 * stereo (support.sonos.com, supported audio formats). Files beyond that are kept for the app,
 * marked in the admin and left out in Sonos (track_sonos_ok()).
 */
declare(strict_types=1);

const TRACK_MAX_BYTES = 300 * 1024 * 1024;
const TRACK_FORMATS   = ['mp3' => 'audio/mpeg', 'flac' => 'audio/flac', 'wav' => 'audio/wav', 'm4a' => 'audio/mp4'];   // format => MIME type

/**
 * Highest value a file may claim, beyond that its header is broken: field => [label, limit].
 * Generous on purpose, what Sonos plays is decided by track_sonos_note(). A week is more
 * than TRACK_MAX_BYTES holds even at the lowest bitrate.
 */
const TRACK_LIMITS = [
    'channels'    => ['Kanäle', 32],
    'bits'        => ['Bit', 64],
    'sample_rate' => ['Abtastrate', 768000],
    'bitrate'     => ['Bitrate', 4000000],
    'duration'    => ['Dauer', 7 * 86400],
];

/* =====================================================================================
 * Reading MP3 files
 * ===================================================================================== */

/**
 * Parses an MPEG audio layer III frame header at $i.
 * Returns [length, bitrate kbps, sample rate, samples per frame, mpeg1, mono] or null.
 */
function mp3_frame(string $d, int $i): ?array
{
    if (!isset($d[$i + 3]) || $d[$i] !== "\xFF" || (ord($d[$i + 1]) & 0xE0) !== 0xE0) {
        return null;
    }
    $b1      = ord($d[$i + 1]);
    $b2      = ord($d[$i + 2]);
    $version = ($b1 >> 3) & 3;     // 3 = MPEG1, 2 = MPEG2, 0 = MPEG2.5
    $layer   = ($b1 >> 1) & 3;     // 1 = layer III
    $brIndex = $b2 >> 4;
    $srIndex = ($b2 >> 2) & 3;
    if ($version === 1 || $layer !== 1 || $brIndex === 0 || $brIndex === 15 || $srIndex === 3) {
        return null;
    }
    $mpeg1 = $version === 3;
    $rates = $mpeg1 ? [0, 32, 40, 48, 56, 64, 80, 96, 112, 128, 160, 192, 224, 256, 320] : [0, 8, 16, 24, 32, 40, 48, 56, 64, 80, 96, 112, 128, 144, 160];
    $srate = [3 => [44100, 48000, 32000], 2 => [22050, 24000, 16000], 0 => [11025, 12000, 8000]][$version][$srIndex];
    $spf   = $mpeg1 ? 1152 : 576;
    $len   = intdiv(intdiv($spf, 8) * $rates[$brIndex] * 1000, $srate) + (($b2 >> 1) & 1);
    return [$len, $rates[$brIndex], $srate, $spf, $mpeg1, ((ord($d[$i + 3]) >> 6) & 3) === 3];
}

/** Size of a leading ID3v2 tag including header and footer, 0 if none. */
function id3v2_size(string $head): int
{
    if (strlen($head) < 10 || !str_starts_with($head, 'ID3')) {
        return 0;
    }
    $size = (ord($head[6]) << 21) | (ord($head[7]) << 14) | (ord($head[8]) << 7) | ord($head[9]);
    return 10 + $size + ((ord($head[5]) & 0x10) ? 10 : 0);
}

/**
 * Checks that a file is an MP3 and determines duration, bitrate, sample rate and channels.
 * Returns ['duration' => seconds, 'bitrate' => kbps, 'sample_rate', 'channels'] or null.
 */
function mp3_info(string $path): ?array
{
    $size = filesize($path);
    $fh   = fopen($path, 'rb');
    if (!$fh || !$size) {
        return null;
    }
    $start = id3v2_size((string) fread($fh, 10));
    fseek($fh, $start);
    $data = (string) fread($fh, 131072);
    fseek($fh, max(0, $size - 128));
    $hasV1 = fread($fh, 3) === 'TAG';
    fclose($fh);

    // first frame that is followed by a second valid frame
    for ($i = 0, $n = strlen($data) - 4; $i < $n; $i++) {
        $f = mp3_frame($data, $i);
        if ($f === null || $f[0] < 24 || mp3_frame($data, $i + $f[0]) === null) {
            continue;
        }
        [$len, $kbps, $srate, $spf, $mpeg1, $mono] = $f;
        $side   = $mpeg1 ? ($mono ? 17 : 32) : ($mono ? 9 : 17);
        $frames = 0;
        $xing   = substr($data, $i + 4 + $side, 12);
        if ((str_starts_with($xing, 'Xing') || str_starts_with($xing, 'Info')) && (unpack('N', substr($xing, 4, 4))[1] & 1)) {
            $frames = unpack('N', substr($xing, 8, 4))[1];
        } elseif (substr($data, $i + 36, 4) === 'VBRI') {
            $frames = unpack('N', substr($data, $i + 36 + 14, 4))[1];
        }
        if ($frames > 0) {
            $duration = $frames * $spf / $srate;
            $kbps     = (int) round(($size - $start - $i) * 8 / max(1, $duration) / 1000);
        } else {
            $duration = ($size - $start - $i - ($hasV1 ? 128 : 0)) * 8 / ($kbps * 1000);
        }
        return ['duration' => (int) round($duration), 'bitrate' => $kbps, 'sample_rate' => $srate, 'channels' => $mono ? 1 : 2];
    }
    return null;
}

/**
 * 8-bit text of unknown encoding: kept if it is valid UTF-8 (many taggers write UTF-8
 * where the standard says Latin-1), otherwise read as Windows-1252, the superset of Latin-1.
 */
function text_from_8bit(string $s): string
{
    return preg_match('//u', $s) === 1 ? $s : mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
}

/** Decodes an ID3 text payload with its encoding byte. */
function id3_text(string $raw): string
{
    if ($raw === '') {
        return '';
    }
    $enc  = ord($raw[0]);
    $text = substr($raw, 1);
    $text = match ($enc) {
        1       => mb_convert_encoding($text, 'UTF-8', str_starts_with($text, "\xFF\xFE") ? 'UTF-16LE' : 'UTF-16BE'),
        2       => mb_convert_encoding($text, 'UTF-8', 'UTF-16BE'),
        default => text_from_8bit($text),   // 0 Latin-1, 3 UTF-8
    };
    // several values are separated by NUL; clean_text also drops byte order marks
    $parts = array_filter(array_map('clean_text', explode("\0", $text)), static fn($p) => $p !== '');
    return implode(', ', $parts);
}

/** Splits "description\0data" for the given ID3 text encoding. Returns the data part. */
function id3_after_terminated(string $s, int $enc): string
{
    if ($enc === 1 || $enc === 2) {
        for ($i = 0, $n = strlen($s) - 1; $i < $n; $i += 2) {
            if ($s[$i] === "\0" && $s[$i + 1] === "\0") {
                return substr($s, $i + 2);
            }
        }
        return '';
    }
    $p = strpos($s, "\0");
    return $p === false ? '' : substr($s, $p + 1);
}

/**
 * Title, artist, album and cover from an ID3v2 tag: $head its 10 header bytes, $tag the
 * rest. Used for MP3 files and for the ID3 chunk of a WAV.
 */
function id3v2_frames(string $head, string $tag): array
{
    $out   = ['title' => '', 'artist' => '', 'album' => '', 'cover' => null];
    $ver   = ord($head[3]);
    $flags = ord($head[5]);
    if ($ver < 4 && ($flags & 0x80)) {
        $tag = str_replace("\xFF\x00", "\xFF", $tag);   // whole-tag unsynchronisation
    }
    $pos = 0;
    if ($ver >= 3 && ($flags & 0x40) && strlen($tag) >= 4) {   // extended header
        $pos = $ver === 3 ? 4 + unpack('N', substr($tag, 0, 4))[1]
            : ((ord($tag[0]) << 21) | (ord($tag[1]) << 14) | (ord($tag[2]) << 7) | ord($tag[3]));
    }
    $idLen  = $ver === 2 ? 3 : 4;
    $hdrLen = $ver === 2 ? 6 : 10;
    $covers = [];
    while ($pos + $hdrLen <= strlen($tag)) {
        $id = substr($tag, $pos, $idLen);
        if (!preg_match('~^[A-Z0-9]+$~', $id)) {
            break;   // padding reached
        }
        if ($ver === 2) {
            $size = (ord($tag[$pos + 3]) << 16) | (ord($tag[$pos + 4]) << 8) | ord($tag[$pos + 5]);
            $fmt  = 0;
        } elseif ($ver === 3) {
            $size = unpack('N', substr($tag, $pos + 4, 4))[1];
            $fmt  = ord($tag[$pos + 9]);
        } else {
            $size = (ord($tag[$pos + 4]) << 21) | (ord($tag[$pos + 5]) << 14) | (ord($tag[$pos + 6]) << 7) | ord($tag[$pos + 7]);
            $fmt  = ord($tag[$pos + 9]);
        }
        $data = substr($tag, $pos + $hdrLen, $size);
        $pos += $hdrLen + $size;
        if ($size <= 0) {
            continue;
        }
        // skip compressed or encrypted frames
        if (($ver === 3 && ($fmt & 0xC0)) || ($ver === 4 && ($fmt & 0x0C))) {
            continue;
        }
        if ($ver === 3 && ($fmt & 0x20)) {
            $data = substr($data, 1);   // grouping identity
        }
        if ($ver === 4) {
            if ($fmt & 0x40) {
                $data = substr($data, 1);   // grouping identity
            }
            if ($fmt & 0x01) {
                $data = substr($data, 4);   // data length indicator
            }
            if ($fmt & 0x02) {
                $data = str_replace("\xFF\x00", "\xFF", $data);
            }
        }
        switch ($id) {
            case 'TIT2': case 'TT2':
                $out['title'] = $out['title'] ?: id3_text($data);
                break;
            case 'TPE1': case 'TP1':
                $out['artist'] = $out['artist'] ?: id3_text($data);
                break;
            case 'TALB': case 'TAL':
                $out['album'] = $out['album'] ?: id3_text($data);
                break;
            case 'APIC': case 'PIC':
                $enc = ord($data[0] ?? "\0");
                if ($id === 'PIC') {
                    $type = ord($data[4] ?? "\0");
                    $img  = id3_after_terminated(substr($data, 5), $enc);
                } else {
                    $mimeEnd = strpos($data, "\0", 1);
                    if ($mimeEnd === false) {
                        break;
                    }
                    $type = ord($data[$mimeEnd + 1] ?? "\0");
                    $img  = id3_after_terminated(substr($data, $mimeEnd + 2), $enc);
                }
                if ($img !== '') {
                    $covers[$type] ??= $img;
                }
                break;
        }
    }
    $out['cover'] = $covers[3] ?? (reset($covers) ?: null);   // 3 = front cover
    return $out;
}

/**
 * Reads title, artist, album and the cover image (binary) from ID3 tags.
 * Missing values are empty strings / null.
 */
function id3_read(string $path): array
{
    $out = ['title' => '', 'artist' => '', 'album' => '', 'cover' => null];
    $fh  = fopen($path, 'rb');
    if (!$fh) {
        return $out;
    }
    $head = (string) fread($fh, 10);
    if (id3v2_size($head) > 0) {
        $want = min(id3v2_size($head) - 10, 16 * 1024 * 1024);
        $out  = id3v2_frames($head, $want > 0 ? (string) fread($fh, $want) : '');
    }
    // ID3v1 as fallback for missing texts
    $size = filesize($path);
    if ($size > 128) {
        fseek($fh, $size - 128);
        $v1 = (string) fread($fh, 128);
        if (str_starts_with($v1, 'TAG')) {
            $field = static fn(int $o) => clean_text(text_from_8bit(explode("\0", substr($v1, $o, 30))[0]));
            $out['title']  = $out['title'] ?: $field(3);
            $out['artist'] = $out['artist'] ?: $field(33);
            $out['album']  = $out['album'] ?: $field(63);
        }
    }
    fclose($fh);
    return $out;
}

/* =====================================================================================
 * Reading FLAC and WAV files
 * ===================================================================================== */

/**
 * Reads a FLAC file: STREAMINFO (sample rate, bits, channels, length), Vorbis comments
 * (TITLE, ARTIST, ALBUM) and the front cover (PICTURE). A leading ID3v2 tag is skipped.
 * Returns the fields of track_probe() or null if it is not a FLAC file.
 */
function flac_read(string $path): ?array
{
    $fh = fopen($path, 'rb');
    if (!$fh) {
        return null;
    }
    try {
        fseek($fh, id3v2_size((string) fread($fh, 10)));
        if (fread($fh, 4) !== 'fLaC') {
            return null;
        }
        $info   = null;
        $tags   = ['title' => '', 'artist' => '', 'album' => '', 'cover' => null];
        $covers = [];
        for ($blocks = 0; $blocks < 256; $blocks++) {
            $h = (string) fread($fh, 4);
            if (strlen($h) < 4) {
                break;
            }
            $last = (ord($h[0]) & 0x80) !== 0;
            $type = ord($h[0]) & 0x7F;
            $len  = (ord($h[1]) << 16) | (ord($h[2]) << 8) | ord($h[3]);
            if ($type === 0 && $len >= 34) {
                $si = (string) fread($fh, $len);
                $x  = unpack('J', substr($si, 10, 8))[1];
                $info = [
                    'sample_rate' => ($x >> 44) & 0xFFFFF,
                    'channels'    => (($x >> 41) & 0x7) + 1,
                    'bits'        => (($x >> 36) & 0x1F) + 1,
                    'samples'     => $x & 0xFFFFFFFFF,
                ];
            } elseif ($type === 4 && $len <= 1024 * 1024) {
                $vc  = (string) fread($fh, $len);
                $pos = 4 + (unpack('V', substr($vc, 0, 4))[1] ?? 0);   // vendor string
                $n   = strlen($vc) >= $pos + 4 ? unpack('V', substr($vc, $pos, 4))[1] : 0;
                $pos += 4;
                $seen = [];
                for ($i = 0; $i < $n && $pos + 4 <= strlen($vc); $i++) {
                    $l     = unpack('V', substr($vc, $pos, 4))[1];
                    $entry = substr($vc, $pos + 4, $l);
                    $pos  += 4 + $l;
                    [$key, $value] = array_pad(explode('=', $entry, 2), 2, '');
                    $key = strtolower($key);
                    if (in_array($key, ['title', 'artist', 'album'], true) && ($value = clean_text(text_from_8bit($value))) !== '') {
                        $seen[$key][] = $value;
                    }
                }
                foreach ($seen as $key => $values) {
                    $tags[$key] = implode(', ', array_unique($values));
                }
            } elseif ($type === 6 && $len <= 16 * 1024 * 1024) {
                $pic  = (string) fread($fh, $len);
                $kind = unpack('N', substr($pic, 0, 4))[1] ?? 0;
                $pos  = 4;
                $pos += 4 + (unpack('N', substr($pic, $pos, 4))[1] ?? 0);   // MIME type
                $pos += 4 + (unpack('N', substr($pic, $pos, 4))[1] ?? 0);   // description
                $pos += 16;                                                  // width, height, depth, colours
                $size = strlen($pic) >= $pos + 4 ? unpack('N', substr($pic, $pos, 4))[1] : 0;
                $img  = substr($pic, $pos + 4, $size);
                if ($img !== '') {
                    $covers[$kind] ??= $img;
                }
            } else {
                fseek($fh, $len, SEEK_CUR);
            }
            if ($last) {
                break;
            }
        }
    } finally {
        fclose($fh);
    }
    if ($info === null || $info['sample_rate'] <= 0 || $info['samples'] <= 0) {
        return null;
    }
    $tags['cover'] = $covers[3] ?? (reset($covers) ?: null);   // 3 = front cover
    $duration = $info['samples'] / $info['sample_rate'];
    return [
        'format'      => 'flac',
        'duration'    => (int) round($duration),
        'bitrate'     => (int) round(filesize($path) * 8 / max(1, $duration) / 1000),
        'sample_rate' => $info['sample_rate'],
        'bits'        => $info['bits'],
        'channels'    => $info['channels'],
        'tags'        => $tags,
    ];
}

/**
 * Reads a WAV file with PCM audio: format chunk, length from the data chunk, title,
 * artist and album from the INFO list (INAM, IART, IPRD) or an ID3 chunk. Returns the
 * fields of track_probe(), null if it is not a WAV file, or ['error' => …] for a WAV
 * that is not PCM (compressed or floating point).
 */
function wav_read(string $path): ?array
{
    $fh = fopen($path, 'rb');
    if (!$fh) {
        return null;
    }
    $fileSize = (int) filesize($path);
    $fmt      = null;
    $data     = 0;
    $tags     = ['title' => '', 'artist' => '', 'album' => '', 'cover' => null];
    try {
        $riff = (string) fread($fh, 12);
        if (strlen($riff) < 12 || !str_starts_with($riff, 'RIFF') || substr($riff, 8, 4) !== 'WAVE') {
            return null;
        }
        for ($chunks = 0; $chunks < 1024; $chunks++) {
            $h = (string) fread($fh, 8);
            if (strlen($h) < 8) {
                break;
            }
            $id   = substr($h, 0, 4);
            $size = unpack('V', substr($h, 4, 4))[1];
            $at   = ftell($fh);
            if ($id === 'fmt ' && $size >= 16) {
                $f   = (string) fread($fh, min($size, 64));
                $fmt = unpack('vformat/vchannels/Vrate/Vbyterate/vblock/vbits', $f);
                if ($fmt['format'] === 0xFFFE && strlen($f) >= 26) {
                    $fmt['format'] = unpack('v', substr($f, 24, 2))[1];   // WAVE_FORMAT_EXTENSIBLE: the sub format
                }
            } elseif ($id === 'data') {
                $data = min($size, $fileSize - $at);   // a size of 0xFFFFFFFF or a cut file: what is there
            } elseif ($id === 'LIST' && $size >= 4 && $size <= 1024 * 1024) {
                $list = (string) fread($fh, $size);
                if (str_starts_with($list, 'INFO')) {
                    for ($pos = 4; $pos + 8 <= strlen($list);) {
                        $sub   = substr($list, $pos, 4);
                        $len   = unpack('V', substr($list, $pos + 4, 4))[1];
                        $value = clean_text(text_from_8bit(explode("\0", substr($list, $pos + 8, $len))[0]));
                        $pos  += 8 + $len + ($len & 1);
                        $key   = ['INAM' => 'title', 'IART' => 'artist', 'IPRD' => 'album'][$sub] ?? null;
                        if ($key !== null && $tags[$key] === '') {
                            $tags[$key] = $value;
                        }
                    }
                }
            } elseif (($id === 'id3 ' || $id === 'ID3 ') && $size > 10 && $size <= 16 * 1024 * 1024) {
                $tag = (string) fread($fh, $size);
                if (id3v2_size($tag) > 0) {
                    $id3 = id3v2_frames(substr($tag, 0, 10), substr($tag, 10, id3v2_size($tag) - 10));
                    foreach (['title', 'artist', 'album'] as $k) {
                        $tags[$k] = $id3[$k] ?: $tags[$k];   // ID3 is the richer source
                    }
                    $tags['cover'] = $id3['cover'];
                }
            }
            if (fseek($fh, $at + $size + ($size & 1)) !== 0 || $at + $size >= $fileSize) {
                break;
            }
        }
    } finally {
        fclose($fh);
    }
    if ($fmt === null || $data <= 0 || $fmt['rate'] <= 0 || $fmt['channels'] <= 0 || $fmt['bits'] <= 0) {
        return null;
    }
    if ($fmt['format'] !== 1) {
        return ['error' => 'WAV-Dateien gehen nur unkomprimiertes PCM'];
    }
    $duration = $data / ($fmt['rate'] * $fmt['channels'] * intdiv($fmt['bits'] + 7, 8));
    return [
        'format'      => 'wav',
        'duration'    => (int) round($duration),
        'bitrate'     => (int) round($fmt['rate'] * $fmt['channels'] * $fmt['bits'] / 1000),
        'sample_rate' => $fmt['rate'],
        'bits'        => $fmt['bits'],
        'channels'    => $fmt['channels'],
        'tags'        => $tags,
    ];
}

/* =====================================================================================
 * Reading M4A files (MP4 container with AAC or ALAC)
 * ===================================================================================== */

/** The boxes of an MP4 file in $d between $from and $to: [type, start of content, end]. */
function mp4_boxes(string $d, int $from, int $to): array
{
    $out = [];
    while ($from + 8 <= $to && count($out) < 1024) {
        $size = unpack('N', substr($d, $from, 4))[1];
        $head = 8;
        if ($size === 1 && $from + 16 <= $to) {
            $size = unpack('J', substr($d, $from + 8, 8))[1];
            $head = 16;
        } elseif ($size === 0) {
            $size = $to - $from;   // up to the end
        }
        if ($size < $head || $from + $size > $to) {
            break;
        }
        $out[] = [substr($d, $from + 4, 4), $from + $head, $from + $size];
        $from += $size;
    }
    return $out;
}

/** Content [start, end] of the first box along $path ('mdia/minf/stbl') below $from..$to. */
function mp4_find(string $d, int $from, int $to, string $path): ?array
{
    foreach (explode('/', $path) as $type) {
        $hit = null;
        foreach (mp4_boxes($d, $from, $to) as $box) {
            if ($box[0] === $type) {
                $hit = $box;
                break;
            }
        }
        if ($hit === null) {
            return null;
        }
        [, $from, $to] = $hit;
    }
    return [$from, $to];
}

/**
 * Codec and real sample rate of an 'mp4a' sample entry from its 'esds' box. The object
 * type: 0x40 AAC, 0x66 to 0x68 MPEG-2 AAC, 0x69 and 0x6B MP3, 0 if there is no readable
 * 'esds'. The rate from the AAC configuration, which also knows HE-AAC's doubled rate
 * (the sample entry gives only the core rate); 0 if unknown.
 */
function mp4_aac(string $entry): array
{
    $at = strpos($entry, 'esds');
    if ($at === false) {
        return ['type' => 0, 'rate' => 0];
    }
    $pos = $at + 8;   // after the type, version and flags
    $descriptor = static function () use ($entry, &$pos): int {
        $tag = ord($entry[$pos] ?? "\0");
        $pos++;
        for ($i = 0; $i < 4 && (ord($entry[$pos] ?? "\0") & 0x80); $i++) {
            $pos++;   // length bytes, the length itself is not needed
        }
        $pos++;
        return $tag;
    };
    if ($descriptor() !== 3) {   // ES descriptor
        return ['type' => 0, 'rate' => 0];
    }
    $flags = ord($entry[$pos + 2] ?? "\0");
    $pos  += 3 + (($flags & 0x80) ? 2 : 0) + (($flags & 0x20) ? 2 : 0);
    if ($flags & 0x40) {
        $pos += 1 + ord($entry[$pos] ?? "\0");   // URL
    }
    if ($descriptor() !== 4) {   // decoder config
        return ['type' => 0, 'rate' => 0];
    }
    $type = ord($entry[$pos] ?? "\0");
    $pos += 13;   // object type, stream type, buffer size, max and average bitrate
    $rate = 0;
    if ($descriptor() === 5) {   // AudioSpecificConfig, read bit by bit
        $bits  = implode('', array_map(static fn($c) => sprintf('%08b', ord($c)), str_split(substr($entry, $pos, 8) . "\0")));
        $read  = static function (int $n) use (&$bits): int {
            $v    = bindec(substr($bits, 0, $n));
            $bits = substr($bits, $n);
            return (int) $v;
        };
        $rates = [96000, 88200, 64000, 48000, 44100, 32000, 24000, 22050, 16000, 12000, 11025, 8000, 7350];
        $freq  = static fn(): int => ($i = $read(4)) === 15 ? $read(24) : ($rates[$i] ?? 0);
        $aot   = $read(5);
        $aot   = $aot === 31 ? 32 + $read(6) : $aot;
        $rate  = $freq();
        $chan  = $read(4);
        if ($aot === 5 || $aot === 29) {   // HE-AAC (SBR), HE-AAC v2 (PS) said first: the rate after SBR
            $rate = $freq();
        } elseif ($aot === 2 && $chan > 0) {
            // AAC-LC, HE-AAC said after the GA config (as Apple writes it): sync word 0x2B7, SBR, its rate
            $read(1);
            if ($read(1) === 1) {
                $read(14);   // core coder delay
            }
            $read(1);
            if (strlen($bits) >= 16 && $read(11) === 0x2B7 && $read(5) === 5 && $read(1) === 1) {
                $rate = $freq();
            }
        }
    }
    return ['type' => $type, 'rate' => $rate];
}

/**
 * Reads an M4A file: the first sound track (AAC or ALAC; sample rate, bits, channels,
 * length) and the iTunes tags (©nam, ©ART or aART, ©alb, covr). The index ('moov') may
 * stand before or after the audio. Returns the fields of track_probe(), null if it is not
 * an MP4 file, or ['error' => …] for one the library does not take (video, copy
 * protection, another codec). Bits are 0 for AAC, as for MP3.
 */
function m4a_read(string $path): ?array
{
    $fh = fopen($path, 'rb');
    if (!$fh) {
        return null;
    }
    $fileSize = (int) filesize($path);
    $moov     = null;
    $mdat     = 0;
    try {
        for ($at = 0, $n = 0; $at + 8 <= $fileSize && $n < 256; $n++) {
            fseek($fh, $at);
            $h    = (string) fread($fh, 16);
            $size = unpack('N', substr($h, 0, 4))[1];
            $type = substr($h, 4, 4);
            $head = 8;
            if ($n === 0 && $type !== 'ftyp') {
                return null;
            }
            if ($size === 1 && strlen($h) === 16) {
                $size = unpack('J', substr($h, 8, 8))[1];
                $head = 16;
            } elseif ($size === 0) {
                $size = $fileSize - $at;
            }
            if ($size < $head) {
                break;
            }
            if ($type === 'moov' && $moov === null && $size <= 64 * 1024 * 1024) {
                fseek($fh, $at + $head);
                $moov = (string) fread($fh, $size - $head);
            } elseif ($type === 'mdat') {
                $mdat += min($size, $fileSize - $at) - $head;
            }
            $at += $size;
        }
    } finally {
        fclose($fh);
    }
    if ($moov === null) {
        return null;
    }

    $sound = null;
    $video = false;
    foreach (mp4_boxes($moov, 0, strlen($moov)) as [$type, $s, $e]) {
        $hdlr = $type === 'trak' ? mp4_find($moov, $s, $e, 'mdia/hdlr') : null;
        $kind = $hdlr !== null ? substr($moov, $hdlr[0] + 8, 4) : '';
        $video = $video || $kind === 'vide';
        if ($kind === 'soun' && $sound === null) {
            $sound = [$s, $e];
        }
    }
    if ($video) {
        return ['error' => 'Videos gehen nicht, nur Tondateien'];
    }
    $mdhd = $sound !== null ? mp4_find($moov, $sound[0], $sound[1], 'mdia/mdhd') : null;
    $stsd = $sound !== null ? mp4_find($moov, $sound[0], $sound[1], 'mdia/minf/stbl/stsd') : null;
    $entry = $stsd !== null ? (mp4_boxes($moov, $stsd[0] + 8, $stsd[1])[0] ?? null) : null;
    if ($mdhd === null || $entry === null || $mdhd[1] - $mdhd[0] < 24 || $entry[2] - $entry[1] < 28) {
        return ['error' => 'keine Tonspur gefunden'];
    }
    [$codec, $es] = $entry;
    if ($codec === 'drms') {
        return ['error' => 'kopiergeschützt (DRM)'];
    }
    if ($codec !== 'mp4a' && $codec !== 'alac') {
        return ['error' => 'M4A-Dateien gehen nur mit AAC oder ALAC'];
    }

    // length from the track header: version 1 has 64-bit times
    $v1        = ord($moov[$mdhd[0]]) === 1;
    $timescale = unpack('N', substr($moov, $mdhd[0] + ($v1 ? 20 : 12), 4))[1];
    $length    = $v1 ? unpack('J', substr($moov, $mdhd[0] + 24, 8))[1] : unpack('N', substr($moov, $mdhd[0] + 16, 4))[1];
    // the sample entry: version 0/1 with 16-bit channels and size, a 16.16 rate; version 2 with a double
    $version  = unpack('n', substr($moov, $es + 8, 2))[1];
    $channels = unpack('n', substr($moov, $es + 16, 2))[1];
    $rate     = unpack('N', substr($moov, $es + 24, 4))[1] >> 16;
    if ($version === 2 && $es + 44 <= strlen($moov)) {
        $rate     = (int) round(unpack('E', substr($moov, $es + 32, 8))[1]);
        $channels = unpack('N', substr($moov, $es + 40, 4))[1];
    }
    $aac = $codec === 'mp4a' ? mp4_aac(substr($moov, $es, $entry[2] - $es)) : ['type' => 0, 'rate' => 0];
    if (!in_array($aac['type'], [0, 0x40, 0x66, 0x67, 0x68], true)) {
        return ['error' => 'M4A-Dateien gehen nur mit AAC oder ALAC'];   // e.g. MP3 in MP4
    }
    $bits = 0;
    if ($codec === 'alac') {
        // the ALAC cookie inside the entry has the real values, also above 65535 Hz
        $cookie = strpos(substr($moov, $es + 28, $entry[2] - $es - 28), 'alac');
        if ($cookie !== false && $es + 28 + $cookie + 32 <= $entry[2]) {
            $c        = $es + 28 + $cookie + 4;   // after the type: version and flags, then the fields
            $bits     = ord($moov[$c + 9]);
            $channels = ord($moov[$c + 13]);
            $rate     = unpack('N', substr($moov, $c + 24, 4))[1];
        }
    }
    $rate = $aac['rate'] ?: ($rate ?: $timescale);
    if ($timescale <= 0 || $length <= 0 || $rate <= 0 || $channels <= 0) {
        return ['error' => 'keine Tonspur gefunden'];
    }

    $tags = ['title' => '', 'artist' => '', 'album' => '', 'cover' => null];
    $meta = mp4_find($moov, 0, strlen($moov), 'udta/meta');
    if ($meta !== null) {
        $from = substr($moov, $meta[0] + 4, 4) === 'hdlr' ? $meta[0] : $meta[0] + 4;   // QuickTime style or full box
        $ilst = mp4_find($moov, $from, $meta[1], 'ilst');
        $albumArtist = '';
        foreach ($ilst !== null ? mp4_boxes($moov, $ilst[0], $ilst[1]) : [] as [$type, $s, $e]) {
            $data = mp4_find($moov, $s, $e, 'data');
            if ($data === null || $data[1] - $data[0] <= 8) {
                continue;
            }
            $value = substr($moov, $data[0] + 8, $data[1] - $data[0] - 8);   // after type and locale
            if ($type === 'covr') {
                $tags['cover'] ??= $value;
                continue;
            }
            $key = ["\xA9nam" => 'title', "\xA9ART" => 'artist', "\xA9alb" => 'album', 'aART' => 'album artist'][$type] ?? null;
            if ($key === 'album artist') {
                $albumArtist = clean_text(text_from_8bit($value));
            } elseif ($key !== null && $tags[$key] === '') {
                $tags[$key] = clean_text(text_from_8bit($value));
            }
        }
        $tags['artist'] = $tags['artist'] ?: $albumArtist;
    }

    $duration = $length / $timescale;
    return [
        'format'      => 'm4a',
        'duration'    => (int) round($duration),
        'bitrate'     => (int) round(($mdat ?: $fileSize) * 8 / max(1, $duration) / 1000),
        'sample_rate' => $rate,
        'bits'        => $bits,
        'channels'    => $channels,
        'tags'        => $tags,
    ];
}

/**
 * Checks a file and reads what the library keeps: format ('mp3', 'flac', 'wav', 'm4a'),
 * duration, bitrate, sample rate, bits (0 for MP3 and AAC), channels and the tags. Null
 * if it is none of the four; ['error' => …] for a WAV or M4A the library does not take
 * and for a header with impossible values (TRACK_LIMITS).
 */
function track_probe(string $path): ?array
{
    $info = null;
    foreach (['flac_read', 'wav_read', 'm4a_read'] as $read) {
        $info = $read($path);
        if ($info !== null) {
            break;
        }
    }
    if ($info === null) {
        $mp3  = mp3_info($path);
        $info = $mp3 === null ? null : ['format' => 'mp3', 'bits' => 0, 'tags' => id3_read($path)] + $mp3;
    }
    if ($info === null || isset($info['error'])) {
        return $info;
    }
    foreach (TRACK_LIMITS as $field => [$label, $max]) {
        if ($info[$field] < 0 || $info[$field] > $max) {
            return ['error' => 'unmögliche Angabe im Dateikopf (' . $label . '), die Datei ist beschädigt'];
        }
    }
    return $info;
}

/** Why Sonos does not play a track, or null if it does. Unknown values (old rows) pass. */
function track_sonos_note(array $t): ?string
{
    $format = (string) ($t['format'] ?? 'mp3');
    $rate   = (int) ($t['sample_rate'] ?? 0);
    $bits   = (int) ($t['bits'] ?? 0);
    $ch     = (int) ($t['channels'] ?? 0);
    $max    = $format === 'wav' ? 16 : 24;
    return match (true) {
        $rate > 48000                     => rtrim(rtrim(number_format($rate / 1000, 1, ',', ''), '0'), ',') . ' kHz, Sonos spielt höchstens 48 kHz',
        $format !== 'mp3' && $bits > $max => $bits . ' Bit, Sonos spielt ' . ($format === 'm4a' ? 'ALAC' : strtoupper($format)) . ' mit höchstens ' . $max . ' Bit',
        $ch > 2                           => $ch . ' Kanäle, Sonos spielt nur Mono und Stereo',
        default                           => null,
    };
}

function track_sonos_ok(array $t): bool
{
    return track_sonos_note($t) === null;
}

/** MIME type of a track's file. */
function track_mime(array $t): string
{
    return TRACK_FORMATS[(string) ($t['format'] ?? 'mp3')] ?? 'audio/mpeg';
}

/* =====================================================================================
 * Library
 * ===================================================================================== */

function track_find(int $id): ?array
{
    return q('SELECT * FROM r1_tracks WHERE id = ?', [$id])->fetch() ?: null;
}

/** All tracks, newest first, with the number of playlists they are in. */
function tracks_all(): array
{
    return q('SELECT t.*, (SELECT COUNT(*) FROM r1_playlist_tracks p WHERE p.track_id = t.id) AS playlists
              FROM r1_tracks t ORDER BY t.created_at DESC, t.id DESC')->fetchAll();
}

function track_file_exists(array $t): bool
{
    return is_file(track_dir() . '/' . basename($t['file']));
}

function track_url(array $t): string
{
    return media_url() . '/tracks/' . rawurlencode($t['file']);
}

/** Cover of a track, falling back to the cover of the playlist it is shown in. */
function track_cover_file(array $t, array $playlist): ?string
{
    return ($t['cover'] ?: $playlist['logo']) ?: null;
}

/** Track data for the admin (JSON). */
function track_public(array $t): array
{
    return [
        'id'        => (int) $t['id'],
        'title'     => $t['title'],
        'artist'    => $t['artist'],
        'album'     => $t['album'],
        'duration'  => (int) $t['duration'],
        'bitrate'   => (int) $t['bitrate'],
        'format'    => (string) ($t['format'] ?? 'mp3'),
        'sample_rate' => (int) ($t['sample_rate'] ?? 0),
        'bits'      => (int) ($t['bits'] ?? 0),
        'channels'  => (int) ($t['channels'] ?? 0),
        'sonos'     => track_sonos_note($t),   // null: plays on Sonos, else why not
        'size'      => (int) $t['size'],
        'orig_name' => $t['orig_name'],
        'cover_url' => logo_url($t['cover'], 1),
        'audio_url' => media_url(1) . '/tracks/' . rawurlencode($t['file']),
        'missing'   => !track_file_exists($t),
        'playlists' => (int) ($t['playlists'] ?? 0),
    ];
}

/** Moves a file, or copies it where moving is not possible. */
function move_file(string $from, string $to): bool
{
    if (@rename($from, $to)) {
        return true;
    }
    if (!@copy($from, $to)) {
        return false;
    }
    @unlink($from);   // if this fails, the duplicate check catches a second import
    return true;
}

/**
 * A track with exactly this content, or null. Only tracks of the same size are compared;
 * tracks from before 1.2 get their hash on the way.
 */
function track_find_duplicate(int $size, string $sha1): ?array
{
    foreach (q('SELECT * FROM r1_tracks WHERE size = ? ORDER BY id', [$size])->fetchAll() as $t) {
        $hash = $t['sha1'];
        if ($hash === null) {
            $file = track_dir() . '/' . basename($t['file']);
            if (!is_file($file)) {
                continue;
            }
            $hash = (string) sha1_file($file);
            q('UPDATE r1_tracks SET sha1 = ? WHERE id = ?', [$hash, $t['id']]);
        }
        if (hash_equals($hash, $sha1)) {
            return $t;
        }
    }
    return null;
}

/**
 * Imports an MP3, FLAC, WAV or M4A file into the library: checks it, reads tags and duration, moves it
 * to www/media/tracks/ and stores the cover. Returns the track row with 'duplicate'
 * set if the same file was already in the library: then nothing is stored twice (a
 * missing audio file of that track is restored) and the source file is removed.
 */
function track_import(string $path, string $origName): array
{
    $origName = clean_text(basename(str_replace('\\', '/', $origName))) ?: 'upload';
    $info     = track_probe($path);
    if ($info === null) {
        throw new InputError([], '„' . $origName . '“ ist keine MP3-, FLAC-, WAV- oder M4A-Datei.');
    }
    if (isset($info['error'])) {
        throw new InputError([], '„' . $origName . '“: ' . $info['error'] . '.');
    }
    $size = (int) filesize($path);
    $sha1 = (string) sha1_file($path);
    if (!is_dir(track_dir()) && !@mkdir(track_dir(), 0755, true)) {
        throw new InputError([], 'Ordner media/tracks fehlt und kann nicht angelegt werden.');
    }

    $existing = track_find_duplicate($size, $sha1);
    if ($existing !== null) {
        $target = track_dir() . '/' . basename($existing['file']);
        if (!is_file($target) && move_file($path, $target)) {
            @chmod($target, 0644);
        } else {
            @unlink($path);
        }
        return $existing + ['duplicate' => true];
    }

    $tags   = $info['tags'];
    $file   = bin2hex(random_bytes(16)) . '.' . $info['format'];
    $target = track_dir() . '/' . $file;
    if (!move_file($path, $target)) {
        throw new InputError([], 'Datei konnte nicht gespeichert werden. Schreibrechte für media/tracks prüfen.');
    }
    @chmod($target, 0644);
    $cover = null;
    if ($tags['cover'] !== null) {
        try {
            $cover = logo_store($tags['cover']);
        } catch (Throwable) {
            // unreadable embedded image: import the track without cover
        }
    }
    $fallback = clean_text((string) preg_replace('~[_\s]+~', ' ', pathinfo($origName, PATHINFO_FILENAME)));
    try {
        q('INSERT INTO r1_tracks (file, orig_name, title, artist, album, duration, bitrate, format, sample_rate, bits, channels, size, sha1, cover, created_at, updated_at)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
            $file, mb_substr($origName, 0, 255), mb_substr($tags['title'] ?: ($fallback ?: 'Unbenannt'), 0, 200),
            mb_substr($tags['artist'], 0, 200), mb_substr($tags['album'], 0, 200),
            $info['duration'], $info['bitrate'], $info['format'], $info['sample_rate'], $info['bits'], $info['channels'],
            $size, $sha1, $cover, now_sql(), now_sql(),
        ]);
    } catch (Throwable $e) {
        // nothing half imported stays behind; the source file goes back where it was
        if (!@rename($target, $path)) {
            @unlink($target);
        }
        if ($cover !== null) {
            @unlink(media_dir() . '/' . $cover);
        }
        throw $e;
    }
    return track_find((int) db()->lastInsertId()) + ['duplicate' => false];
}

/** Updates title, artist and album of a track. */
function track_save(int $id, array $in): array
{
    $title  = clean_text((string) ($in['title'] ?? ''));
    $artist = clean_text((string) ($in['artist'] ?? ''));
    $album  = clean_text((string) ($in['album'] ?? ''));
    $errors = [];
    if ($title === '' || mb_strlen($title) > 200) {
        $errors['title'] = 'Titel fehlt oder ist länger als 200 Zeichen.';
    }
    if (mb_strlen($artist) > 200) {
        $errors['artist'] = 'Höchstens 200 Zeichen.';
    }
    if (mb_strlen($album) > 200) {
        $errors['album'] = 'Höchstens 200 Zeichen.';
    }
    if ($errors) {
        throw new InputError($errors);
    }
    track_find($id) ?? throw new InputError([], 'Track nicht gefunden.');
    q('UPDATE r1_tracks SET title = ?, artist = ?, album = ?, updated_at = ? WHERE id = ?', [$title, $artist, $album, now_sql(), $id]);
    catalog_bump();
    return track_find($id);
}

function track_set_cover(int $id, ?string $file): void
{
    $old = track_find($id) ?? throw new InputError([], 'Track nicht gefunden.');
    if ($old['cover'] && $old['cover'] !== $file) {
        @unlink(media_dir() . '/' . basename($old['cover']));
    }
    q('UPDATE r1_tracks SET cover = ?, updated_at = ? WHERE id = ?', [$file, now_sql(), $id]);
    catalog_bump();
}

/** Deletes a track everywhere: playlists, cover and audio file. */
function track_delete(int $id): void
{
    $t = track_find($id);
    if ($t === null) {
        return;
    }
    q('DELETE FROM r1_playlist_tracks WHERE track_id = ?', [$id]);
    q('DELETE FROM r1_tracks WHERE id = ?', [$id]);
    @unlink(track_dir() . '/' . basename($t['file']));
    if ($t['cover']) {
        @unlink(media_dir() . '/' . basename($t['cover']));
    }
    catalog_bump();
}

/* =====================================================================================
 * Playlists
 * ===================================================================================== */

/** A playlist row (kind = 'playlist') or null. */
function playlist_find(int $id): ?array
{
    $s = station_find($id);
    return ($s !== null && $s['kind'] === 'playlist') ? $s : null;
}

/** Tracks of a playlist in order. */
function playlist_tracks(int $playlistId): array
{
    return q('SELECT t.*, p.pos FROM r1_playlist_tracks p JOIN r1_tracks t ON t.id = p.track_id
              WHERE p.playlist_id = ? ORDER BY p.pos, t.id', [$playlistId])->fetchAll();
}

/** The tracks of a playlist Sonos gets: only with a file, only formats Sonos plays. */
function sonos_tracks(int $playlistId): array
{
    return array_values(array_filter(playlist_tracks($playlistId), static fn($t) => track_file_exists($t) && track_sonos_ok($t)));
}

/**
 * One track for Sonos: [track, playlist], or null if no list in Sonos has it. The service
 * answers anyone, and track numbers can be counted through. So a track of Cathy's lists
 * alone, of an inactive playlist or category, or of no playlist at all does not exist here.
 * The playlist lends its cover, one with a cover comes first.
 */
function sonos_track(int $id): ?array
{
    $t = track_find($id);
    if ($t === null || !track_file_exists($t) || !track_sonos_ok($t)) {
        return null;
    }
    $playlist = q("SELECT s.* FROM r1_playlist_tracks p JOIN r1_stations s ON s.id = p.playlist_id
                   LEFT JOIN r1_stations c ON c.id = s.category_id
                   WHERE p.track_id = ? AND s.kind = 'playlist' AND s.active = 1 AND s.show_olli = 1
                     AND (s.category_id IS NULL OR c.active = 1)
                   ORDER BY s.logo IS NULL, s.sort, s.id LIMIT 1", [$id])->fetch();
    return $playlist ? [$t, $playlist] : null;
}

/** Replaces the tracks of a playlist (membership and order) with $trackIds. */
function playlist_set_tracks(int $playlistId, array $trackIds): void
{
    playlist_find($playlistId) ?? throw new InputError([], 'Playlist nicht gefunden.');
    $ids = array_values(array_unique(array_map('intval', $trackIds)));
    db()->beginTransaction();
    try {
        q('DELETE FROM r1_playlist_tracks WHERE playlist_id = ?', [$playlistId]);
        $stmt = db()->prepare('INSERT INTO r1_playlist_tracks (playlist_id, track_id, pos) SELECT ?, id, ? FROM r1_tracks WHERE id = ?');
        foreach ($ids as $pos => $trackId) {
            $stmt->execute([$playlistId, $pos + 1, $trackId]);
        }
        db()->commit();
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }
    catalog_bump();
}

/** Appends tracks to the end of a playlist (tracks already in it are skipped). */
function playlist_add_tracks(int $playlistId, array $trackIds): void
{
    $current = array_map(static fn($t) => (int) $t['id'], playlist_tracks($playlistId));
    playlist_set_tracks($playlistId, array_merge($current, array_map('intval', $trackIds)));
}

/** Number of tracks and total duration per playlist id; 'sonos': the tracks Sonos plays. */
function playlist_stats(): array
{
    $out = [];
    foreach (q('SELECT p.playlist_id, t.duration, t.format, t.sample_rate, t.bits, t.channels
                FROM r1_playlist_tracks p JOIN r1_tracks t ON t.id = p.track_id')->fetchAll() as $t) {
        $id = (int) $t['playlist_id'];
        $out[$id] ??= ['tracks' => 0, 'duration' => 0, 'sonos' => 0];
        $out[$id]['tracks']++;
        $out[$id]['duration'] += (int) $t['duration'];
        $out[$id]['sonos']    += track_sonos_ok($t) ? 1 : 0;
    }
    return $out;
}

/* =====================================================================================
 * Uploads in chunks and FTP inbox
 * ===================================================================================== */

/** Bytes per upload request: 2 MB, or less if the server accepts less per request. */
function upload_chunk_size(): int
{
    $limit = min(ini_bytes('upload_max_filesize'), ini_bytes('post_max_size') - 65536);
    return max(262144, min(2 * 1024 * 1024, $limit));
}

/**
 * Starts a chunked upload of $size bytes. Returns its id. Next to <id>.part, <id>.size
 * keeps the announced size: chunks may not go beyond it and upload_finish() imports
 * only a file that reached it. Also removes uploads older than a day.
 */
function upload_start(int $size): string
{
    if ($size <= 0 || $size > TRACK_MAX_BYTES) {
        throw new InputError([], 'Dateien dürfen höchstens 300 MB groß sein.');
    }
    if (!is_dir(upload_dir()) && !@mkdir(upload_dir(), 0755, true)) {
        throw new InputError([], 'Ordner 1radioe-private/tmp fehlt und kann nicht angelegt werden.');
    }
    foreach (array_merge(glob(upload_dir() . '/*.part') ?: [], glob(upload_dir() . '/*.size') ?: []) as $old) {
        if (filemtime($old) < time() - 86400) {
            @unlink($old);
        }
    }
    $id   = bin2hex(random_bytes(16));
    $base = upload_dir() . '/' . $id;
    if (@file_put_contents($base . '.part', '') === false || @file_put_contents($base . '.size', (string) $size) === false) {
        throw new InputError([], 'Ordner 1radioe-private/tmp ist nicht beschreibbar.');
    }
    return $id;
}

/** Size announced at the start of an upload (see upload_start()), 0 if unknown. */
function upload_expected(string $path): int
{
    return (int) @file_get_contents(substr($path, 0, -strlen('.part')) . '.size');
}

function upload_path(string $id): string
{
    if (!preg_match('~^[a-f0-9]{32}$~', $id) || !is_file(upload_dir() . '/' . $id . '.part')) {
        throw new InputError([], 'Upload nicht gefunden, bitte erneut versuchen.');
    }
    return upload_dir() . '/' . $id . '.part';
}

/** Appends a chunk. $offset must match the bytes received so far. */
function upload_chunk(string $id, int $offset, string $tmpFile): int
{
    $path = upload_path($id);
    $size = (int) filesize($tmpFile);
    // check and append under one lock: the same part twice at the same time (a repeated
    // request) cannot both pass the check, the second one sees the longer file
    $out = fopen($path, 'ab');
    if ($out === false || !flock($out, LOCK_EX)) {
        $out && fclose($out);
        throw new InputError([], 'Teil konnte nicht gespeichert werden. Ist der Speicherplatz voll?');
    }
    try {
        $now = (int) (fstat($out)['size'] ?? -1);
        if ($now !== $offset) {
            throw new InputError([], 'Upload unterbrochen, bitte erneut versuchen.');
        }
        if ($offset + $size > upload_expected($path)) {
            throw new InputError([], 'Teil passt nicht zur Größe der Datei, bitte erneut versuchen.');
        }
        $in     = fopen($tmpFile, 'rb');
        $copied = $in ? stream_copy_to_stream($in, $out) : false;
        $in && fclose($in);
        fflush($out);
        if ($copied !== $size || (int) (fstat($out)['size'] ?? -1) !== $offset + $size) {
            throw new InputError([], 'Teil konnte nicht gespeichert werden. Ist der Speicherplatz voll?');
        }
        return $offset + $size;
    } finally {
        flock($out, LOCK_UN);
        fclose($out);
    }
}

/** Completes an upload and imports it as a track, only if all announced bytes arrived. */
function upload_finish(string $id, string $name): array
{
    $path     = upload_path($id);
    $expected = upload_expected($path);
    try {
        clearstatcache(true, $path);
        if ($expected <= 0 || filesize($path) !== $expected) {
            throw new InputError([], 'Upload unvollständig, bitte erneut versuchen.');
        }
        return track_import($path, $name);
    } finally {
        @unlink($path);
        @unlink(substr($path, 0, -strlen('.part')) . '.size');
    }
}

/** MP3, FLAC, WAV and M4A files waiting in the FTP inbox. */
function inbox_files(): array
{
    return is_dir(inbox_dir()) ? array_values(array_filter(glob(inbox_dir() . '/*') ?: [], static fn($f) => is_file($f) && preg_match('~\.(mp3|flac|wav|m4a)$~i', $f))) : [];
}

/**
 * Imports all MP3, FLAC, WAV and M4A files from the inbox. Returns [tracks, errors]; tracks that were in
 * the library already come back with 'duplicate' set. Files changed during the last
 * 15 seconds are skipped, they may still be uploading.
 */
function inbox_import(): array
{
    $tracks = [];
    $errors = [];
    foreach (inbox_files() as $file) {
        $name = clean_text(basename($file));
        if (@filemtime($file) > time() - 15) {
            $errors[] = '„' . $name . '“ wird gerade noch hochgeladen, bitte gleich noch einmal importieren.';
            continue;
        }
        try {
            $tracks[] = track_import($file, $name);
        } catch (InputError $e) {
            $errors[] = $e->getMessage();
        } catch (Throwable $e) {
            error_log('1radioe inbox import: ' . $e);
            $errors[] = '„' . $name . '“ konnte nicht importiert werden.';
        }
    }
    return [$tracks, $errors];
}
