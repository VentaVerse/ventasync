<?php

namespace Extensions\Magento\Services\Magento;

use App\Support\ChannelAnswer;

final class MagentoAnswer
{
    public static function text(array $result): string
    {
        $body = is_array($result['body'] ?? null) ? $result['body'] : [];
        if ((int) ($result['status'] ?? 0) === 0 && trim((string) ($body['message'] ?? '')) !== '') {
            return trim((string) $body['message']);
        }

        $message = self::filled($body['message'] ?? '', $body['parameters'] ?? []);
        $parts = $message !== '' ? [$message] : [];
        foreach ((array) ($body['errors'] ?? []) as $error) {
            if (! is_array($error)) {
                continue;
            }
            $line = self::filled($error['message'] ?? '', $error['parameters'] ?? []);
            if ($line !== '') {
                $parts[] = $line;
            }
        }
        $text = implode('; ', $parts);

        if (str_contains($text, "isn't authorized to access")) {
            return 'The Integration is not allowed to do this: ' . $text . ' Allow that resource on the Integration in Magento under System > Integrations.';
        }
        if (str_contains($text, 'URL key for specified store already exists')) {
            return "Magento already has another product at this web address (URL key). Change this listing's name, or the other product's URL key in Magento, then push again.";
        }

        return $text !== '' ? $text : ChannelAnswer::errorText('Magento', $result);
    }

    public static function isMissing(array $result): bool
    {
        return (int) ($result['status'] ?? 0) === 404;
    }

    private static function filled(mixed $message, mixed $parameters): string
    {
        $message = trim((string) (is_scalar($message) ? $message : ''));
        if ($message === '') {
            return '';
        }
        $map = [];
        foreach (is_array($parameters) ? $parameters : [] as $key => $value) {
            if (! is_scalar($value)) {
                continue;
            }
            $map['%' . (is_int($key) ? $key + 1 : $key)] = (string) $value;
        }

        return self::withoutPlaceholders($map === [] ? $message : strtr($message, $map));
    }

    private static function withoutPlaceholders(string $text): string
    {
        $placeholder = '%(?:\d+|[A-Za-z_]\w*)';
        $endedOnColon = preg_match('/:\s*' . $placeholder . '\s*$/', $text) === 1;
        $text = (string) preg_replace('/"' . $placeholder . '"\s*/', '', $text);
        $text = (string) preg_replace('/\s*:?\s*' . $placeholder . '/', '', $text);
        $text = trim((string) preg_replace('/\s{2,}/', ' ', $text));
        if ($endedOnColon && $text !== '' && ! preg_match('/[.!?]$/', $text)) {
            $text .= '.';
        }

        return $text;
    }
}
