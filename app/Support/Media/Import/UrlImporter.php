<?php

namespace App\Support\Media\Import;

use App\Support\Media\MediaLibrary;
use App\Support\Media\MediaRules;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;

/** Stores the picture at a public address under the same checks, names and event as an upload. */
class UrlImporter
{
    public const NOT_A_PICTURE = 'That address did not return a JPG, PNG or WebP image.';

    public function __construct(protected PinnedFetcher $fetcher) {}

    /**
     * @return string the stored path
     *
     * @throws ValidationException
     */
    public function import(string $url, string $folder, ?Authenticatable $by = null): string
    {
        $bytes = $this->fetcher->fetch($url);

        // The type comes from the bytes alone, whatever the server said it sent.
        $info = @getimagesizefromstring($bytes);
        if ($info === false || ! isset(MediaRules::UPLOAD_TYPES[$info[2] ?? null])) {
            throw ValidationException::withMessages(['url' => static::NOT_A_PICTURE]);
        }

        // Resolved per call: the library is scoped to a request, this class is not.
        $library = app(MediaLibrary::class);
        $name = $library->cleanName(rawurldecode(basename((string) parse_url($url, PHP_URL_PATH))));

        try {
            return $library->store($bytes, $name, $folder, $by, 'import');
        } catch (ValidationException $e) {
            // The content was given as the address, so its refusal is shown there.
            $errors = $e->errors();
            if (isset($errors['bytes'])) {
                $errors['url'] = $errors['bytes'];
                unset($errors['bytes']);

                throw ValidationException::withMessages($errors);
            }

            throw $e;
        }
    }
}
