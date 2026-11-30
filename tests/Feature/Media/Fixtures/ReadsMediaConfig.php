<?php

namespace Tests\Feature\Media\Fixtures;

/** Reads the #media-library-config block a page prints through <x-media-library />. */
trait ReadsMediaConfig
{
    protected function mediaConfigIn(string $html): array
    {
        $this->assertSame(1, substr_count($html, 'id="media-library-config"'), 'The settings print once.');
        $this->assertSame(1, preg_match('~<script type="application/json" id="media-library-config">(.*?)</script>~s', $html, $match));

        return json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
    }
}
