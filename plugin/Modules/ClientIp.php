<?php

namespace GeminiLabs\SiteReviews\Modules;

use GeminiLabs\SiteReviews\Arguments;
use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Helpers\Str;
use GeminiLabs\Vectorface\Whip\IpRange\IpWhitelist;
use GeminiLabs\Vectorface\Whip\Whip;

/**
 * The IP address of the visitor who sent the request.
 */
class ClientIp
{
    public function address(): string
    {
        $trustedProxies = $this->trustedProxies();
        $whip = new Whip(Whip::REMOTE_ADDR | Whip::CUSTOM_HEADERS, [
            Whip::CUSTOM_HEADERS => $trustedProxies,
        ], $this->server($trustedProxies));
        $proxyHeader = $this->proxyHeader();
        if (!empty($proxyHeader)) {
            $whip->addCustomHeader($proxyHeader);
        }
        glsr()->action('whip', $whip);
        // Whip throws when the address is missing
        if ($this->hasPeer() && false !== ($clientAddress = $whip->getValidIpAddress())) {
            return (string) $clientAddress;
        }
        glsr_log()->error('Unable to detect IP address, please see the FAQ page for a possible solution.');
        return 'unknown';
    }

    public function hasTrustedProxies(): bool
    {
        $trustedProxies = $this->trustedProxies();
        return !empty($trustedProxies[Whip::IPV4]) || !empty($trustedProxies[Whip::IPV6]);
    }

    /**
     * If the Trusted Proxies list was saved by version 8.3.4 or earlier.
     */
    public function hasUnverifiedProxies(): bool
    {
        $setting = $this->setting();
        if (empty($this->lines($setting->sanitize('trusted_proxies', 'text-raw')))) {
            return false;
        }
        return empty($setting->sanitize('version', 'version'));
    }

    /**
     * @return array<string, string> the proxy headers the tool lists, as name => label
     */
    public function headers(): array
    {
        return [
            'cf-connecting-ip' => 'CF-Connecting-IP',
            'client-ip' => 'Client-IP',
            'forwarded' => 'Forwarded',
            'forwarded-for' => 'Forwarded-For',
            'incap-client-ip' => 'Incap-Client-IP',
            'x-cluster-client-ip' => 'X-Cluster-Client-IP',
            'x-forwarded' => 'X-Forwarded',
            'x-forwarded-for' => 'X-Forwarded-For',
            'x-real-ip' => 'X-Real-IP',
        ];
    }

    /**
     * If the request has the selected proxy header.
     */
    public function isProxyHeaderSent(): bool
    {
        $value = $_SERVER[$this->serverKey()] ?? ''; // Whip reads $_SERVER
        return is_string($value) && '' !== trim($value);
    }

    public function isTrustedProxy(string $address): bool
    {
        if (false === filter_var($address, \FILTER_VALIDATE_IP)) {
            return false;
        }
        return (new IpWhitelist($this->trustedProxies()))->isIpWhitelisted($address);
    }

    /**
     * @return string[] the lines of a Trusted Proxies list that are not blank
     */
    public function lines(string $text): array
    {
        $lines = array_map('trim', (array) preg_split('/\R/', $text));
        return array_values(array_filter($lines, 'strlen'));
    }

    /**
     * The name of a header from its $_SERVER key: "HTTP_X_REAL_IP" is "x-real-ip".
     */
    public function normalizeHeader(string $header): string
    {
        $header = Str::removePrefix(strtolower(trim($header)), 'http_');
        return glsr(Sanitizer::class)->sanitizeId(str_replace('_', '-', $header));
    }

    /**
     * The IP address that connected to the web server or an empty string.
     */
    public function peer(): string
    {
        $address = $_SERVER['REMOTE_ADDR'] ?? ''; // Whip reads $_SERVER
        return false !== filter_var($address, \FILTER_VALIDATE_IP) ? $address : '';
    }

    public function proxyHeader(): string
    {
        return $this->setting()->sanitize('proxy_http_header', 'id');
    }

    /**
     * @return string[] the valid lines of a Trusted Proxies list
     */
    public function ranges(string $text): array
    {
        return array_values(array_filter($this->lines($text), [$this, 'isRange']));
    }

    protected function entryAddress(string $entry): string
    {
        $entry = trim($entry);
        // the "for" parameter of a Forwarded entry
        if (1 === preg_match('/(?:^|;)\s*for\s*=\s*"?([^";]*)/i', $entry, $matches)) {
            $entry = trim($matches[1]);
        }
        // an address in brackets like [2001:db8::7]:4711
        if (1 === preg_match('/^\[([^\]]*)\](?::\d+)?$/', $entry, $matches)) {
            return $matches[1];
        }
        // an IPv4 address with a port
        if (1 === preg_match('/^(\d{1,3}(?:\.\d{1,3}){3}):\d+$/', $entry, $matches)) {
            return $matches[1];
        }
        return $entry;
    }

    /**
     * @param string[] $ranges
     *
     * @return array{ipv4: string[], ipv6: string[]}
     */
    protected function groupRanges(array $ranges): array
    {
        $ipv4 = array_filter($ranges, function (string $range): bool {
            [$ip] = explode('/', $range);
            return false !== filter_var($ip, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV4);
        });
        return [
            Whip::IPV4 => array_values($ipv4),
            Whip::IPV6 => array_values(array_diff($ranges, $ipv4)),
        ];
    }

    /**
     * If an IP address connected to the web server (false in WP-CLI).
     */
    protected function hasPeer(): bool
    {
        return '' !== $this->peer();
    }

    /**
     * If a range is an IP address or a CIDR range with a valid mask.
     */
    protected function isRange(string $range): bool
    {
        [$ip, $mask] = array_pad(explode('/', $range, 2), 2, null);
        if (false !== filter_var($ip, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV4)) {
            $bits = 32;
        } elseif (false !== filter_var($ip, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV6)) {
            $bits = 128;
        } else {
            return false;
        }
        if (is_null($mask)) {
            return true;
        }
        return ctype_digit($mask) && (int) $mask <= $bits;
    }

    /**
     * A copy of $_SERVER with only the visitor's address in the proxy header.
     *
     * @param array{ipv4: string[], ipv6: string[]} $trustedProxies
     */
    protected function server(array $trustedProxies): array
    {
        $server = $_SERVER; // Whip reads $_SERVER
        $key = $this->serverKey();
        if (!is_string($server[$key] ?? null) || !$this->hasPeer()) {
            return $server;
        }
        $proxies = new IpWhitelist($trustedProxies);
        if ($proxies->isIpWhitelisted($server['REMOTE_ADDR'])) {
            // WordPress adds slashes to $_SERVER
            $server[$key] = $this->visitorAddress(wp_unslash($server[$key]), $proxies);
        }
        return $server;
    }

    /**
     * The $_SERVER key of the selected proxy header: "x-real-ip" is "HTTP_X_REAL_IP".
     */
    protected function serverKey(): string
    {
        return 'HTTP_'.strtoupper(str_replace('-', '_', $this->proxyHeader()));
    }

    protected function setting(): Arguments
    {
        return glsr()->args(get_option(glsr()->prefix.'ip_proxy'));
    }

    /**
     * The proxy servers that an HTTP header can be read from.
     *
     * @return array{ipv4: string[], ipv6: string[]}
     */
    protected function trustedProxies(): array
    {
        $ranges = $this->ranges($this->setting()->sanitize('trusted_proxies', 'text-raw'));
        $whitelist = glsr()->filterArray('whip/whitelist', [
            Whip::CUSTOM_HEADERS => $this->groupRanges($ranges),
        ]);
        $filtered = Arr::consolidate($whitelist[Whip::CUSTOM_HEADERS] ?? []);
        $ranges = array_merge(
            Arr::consolidate($filtered[Whip::IPV4] ?? []),
            Arr::consolidate($filtered[Whip::IPV6] ?? [])
        );
        $ranges = array_map('trim', array_filter($ranges, 'is_string'));
        return $this->groupRanges(array_filter($ranges, [$this, 'isRange']));
    }

    /**
     * The address of the visitor in the header.
     */
    protected function visitorAddress(string $header, IpWhitelist $proxies): string
    {
        $entries = array_map([$this, 'entryAddress'], explode(',', $header));
        $entries = array_values(array_filter($entries, 'strlen'));
        foreach (array_reverse($entries) as $entry) {
            if (false === filter_var($entry, \FILTER_VALIDATE_IP) || !$proxies->isIpWhitelisted($entry)) {
                return $entry;
            }
        }
        return $entries[0] ?? '';
    }
}
