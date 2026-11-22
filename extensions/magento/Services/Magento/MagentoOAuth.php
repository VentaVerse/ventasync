<?php

namespace Extensions\Magento\Services\Magento;

final class MagentoOAuth
{
    public static function header(string $method, string $url, array $query, string $consumerKey, string $consumerSecret, string $token, string $tokenSecret, ?string $nonce = null, ?int $timestamp = null): string
    {
        $oauth = [
            'oauth_consumer_key' => $consumerKey,
            'oauth_nonce' => $nonce ?? bin2hex(random_bytes(16)),
            'oauth_signature_method' => 'HMAC-SHA256',
            'oauth_timestamp' => (string) ($timestamp ?? time()),
            'oauth_token' => $token,
            'oauth_version' => '1.0',
        ];
        $base = self::baseString($method, $url, array_merge(self::flatten($query), $oauth));
        $key = rawurlencode($consumerSecret) . '&' . rawurlencode($tokenSecret);
        $oauth['oauth_signature'] = base64_encode(hash_hmac('sha256', $base, $key, true));

        $parts = [];
        foreach ($oauth as $k => $v) {
            $parts[] = rawurlencode($k) . '="' . rawurlencode($v) . '"';
        }

        return 'OAuth ' . implode(', ', $parts);
    }

    public static function baseString(string $method, string $url, array $params): string
    {
        $parts = parse_url($url);
        $base = strtolower($parts['scheme'] ?? 'https') . '://' . strtolower($parts['host'] ?? '')
            . (isset($parts['port']) ? ':' . $parts['port'] : '') . ($parts['path'] ?? '');
        $encoded = [];
        foreach ($params as $k => $v) {
            $encoded[rawurlencode((string) $k)] = rawurlencode((string) $v);
        }
        ksort($encoded, SORT_STRING);
        $pairs = [];
        foreach ($encoded as $k => $v) {
            $pairs[] = $k . '=' . $v;
        }

        return strtoupper($method) . '&' . rawurlencode($base) . '&' . rawurlencode(implode('&', $pairs));
    }

    public static function flatten(array $query, string $prefix = ''): array
    {
        $flat = [];
        foreach ($query as $k => $v) {
            $key = $prefix === '' ? (string) $k : $prefix . '[' . $k . ']';
            if (is_array($v)) {
                $flat += self::flatten($v, $key);
            } elseif ($v !== null) {
                $flat[$key] = is_bool($v) ? ($v ? '1' : '0') : (string) $v;
            }
        }

        return $flat;
    }

    public static function queryString(array $query): string
    {
        $pairs = [];
        foreach (self::flatten($query) as $k => $v) {
            $pairs[] = rawurlencode($k) . '=' . rawurlencode($v);
        }

        return implode('&', $pairs);
    }
}
