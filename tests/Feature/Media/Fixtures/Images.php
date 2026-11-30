<?php

namespace Tests\Feature\Media\Fixtures;

use GdImage;
use Illuminate\Http\UploadedFile;

/** Pictures made with GD when a test asks, so no binary file lives in the repository. */
class Images
{
    /** @param array{int, int, int} $rgb */
    public static function png(int $w, int $h, array $rgb = [200, 30, 30]): string
    {
        $image = imagecreatetruecolor($w, $h);
        imagefill($image, 0, 0, imagecolorallocate($image, ...$rgb));

        return static::capture(fn () => imagepng($image));
    }

    /**
     * Saved at quality 100 so a cap has something to squeeze. With noise the picture
     * stays large at high quality but fits a tight cap at low quality.
     */
    public static function jpeg(int $w, int $h, bool $noise = false): string
    {
        $image = imagecreatetruecolor($w, $h);
        imagefill($image, 0, 0, imagecolorallocate($image, 40, 90, 160));

        if ($noise) {
            static::addNoise($image, $w, $h);
        }

        return static::capture(fn () => imagejpeg($image, null, 100));
    }

    public static function webp(int $w, int $h): string
    {
        $image = imagecreatetruecolor($w, $h);
        imagefill($image, 0, 0, imagecolorallocate($image, 30, 160, 60));

        return static::capture(fn () => imagewebp($image));
    }

    /**
     * An APP1 EXIF segment as a phone writes one: the device's make, a turned orientation and
     * a GPS position.
     */
    public static function exifSegment(int $orientation = 6, string $make = 'DemoPhone'): string
    {
        // Big-endian TIFF: IFD0 at 8 (Make, Orientation, GPS pointer), then the GPS IFD, then
        // the make's text.
        $gpsAt = 8 + 2 + 3 * 12 + 4;
        $makeAt = $gpsAt + 2 + 12 + 4;
        $tiff = 'MM'.pack('n', 42).pack('N', 8)
            .pack('n', 3)
            .pack('nnNN', 0x010F, 2, strlen($make) + 1, $makeAt)
            .pack('nnN', 0x0112, 3, 1).pack('nn', $orientation, 0)
            .pack('nnNN', 0x8825, 4, 1, $gpsAt)
            .pack('N', 0)
            .pack('n', 1)
            .pack('nnN', 0x0001, 2, 2).'N'."\0\0\0"
            .pack('N', 0)
            .$make."\0";

        return static::segment(0xE1, "Exif\0\0".$tiff);
    }

    /** One JPEG segment: its marker, its length and its payload. */
    public static function segment(int $marker, string $payload): string
    {
        return "\xFF".chr($marker).pack('n', 2 + strlen($payload)).$payload;
    }

    /**
     * A JPEG carrying what a phone writes into one: EXIF with a turned orientation, the device
     * and a GPS position, a colour profile, IPTC and a comment naming the device.
     */
    public static function jpegWithMetadata(int $w = 8, int $h = 6, int $orientation = 6): string
    {
        $extra = static::exifSegment($orientation)
            .static::segment(0xE2, "ICC_PROFILE\0\x01\x01".'demo-profile')
            .static::segment(0xED, "Photoshop 3.0\0".'8BIM demo caption')
            .static::segment(0xFE, 'DemoCam serial DEMO-001');

        return "\xFF\xD8".$extra.substr(static::jpeg($w, $h), 2);
    }

    /**
     * A phone's multi-picture JPEG: a clean primary picture with an MPF index, and a second
     * picture after its end marker that carries its own EXIF with a position.
     */
    public static function jpegWithSecondPicture(): string
    {
        $primary = "\xFF\xD8".static::segment(0xE2, "MPF\0".'MM demo index').substr(static::jpeg(8, 6), 2);
        $second = "\xFF\xD8".static::exifSegment(1, 'SecondPhone').substr(static::jpeg(4, 3), 2);

        return $primary.$second;
    }

    /** A progressive JPEG with an EXIF block (a position and the device) between its scans. */
    public static function progressiveWithExifBetweenScans(): string
    {
        $image = imagecreatetruecolor(32, 24);
        imagefill($image, 0, 0, imagecolorallocate($image, 40, 90, 160));
        imageinterlace($image, true);
        $bytes = static::capture(fn () => imagejpeg($image, null, 90));
        $second = strpos($bytes, "\xFF\xDA", (int) strpos($bytes, "\xFF\xDA") + 2);

        return substr($bytes, 0, $second).static::exifSegment(1).substr($bytes, $second);
    }

    /**
     * A JPEG with EXIF (turned, the device, a position) and then a comment whose length says
     * four bytes fewer than it holds, so the next marker is not where its length points.
     * Decoders skip the stray bytes; a strict reader of the segments cannot.
     */
    public static function jpegWithBadSegment(): string
    {
        $comment = 'DemoCam serial DEMO-001';

        return "\xFF\xD8".static::exifSegment(6)
            ."\xFF\xFE".pack('n', 2 + strlen($comment) - 4).$comment
            .substr(static::jpeg(8, 6), 2);
    }

    /**
     * A JPEG whose header reads as a picture but which cannot be drawn: its Huffman table is
     * filled with junk and it ends right after the start of its scan.
     */
    public static function jpegThatCannotBeDrawn(): string
    {
        $bytes = static::jpeg(8, 6);
        $table = (int) strpos($bytes, "\xFF\xC4");
        $size = unpack('n', substr($bytes, $table + 2, 2))[1];
        $bytes = substr($bytes, 0, $table + 4).str_repeat("\xFF", $size - 2).substr($bytes, $table + 2 + $size);
        $scan = (int) strpos($bytes, "\xFF\xDA");

        return substr($bytes, 0, $scan + 2 + unpack('n', substr($bytes, $scan + 2, 2))[1]);
    }

    public static function upload(string $name, string $bytes): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    /** A smooth wave with a little grain on every pixel, the same on every run. */
    private static function addNoise(GdImage $image, int $w, int $h): void
    {
        mt_srand($w * 7919 + $h);

        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $base = (int) (128 + 100 * sin($x / 90) * cos($y / 70));
                $red = max(0, min(255, $base + mt_rand(-24, 24)));
                $blue = max(0, min(255, $base + mt_rand(-24, 24)));
                imagesetpixel($image, $x, $y, ($red << 16) | ((255 - $red) << 8) | $blue);
            }
        }

        mt_srand();
    }

    private static function capture(callable $write): string
    {
        ob_start();
        $write();

        return (string) ob_get_clean();
    }
}
