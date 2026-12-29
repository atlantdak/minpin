<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Employees;

use MinPin\Modules\Appointment\Repositories\EmployeeRepository;
use MinPin\Modules\Appointment\Team\SiteUsers;
use MinPin\Modules\Appointment\Team\TeamRoles;
use MinPin\Modules\Appointment\Team\TeamUser;

/**
 * Users of this site to link an employee to. Emails are shown and searched only for a viewer who may
 * list the users in WordPress, as on the Team screen; a number finds its user for everybody else.
 */
final class LinkableAccounts
{
    private const LIMIT = 10;

    public function __construct(
        private readonly SiteUsers $users,
        private readonly EmployeeRepository $employees,
    ) {
    }

    /** @return array{by_email: bool, items: list<array{id: int, name: string, email: ?string, employee: ?array{id: int, name: string}}>} */
    public function search(string $text): array
    {
        $seesEmails = $this->users->currentCan('list_users');
        // The asterisks around the text are ours; its own would turn a name into a pattern.
        $text  = trim($text, "* \t\n\r");
        $found = [];
        if (preg_match('/^#?(\d+)$/', $text, $number) === 1) {
            $found[] = $this->users->find((int) $number[1]);
        }
        if (mb_strlen($text) >= TeamRoles::MIN_SEARCH) {
            foreach ($this->users->search($text, $seesEmails, self::LIMIT) as $user) {
                // WordPress names a user by their login, often an email: finding them by a part of it would confirm it.
                if ($seesEmails || !TeamRoles::looksLikeEmail($user->name)) {
                    $found[] = $user;
                }
            }
        }
        $byId = [];
        foreach (array_filter($found) as $user) {
            $byId[$user->id] ??= $user;
        }

        return [
            'by_email' => $seesEmails,
            'items'    => array_map(fn (TeamUser $user): array => $this->describe($user, $seesEmails), array_values($byId)),
        ];
    }

    /** @return array{id: int, name: string, email: ?string, employee: ?array{id: int, name: string}} */
    private function describe(TeamUser $user, bool $seesEmails): array
    {
        $employee = $this->employees->findByUserId($user->id);

        return [
            'id'       => $user->id,
            'name'     => $user->name !== '' && ($seesEmails || !TeamRoles::looksLikeEmail($user->name)) ? $user->name : '#' . $user->id,
            'email'    => $seesEmails ? $user->email : null,
            'employee' => $employee === null ? null : ['id' => (int) $employee->getId(), 'name' => $employee->getName()],
        ];
    }
}
