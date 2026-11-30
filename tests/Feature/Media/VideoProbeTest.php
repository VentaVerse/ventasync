<?php

namespace Tests\Feature\Media;

use App\Support\Media\VideoProbe;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Media\Fixtures\Images;
use Tests\Feature\Media\Fixtures\Videos;
use Tests\TestCase;

class VideoProbeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /** @return array{extension: string, mime: string, bytes: int, duration_ms: ?int}|null */
    private function probe(string $bytes, string $name = 'clip.bin'): ?array
    {
        Storage::disk('local')->put($name, $bytes);

        return (new VideoProbe)->probe(Storage::disk('local')->path($name));
    }

    public function test_an_mp4_is_recognized_with_its_duration(): void
    {
        $bytes = Videos::mp4(12500);

        $this->assertSame(['extension' => 'mp4', 'mime' => 'video/mp4', 'bytes' => strlen($bytes), 'duration_ms' => 12500], $this->probe($bytes));
    }

    public function test_a_mov_is_recognized_with_its_duration(): void
    {
        $this->assertSame(['mov', 'video/quicktime', 3000], $this->kind(Videos::mov(3000)));
    }

    public function test_a_webm_is_recognized_with_its_duration(): void
    {
        $this->assertSame(['webm', 'video/webm', 5001], $this->kind(Videos::webm(5000.5)));
        $this->assertSame(['webm', 'video/webm', 2500], $this->kind(Videos::webm(2.5, 1000000000, true)));
        $this->assertSame(['webm', 'video/webm', 7000], $this->kind(Videos::webm(7000.0, null, false, true)));
    }

    public function test_a_version_1_movie_header_gives_the_duration(): void
    {
        $bytes = Videos::ftyp('mp42').Videos::box('moov', Videos::mvhd64(90000, pack('J', 90000 * 61))).Videos::box('mdat', 'x');

        $this->assertSame(['mp4', 'video/mp4', 61000], $this->kind($bytes));
    }

    public function test_a_missing_duration_gives_null(): void
    {
        $this->assertSame(['mp4', 'video/mp4', null], $this->kind(Videos::mp4(null)));
        $this->assertSame(['webm', 'video/webm', null], $this->kind(Videos::webm(null)));
    }

    public function test_a_zero_unknown_or_overflowing_duration_gives_null(): void
    {
        $wrap = fn (string $mvhd): string => Videos::ftyp().Videos::box('moov', $mvhd).Videos::box('mdat', 'x');

        $this->assertNull($this->kind($wrap(Videos::mvhd(1000, 0)))[2]);
        $this->assertNull($this->kind($wrap(Videos::mvhd(0, 5000)))[2]);
        $this->assertNull($this->kind($wrap(Videos::mvhd(1000, 0xFFFFFFFF)))[2]);
        $this->assertNull($this->kind($wrap(Videos::mvhd64(1000, str_repeat("\xFF", 8))))[2]);
        // Longer than an unsigned 32-bit count of milliseconds holds.
        $this->assertNull($this->kind($wrap(Videos::mvhd64(1, pack('J', 5000000))))[2]);
        $this->assertNull($this->kind(Videos::webm(INF))[2]);
        $this->assertNull($this->kind(Videos::webm(-5.0))[2]);
    }

    public function test_a_page_renamed_mp4_is_refused(): void
    {
        $this->assertNull($this->probe('<!doctype html><html><script>alert(1)</script></html>'.str_repeat(' ', 64), 'clip.mp4'));
    }

    public function test_a_jpeg_holding_an_ftyp_string_is_refused(): void
    {
        $jpeg = Images::jpeg(8, 8);
        $inside = substr($jpeg, 0, 20).Videos::mp4().substr($jpeg, 20);

        $this->assertNull($this->probe($inside, 'clip.mp4'));
        $this->assertNull($this->probe("\xFF\xD8\xFF\xE0ftypisom".str_repeat("\0", 64)));
    }

    public static function appended(): array
    {
        return [
            'a zip' => ["PK\x03\x04".str_repeat("\0", 26).'evil.php<?php echo 1;'],
            'a script' => ['<script>alert(1)</script>'],
            'one byte' => ['x'],
        ];
    }

    #[DataProvider('appended')]
    public function test_an_mp4_with_data_appended_is_refused(string $tail): void
    {
        $this->assertNull($this->probe(Videos::mp4().$tail));
        $this->assertNull($this->probe(Videos::mov().$tail));
    }

    public function test_a_webm_with_data_after_its_segment_is_refused(): void
    {
        $this->assertNull($this->probe(Videos::webm().'<script>alert(1)</script>'));
    }

    public function test_a_truncated_box_is_refused(): void
    {
        $this->assertNull($this->probe(substr(Videos::mp4(), 0, -10)));
        $this->assertNull($this->probe(substr(Videos::webm(), 0, -10)));
    }

    public function test_a_size_zero_last_box_runs_to_the_end(): void
    {
        $bytes = Videos::ftyp().Videos::box('moov', Videos::mvhd(1000, 4000)).pack('N', 0).'mdat'.str_repeat('m', 300);

        $this->assertSame(['mp4', 'video/mp4', 4000], $this->kind($bytes));
    }

    public function test_a_size_zero_box_before_the_moov_leaves_no_moov(): void
    {
        $bytes = Videos::ftyp().pack('N', 0).'mdat'.str_repeat('m', 64).Videos::box('moov', Videos::mvhd(1000, 4000));

        $this->assertNull($this->probe($bytes));
    }

    public function test_a_64_bit_size_is_read(): void
    {
        $bytes = Videos::ftyp().Videos::box('moov', Videos::mvhd(1000, 4000)).Videos::largeBox('mdat', str_repeat('m', 300));

        $this->assertSame(['mp4', 'video/mp4', 4000], $this->kind($bytes));
    }

    public function test_a_64_bit_size_past_the_end_or_too_large_is_refused(): void
    {
        $head = Videos::ftyp().Videos::box('moov', Videos::mvhd(1000, 4000));

        $this->assertNull($this->probe($head.pack('N', 1).'mdat'.pack('J', 4096).str_repeat('m', 64)));
        $this->assertNull($this->probe($head.pack('N', 1).'mdat'.str_repeat("\xFF", 8).str_repeat('m', 64)));
        $this->assertNull($this->probe($head.pack('N', 1).'mdat'.pack('J', 8).str_repeat('m', 64)));
    }

    public function test_an_audio_brand_is_refused(): void
    {
        $this->assertNull($this->probe(Videos::mp4(1000, 'M4A ')));
        $this->assertNull($this->probe(Videos::mp4(1000, 'M4B ')));
        $this->assertNull($this->probe(Videos::mp4(1000, 'heic')));
    }

    public function test_a_file_without_a_moov_or_without_ftyp_first_is_refused(): void
    {
        $this->assertNull($this->probe(Videos::ftyp().Videos::box('mdat', str_repeat('m', 64))));
        $this->assertNull($this->probe(Videos::box('moov', Videos::mvhd(1000, 1000)).Videos::ftyp().Videos::box('mdat', 'x')));
        $this->assertNull($this->probe(Videos::ftyp().Videos::ftyp().Videos::box('moov', '').Videos::box('mdat', 'x')));
        $this->assertNull($this->probe(Videos::ftyp().Videos::box('moov', '').Videos::box('moov', '')));
    }

    public function test_a_box_with_an_unprintable_type_or_a_short_size_is_refused(): void
    {
        $this->assertNull($this->probe(Videos::mp4()."\0\0\0\x08\x00\x01\x02\x03"));
        $this->assertNull($this->probe(Videos::ftyp().Videos::box('moov', '')."\0\0\0\x04free".str_repeat('m', 16)));
    }

    public function test_more_than_the_most_boxes_is_refused(): void
    {
        $head = Videos::ftyp().Videos::box('moov', Videos::mvhd(1000, 1000));

        $this->assertNotNull($this->probe($head.str_repeat(Videos::box('free', ''), VideoProbe::MAX_ITEMS - 3)));
        $this->assertNull($this->probe($head.str_repeat(Videos::box('free', ''), VideoProbe::MAX_ITEMS)));
    }

    public function test_another_doctype_or_a_missing_segment_is_refused(): void
    {
        $this->assertNull($this->probe(Videos::ebmlHeader('matroska').Videos::element("\x18\x53\x80\x67", str_repeat('c', 32))));
        $this->assertNull($this->probe(Videos::ebmlHeader().Videos::element("\x1F\x43\xB6\x75", str_repeat('c', 32))));
        $this->assertNull($this->probe(Videos::ebmlHeader().str_repeat("\0", 32)));
    }

    public function test_empty_short_and_missing_files_are_refused(): void
    {
        $this->assertNull($this->probe(''));
        $this->assertNull($this->probe(substr(Videos::ftyp(), 0, 12)));
        $this->assertNull((new VideoProbe)->probe(Storage::disk('local')->path('none.mp4')));
    }

    /** @return array{string, string, ?int} */
    private function kind(string $bytes): array
    {
        $found = $this->probe($bytes);
        $this->assertNotNull($found, 'The video was refused.');

        return [$found['extension'], $found['mime'], $found['duration_ms']];
    }
}
