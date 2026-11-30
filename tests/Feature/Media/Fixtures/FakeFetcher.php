<?php

namespace Tests\Feature\Media\Fixtures;

use App\Support\Media\Import\PinnedFetcher;

/**
 * The real fetcher with its two network edges replaced: answers come from a queue and
 * the body is fed in chunks, so every check between them runs as it would for real.
 */
class FakeFetcher extends PinnedFetcher
{
    /** @var list<list<string>> one address list per resolve() call */
    public array $answers = [];

    public int $resolves = 0;

    /** @var list<string> */
    public array $pinnedTo = [];

    public int $status = 200;

    public string $body = '';

    /** What a real server would claim. The code under test must never read it. */
    public string $contentType = 'application/octet-stream';

    /** How many chunks were handed over before the fetcher stopped the stream. */
    public int $chunksSent = 0;

    /** How much the fetcher held when the stream ended. */
    public int $bufferedBytes = 0;

    protected function resolve(string $host): array
    {
        $this->resolves++;

        // A literal goes through the real code, which never looks anything up for one.
        if (filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false) {
            return parent::resolve($host);
        }

        return array_shift($this->answers) ?? [];
    }

    protected function transfer(string $url, string $host, int $port, string $ip): int
    {
        $this->pinnedTo[] = $ip;

        foreach (str_split($this->body, 65536) as $chunk) {
            $this->chunksSent++;
            if (! $this->receive($chunk)) {
                break;
            }
        }

        $this->bufferedBytes = strlen($this->received);

        return $this->status;
    }
}
