<?php

declare(strict_types=1);

namespace MinPin\Core\Security;

use Closure;

/**
 * The only source of trusted reverse-proxy CIDRs.
 *
 * Reads the list the admin Developer settings write (DeveloperSettingsHandler validates
 * every CIDR on write and names the option only through self::OPTION). Every place that determines the client IP passes cidrs() to
 * ClientIpResolver::resolve(). The option is read on every call, so a settings change
 * applies to the next resolution in the same request.
 */
final class TrustedProxies
{
    public const OPTION = 'minpin_settings_privacy_trusted_proxies';

    /** @var Closure(string, mixed): mixed */
    private Closure $optionReader;

    /** @param ?Closure(string, mixed): mixed $optionReader null → get_option */
    public function __construct(?Closure $optionReader = null)
    {
        $this->optionReader = $optionReader ?? static fn (string $key, mixed $default): mixed
            => function_exists('get_option') ? get_option($key, $default) : $default;
    }

    /** @return string[] CIDR strings; non-array option or non-string items ignored */
    public function cidrs(): array
    {
        $raw = ($this->optionReader)(self::OPTION, []);
        if (!is_array($raw)) {
            return [];
        }

        $cidrs = [];
        foreach ($raw as $item) {
            if (!is_string($item)) {
                continue;
            }
            $item = trim($item);
            if ($item !== '') {
                $cidrs[] = $item;
            }
        }

        return $cidrs;
    }
}
