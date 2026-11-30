<?php

namespace App\Support\Media;

use GdImage;

/**
 * Takes the metadata a camera or phone writes into a JPEG out of it before the library stores
 * it: every file in the library is public, and EXIF can carry where a photo was taken, the
 * device and its owner.
 *
 * The primary picture is walked marker by marker and copied byte for byte, keeping only what
 * decoding needs plus a JFIF header, the colour profile (APP2 ICC_PROFILE) and the Adobe
 * colour marker (APP14). Every other APPn (EXIF, XMP, IPTC, the multi-picture index) and every
 * comment goes, between scans too, and the output ends at the primary picture's end marker, so
 * the secondary pictures a phone appends after it (each with its own EXIF) go as well. A photo
 * whose EXIF says it is turned keeps a minimal EXIF block holding only that orientation.
 *
 * When the walk cannot read the file, it fails closed: the picture is decoded and encoded again
 * with GD, which writes no metadata, turned upright first. A file GD cannot decode either gives
 * null, and the caller refuses it.
 */
final class JpegMetadata
{
    private const SOI = "\xFF\xD8";

    private const EOI = "\xFF\xD9";

    private const QUALITY = 90;

    /** The bytes without that metadata, or null when they are no JPEG this can clean. */
    public static function strip(string $bytes): ?string
    {
        $orientation = 1;
        $clean = self::walk($bytes, $orientation);

        return $clean ?? self::reencode($bytes, $orientation);
    }

    /**
     * The cleaned bytes, or null when the structure cannot be read. $orientation is set from
     * the first EXIF block met, also on a failure, so a fallback can turn the picture upright.
     */
    private static function walk(string $bytes, int &$orientation): ?string
    {
        if (! str_starts_with($bytes, self::SOI)) {
            return null;
        }

        $length = strlen($bytes);
        $kept = [];
        $at = 2;
        $sawExif = false;
        while (true) {
            if ($at + 2 > $length || $bytes[$at] !== "\xFF") {
                return null;
            }
            // Fill bytes may stand before a marker.
            while ($at + 1 < $length && $bytes[$at + 1] === "\xFF") {
                $at++;
            }
            if ($at + 2 > $length) {
                return null;
            }
            $marker = ord($bytes[$at + 1]);

            if ($marker === 0xD9) {
                break;
            }
            // TEM and RSTn stand alone, with no length.
            if ($marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD7)) {
                $kept[] = substr($bytes, $at, 2);
                $at += 2;

                continue;
            }
            if ($marker === 0xD8 || $marker === 0x00 || $at + 4 > $length) {
                return null;
            }
            $size = unpack('n', substr($bytes, $at + 2, 2))[1];
            if ($size < 2 || $at + 2 + $size > $length) {
                return null;
            }
            $segment = substr($bytes, $at, 2 + $size);
            $payload = substr($segment, 4);
            $at += 2 + $size;

            if ($marker === 0xE1 && ! $sawExif && str_starts_with($payload, "Exif\0\0")) {
                $sawExif = true;
                $orientation = self::orientation(substr($payload, 6)) ?? 1;
            }
            if (self::dropped($marker, $payload)) {
                continue;
            }
            $kept[] = $segment;

            if ($marker === 0xDA) {
                $end = self::scanEnd($bytes, $at);
                if ($end === null) {
                    return null;
                }
                $kept[] = substr($bytes, $at, $end - $at);
                $at = $end;
            }
        }

        $exif = $orientation === 1 ? '' : self::orientationSegment($orientation);
        if ($exif !== '') {
            // A JFIF header must stay first, so the orientation goes right after it.
            $first = $kept !== [] && ord($kept[0][1]) === 0xE0 ? 1 : 0;
            array_splice($kept, $first, 0, [$exif]);
        }

        return self::SOI.implode('', $kept).self::EOI;
    }

    /** Whether a segment is metadata the library does not keep. */
    private static function dropped(int $marker, string $payload): bool
    {
        if ($marker === 0xFE) {
            return true;
        }
        if ($marker < 0xE0 || $marker > 0xEF) {
            return false;
        }

        return match ($marker) {
            0xE0 => ! str_starts_with($payload, "JFIF\0") && ! str_starts_with($payload, "JFXX\0"),
            0xE2 => ! str_starts_with($payload, "ICC_PROFILE\0"),
            0xEE => ! str_starts_with($payload, 'Adobe'),
            default => true,
        };
    }

    /**
     * Where a scan's entropy-coded data ends: the next marker that is not a stuffed 0xFF00, a
     * fill byte or a restart marker. Null when no marker follows.
     */
    private static function scanEnd(string $bytes, int $from): ?int
    {
        $length = strlen($bytes);
        for ($i = $from; ($i = strpos($bytes, "\xFF", $i)) !== false && $i + 1 < $length;) {
            $next = ord($bytes[$i + 1]);
            if ($next === 0x00 || ($next >= 0xD0 && $next <= 0xD7)) {
                $i += 2;
            } elseif ($next === 0xFF) {
                $i++;
            } else {
                return $i;
            }
        }

        return null;
    }

    /** The picture decoded and encoded again without any metadata, upright; null when GD cannot read it. */
    private static function reencode(string $bytes, int $orientation): ?string
    {
        $info = @getimagesizefromstring($bytes);
        if ($info === false || ($info[2] ?? null) !== IMAGETYPE_JPEG
            || ! DecodeMemory::reserve((int) $info[0], (int) $info[1], (int) $info[0] * (int) $info[1] * 4)) {
            return null;
        }
        $image = @imagecreatefromstring($bytes);
        if (! $image instanceof GdImage) {
            return null;
        }
        $image = self::upright($image, $orientation);

        ob_start();
        imagejpeg($image, null, self::QUALITY);

        return (string) ob_get_clean() ?: null;
    }

    /** The picture turned and mirrored as its EXIF orientation (1 to 8) says. */
    private static function upright(GdImage $image, int $orientation): GdImage
    {
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }
        $degrees = match ($orientation) {
            3, 4 => 180,
            5, 6 => 270,
            7, 8 => 90,
            default => 0,
        };

        return $degrees === 0 ? $image : (imagerotate($image, $degrees, 0) ?: $image);
    }

    /** The orientation tag (0x0112) of a TIFF block, 1 to 8, or null. */
    private static function orientation(string $tiff): ?int
    {
        $order = substr($tiff, 0, 2);
        if (($order !== 'II' && $order !== 'MM') || strlen($tiff) < 8) {
            return null;
        }
        $short = $order === 'II' ? 'v' : 'n';
        $long = $order === 'II' ? 'V' : 'N';
        $ifd = unpack($long, substr($tiff, 4, 4))[1];
        if ($ifd + 2 > strlen($tiff)) {
            return null;
        }
        $count = unpack($short, substr($tiff, $ifd, 2))[1];
        for ($i = 0; $i < $count; $i++) {
            $entry = $ifd + 2 + $i * 12;
            if ($entry + 12 > strlen($tiff)) {
                return null;
            }
            if (unpack($short, substr($tiff, $entry, 2))[1] === 0x0112) {
                $value = unpack($short, substr($tiff, $entry + 8, 2))[1];

                return $value >= 1 && $value <= 8 ? $value : null;
            }
        }

        return null;
    }

    /** An APP1 EXIF segment holding one tag, the orientation. */
    private static function orientationSegment(int $orientation): string
    {
        $tiff = 'MM'.pack('n', 42).pack('N', 8)
            .pack('n', 1)
            .pack('n', 0x0112).pack('n', 3).pack('N', 1).pack('n', $orientation).pack('n', 0)
            .pack('N', 0);
        $payload = "Exif\0\0".$tiff;

        return "\xFF\xE1".pack('n', 2 + strlen($payload)).$payload;
    }
}
