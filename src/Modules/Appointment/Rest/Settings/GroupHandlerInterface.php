<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Settings;

use WP_REST_Request;
use WP_Error;

interface GroupHandlerInterface
{
    public function groupId(): string;

    /** @return array<string, mixed> */
    public function schema(): array;

    public function readCap(?string $childId = null): ?string;

    public function writeCap(?string $childId = null): string;

    /** @return array<string, mixed> */
    public function read(?string $childId): array;

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>|WP_Error
     */
    public function write(?string $childId, array $payload, WP_REST_Request $request): array|WP_Error;

    public function supportsChildren(): bool;
}
