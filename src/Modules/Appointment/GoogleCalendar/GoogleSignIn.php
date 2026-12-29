<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\GoogleCalendar;

/**
 * OAuth with the owner's own client. https://developers.google.com/identity/protocols/oauth2/web-server
 *
 * Nothing is stored between leaving for Google and coming back: the state is signed for the session of
 * the person, and the PKCE verifier is made from it with a key only this server has.
 */
final class GoogleSignIn
{
    /** A calendar of MinPin's own, and nothing of the person's other calendars. */
    public const CALENDAR_SCOPE = 'https://www.googleapis.com/auth/calendar.app.created';
    /** When the person is busy, without what they do. */
    public const BUSY_SCOPE     = 'https://www.googleapis.com/auth/calendar.freebusy';

    /** The action of admin-post.php Google sends the person back to. */
    public const ACTION = 'minpin_google_calendar';

    private const SIGN_IN_URL = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN_URL   = 'https://oauth2.googleapis.com/token';
    private const REVOKE_URL  = 'https://oauth2.googleapis.com/revoke';

    /** Seconds a person may spend on Google's pages. */
    private const STATE_LIFE = 900;

    public static function redirectUrl(): string
    {
        return admin_url('admin-post.php?action=' . self::ACTION);
    }

    public function url(int $employeeId, bool $readBusy, string $email = ''): string
    {
        $keys = GoogleClient::keys() ?? throw new GoogleError('no_keys');
        $back = (array) wp_parse_url(self::redirectUrl());
        if (($back['scheme'] ?? '') !== 'https' && !in_array($back['host'] ?? '', ['localhost', '127.0.0.1'], true)) {
            throw new GoogleError('https');
        }
        $payload = self::base64url((string) wp_json_encode([
            'employee' => $employeeId,
            'busy'     => $readBusy,
            'until'    => time() + self::STATE_LIFE,
            'random'   => bin2hex(random_bytes(16)),
        ]));
        $state = $payload . '.' . self::base64url(self::sign('state', $payload));

        return self::SIGN_IN_URL . '?' . http_build_query([
            'client_id'             => $keys['client'],
            'redirect_uri'          => self::redirectUrl(),
            'response_type'         => 'code',
            'scope'                 => implode(' ', ['openid', 'email', self::CALENDAR_SCOPE, ...($readBusy ? [self::BUSY_SCOPE] : [])]),
            'access_type'           => 'offline',
            // Without a new consent Google gives no refresh token the second time.
            'prompt'                => $email === '' ? 'select_account consent' : 'consent',
            'state'                 => $state,
            'code_challenge'        => self::base64url(hash('sha256', self::verifier($state), true)),
            'code_challenge_method' => 'S256',
        ] + ($email === '' ? [] : ['login_hint' => $email]));
    }

    /** @return array{employee: int, busy: bool}|null null: not started by this person here, or too long ago */
    public function readState(string $state): ?array
    {
        [$payload, $signature] = explode('.', $state . '.');
        if (!hash_equals(self::base64url(self::sign('state', $payload)), $signature)) {
            return null;
        }
        $data = json_decode((string) base64_decode(strtr($payload, '-_', '+/')), true);

        return is_array($data) && $data['until'] >= time() ? ['employee' => (int) $data['employee'], 'busy' => (bool) $data['busy']] : null;
    }

    /** @return array{refresh: string, client: string, person: string, email: string, scopes: list<string>} */
    public function exchange(#[\SensitiveParameter] string $code, string $state): array
    {
        $data    = $this->ask([
            'grant_type'    => 'authorization_code',
            'code'          => $code,
            'redirect_uri'  => self::redirectUrl(),
            'code_verifier' => self::verifier($state),
        ]);
        $refresh = $data['refresh_token'] ?? null;
        if (!is_string($refresh) || $refresh === '') {
            throw new GoogleError('unavailable', true);
        }
        $scopes = explode(' ', (string) ($data['scope'] ?? ''));
        // The person can take a right out on Google's page.
        if (!in_array(self::CALENDAR_SCOPE, $scopes, true)) {
            throw new GoogleError('scopes');
        }
        // Straight from Google over https, so the signature of the ID token needs no check.
        $claims = json_decode((string) base64_decode(strtr(explode('.', (string) ($data['id_token'] ?? '') . '.')[1], '-_', '+/')), true);

        return [
            'refresh' => $refresh,
            'client'  => (string) (GoogleClient::keys()['client'] ?? ''),
            'person'  => (string) ($claims['sub'] ?? ''),
            'email'   => (string) ($claims['email'] ?? ''),
            'scopes'  => $scopes,
        ];
    }

    /** @return array{token: string, seconds: int} */
    public function refresh(#[\SensitiveParameter] string $refresh, int $timeout): array
    {
        $data  = $this->ask(['grant_type' => 'refresh_token', 'refresh_token' => $refresh], $timeout);
        $token = $data['access_token'] ?? null;
        if (!is_string($token) || $token === '') {
            throw new GoogleError('unavailable', true);
        }

        return ['token' => $token, 'seconds' => (int) ($data['expires_in'] ?? 0)];
    }

    /** @return bool false: Google did not confirm it */
    public function revoke(#[\SensitiveParameter] string $refresh): bool
    {
        try {
            $response = GoogleHttp::send('POST', self::REVOKE_URL, ['body' => ['token' => $refresh]]);
        } catch (GoogleError) {
            return false;
        }

        return $response['status'] === 200 || ($response['data']['error'] ?? '') === 'invalid_token';
    }

    /**
     * @param array<string, string> $body
     * @return array<string, mixed>
     */
    private function ask(#[\SensitiveParameter] array $body, int $timeout = 10): array
    {
        $keys     = GoogleClient::keys() ?? throw new GoogleError('no_keys');
        $response = GoogleHttp::send('POST', self::TOKEN_URL, [
            'body' => $body + ['client_id' => $keys['client'], 'client_secret' => $keys['secret']],
        ], $timeout);
        if ($response['status'] === 200) {
            return $response['data'];
        }

        throw new GoogleError(match ($response['data']['error'] ?? null) {
            // For a code: it is used or too old.
            'invalid_grant'         => $body['grant_type'] === 'refresh_token' ? 'revoked' : 'state',
            'admin_policy_enforced' => 'revoked',
            default                 => 'keys',
        });
    }

    private static function verifier(string $state): string
    {
        return self::base64url(self::sign('verifier', $state));
    }

    private static function sign(string $purpose, string $text): string
    {
        return hash_hmac('sha256', implode('|', [$purpose, get_current_user_id(), wp_get_session_token(), $text]), wp_salt('nonce'), true);
    }

    private static function base64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
