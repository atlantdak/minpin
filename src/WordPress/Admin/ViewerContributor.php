<?php
// src/WordPress/Admin/ViewerContributor.php
declare(strict_types=1);

namespace MinPin\WordPress\Admin;

use MinPin\Core\Contracts\AdminContext;

final class ViewerContributor extends BaseAdminContributor
{
    /** @var callable(int): array{id:int,name:string,email:string} */
    private $userResolver;

    /**
     * @param list<string> $knownCaps
     * @param callable(int): array{id:int,name:string,email:string}|null $userResolver
     */
    public function __construct(
        private readonly CapabilityProvider $capProvider,
        private readonly array $knownCaps,
        ?callable $userResolver = null,
    ) {
        $this->userResolver = $userResolver ?? static function (int $uid): array {
            $user = \get_userdata($uid);
            return [
                'id' => $uid,
                'name' => $user ? $user->display_name : '',
                'email' => $user ? $user->user_email : '',
            ];
        };
    }

    public function contributeBootPayload(AdminContext $ctx): array
    {
        return ['viewer' => [
            'currentUser' => ($this->userResolver)($ctx->userId),
            'capabilities' => $this->capProvider->buildMap($this->knownCaps) ?: (object) [],
            'scoped' => $this->capProvider->isScoped(),
        ]];
    }
}
