<?php

namespace Tests\Feature\Media;

use App\Support\Media\MediaRules;
use Illuminate\Support\Facades\Validator;
use Tests\Feature\Media\Fixtures\Images;
use Tests\TestCase;

class MediaRulesTest extends TestCase
{
    private function fails(array $rules, array $data): array
    {
        return array_keys(Validator::make($data, $rules)->errors()->toArray());
    }

    public function test_upload_needs_a_file_or_files_and_a_folder(): void
    {
        $rules = (new MediaRules)->upload();
        $png = Images::upload('a.png', Images::png(2, 2));

        $this->assertSame([], $this->fails($rules, ['file' => $png, 'folder' => 'catalog']));
        $this->assertSame([], $this->fails($rules, ['files' => [$png], 'folder' => 'catalog']));
        $this->assertSame(['file', 'folder'], $this->fails($rules, []));
        $this->assertSame(['files'], $this->fails($rules, ['files' => array_fill(0, 21, $png), 'folder' => 'catalog']));
        $this->assertSame(['folder'], $this->fails($rules, ['file' => $png, 'folder' => str_repeat('a', 256)]));
    }

    public function test_folder_move_rename_and_import_rules(): void
    {
        $rules = new MediaRules;

        $this->assertSame(['name'], $this->fails($rules->folder(), ['parent' => 'catalog', 'name' => str_repeat('a', 61)]));
        $this->assertSame(['paths.0', 'paths.1'], $this->fails($rules->move(), ['paths' => ['catalog/a.jpg', 'catalog/a.jpg'], 'to' => 'catalog/b']));
        $this->assertSame(['paths'], $this->fails($rules->move(), ['paths' => array_map(fn (int $i) => "catalog/p{$i}.jpg", range(1, 201)), 'to' => 'catalog/b']));
        $this->assertSame(['paths', 'to'], $this->fails($rules->move(), ['paths' => []]));
        $this->assertSame(['name'], $this->fails($rules->rename(), ['path' => 'catalog/a.jpg', 'name' => str_repeat('a', 121)]));
        $this->assertSame(['url'], $this->fails($rules->import(), ['url' => 'ftp://example.com/a.jpg', 'folder' => 'catalog']));
        $this->assertSame([], $this->fails($rules->import(), ['url' => 'https://example.com/a.jpg', 'folder' => 'catalog']));
    }
}
