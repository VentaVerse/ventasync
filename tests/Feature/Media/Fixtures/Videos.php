<?php

namespace Tests\Feature\Media\Fixtures;

use Illuminate\Http\UploadedFile;

/**
 * Small video files built in the test: the boxes and elements a probe reads, with filler
 * where the media would be. They are not playable; they only have the shape of the real ones.
 */
final class Videos
{
    /** One ISO media box: a 32-bit size, the type and the payload. */
    public static function box(string $type, string $payload): string
    {
        return pack('N', 8 + strlen($payload)).$type.$payload;
    }

    /** One box with a 64-bit size. */
    public static function largeBox(string $type, string $payload): string
    {
        return pack('N', 1).$type.pack('J', 16 + strlen($payload)).$payload;
    }

    public static function ftyp(string $brand = 'isom'): string
    {
        return self::box('ftyp', $brand."\0\0\x02\x00".'isomiso2mp41');
    }

    /** A movie header, version 0. */
    public static function mvhd(int $timescale, int $duration): string
    {
        return self::box('mvhd', "\0\0\0\0".pack('NN', 0, 0).pack('NN', $timescale, $duration).str_repeat("\0", 80));
    }

    /** A movie header, version 1: 64-bit times and duration. */
    public static function mvhd64(int $timescale, string $duration): string
    {
        return self::box('mvhd', "\x01\0\0\0".str_repeat("\0", 16).pack('N', $timescale).$duration.str_repeat("\0", 80));
    }

    /** An MP4 (or a MOV with the brand `qt  `) of the given length in ms, or none. */
    public static function mp4(?int $ms = 12500, string $brand = 'isom'): string
    {
        $moov = self::box('moov', ($ms === null ? '' : self::mvhd(1000, $ms)).self::box('trak', str_repeat("\0", 16)));

        return self::ftyp($brand).$moov.self::box('mdat', str_repeat('m', 256));
    }

    public static function mov(?int $ms = 3000): string
    {
        return self::mp4($ms, 'qt  ');
    }

    /** One EBML element, with an 8-byte size. */
    public static function element(string $id, string $data): string
    {
        return $id."\x01".substr(pack('J', strlen($data)), 1).$data;
    }

    public static function ebmlHeader(string $docType = 'webm'): string
    {
        return self::element("\x1A\x45\xDF\xA3", self::element("\x42\x86", "\x01").self::element("\x42\x82", $docType));
    }

    /**
     * A WebM whose Info gives the duration in the timecode scale's units, or none.
     *
     * @param  bool  $unknownSize  a Segment of unknown size, as a live recording writes it
     */
    public static function webm(?float $duration = 5000.0, ?int $scale = null, bool $float32 = false, bool $unknownSize = false): string
    {
        $info = ($scale === null ? '' : self::element("\x2A\xD7\xB1", pack('N', $scale)))
            .($duration === null ? '' : self::element("\x44\x89", $float32 ? pack('G', $duration) : pack('E', $duration)));
        $body = self::element("\x15\x49\xA9\x66", $info).self::element("\x1F\x43\xB6\x75", str_repeat('c', 256));

        return self::ebmlHeader().($unknownSize
            ? "\x18\x53\x80\x67\x01\xFF\xFF\xFF\xFF\xFF\xFF\xFF".$body
            : self::element("\x18\x53\x80\x67", $body));
    }

    /** The bytes padded at the end of the media data to exactly $bytes, still tiling the file. */
    public static function mp4OfSize(int $bytes, string $brand = 'isom'): string
    {
        $head = self::ftyp($brand).self::box('moov', self::mvhd(1000, 1000));

        return $head.pack('N', $bytes - strlen($head)).'mdat'.str_repeat("\0", $bytes - strlen($head) - 8);
    }

    public static function upload(string $name, string $bytes): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $bytes);
    }
}
