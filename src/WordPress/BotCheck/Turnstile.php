<?php

declare(strict_types=1);

namespace MinPin\WordPress\BotCheck;

use MinPin\Core\Contracts\BotCheck;
use MinPin\Core\Log;
use MinPin\Core\Security\StoredSecret;

/** Cloudflare Turnstile. Off until both keys are saved. */
final class Turnstile implements BotCheck
{
    public const SITE_KEY = 'minpin_turnstile_site_key';
    public const SECRET   = 'minpin_turnstile_secret_key';
    /** Why the last check could not be made; shown in the settings. */
    public const PROBLEM  = 'minpin_turnstile_problem';

    // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- The service itself, off until its keys are entered (readme.txt).
    private const VERIFY    = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
    private const MAX_TOKEN = 2048;

    private readonly \Closure $post;

    /** @param (\Closure(string, array<string, mixed>): mixed)|null $post wp_remote_post() by default */
    public function __construct(
        private readonly string $siteKey,
        #[\SensitiveParameter] private readonly string $secret,
        ?\Closure $post = null,
    ) {
        $this->post = $post ?? static fn (string $url, array $request): mixed => \wp_remote_post($url, $request);
    }

    public static function fromOptions(): ?self
    {
        $siteKey = trim((string) get_option(self::SITE_KEY, ''));
        $secret  = trim(StoredSecret::decrypt((string) get_option(self::SECRET, '')));

        return $siteKey !== '' && $secret !== '' ? new self($siteKey, $secret) : null;
    }

    public function id(): string
    {
        return 'turnstile';
    }

    public function scriptUrl(): string
    {
        // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- The service itself, off until its keys are entered (readme.txt).
        return 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
    }

    public function formData(): array
    {
        return ['site_key' => $this->siteKey];
    }

    public function passes(#[\SensitiveParameter] string $token, string $ip, string $attempt): bool
    {
        if ($token === '' || strlen($token) > self::MAX_TOKEN) {
            return false;
        }
        $answer = ($this->post)(self::VERIFY, [
            'timeout'     => 5,
            'redirection' => 0,
            'body'        => array_filter([
                'secret'          => $this->secret,
                'response'        => $token,
                'remoteip'        => $ip,
                'idempotency_key' => self::uuid($attempt . $token),
            ]),
        ]);
        $status = (int) wp_remote_retrieve_response_code($answer);
        $body   = json_decode((string) wp_remote_retrieve_body($answer), true);
        $errors = is_array($body['error-codes'] ?? null) ? $body['error-codes'] : [];
        if ($status >= 500 || !is_bool($body['success'] ?? null) || in_array('internal-error', $errors, true)) {
            return $this->letThrough('unavailable');
        }
        if (array_intersect($errors, ['missing-input-secret', 'invalid-input-secret']) !== []) {
            return $this->letThrough('secret');
        }
        if ($body['success'] && get_transient(self::PROBLEM) !== false) {
            delete_transient(self::PROBLEM);
        }

        return $body['success'];
    }

    private function letThrough(string $problem): bool
    {
        Log::error('MinPin: a booking was accepted without the Turnstile check: ' . $problem . '.');
        set_transient(self::PROBLEM, $problem, DAY_IN_SECONDS);

        return true;
    }

    private static function uuid(string $of): string
    {
        $hex    = substr(hash('sha256', $of), 0, 32);
        $hex[12] = '4';
        $hex[16] = '8';

        return implode('-', [substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20)]);
    }
}
