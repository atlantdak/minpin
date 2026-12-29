<?php

declare(strict_types=1);

namespace MinPin\Core\Security;

/**
 * The address of the visitor. A header is believed only as far as trusted proxies wrote it: each of
 * them adds the address it was called from to the END of X-Forwarded-For, and whatever stands before
 * the first address that is not trusted was sent by the visitor.
 */
class ClientIpResolver
{
    /**
     * https://www.cloudflare.com/ips/, checked 2026-12-25. Only a request from here may carry
     * CF-Connecting-IP: any other proxy passes on whatever the visitor put into it. When the list
     * gets old, X-Forwarded-For gives the same answer.
     */
    private const CLOUDFLARE = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
        '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
        '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
        '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    /**
     * @param array<string, mixed> $serverVars   Typically $_SERVER.
     * @param string[]             $trustedCidrs CIDR list from /settings/security.
     */
    public function resolve(array $serverVars, array $trustedCidrs): string
    {
        $remote = self::address((string) ($serverVars['REMOTE_ADDR'] ?? '')) ?? '';
        if ($remote === '' || !$this->inAnyCidr($remote, $trustedCidrs)) {
            return $remote;
        }

        if ($this->inAnyCidr($remote, self::CLOUDFLARE)) {
            $visitor = self::address((string) ($serverVars['HTTP_CF_CONNECTING_IP'] ?? ''));
            if ($visitor !== null) {
                return $visitor;
            }
        }

        foreach (array_reverse(explode(',', (string) ($serverVars['HTTP_X_FORWARDED_FOR'] ?? ''))) as $hop) {
            $candidate = self::address($hop);
            if ($candidate === null) {
                break; // no proxy writes this, so everything before it is not to be believed either
            }
            // A private address is one more proxy of the same network that nobody has listed.
            if (!$this->inAnyCidr($candidate, $trustedCidrs) && $this->isPublic($candidate)) {
                return $candidate;
            }
        }

        return $remote;
    }

    /**
     * What a limit counts by. One subscriber has a whole /64 of IPv6 addresses, so those count together.
     */
    public static function network(string $ip): string
    {
        $binary = @inet_pton($ip);

        return $binary !== false && strlen($binary) === 16
            ? inet_ntop(substr($binary, 0, 8) . str_repeat("\0", 8)) . '/64'
            : $ip;
    }

    /**
     * Whether everybody comes from this address: it belongs to a proxy the settings do not know. A
     * limit for a day or longer would then stop the customers one after another.
     */
    public static function isShared(string $ip): bool
    {
        $self = new self();

        return !$self->isPublic($ip) || $self->inAnyCidr($ip, self::CLOUDFLARE);
    }

    /** "203.0.113.5" also out of "203.0.113.5:4711", "[2001:db8::1]:443" and "::ffff:203.0.113.5". */
    private static function address(string $raw): ?string
    {
        $raw = trim($raw);
        if (preg_match('/^(?:\[([^\]]+)\](?::\d+)?|(\d+\.\d+\.\d+\.\d+):\d+)$/D', $raw, $m) === 1) {
            $raw = $m[1] !== '' ? $m[1] : $m[2];
        }
        if (preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/iD', $raw, $m) === 1) {
            $raw = $m[1];
        }

        return filter_var($raw, FILTER_VALIDATE_IP) === false ? null : $raw;
    }

    /** @param string[] $cidrs */
    private function inAnyCidr(string $ip, array $cidrs): bool
    {
        foreach ($cidrs as $cidr) {
            if ($this->inCidr($ip, $cidr)) {
                return true;
            }
        }
        return false;
    }

    private function inCidr(string $ip, string $cidr): bool
    {
        $parts = explode('/', $cidr, 2);
        if (count($parts) !== 2) {
            return false;
        }
        [$subnet, $prefixRaw] = $parts;
        $prefix = (int) $prefixRaw;

        $ipBin = @inet_pton($ip);
        $subnetBin = @inet_pton($subnet);
        if ($ipBin === false || $subnetBin === false || strlen($ipBin) !== strlen($subnetBin)) {
            return false;
        }

        $bytes = intdiv($prefix, 8);
        $bits = $prefix % 8;
        if (substr($ipBin, 0, $bytes) !== substr($subnetBin, 0, $bytes)) {
            return false;
        }
        if ($bits === 0) {
            return true;
        }
        $mask = chr((0xFF << (8 - $bits)) & 0xFF);
        return (($ipBin[$bytes] ?? "\0") & $mask) === ($subnetBin[$bytes] & $mask);
    }

    private function isPublic(string $ip): bool
    {
        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) !== false;
    }
}
