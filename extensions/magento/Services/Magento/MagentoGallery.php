<?php

namespace Extensions\Magento\Services\Magento;

use Illuminate\Support\Facades\Storage;

class MagentoGallery
{
    private const ROLES = ['image', 'small_image', 'thumbnail'];

    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif'];

    public function __construct(private MagentoClient $client) {}

    public static function token(string $bytes): string
    {
        return 'vs' . substr(sha1($bytes), 0, 16);
    }

    public function sync(string $sku, array $paths, string $label): array
    {
        $out = ['uploaded' => 0, 'kept' => 0, 'removed' => 0, 'dropped' => 0, 'error' => null];

        $wanted = [];
        $disk = Storage::disk('public');
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        foreach ($paths as $path) {
            $bytes = is_string($path) && $path !== '' && $disk->exists($path) ? $disk->get($path) : null;
            $ext = is_string($bytes) && $bytes !== '' ? (self::TYPES[(string) $finfo->buffer($bytes)] ?? null) : null;
            if ($ext === null) {
                $out['dropped']++;

                continue;
            }
            $token = self::token($bytes);
            if (! isset($wanted[$token])) {
                $wanted[$token] = ['bytes' => $bytes, 'ext' => $ext, 'mime' => array_search($ext, self::TYPES, true)];
            }
        }
        if ($wanted === []) {
            return $out;
        }

        $base = 'products/' . MagentoClient::sku($sku) . '/media';
        $read = $this->client->get($base, [], MagentoClient::ALL);
        if (! $read['ok'] || ! is_array($read['body'])) {
            $out['error'] = MagentoAnswer::text($read);

            return $out;
        }

        $order = array_flip(array_keys($wanted));
        $kept = [];
        $toDelete = [];
        foreach ($read['body'] as $entry) {
            if (! is_array($entry) || ! isset($entry['id'])) {
                continue;
            }
            $token = self::tokenOf((string) ($entry['file'] ?? ''));
            if ($token !== null && isset($wanted[$token]) && ! isset($kept[$token])) {
                $kept[$token] = $entry;
            } else {
                $toDelete[] = (int) $entry['id'];
            }
        }

        foreach ($toDelete as $id) {
            $result = $this->client->delete($base . '/' . $id, MagentoClient::ALL);
            if (! $result['ok'] && ! MagentoAnswer::isMissing($result)) {
                $out['error'] = MagentoAnswer::text($result);

                return $out;
            }
            $out['removed']++;
        }

        foreach ($wanted as $token => $picture) {
            if (isset($kept[$token])) {
                continue;
            }
            $result = $this->client->post($base, ['entry' => [
                'media_type' => 'image',
                'label' => $label,
                'position' => $order[$token] + 1,
                'disabled' => false,
                'types' => $order[$token] === 0 ? self::ROLES : [],
                'content' => [
                    'base64_encoded_data' => base64_encode($picture['bytes']),
                    'type' => $picture['mime'],
                    'name' => $token . '.' . $picture['ext'],
                ],
            ]], MagentoClient::ALL);
            if (! $result['ok']) {
                $out['error'] = MagentoAnswer::text($result);

                return $out;
            }
            $out['uploaded']++;
        }

        foreach ($wanted as $token => $picture) {
            if (! isset($kept[$token])) {
                continue;
            }
            $entry = $kept[$token];
            $position = $order[$token] + 1;
            $types = $order[$token] === 0 ? self::ROLES : [];
            $have = array_values(array_map('strval', (array) ($entry['types'] ?? [])));
            sort($have);
            $need = $types;
            sort($need);
            $out['kept']++;
            if ((int) ($entry['position'] ?? 0) === $position && $have === $need) {
                continue;
            }
            $result = $this->client->put($base . '/' . (int) $entry['id'], ['entry' => [
                'id' => (int) $entry['id'],
                'media_type' => 'image',
                'label' => $label,
                'position' => $position,
                'disabled' => false,
                'types' => $types,
                'file' => (string) $entry['file'],
            ]], MagentoClient::ALL);
            if (! $result['ok']) {
                $out['error'] = MagentoAnswer::text($result);

                return $out;
            }
        }

        return $out;
    }

    private static function tokenOf(string $file): ?string
    {
        return preg_match('/^(vs[0-9a-f]{16})(?:_\d+)?\.(jpe?g|png|gif)$/', basename($file), $m) === 1 ? $m[1] : null;
    }
}
