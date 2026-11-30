<?php

namespace App\Support\Media\Import;

use App\Support\Media\MediaRules;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Fetches one public picture address for the server. The host is looked up once, every
 * answer must be a public address, and curl is pinned to the first one, so a second
 * lookup that answers with an inside address (a DNS rebind) is never made. Only the
 * body is read: the response's headers, Content-Type included, decide nothing.
 */
class PinnedFetcher
{
    public const REFUSED = 'That address cannot be imported.';

    public const REDIRECTED = 'That address sends the picture from somewhere else. Import that address instead.';

    public const FAILED = 'That address could not be fetched.';

    public const TOO_LARGE = 'That address returned more than 5 MB.';

    protected const CONNECT_TIMEOUT = 5;

    protected const TIMEOUT = 10;

    /**
     * Ranges that FILTER_FLAG_GLOBAL_RANGE lets through but no server should fetch from:
     * shared address space, multicast, the 6to4 relay anycast, local-use NAT64 (which
     * carries an inside IPv4 address in a place the carrier check cannot read), the old
     * site-local range, the newer IPv6 documentation range and segment routing.
     */
    protected const ALSO_REFUSED = [
        '100.64.0.0/10', '224.0.0.0/4', '192.88.99.0/24',
        'ff00::/8', '64:ff9b:1::/48', 'fec0::/10', '3fff::/20', '5f00::/16',
    ];

    /** IPv6 prefixes that carry an IPv4 address in their last 32 bits: mapped, translated, compatible and NAT64. */
    protected const IPV4_CARRIERS = [
        "\0\0\0\0\0\0\0\0\0\0\xff\xff",
        "\0\0\0\0\0\0\0\0\xff\xff\0\0",
        "\0\0\0\0\0\0\0\0\0\0\0\0",
        "\0\x64\xff\x9b\0\0\0\0\0\0\0\0",
    ];

    /** The body so far, never more than one byte past the cap. */
    protected string $received = '';

    /**
     * @return string the body, at most MediaRules::MAX_BYTES long
     *
     * @throws ValidationException keyed url
     */
    public function fetch(string $url): string
    {
        // Pinning the connection to the checked address needs curl; without it the fetch
        // would go unpinned, so it refuses instead.
        if (! function_exists('curl_init')) {
            throw new RuntimeException('The media import needs the curl extension.');
        }
        $this->received = '';

        [$target, $host, $port] = $this->parse($url);

        $addresses = $this->resolve($host);
        if ($addresses === []) {
            $this->refuse(static::REFUSED);
        }
        foreach ($addresses as $address) {
            if (! $this->isPublic($address)) {
                $this->refuse(static::REFUSED);
            }
        }

        $status = $this->transfer($target, $host, $port, $addresses[0]);

        try {
            if ($status >= 300 && $status < 400) {
                $this->refuse(static::REDIRECTED);
            }
            if ($status !== 200) {
                $this->refuse(static::FAILED);
            }
            if (strlen($this->received) > MediaRules::MAX_BYTES) {
                $this->refuse(static::TOO_LARGE);
            }

            return $this->received;
        } finally {
            $this->received = '';
        }
    }

    /**
     * Checks the address and rebuilds it from the checked parts, so curl is handed only
     * what was checked and can never read the address differently from PHP.
     *
     * @return array{string, string, int} [address to request, host, port]
     *
     * @throws ValidationException
     */
    protected function parse(string $url): array
    {
        if (preg_match('/[\x00-\x20\x7f\\\\]/', $url) || ($parts = parse_url($url)) === false) {
            $this->refuse(static::REFUSED);
        }

        $scheme = strtolower($parts['scheme'] ?? '');
        if (! in_array($scheme, ['http', 'https'], true) || isset($parts['user']) || isset($parts['pass'])) {
            $this->refuse(static::REFUSED);
        }

        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        if ($port !== 80 && $port !== 443) {
            $this->refuse(static::REFUSED);
        }

        $host = strtolower($parts['host'] ?? '');
        if (! $this->isPlainHost($host)) {
            $this->refuse(static::REFUSED);
        }

        $encode = fn (string $value): string => (string) preg_replace_callback(
            '/[^A-Za-z0-9\-._~!$&\'()*+,;=:@\/%?]/',
            fn (array $byte): string => rawurlencode($byte[0]),
            $value,
        );
        $target = $scheme.'://'.$host
            .(isset($parts['port']) ? ':'.$port : '')
            .$encode(($parts['path'] ?? '') === '' ? '/' : $parts['path'])
            .(isset($parts['query']) ? '?'.$encode($parts['query']) : '');

        return [$target, $host, $port];
    }

    /**
     * A bracketed IPv6 literal, a canonical dotted IPv4 literal, or a plain ASCII name.
     * Anything curl might read another way is refused: a trailing dot, a name outside
     * ASCII, an escape, an IPv6 zone, and the short, decimal, octal and hex IPv4 forms
     * such as 2130706433 and 0x7f.1, which reach loopback without looking like it.
     */
    protected function isPlainHost(string $host): bool
    {
        if (str_starts_with($host, '[')) {
            return str_ends_with($host, ']') && filter_var(substr($host, 1, -1), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
        }

        $label = '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?';
        if (strlen($host) > 253 || ! preg_match("/^{$label}(?:\.{$label})*$/", $host)) {
            return false;
        }

        $last = substr($host, (int) strrpos('.'.$host, '.'));
        if (preg_match('/^(?:0x[0-9a-f]*|[0-9]+)$/', $last)) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
        }

        return true;
    }

    /**
     * Every address the host answers with, looked up once. A literal is its own answer.
     * PHP's lookup takes no timeout of its own: a slow name server is bounded only by the
     * host resolver's settings (the timeout and attempts options in resolv.conf), with
     * the sign-in and the import rate limit bounding how often it can be asked.
     *
     * @return list<string>
     */
    protected function resolve(string $host): array
    {
        $literal = trim($host, '[]');
        if (filter_var($literal, FILTER_VALIDATE_IP) !== false) {
            return [$literal];
        }

        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        $addresses = [];
        foreach (is_array($records) ? $records : [] as $record) {
            $address = $record['ip'] ?? $record['ipv6'] ?? null;
            if (is_string($address) && $address !== '') {
                $addresses[] = $address;
            }
        }

        return $addresses;
    }

    /** Whether the address, or the IPv4 address an IPv6 one carries, is on the public internet. */
    protected function isPublic(string $address): bool
    {
        $binary = @inet_pton($address);
        if ($binary === false) {
            return false;
        }
        if (strlen($binary) === 16 && in_array(substr($binary, 0, 12), static::IPV4_CARRIERS, true)) {
            $binary = substr($binary, 12);
        }

        $address = (string) inet_ntop($binary);
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) === false) {
            return false;
        }
        foreach (static::ALSO_REFUSED as $range) {
            if ($this->inRange($binary, $range)) {
                return false;
            }
        }

        return true;
    }

    protected function inRange(string $binary, string $range): bool
    {
        [$network, $bits] = explode('/', $range);
        $network = (string) inet_pton($network);
        if (strlen($network) !== strlen($binary)) {
            return false;
        }

        $whole = intdiv((int) $bits, 8);
        $rest = (int) $bits % 8;
        if (substr($binary, 0, $whole) !== substr($network, 0, $whole)) {
            return false;
        }
        $mask = (0xFF << (8 - $rest)) & 0xFF;

        return $rest === 0 || (ord($binary[$whole]) & $mask) === (ord($network[$whole]) & $mask);
    }

    /**
     * Requests the address over a connection pinned to the checked IP and returns the
     * status, or 0 when the transfer failed or reached another address.
     */
    protected function transfer(string $url, string $host, int $port, string $ip): int
    {
        $handle = curl_init();
        curl_setopt_array($handle, $this->options($url, $host, $port, $ip));
        $done = curl_exec($handle);

        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $reached = (string) curl_getinfo($handle, CURLINFO_PRIMARY_IP);
        if ($reached !== '' && @inet_pton($reached) !== @inet_pton($ip)) {
            return 0;
        }

        // A stream stopped at the cap fails in curl but is answered as too large.
        if ($done === false && strlen($this->received) <= MediaRules::MAX_BYTES) {
            return 0;
        }

        return $status;
    }

    /** @return array<int, mixed> */
    protected function options(string $url, string $host, int $port, string $ip): array
    {
        $pinned = str_contains($ip, ':') ? '['.$ip.']' : $ip;

        return [
            CURLOPT_URL => $url,
            CURLOPT_RESOLVE => ["{$host}:{$port}:{$pinned}"],
            // A proxy would look the host up again by itself, which undoes the pin.
            CURLOPT_PROXY => '',
            CURLOPT_FOLLOWLOCATION => false,
            // Redirects are never followed; these hold even if that were ever turned on.
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => static::CONNECT_TIMEOUT,
            CURLOPT_TIMEOUT => static::TIMEOUT,
            // A short write makes curl stop reading.
            CURLOPT_WRITEFUNCTION => fn ($handle, string $chunk): int => $this->receive($chunk) ? strlen($chunk) : 0,
        ];
    }

    /** Keeps the chunk, and answers false once the body is past the cap. */
    protected function receive(string $chunk): bool
    {
        $room = MediaRules::MAX_BYTES + 1 - strlen($this->received);
        if ($room > 0) {
            $this->received .= substr($chunk, 0, $room);
        }

        return strlen($this->received) <= MediaRules::MAX_BYTES;
    }

    /** @throws ValidationException */
    protected function refuse(string $message): never
    {
        throw ValidationException::withMessages(['url' => $message]);
    }
}
