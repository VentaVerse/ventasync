<?php

namespace Tests\Feature\Media;

use App\Support\Media\Events\MediaUploaded;
use App\Support\Media\MediaCache;
use App\Support\Media\MediaLibrary;
use App\Support\Media\MediaReferences;
use App\Support\Media\MediaRules;
use App\Support\Media\MediaUrl;
use App\Models\MediaFile;
use App\Support\Media\VideoProbe;
use Database\Factories\MediaFileFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\Feature\Media\Fixtures\Images;
use Tests\Feature\Media\Fixtures\InteractsWithMedia;
use Tests\Feature\Media\Fixtures\MediaUser;
use Tests\Feature\Media\Fixtures\Videos;
use Tests\TestCase;

class MediaUploadTest extends TestCase
{
    use InteractsWithMedia;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMedia();
        Storage::disk('public')->makeDirectory('catalog/demo');
    }

    private function library(): MediaLibrary
    {
        return app(MediaLibrary::class);
    }

    /** @return list<string> */
    private function files(): array
    {
        return Storage::disk('public')->allFiles();
    }

    /** @return array<string, list<string>> */
    private function refusal(callable $call): array
    {
        try {
            $call();
        } catch (ValidationException $e) {
            return $e->errors();
        }
        $this->fail('Expected a refusal.');
    }

    public function test_a_php_file_named_jpg_is_refused(): void
    {
        $file = Images::upload('x.jpg', '<?php echo "hi";');

        $errors = $this->refusal(fn () => $this->library()->upload([$file], 'catalog/demo'));

        $this->assertSame(['files.0' => ['x.jpg is not a JPG, PNG or WebP image.']], $errors);
        $this->assertSame([], $this->files());
        $this->assertSame(0, MediaFile::query()->count());
    }

    public function test_a_png_named_php_is_stored_as_png(): void
    {
        $paths = $this->library()->upload([Images::upload('x.php', Images::png(10, 8))], 'catalog/demo');

        $this->assertSame(['catalog/demo/x.png'], $paths);
        $this->assertSame(['catalog/demo/x.png'], $this->files());
        $row = MediaFile::query()->sole();
        $this->assertSame(['catalog/demo/x.png', 10, 8, 'image/png'], [$row->path, $row->width, $row->height, $row->mime]);
        $this->assertSame(Storage::disk('public')->size('catalog/demo/x.png'), $row->bytes);
    }

    public function test_five_mb_plus_one_byte_is_refused(): void
    {
        $bytes = Images::png(4, 4);
        $bytes .= str_repeat("\0", 5242881 - strlen($bytes));
        $this->assertSame(IMAGETYPE_PNG, getimagesizefromstring($bytes)[2]);

        $errors = $this->refusal(fn () => $this->library()->upload([Images::upload('big.png', $bytes)], 'catalog/demo'));

        $this->assertSame(['files.0' => ['big.png is larger than 5 MB.']], $errors);
        $this->assertSame([], $this->files());
    }

    public function test_a_6001_pixel_image_is_refused(): void
    {
        $errors = $this->refusal(fn () => $this->library()->upload([Images::upload('wide.png', Images::png(6001, 1))], 'catalog/demo'));

        $this->assertSame(['files.0' => ['wide.png is larger than 6,000 pixels on a side.']], $errors);
        $this->assertSame([], $this->files());
    }

    public function test_one_bad_file_refuses_the_whole_request(): void
    {
        $files = [
            Images::upload('good.png', Images::png(10, 10)),
            Images::upload('bad.jpg', 'not a picture'),
            Images::upload('fine.jpg', Images::jpeg(10, 10)),
        ];

        $errors = $this->refusal(fn () => $this->library()->upload($files, 'catalog/demo'));

        $this->assertSame(['files.1' => ['bad.jpg is not a JPG, PNG or WebP image.']], $errors);
        $this->assertSame([], $this->files());
        $this->assertSame(0, MediaFile::query()->count());
    }

    public function test_more_than_twenty_files_are_refused(): void
    {
        $files = array_map(fn (int $i) => Images::upload("p{$i}.png", Images::png(2, 2)), range(1, 21));

        $errors = $this->refusal(fn () => $this->library()->upload($files, 'catalog/demo'));

        $this->assertArrayHasKey('files', $errors);
        $this->assertSame([], $this->files());
    }

    public function test_webp_is_kept_with_the_flag_off_and_stored_as_jpeg_with_it_on(): void
    {
        $kept = $this->library()->upload([Images::upload('leaf.webp', Images::webp(12, 9))], 'catalog/demo');
        $this->assertSame(['catalog/demo/leaf.webp'], $kept);

        config(['media.webp_to_jpeg' => true]);
        $converted = $this->library()->upload([Images::upload('tree.webp', Images::webp(12, 9))], 'catalog/demo');

        $this->assertSame(['catalog/demo/tree.jpg'], $converted);
        $info = getimagesize(Storage::disk('public')->path('catalog/demo/tree.jpg'));
        $this->assertSame([12, 9, IMAGETYPE_JPEG], [$info[0], $info[1], $info[2]]);
        $this->assertSame('image/jpeg', MediaFile::query()->where('path', 'catalog/demo/tree.jpg')->value('mime'));
    }

    public function test_a_png_beside_a_jpg_of_the_same_stem_gets_a_number(): void
    {
        $this->library()->upload([Images::upload('a.jpg', Images::jpeg(4, 4))], 'catalog/demo');

        $paths = $this->library()->upload([Images::upload('a.png', Images::png(4, 4))], 'catalog/demo');

        $this->assertSame(['catalog/demo/a-2.png'], $paths);
    }

    public function test_a_name_held_only_on_disk_gets_a_number(): void
    {
        $this->putFile('catalog/demo/Shirt.JPEG', Images::jpeg(4, 4));

        $paths = $this->library()->upload([Images::upload('shirt.png', Images::png(4, 4))], 'catalog/demo');

        $this->assertSame(['catalog/demo/shirt-2.png'], $paths);
    }

    public function test_a_name_held_only_by_a_row_gets_a_number(): void
    {
        MediaFileFactory::new()->create(['path' => 'catalog/demo/cap.jpg']);
        MediaFileFactory::new()->create(['path' => 'catalog/demo/cap-2.webp']);
        MediaFileFactory::new()->create(['path' => 'catalog/demo/deeper/cap-3.jpg']);

        $paths = $this->library()->upload([Images::upload('cap.png', Images::png(4, 4))], 'catalog/demo');

        $this->assertSame(['catalog/demo/cap-3.png'], $paths);
    }

    public function test_a_second_upload_of_the_same_name_never_overwrites(): void
    {
        $first = $this->library()->upload([Images::upload('same.png', Images::png(4, 4, [1, 2, 3]))], 'catalog/demo');
        $before = Storage::disk('public')->get('catalog/demo/same.png');

        $second = $this->library()->upload([
            Images::upload('same.png', Images::png(5, 5)),
            Images::upload('same.png', Images::png(6, 6)),
        ], 'catalog/demo');

        $this->assertSame(['catalog/demo/same.png'], $first);
        $this->assertSame(['catalog/demo/same-2.png', 'catalog/demo/same-3.png'], $second);
        $this->assertSame($before, Storage::disk('public')->get('catalog/demo/same.png'));
    }

    public function test_a_missing_folder_is_refused_and_not_made(): void
    {
        $errors = $this->refusal(fn () => $this->library()->upload([Images::upload('a.png', Images::png(4, 4))], 'catalog/gone'));

        $this->assertSame(['folder' => ['That folder no longer exists.']], $errors);
        $this->assertFalse(Storage::disk('public')->directoryExists('catalog/gone'));

        foreach (['catalog/../x', 'outside', 'catalog/.hidden', 'catalog/demo/'] as $folder) {
            $errors = $this->refusal(fn () => $this->library()->upload([Images::upload('a.png', Images::png(4, 4))], $folder));
            $this->assertSame(['folder' => ['That folder no longer exists.']], $errors, $folder);
        }
        $this->assertSame([], $this->files());
    }

    public function test_a_fixed_folder_without_a_directory_is_made_by_its_first_upload(): void
    {
        $this->assertFalse(Storage::disk('public')->directoryExists('catalog/products'));

        $paths = $this->library()->upload([Images::upload('front.png', Images::png(4, 4))], 'catalog/products');

        $this->assertSame(['catalog/products/front.png'], $paths);
        $this->assertTrue(Storage::disk('public')->fileExists('catalog/products/front.png'));
    }

    public function test_a_full_path_over_255_is_refused(): void
    {
        $folder = 'catalog/'.implode('/', array_fill(0, 3, str_repeat('f', 60))).'/'.str_repeat('g', 57);
        $this->assertSame(248, strlen($folder));
        Storage::disk('public')->makeDirectory($folder);

        $errors = $this->refusal(fn () => $this->library()->upload([
            Images::upload('ok.png', Images::png(4, 4)),
            Images::upload('abc.png', Images::png(4, 4)),
        ], $folder));

        $this->assertSame(['folder' => ['abc.png would make a path longer than 255 characters.']], $errors);
        $this->assertSame([], $this->files());
        $this->assertSame(0, MediaFile::query()->count());
    }

    public function test_store_refuses_html_bytes_and_stores_a_png_with_its_event(): void
    {
        $seen = [];
        Event::listen(MediaUploaded::class, function (MediaUploaded $event) use (&$seen) {
            $seen[] = [$event->paths, $event->source];
        });

        $errors = $this->refusal(fn () => $this->library()->store('<html>', 'x.png', 'catalog/demo'));
        $this->assertSame(['bytes' => ['x.png is not a JPG, PNG or WebP image.']], $errors);
        $this->assertSame([], $this->files());

        $uploaded = $this->library()->store(Images::png(6, 6), 'x.png', 'catalog/demo');
        $imported = $this->library()->store(Images::jpeg(6, 6), 'remote.php', 'catalog/demo', null, 'import');

        $this->assertSame('catalog/demo/x.png', $uploaded);
        $this->assertSame('catalog/demo/remote.jpg', $imported);
        $this->assertSame([[['catalog/demo/x.png'], 'upload'], [['catalog/demo/remote.jpg'], 'import']], $seen);
        $this->assertSame(2, MediaFile::query()->count());

        $big = $this->refusal(fn () => $this->library()->store(Images::png(6001, 1), 'wide.png', 'catalog/demo'));
        $this->assertSame(['bytes' => ['wide.png is larger than 6,000 pixels on a side.']], $big);
    }

    public function test_created_by_and_name_are_stored_and_survive_the_user(): void
    {
        $user = MediaUser::make();
        $seen = [];
        Event::listen(MediaUploaded::class, function (MediaUploaded $event) use (&$seen) {
            $seen[] = [$event->userId, $event->userName];
        });

        $this->library()->upload([Images::upload('a.png', Images::png(4, 4))], 'catalog/demo', $user);

        $row = MediaFile::query()->sole();
        $this->assertSame([$user->id, 'Juan Dela Cruz'], [$row->created_by, $row->created_by_name]);
        $this->assertSame([[$user->id, 'Juan Dela Cruz']], $seen);

        $user->delete();

        $row->refresh();
        $this->assertNull($row->created_by);
        $this->assertSame('Juan Dela Cruz', $row->created_by_name);
    }

    public function test_media_uploaded_fires_after_commit_only(): void
    {
        $fired = 0;
        Event::listen(MediaUploaded::class, function () use (&$fired) {
            $fired++;
        });

        DB::beginTransaction();
        $this->library()->upload([Images::upload('a.png', Images::png(4, 4))], 'catalog/demo');
        $this->assertSame(0, $fired);
        DB::rollBack();
        $this->assertSame(0, $fired);

        DB::transaction(function () use (&$fired) {
            $this->library()->upload([Images::upload('b.png', Images::png(4, 4))], 'catalog/demo');
            $this->assertSame(0, $fired);
        });
        $this->assertSame(1, $fired);
    }

    public function test_non_ascii_names_are_kept_or_slugged(): void
    {
        $kept = $this->library()->upload([Images::upload('Ñino café.png', Images::png(4, 4))], 'catalog/demo');

        $this->assertSame(['catalog/demo/Ñino café.png'], $kept);
        $this->assertSame('/storage/catalog/demo/%C3%91ino%20caf%C3%A9.png', MediaUrl::for($kept[0]));

        config(['media.slug_names' => true]);
        $slugged = $this->library()->upload([Images::upload('Ñino café.png', Images::png(4, 4))], 'catalog/demo');

        $this->assertSame(['catalog/demo/nino-cafe.png'], $slugged);
    }

    public function test_clean_name_examples(): void
    {
        $library = $this->library();

        $this->assertSame('evil', $library->cleanName('../../evil.php'));
        $this->assertSame('evil', $library->cleanName('..\\..\\evil.php'));
        $this->assertSame('htaccess', $library->cleanName('.htaccess'));
        $this->assertSame('a-b', $library->cleanName('a<>b'));
        $this->assertSame('image', $library->cleanName('###'));
        $this->assertSame('Photo 1 (copy)', $library->cleanName('Photo 1 (copy).JPG'));
        $this->assertSame('a-2F-b', $library->cleanName('a%2F#?b. .png'));
        $this->assertSame('image', $library->cleanName(''));

        $long = $library->cleanName(str_repeat('a', 300).'.png');
        $this->assertLessThanOrEqual(120, mb_strlen($long.'.png'));
        $this->assertLessThanOrEqual(120, mb_strlen($long.'.webp'));
        $this->assertStringStartsWith(str_repeat('a', 100), $long);

        config(['media.slug_names' => true]);
        $this->assertSame('photo-1-copy', $library->cleanName('Photo 1 (copy).JPG'));
        $this->assertSame('image', $library->cleanName('&&&.png'));
    }

    public function test_a_name_taken_between_the_check_and_the_write_gets_the_next_number(): void
    {
        $this->putFile('catalog/demo/race.png', Images::png(4, 4));
        $library = new class(app(MediaReferences::class), app(MediaCache::class)) extends MediaLibrary
        {
            protected function takenStems(string $folder): array
            {
                return [];
            }
        };

        $this->assertSame(['catalog/demo/race-2.png'], $library->upload([Images::upload('race.png', Images::png(5, 5))], 'catalog/demo'));
        $this->assertSame(Images::png(4, 4), Storage::disk('public')->get('catalog/demo/race.png'));
    }

    public function test_a_string_key_names_the_refused_field(): void
    {
        $errors = $this->refusal(fn () => $this->library()->upload(['file' => Images::upload('x.gif', 'GIF89a')], 'catalog/demo'));

        $this->assertSame(['file' => ['x.gif is not a JPG, PNG or WebP image.']], $errors);
    }

    public function test_inner_dots_never_reach_the_stored_name(): void
    {
        $library = $this->library();

        $this->assertSame('shell-php', $library->cleanName('shell.php.jpg'));
        $this->assertSame('photo-v2', $library->cleanName('photo.v2.png'));
        $this->assertSame('image', $library->cleanName('...jpg'));
        $this->assertSame('a-b', $library->cleanName('a..--..b.png'));

        $this->assertSame(['catalog/demo/shell-php.jpg'], $library->upload([Images::upload('shell.php.jpg', Images::jpeg(4, 4))], 'catalog/demo'));
        $this->assertSame(['catalog/demo/photo-v2.webp'], $library->upload([Images::upload('photo.v2.png', Images::webp(4, 4))], 'catalog/demo'));
        $this->assertSame('catalog/demo/image.png', $library->store(Images::png(4, 4), '...jpg', 'catalog/demo'));
    }

    public function test_a_numbered_long_name_still_fits(): void
    {
        $name = str_repeat('b', 300).'.png';
        $first = $this->library()->upload([Images::upload($name, Images::png(4, 4))], 'catalog/demo');
        $second = $this->library()->upload([Images::upload($name, Images::png(4, 4))], 'catalog/demo');

        $this->assertLessThanOrEqual(120, mb_strlen(basename($first[0])));
        $this->assertLessThanOrEqual(120, mb_strlen(basename($second[0])));
        $this->assertStringEndsWith('-2.png', $second[0]);
    }

    public function test_a_video_is_stored_with_its_mime_bytes_and_duration_and_an_extension_from_its_content(): void
    {
        config(['media.video.max_bytes' => 104857600]);
        $mp4 = Videos::mp4(12500);
        $mov = Videos::mov(3000);
        $webm = Videos::webm(5000.0);

        $first = $this->library()->upload([Images::upload('clip.jpg', $mp4)], 'catalog/demo');
        $second = $this->library()->upload([Images::upload('phone.mp4', $mov)], 'catalog/demo');
        $third = $this->library()->upload(['file' => Images::upload('screen', $webm)], 'catalog/demo');

        $this->assertSame([['catalog/demo/clip.mp4'], ['catalog/demo/phone.mov'], ['catalog/demo/screen.webm']], [$first, $second, $third]);
        $this->assertSame($mp4, Storage::disk('public')->get('catalog/demo/clip.mp4'));
        $rows = MediaFile::query()->orderBy('id')->get()->map(fn (MediaFile $row): array => [
            $row->path, $row->mime, $row->bytes, $row->duration_ms, $row->width, $row->height,
        ])->all();
        $this->assertSame([
            ['catalog/demo/clip.mp4', 'video/mp4', strlen($mp4), 12500, null, null],
            ['catalog/demo/phone.mov', 'video/quicktime', strlen($mov), 3000, null, null],
            ['catalog/demo/screen.webm', 'video/webm', strlen($webm), 5000, null, null],
        ], $rows);
    }

    public function test_pictures_and_one_video_go_in_together_and_describe_their_type(): void
    {
        config(['media.video.max_bytes' => 104857600]);

        $paths = $this->library()->upload([
            Images::upload('front.png', Images::png(10, 8)),
            Images::upload('demo.mov', Videos::mp4(null)),
        ], 'catalog/demo');

        $this->assertSame(['catalog/demo/front.png', 'catalog/demo/demo.mp4'], $paths);
        $items = $this->library()->describe($paths);
        $this->assertSame(
            [['image', 'image/png', null, 10, 8], ['video', 'video/mp4', null, null, null]],
            array_map(fn (array $item): array => [$item['type'], $item['mime'], $item['durationMs'], $item['width'], $item['height']], $items),
        );
        $this->assertNull($items[1]['thumb']);
        $this->assertSame('/storage/catalog/demo/demo.mp4', $items[1]['url']);
    }

    public function test_a_video_without_a_row_is_described_from_its_header(): void
    {
        $this->putFile('catalog/demo/loose.webm', Videos::webm(1500.0));

        $item = $this->library()->describe(['catalog/demo/loose.webm'])[0];

        $this->assertSame(['video', 'video/webm', 1500, null], [$item['type'], $item['mime'], $item['durationMs'], $item['thumb']]);
    }

    public function test_a_file_over_the_cap_is_refused_before_it_is_read_or_stored(): void
    {
        config(['media.video.max_bytes' => 6 * 1048576]);
        if (MediaRules::videoMaxBytes() < 6 * 1048576) {
            $this->markTestSkipped('Needs upload_max_filesize and post_max_size of at least 6M; this host has '.ini_get('upload_max_filesize').' and '.ini_get('post_max_size').'.');
        }
        $junk = Images::upload('big.mp4', str_repeat("\0", 6 * 1048576 + 1));
        $this->app->instance(VideoProbe::class, new class extends VideoProbe
        {
            public function probe(string $absolute): ?array
            {
                throw new LogicException('The file was read.');
            }
        });

        $errors = $this->refusal(fn () => $this->library()->upload([$junk], 'catalog/demo'));

        $this->assertSame(['files.0' => ['big.mp4 is larger than 6 MB.']], $errors);
        $this->assertSame([], $this->files());
        $this->assertSame(0, MediaFile::query()->count());
    }

    public function test_a_video_over_the_video_cap_is_refused(): void
    {
        config(['media.video.max_bytes' => 1048576]);

        $errors = $this->refusal(fn () => $this->library()->upload([Images::upload('long.mp4', Videos::mp4OfSize(1048577))], 'catalog/demo'));

        $this->assertSame(['files.0' => ['long.mp4 is larger than 1 MB.']], $errors);
        $this->assertSame([], $this->files());
        $this->assertSame(0, MediaFile::query()->count());
    }

    public function test_a_second_video_in_one_request_is_refused_and_nothing_is_stored(): void
    {
        config(['media.video.max_bytes' => 104857600]);
        $files = [
            Images::upload('front.png', Images::png(4, 4)),
            Images::upload('one.mp4', Videos::mp4()),
            Images::upload('two.webm', Videos::webm()),
        ];

        $errors = $this->refusal(fn () => $this->library()->upload($files, 'catalog/demo'));

        $this->assertSame(['files.2' => ['Upload one video at a time.']], $errors);
        $this->assertSame([], $this->files());
        $this->assertSame(0, MediaFile::query()->count());
    }

    public function test_a_six_mb_picture_is_still_refused_under_a_larger_video_cap(): void
    {
        config(['media.video.max_bytes' => 104857600]);
        $bytes = Images::png(4, 4);
        $bytes .= str_repeat("\0", 6 * 1048576 - strlen($bytes));

        $errors = $this->refusal(fn () => $this->library()->upload([Images::upload('big.png', $bytes)], 'catalog/demo'));

        $this->assertSame(['files.0' => ['big.png is larger than 5 MB.']], $errors);
        $this->assertSame([], $this->files());
    }

    public function test_a_polyglot_video_is_refused_as_not_a_picture(): void
    {
        config(['media.video.max_bytes' => 104857600]);

        $errors = $this->refusal(fn () => $this->library()->upload([Images::upload('clip.mp4', Videos::mp4().'<script>alert(1)</script>')], 'catalog/demo'));

        $this->assertSame(['files.0' => ['clip.mp4 is not an MP4, MOV or WebM video.']], $errors);
        $this->assertSame([], $this->files());
    }

    public function test_a_file_sent_as_a_video_gets_the_video_refusal(): void
    {
        $junk = Images::upload('clip.bin', 'not a video at all');
        $typed = new UploadedFile($junk->getRealPath(), 'clip.bin', 'video/mp4', null, true);

        $this->assertSame(['files.0' => ['clip.bin is not an MP4, MOV or WebM video.']], $this->refusal(fn () => $this->library()->upload([$typed], 'catalog/demo')));
        $this->assertSame(['files.0' => ['notes.txt is not a JPG, PNG or WebP image.']], $this->refusal(fn () => $this->library()->upload([Images::upload('notes.txt', 'plain text')], 'catalog/demo')));
        $this->assertSame([], $this->files());
    }

    public function test_a_stored_copy_that_no_longer_matches_is_a_422_with_no_file_and_no_row(): void
    {
        config(['media.video.max_bytes' => 104857600]);
        // The first probe passes; the probe of the stored copy then finds something else.
        $this->app->instance(VideoProbe::class, new class extends VideoProbe
        {
            public int $calls = 0;

            public function probe(string $absolute): ?array
            {
                $this->calls++;

                return $this->calls === 1 ? parent::probe($absolute) : null;
            }
        });

        $errors = $this->refusal(fn () => $this->library()->upload([Images::upload('clip.mp4', Videos::mp4())], 'catalog/demo'));

        $this->assertSame(['files.0' => ['clip.mp4 could not be stored. Try again.']], $errors);
        $this->assertSame([], $this->files());
        $this->assertSame(0, MediaFile::query()->count());
    }

    public function test_store_refuses_video_bytes(): void
    {
        $errors = $this->refusal(fn () => $this->library()->store(Videos::mp4(), 'clip.mp4', 'catalog/demo'));

        $this->assertSame(['bytes' => ['clip.mp4 is not a JPG, PNG or WebP image.']], $errors);
        $this->assertSame([], $this->files());
        $this->assertSame(0, MediaFile::query()->count());
    }

    public function test_a_webp_with_no_room_to_convert_is_stored_as_it_came(): void
    {
        config(['media.webp_to_jpeg' => true, 'media.limits.max_decode_memory' => 1]);

        $paths = $this->library()->upload([Images::upload('leaf.webp', Images::webp(6, 4))], 'catalog/demo');

        $this->assertSame(['catalog/demo/leaf.webp'], $paths);
    }

    public function test_a_jpeg_loses_its_location_and_device_but_keeps_its_profile_and_orientation(): void
    {
        $given = Images::jpegWithMetadata();
        $this->assertSame('N', exif_read_data('data://image/jpeg;base64,'.base64_encode($given))['GPSLatitudeRef'] ?? null, 'The fixture carries a position.');

        [$path] = $this->library()->upload([Images::upload('phone.jpg', $given)], 'catalog/demo');
        $stored = Storage::disk('public')->get($path);

        $exif = exif_read_data(Storage::disk('public')->path($path));
        $this->assertSame(6, $exif['Orientation'] ?? null);
        $this->assertArrayNotHasKey('GPSLatitudeRef', $exif);
        $this->assertStringNotContainsString('DemoCam', $stored);
        $this->assertStringNotContainsString('8BIM', $stored);
        $this->assertStringContainsString('ICC_PROFILE', $stored);
        // The picture itself is copied byte for byte: only header segments went.
        $scan = fn (string $bytes): string => substr($bytes, (int) strpos($bytes, "\xFF\xDA"));
        $this->assertSame($scan($given), $scan($stored));
        $this->assertSame([8, 6], array_slice(getimagesize(Storage::disk('public')->path($path)), 0, 2));
        $this->assertSame(strlen($stored), MediaFile::query()->where('path', $path)->value('bytes'));
    }

    public function test_an_upright_jpeg_keeps_no_exif_at_all(): void
    {
        [$path] = $this->library()->upload([Images::upload('phone.jpg', Images::jpegWithMetadata(orientation: 1))], 'catalog/demo');

        $this->assertStringNotContainsString('Exif', Storage::disk('public')->get($path));
    }

    public function test_an_upload_that_would_fill_the_disk_is_refused_and_leaves_nothing(): void
    {
        config(['media.limits.min_free_bytes' => PHP_INT_MAX]);

        $errors = $this->refusal(fn () => $this->library()->upload([
            Images::upload('a.png', Images::png(4, 4)),
            Images::upload('clip.mp4', Videos::mp4()),
        ], 'catalog/demo'));

        $this->assertStringContainsString('almost out of space', $errors['files'][0]);
        $this->assertSame([], $this->files());
        $this->assertSame(0, MediaFile::query()->count());

        config(['media.limits.min_free_bytes' => 0]);
        $this->assertCount(1, $this->library()->upload([Images::upload('a.png', Images::png(4, 4))], 'catalog/demo'));
    }

    /** What a cleaned JPEG must no longer say: no position, no device. */
    private function assertNoLocationOrDevice(string $bytes): void
    {
        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes)) ?: [];
        foreach (array_keys($exif) as $key) {
            $this->assertStringStartsNotWith('GPS', (string) $key);
        }
        $this->assertArrayNotHasKey('Make', $exif);
        $this->assertArrayNotHasKey('Model', $exif);
        foreach (['DemoPhone', 'SecondPhone', 'DemoCam', 'DEMO-001'] as $text) {
            $this->assertStringNotContainsString($text, $bytes);
        }
    }

    public function test_a_second_picture_after_the_first_is_cut_with_its_index(): void
    {
        $given = Images::jpegWithSecondPicture();
        $this->assertStringContainsString('SecondPhone', $given);

        [$path] = $this->library()->upload([Images::upload('phone.jpg', $given)], 'catalog/demo');
        $stored = Storage::disk('public')->get($path);

        $this->assertNoLocationOrDevice($stored);
        $this->assertStringNotContainsString("MPF\0", $stored);
        $this->assertStringEndsWith("\xFF\xD9", $stored);
        $this->assertLessThan(strlen($given), strlen($stored));
        $this->assertSame([8, 6], array_slice(getimagesize(Storage::disk('public')->path($path)), 0, 2));
    }

    public function test_exif_between_the_scans_of_a_progressive_jpeg_is_dropped(): void
    {
        $given = Images::progressiveWithExifBetweenScans();
        $this->assertStringContainsString('DemoPhone', $given);

        [$path] = $this->library()->upload([Images::upload('phone.jpg', $given)], 'catalog/demo');
        $stored = Storage::disk('public')->get($path);

        $this->assertNoLocationOrDevice($stored);
        $this->assertGreaterThan(1, substr_count($stored, "\xFF\xDA"), 'Still progressive: every scan is kept.');
        $this->assertNotFalse(imagecreatefromstring($stored));
    }

    public function test_a_jpeg_whose_segments_cannot_be_read_is_drawn_again_upright_without_metadata(): void
    {
        [$path] = $this->library()->upload([Images::upload('phone.jpg', Images::jpegWithBadSegment())], 'catalog/demo');
        $stored = Storage::disk('public')->get($path);

        $this->assertNoLocationOrDevice($stored);
        $this->assertStringNotContainsString('Exif', $stored);
        // Its EXIF said turned a quarter: the new copy stands upright.
        $this->assertSame([6, 8], array_slice(getimagesize(Storage::disk('public')->path($path)), 0, 2));
    }

    public function test_a_jpeg_that_cannot_be_read_or_drawn_is_refused(): void
    {
        $errors = $this->refusal(fn () => $this->library()->upload([
            Images::upload('broken.jpg', Images::jpegThatCannotBeDrawn()),
            Images::upload('fine.png', Images::png(4, 4)),
        ], 'catalog/demo'));

        $this->assertSame(['broken.jpg is not a JPG, PNG or WebP image.'], $errors['files.0']);
        $this->assertSame([], $this->files());
    }
}
