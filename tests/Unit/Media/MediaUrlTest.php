<?php

namespace Tests\Unit\Media;

use App\Support\Media\MediaUrl;
use Tests\TestCase;

class MediaUrlTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['media.root' => 'catalog', 'media.url' => '/storage']);
    }

    public function test_every_allowed_character_is_encoded_per_segment(): void
    {
        $this->assertSame('/storage/catalog/My%20Folder/photo%20%231%20%28copy%29.jpg', MediaUrl::for('catalog/My Folder/photo #1 (copy).jpg'));
        $this->assertSame('/storage/catalog/Sale%20%26%20more%20%282%29/photo%20%231%20%28copy%29.jpg', MediaUrl::for('catalog/Sale & more (2)/photo #1 (copy).jpg'));
        $this->assertSame('/storage/catalog/a%3Fb%25c%2Bd%27e%2Cf.jpg', MediaUrl::for("catalog/a?b%c+d'e,f.jpg"));
    }

    public function test_absolute_base(): void
    {
        config(['media.url' => 'https://shop.example.com/storage/']);

        $this->assertSame('https://shop.example.com/storage/catalog/a.jpg', MediaUrl::for('catalog/a.jpg'));
    }

    public function test_unset_base_uses_the_disk_url(): void
    {
        config(['media.url' => null, 'media.disk' => 'public', 'filesystems.disks.public.url' => 'http://localhost/storage']);

        $this->assertSame('http://localhost/storage/catalog/a.jpg', MediaUrl::for('catalog/a.jpg'));
    }

    public function test_blank_and_refused_give_null(): void
    {
        foreach (['', '  ', null, 'catalog/../x', "a\0b"] as $path) {
            $this->assertNull(MediaUrl::for($path));
        }
        $this->assertSame('', MediaUrl::for(null) ?? '');
    }

    public function test_encoded_dot_dot_stays_literal(): void
    {
        $this->assertSame('/storage/catalog/%252e%252e/x.jpg', MediaUrl::for('catalog/%2e%2e/x.jpg'));
    }

    public function test_paths_outside_the_root_are_built(): void
    {
        $this->assertSame('/storage/products/old-sku.jpg', MediaUrl::for('products/old-sku.jpg'));
    }

    public function test_a_base_with_no_disk_url_is_empty(): void
    {
        config(['media.url' => null, 'filesystems.disks.public.url' => null]);

        $this->assertSame('/catalog/a.jpg', MediaUrl::for('catalog/a.jpg'));
    }

    public function test_a_backslash_is_encoded_not_a_separator(): void
    {
        $this->assertSame('/storage/catalog/a%5Cb.jpg', MediaUrl::for('catalog/a\\b.jpg'));
    }

    public function test_an_empty_segment_is_kept(): void
    {
        $this->assertSame('/storage/catalog//a.jpg', MediaUrl::for('catalog//a.jpg'));
    }

    public function test_a_leading_slash_is_kept(): void
    {
        $this->assertSame('/storage//catalog/a.jpg', MediaUrl::for('/catalog/a.jpg'));
    }
}
