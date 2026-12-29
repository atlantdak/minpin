<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Team;

use MinPin\WordPress\Accounts\AccountLinks;
use MinPin\WordPress\Accounts\AccountMail;
use MinPin\WordPress\Accounts\SiteAccounts;
use MinPin\WordPress\Rest\AuditPipelineStage;
use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;

/** The accounts of other people: inviting, name and email, the link to choose a password, sessions. */
final class TeamAccounts
{
    public function __construct(
        private readonly SiteUsers $users,
        private readonly SiteAccounts $accounts,
        private readonly TeamRights $rights,
        private readonly TeamRoles $team,
        private readonly AccountLinks $links,
        private readonly AccountMail $mail,
        private readonly AccountLimits $limits,
        private readonly AuditPipelineStage $audit,
    ) {
    }

    /** Whoever invites learns whether an address has an account here, so they must be allowed to list the users. */
    public function canInvite(): bool
    {
        return $this->users->currentCan('create_users') && $this->users->currentCan('list_users') && $this->rights->assignable() !== [];
    }

    /** @return array<string, mixed>|WP_Error */
    public function get(int $userId): array|WP_Error
    {
        $user = $this->users->find($userId);

        return $user === null ? self::notFound() : $this->team->describe($user);
    }

    /**
     * On a network the person joins the site only after accepting, and the answer never says whether
     * the address had an account on another site.
     *
     * @return array{member: ?array<string, mixed>, mailed: bool}|WP_Error
     */
    public function invite(string $name, string $email, string $role): array|WP_Error
    {
        if (!$this->canInvite() || !in_array($role, $this->rights->assignable(), true)) {
            return self::refused(__('You can’t invite people with this role.', 'minpin'));
        }
        $name  = AccountFields::name($name);
        $email = AccountFields::email($email);
        foreach ([$name, $email] as $field) {
            if ($field instanceof WP_Error) {
                return $field;
            }
        }
        $known = $this->accounts->idOf($email);
        if ($known !== null && (!$this->accounts->isNetwork() || $this->users->find($known) !== null)) {
            return self::alreadyHere();
        }
        $limited = $this->limits->email($this->users->currentId(), $email);
        if ($limited !== null) {
            return $limited;
        }

        $id = $known ?? $this->accounts->create($email, $name, $role);
        if ($id instanceof WP_Error) {
            return in_array($id->get_error_code(), ['existing_user_email', 'existing_user_login'], true)
                ? self::alreadyHere()
                : self::notSaved();
        }
        $password = $this->links->password($id);
        $roleName = $this->users->roleName($role);
        $label    = TeamRoles::looksLikeEmail($name) ? [] : ['label' => $name];
        if ($this->accounts->isNetwork()) {
            $join = $this->links->join($this->accounts->inviteToSite($id, $email, $role));
            // No number: it would tell an old account from a new one.
            $this->audit->record('user', 0, 'invited', after: ['role' => $role], details: $label);

            return [
                'member' => null,
                'mailed' => $this->mail->networkInvitation($id, $email, $name, $roleName, $join, (string) $password),
            ];
        }
        $this->audit->record('user', $id, 'invited', after: ['role' => $role], details: $label);
        $member = $this->get($id);

        return $member instanceof WP_Error ? self::notSaved() : [
            'member' => $member,
            'mailed' => $password !== null && $this->mail->invitation($id, $email, $name, $roleName, $password),
        ];
    }

    /** @return array<string, mixed>|WP_Error */
    public function update(int $userId, ?string $name, ?string $email): array|WP_Error
    {
        $user = $this->changeable($userId);
        if ($user instanceof WP_Error) {
            return $user;
        }
        if ($email !== null && !$this->users->currentCan('list_users')) {
            return self::refused(__('You can’t change this user’s email.', 'minpin'));
        }
        $name  = $name === null ? null : AccountFields::name($name);
        $email = $email === null ? null : AccountFields::email($email);
        foreach ([$name, $email] as $field) {
            if ($field instanceof WP_Error) {
                return $field;
            }
        }
        $name  = $name === $user->name ? null : $name;
        $email = $email === $user->email ? null : $email;
        if ($name === null && $email === null) {
            return $this->team->describe($user);
        }
        if ($email !== null && !in_array($this->accounts->idOf($email), [null, $userId], true)) {
            return self::emailTaken();
        }
        $error = $this->accounts->save($userId, $name, $email);
        if ($error !== null) {
            return $error->get_error_code() === 'existing_user_email' ? self::emailTaken() : self::notSaved();
        }
        $this->audit->record(
            'user',
            $userId,
            'updated',
            before: ['name' => $user->name, 'email' => $user->email],
            after: ['name' => $name ?? $user->name, 'email' => $email ?? $user->email],
            details: self::label($user),
        );

        return $this->get($userId);
    }

    public function sendPasswordLink(int $userId): ?WP_Error
    {
        $user = $this->changeable($userId);
        if ($user instanceof WP_Error) {
            return $user;
        }
        $limited = $this->limits->email($this->users->currentId(), $user->email);
        if ($limited !== null) {
            return $limited;
        }
        $link = $this->links->password($userId);
        if ($link === null) {
            return ErrorFactory::custom('minpin_password_link_off', __('This site doesn’t allow changing passwords by email.', 'minpin'), 409);
        }
        if (!$this->mail->passwordLink($userId, $user->email, $user->name, $link)) {
            return self::notMailed();
        }
        $this->audit->record('user', $userId, 'password_link_sent', details: self::label($user));

        return null;
    }

    public function endSessions(int $userId): ?WP_Error
    {
        $user = $this->changeable($userId);
        if ($user instanceof WP_Error) {
            return $user;
        }
        $this->accounts->endSessions($userId);
        $this->audit->record('user', $userId, 'sessions_ended', details: self::label($user));

        return null;
    }

    public static function notMailed(): WP_Error
    {
        return ErrorFactory::custom('minpin_email_not_sent', __('The email could not be sent. Check the email settings of the site.', 'minpin'), 502);
    }

    private function changeable(int $userId): TeamUser|WP_Error
    {
        $user = $this->users->find($userId);
        if ($user === null) {
            return self::notFound();
        }

        return match ($this->rights->accountLock($user)) {
            null            => $user,
            'self'          => self::refused(__('Change your own account in your profile.', 'minpin')),
            'administrator' => self::refused(__('Administrators are changed on the WordPress Users screen.', 'minpin')),
            'network'       => self::refused(__('Only the network administrator can change this account.', 'minpin')),
            default         => self::refused(__('You can’t change this user’s account.', 'minpin')),
        };
    }

    /** @return array{label?: string} a name that is an email stays out of the log */
    private static function label(TeamUser $user): array
    {
        return TeamRoles::looksLikeEmail($user->name) ? [] : ['label' => $user->name];
    }

    private static function notFound(): WP_Error
    {
        return ErrorFactory::custom('minpin_team_user_not_found', __('User not found.', 'minpin'), 404);
    }

    private static function emailTaken(): WP_Error
    {
        return ErrorFactory::custom('minpin_account_email_taken', __('Another account already uses this email.', 'minpin'), 409, ['field' => 'email']);
    }

    private static function alreadyHere(): WP_Error
    {
        return ErrorFactory::custom('minpin_team_user_exists', __('This person already has an account on this site. Find them with “Give a role”.', 'minpin'), 409, ['field' => 'email']);
    }

    private static function notSaved(): WP_Error
    {
        return ErrorFactory::custom('minpin_account_not_saved', __('WordPress did not save the account. Try again.', 'minpin'), 500);
    }

    private static function refused(string $message): WP_Error
    {
        return ErrorFactory::custom('minpin_team_change_refused', $message, 403);
    }
}
