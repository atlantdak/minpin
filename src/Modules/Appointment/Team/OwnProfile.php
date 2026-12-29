<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Team;

use MinPin\WordPress\Accounts\AccountLinks;
use MinPin\WordPress\Accounts\AccountMail;
use MinPin\WordPress\Accounts\SiteAccounts;
use MinPin\WordPress\Rest\AuditPipelineStage;
use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;

/** The account of the signed-in user, changed by themselves. Every method works with that user only. */
final class OwnProfile
{
    public const PASSWORD_MIN = 8;

    public function __construct(
        private readonly SiteUsers $users,
        private readonly SiteAccounts $accounts,
        private readonly AccountLinks $links,
        private readonly AccountMail $mail,
        private readonly AccountLimits $limits,
        private readonly AuditPipelineStage $audit,
    ) {
    }

    /** @return array<string, mixed>|WP_Error */
    public function get(): array|WP_Error
    {
        $user = $this->user();
        if ($user instanceof WP_Error) {
            return $user;
        }

        return [
            'name'           => $user->name,
            'login'          => $this->accounts->loginOf($user->id),
            'email'          => $user->email,
            'new_email'      => $this->accounts->newEmail($user->id)['newemail'] ?? null,
            'roles'          => array_map($this->users->roleName(...), $user->roles),
            'other_sessions' => $this->accounts->otherSessions($user->id),
        ];
    }

    /** @return array<string, mixed>|WP_Error */
    public function rename(string $name): array|WP_Error
    {
        $user = $this->user();
        $name = AccountFields::name($name);
        if ($user instanceof WP_Error || $name instanceof WP_Error) {
            return $user instanceof WP_Error ? $user : $name;
        }
        if ($name !== $user->name) {
            if ($this->accounts->save($user->id, $name, null) !== null) {
                return self::notSaved();
            }
            $this->record('updated', ['name' => $user->name], ['name' => $name]);
        }

        return $this->get();
    }

    /**
     * The address changes once its owner opens the link, as in WordPress. An address in use gets another
     * email and the same answer here: the panel does not tell whose addresses have an account.
     *
     * @return array<string, mixed>|WP_Error
     */
    public function requestEmail(string $email): array|WP_Error
    {
        $user  = $this->user();
        $email = AccountFields::email($email);
        if ($user instanceof WP_Error || $email instanceof WP_Error) {
            return $user instanceof WP_Error ? $user : $email;
        }
        if (strcasecmp($email, $user->email) === 0) {
            return AccountFields::invalid('email', __('This is already your address.', 'minpin'));
        }
        $limited = $this->limits->email($user->id, $email);
        if ($limited !== null) {
            return $limited;
        }
        $key  = $this->accounts->rememberNewEmail($user->id, $email);
        $sent = $this->accounts->idOf($email) === null
            ? $this->mail->confirmEmail($user->id, $email, $user->name, $this->links->confirmEmail($key))
            : $this->mail->emailInUse($email);
        if (!$sent) {
            $this->accounts->forgetNewEmail($user->id);

            return TeamAccounts::notMailed();
        }
        $this->record('email_change_requested');

        return $this->get();
    }

    /** @return array<string, mixed>|WP_Error */
    public function cancelEmail(): array|WP_Error
    {
        $this->accounts->forgetNewEmail($this->users->currentId());

        return $this->get();
    }

    /** @return array<string, mixed>|WP_Error */
    public function confirmEmail(string $key): array|WP_Error
    {
        $user = $this->user();
        if ($user instanceof WP_Error) {
            return $user;
        }
        $new = $this->accounts->newEmail($user->id);
        if (
            $new === null
            || !hash_equals($new['hash'], $key)
            || !in_array($this->accounts->idOf($new['newemail']), [null, $user->id], true)
            || $this->accounts->save($user->id, null, $new['newemail']) !== null
        ) {
            return ErrorFactory::custom('minpin_email_link_invalid', __('This link no longer works. Enter the new email again.', 'minpin'), 409);
        }
        $this->record('updated', ['email' => $user->email], ['email' => $new['newemail']]);

        return $this->get();
    }

    /** @return array<string, mixed>|WP_Error */
    public function changePassword(string $current, string $new): array|WP_Error
    {
        $user = $this->user();
        if ($user instanceof WP_Error) {
            return $user;
        }
        // WordPress's own forms cut the spaces around a password and refuse the backslash.
        $new = trim($new);
        if (mb_strlen($new) < self::PASSWORD_MIN || str_contains($new, '\\')) {
            return AccountFields::invalid('new_password', __('Use at least 8 characters and no backslash.', 'minpin'));
        }
        $limited = $this->limits->password($user->id);
        if ($limited !== null) {
            return $limited;
        }
        if (!$this->accounts->isPassword($user->id, $current)) {
            return ErrorFactory::custom('minpin_wrong_password', __('The current password is wrong.', 'minpin'), 403, ['field' => 'current_password']);
        }
        if ($this->accounts->changeOwnPassword($user->id, $new) !== null) {
            return self::notSaved();
        }
        $this->record('password_changed');

        return $this->get();
    }

    /** @return array<string, mixed>|WP_Error */
    public function endOtherSessions(): array|WP_Error
    {
        $this->accounts->endOtherSessions();
        $this->record('sessions_ended');

        return $this->get();
    }

    private function user(): TeamUser|WP_Error
    {
        return $this->users->find($this->users->currentId()) ?? ErrorFactory::custom('minpin_team_user_not_found', __('User not found.', 'minpin'), 404);
    }

    /**
     * @param array<string, string> $before
     * @param array<string, string> $after
     */
    private function record(string $action, array $before = [], array $after = []): void
    {
        $this->audit->record('user', $this->users->currentId(), $action, before: $before, after: $after);
    }

    private static function notSaved(): WP_Error
    {
        return ErrorFactory::custom('minpin_account_not_saved', __('WordPress did not save the account. Try again.', 'minpin'), 500);
    }
}
