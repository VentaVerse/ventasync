<?php

namespace App\Support\Media;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A delete held pictures back because something uses them. The rest of the call was done.
 * The answer is a 422 whose `message` names the first picture held, `usage` gives each held
 * picture's total, its one kind and its `uses` (each kind with its count), and `deleted` lists
 * what went.
 */
class MediaInUse extends RuntimeException
{
    /**
     * @param  array<string, array{total: int, label: ?string, uses?: list<array{label: string, count: int}>}>  $usage  path => use
     * @param  list<string>  $deleted  the paths deleted in the same call
     */
    public function __construct(public readonly array $usage, public readonly array $deleted = [])
    {
        $path = (string) array_key_first($usage);

        parent::__construct(MediaReferences::message($path, $usage[$path]));
    }

    public function render(): JsonResponse
    {
        return new JsonResponse(['message' => $this->getMessage(), 'usage' => $this->usage, 'deleted' => $this->deleted], 422);
    }
}
