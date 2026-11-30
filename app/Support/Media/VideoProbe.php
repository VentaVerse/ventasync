<?php

namespace App\Support\Media;

/**
 * Recognizes an MP4, MOV or WebM video from its bytes alone and reads its duration from the
 * header when it can. It opens the file, seeks and reads small pieces of it, and never runs
 * another program or reads the file whole. Every walk is bounded: at most MAX_ITEMS boxes or
 * elements are read, and no single read is longer than a few dozen bytes.
 *
 * The file's name, extension and the Content-Type a client sent are never read: the answer
 * says which extension and mime the file is stored with.
 *
 * MP4 and MOV: the first box is `ftyp` with a video brand, a `moov` box is present, and the
 * top-level boxes tile the file exactly, so nothing can be appended after the last one.
 * WebM: the EBML header names the DocType `webm`, and a Segment follows it and reaches the
 * end of the file.
 */
class VideoProbe
{
    /** The most boxes or elements one probe reads. */
    public const MAX_ITEMS = 4096;

    /** The longest DocType read, in bytes. */
    protected const MAX_DOCTYPE = 32;

    /** The largest duration a media_files row holds, in milliseconds. */
    protected const MAX_DURATION_MS = 4294967295;

    /** The major brands stored as a MOV. */
    protected const MOV_BRANDS = ['qt  '];

    /** The major brands stored as an MP4. Audio-only brands (M4A, M4B and the like) are not here. */
    protected const MP4_BRANDS = [
        'isom', 'iso2', 'iso3', 'iso4', 'iso5', 'iso6', 'iso7', 'iso8', 'iso9',
        'mp41', 'mp42', 'avc1', 'M4V ', 'M4VH', 'M4VP', 'dash', 'mmp4', 'MSNV', 'XAVC',
    ];

    protected const EBML = 0x1A45DFA3;

    protected const DOCTYPE = 0x4282;

    protected const SEGMENT = 0x18538067;

    protected const INFO = 0x1549A966;

    protected const TIMECODE_SCALE = 0x2AD7B1;

    protected const DURATION = 0x4489;

    /** Items read so far in this probe. */
    protected int $items = 0;

    /**
     * The video's stored extension and mime, its size in bytes and its duration in
     * milliseconds (null when the header does not give one), or null when the file is not
     * a video this library takes.
     *
     * @return array{extension: string, mime: string, bytes: int, duration_ms: ?int}|null
     */
    public function probe(string $absolute): ?array
    {
        if (is_link($absolute) || ! is_file($absolute)) {
            return null;
        }

        $handle = @fopen($absolute, 'rb');
        if ($handle === false) {
            return null;
        }

        try {
            $stat = fstat($handle);
            $size = is_array($stat) ? (int) $stat['size'] : 0;
            $this->items = 0;
            if ($size < 16) {
                return null;
            }

            $head = $this->read($handle, 0, 8);
            if ($head === null) {
                return null;
            }

            $found = match (true) {
                substr($head, 4, 4) === 'ftyp' => $this->isoMedia($handle, $size),
                substr($head, 0, 4) === "\x1A\x45\xDF\xA3" => $this->webm($handle, $size),
                default => null,
            };
        } finally {
            fclose($handle);
        }

        if ($found === null) {
            return null;
        }

        return ['extension' => $found[0], 'mime' => MediaRules::VIDEO_TYPES[$found[0]], 'bytes' => $size, 'duration_ms' => $found[1]];
    }

    /**
     * An MP4 or MOV: [extension, duration in ms or null], or null.
     *
     * @param  resource  $handle
     * @return array{string, ?int}|null
     */
    protected function isoMedia($handle, int $size): ?array
    {
        $offset = 0;
        $extension = null;
        $moov = null;

        while ($offset < $size) {
            $box = $this->box($handle, $offset, $size);
            if ($box === null) {
                return null;
            }
            [$type, $header, $length] = $box;

            if ($offset === 0) {
                // The header, the major brand and the minor version.
                if ($type !== 'ftyp' || $length < $header + 8) {
                    return null;
                }
                $extension = $this->brandExtension($this->read($handle, $offset + $header, 4));
                if ($extension === null) {
                    return null;
                }
            } elseif ($type === 'ftyp') {
                return null;
            }

            if ($type === 'moov') {
                if ($moov !== null) {
                    return null;
                }
                $moov = [$offset + $header, $offset + $length];
            }

            $offset += $length;
        }

        if ($extension === null || $moov === null) {
            return null;
        }

        return [$extension, $this->movieDuration($handle, $moov[0], $moov[1])];
    }

    /** The stored extension a major brand gives, or null for a brand this library does not take. */
    protected function brandExtension(?string $brand): ?string
    {
        return match (true) {
            $brand === null => null,
            in_array($brand, static::MOV_BRANDS, true) => 'mov',
            in_array($brand, static::MP4_BRANDS, true) => 'mp4',
            default => null,
        };
    }

    /**
     * One box at the offset: [type, header length, box length], or null when it is malformed
     * or does not fit before the limit. Size 1 means a 64-bit size follows; size 0 means the
     * box runs to the limit.
     *
     * @param  resource  $handle
     * @return array{string, int, int}|null
     */
    protected function box($handle, int $offset, int $limit): ?array
    {
        if (++$this->items > static::MAX_ITEMS || $limit - $offset < 8) {
            return null;
        }

        $head = $this->read($handle, $offset, 8);
        if ($head === null) {
            return null;
        }

        $length = unpack('N', $head)[1];
        $type = substr($head, 4, 4);
        if (preg_match('/^[\x20-\x7E]{4}$/', $type) !== 1) {
            return null;
        }

        $header = 8;
        if ($length === 1) {
            $large = $limit - $offset < 16 ? null : $this->read($handle, $offset + 8, 8);
            $length = $large === null ? null : $this->uint64($large);
            if ($length === null || $length < 16) {
                return null;
            }
            $header = 16;
        } elseif ($length === 0) {
            $length = $limit - $offset;
        } elseif ($length < 8) {
            return null;
        }

        if ($length > $limit - $offset) {
            return null;
        }

        return [$type, $header, $length];
    }

    /**
     * The duration `mvhd` gives inside the movie box, in ms, or null when it is missing,
     * zero, unknown or too long to hold.
     *
     * @param  resource  $handle
     */
    protected function movieDuration($handle, int $start, int $end): ?int
    {
        $offset = $start;
        while ($offset < $end) {
            $box = $this->box($handle, $offset, $end);
            if ($box === null) {
                return null;
            }
            [$type, $header, $length] = $box;

            if ($type === 'mvhd') {
                return $this->mvhd($handle, $offset + $header, $length - $header);
            }

            $offset += $length;
        }

        return null;
    }

    /**
     * A movie header whose version byte is zero holds flags, creation and modification times (4 bytes each), timescale and duration.
     * With a version byte of one, the times and the duration are 8 bytes.
     *
     * @param  resource  $handle
     */
    protected function mvhd($handle, int $offset, int $length): ?int
    {
        $version = $this->read($handle, $offset, 1);
        if ($version === "\x00" && $length >= 20) {
            $fields = $this->read($handle, $offset + 12, 8);
            if ($fields === null) {
                return null;
            }
            ['scale' => $scale, 'duration' => $duration] = unpack('Nscale/Nduration', $fields);

            return $duration === 0xFFFFFFFF ? null : $this->milliseconds($duration, $scale);
        }

        if ($version === "\x01" && $length >= 32) {
            $fields = $this->read($handle, $offset + 20, 12);
            if ($fields === null) {
                return null;
            }
            $scale = unpack('N', $fields)[1];
            $duration = $this->uint64(substr($fields, 4, 8));

            return $duration === null ? null : $this->milliseconds($duration, $scale);
        }

        return null;
    }

    /** Units at a timescale as whole ms, without overflowing, or null for zero or too long. */
    protected function milliseconds(int $units, int $scale): ?int
    {
        if ($units <= 0 || $scale <= 0) {
            return null;
        }

        $whole = intdiv($units, $scale);
        if ($whole > intdiv(static::MAX_DURATION_MS, 1000)) {
            return null;
        }
        $ms = $whole * 1000 + intdiv(($units % $scale) * 1000, $scale);

        return $ms > 0 && $ms <= static::MAX_DURATION_MS ? $ms : null;
    }

    /**
     * A WebM: [extension, duration in ms or null], or null.
     *
     * @param  resource  $handle
     * @return array{string, ?int}|null
     */
    protected function webm($handle, int $size): ?array
    {
        $ebml = $this->element($handle, 0, $size);
        if ($ebml === null || $ebml['id'] !== static::EBML || $ebml['size'] === null) {
            return null;
        }

        $start = $ebml['header'];
        $end = $start + $ebml['size'];
        $docType = null;
        for ($offset = $start; $offset < $end; $offset += $child['header'] + $child['size']) {
            $child = $this->element($handle, $offset, $end);
            if ($child === null || $child['size'] === null) {
                return null;
            }
            if ($child['id'] === static::DOCTYPE) {
                if ($child['size'] > static::MAX_DOCTYPE) {
                    return null;
                }
                $value = $child['size'] === 0 ? '' : $this->read($handle, $offset + $child['header'], $child['size']);
                $docType = $value === null ? null : rtrim($value, "\0");
            }
        }

        if ($docType !== 'webm') {
            return null;
        }

        $segment = $this->element($handle, $end, $size);
        if ($segment === null || $segment['id'] !== static::SEGMENT) {
            return null;
        }

        $segmentStart = $end + $segment['header'];
        if ($segment['size'] !== null && $segmentStart + $segment['size'] !== $size) {
            return null;
        }

        return ['webm', $this->segmentDuration($handle, $segmentStart, $size)];
    }

    /**
     * The duration Info gives, in ms, or null. The walk stops at an element of unknown size,
     * which cannot be stepped over.
     *
     * @param  resource  $handle
     */
    protected function segmentDuration($handle, int $start, int $end): ?int
    {
        for ($offset = $start; $offset < $end; $offset += $child['header'] + $child['size']) {
            $child = $this->element($handle, $offset, $end);
            if ($child === null || $child['size'] === null) {
                return null;
            }
            if ($child['id'] === static::INFO) {
                $infoStart = $offset + $child['header'];

                return $this->infoDuration($handle, $infoStart, $infoStart + $child['size']);
            }
        }

        return null;
    }

    /** @param  resource  $handle */
    protected function infoDuration($handle, int $start, int $end): ?int
    {
        $scale = 1000000;
        $duration = null;
        for ($offset = $start; $offset < $end; $offset += $child['header'] + $child['size']) {
            $child = $this->element($handle, $offset, $end);
            if ($child === null || $child['size'] === null) {
                return null;
            }
            $at = $offset + $child['header'];

            if ($child['id'] === static::TIMECODE_SCALE) {
                $bytes = $child['size'] >= 1 && $child['size'] <= 8 ? $this->read($handle, $at, $child['size']) : null;
                $scale = $bytes === null ? null : $this->uint64(str_pad($bytes, 8, "\0", STR_PAD_LEFT));
                if ($scale === null || $scale === 0) {
                    return null;
                }
            } elseif ($child['id'] === static::DURATION) {
                $bytes = in_array($child['size'], [4, 8], true) ? $this->read($handle, $at, $child['size']) : null;
                if ($bytes === null) {
                    return null;
                }
                $duration = (float) unpack($child['size'] === 4 ? 'G' : 'E', $bytes)[1];
            }
        }

        if ($duration === null) {
            return null;
        }

        $ms = $duration * $scale / 1000000;
        if (! is_finite($ms) || $ms < 1 || $ms > static::MAX_DURATION_MS) {
            return null;
        }

        return (int) round($ms);
    }

    /**
     * One EBML element at the offset: its id (marker bits kept), header length and data size
     * (null for an unknown size), or null when it is malformed or does not fit before the limit.
     *
     * @param  resource  $handle
     * @return array{id: int, header: int, size: ?int}|null
     */
    protected function element($handle, int $offset, int $limit): ?array
    {
        if (++$this->items > static::MAX_ITEMS || $offset >= $limit) {
            return null;
        }

        $bytes = $this->read($handle, $offset, min(12, $limit - $offset));
        if ($bytes === null) {
            return null;
        }

        $idLength = $this->vintLength(ord($bytes[0]), 4);
        if ($idLength === null || strlen($bytes) < $idLength + 1) {
            return null;
        }
        $id = 0;
        for ($i = 0; $i < $idLength; $i++) {
            $id = ($id << 8) | ord($bytes[$i]);
        }

        $first = ord($bytes[$idLength]);
        $sizeLength = $this->vintLength($first, 8);
        if ($sizeLength === null || strlen($bytes) < $idLength + $sizeLength) {
            return null;
        }
        $size = $first & (0xFF >> $sizeLength);
        $unknown = $size === (0xFF >> $sizeLength);
        for ($i = 1; $i < $sizeLength; $i++) {
            $byte = ord($bytes[$idLength + $i]);
            $size = ($size << 8) | $byte;
            $unknown = $unknown && $byte === 0xFF;
        }

        $header = $idLength + $sizeLength;
        if ($offset + $header > $limit) {
            return null;
        }
        if ($unknown) {
            return ['id' => $id, 'header' => $header, 'size' => null];
        }
        if ($size < 0 || $size > $limit - $offset - $header) {
            return null;
        }

        return ['id' => $id, 'header' => $header, 'size' => $size];
    }

    /** The length a variable-size integer's first byte announces, or null past the most allowed. */
    protected function vintLength(int $first, int $most): ?int
    {
        for ($length = 1; $length <= $most; $length++) {
            if ($first & (0x80 >> ($length - 1))) {
                return $length;
            }
        }

        return null;
    }

    /** Eight big-endian bytes as an int, or null when the value does not fit a signed 64-bit int. */
    protected function uint64(string $bytes): ?int
    {
        ['high' => $high, 'low' => $low] = unpack('Nhigh/Nlow', $bytes);

        return $high > 0x7FFFFFFF ? null : ($high << 32) | $low;
    }

    /**
     * Exactly $length bytes at the offset, or null.
     *
     * @param  resource  $handle
     */
    protected function read($handle, int $offset, int $length): ?string
    {
        if ($length < 1 || $offset < 0 || fseek($handle, $offset) !== 0) {
            return null;
        }

        $bytes = fread($handle, $length);

        return is_string($bytes) && strlen($bytes) === $length ? $bytes : null;
    }
}
