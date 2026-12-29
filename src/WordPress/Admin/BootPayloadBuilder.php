<?php
// src/WordPress/Admin/BootPayloadBuilder.php
declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\WordPress\Admin;

use MinPin\Core\Contracts\AdminContext;
use MinPin\Core\Contracts\AdminContributorInterface;

final class BootPayloadBuilder
{
    /**
     * @param list<AdminContributorInterface> $contributors
     * @return array<string, mixed>
     */
    public function build(
        array $contributors,
        RouteResolution $resolution,
        RouteRegistry $registry,
        AdminContext $ctx,
    ): array {
        $payload = [];

        foreach ($contributors as $c) {
            $fragment = $c->contributeBootPayload($ctx);
            foreach ($fragment as $key => $value) {
                if ($key === 'routing') {
                    throw new \LogicException(
                        "Contributor " . get_class($c) . " tried to write reserved key 'routing'"
                    );
                }
                if (array_key_exists($key, $payload)) {
                    throw new \LogicException(
                        "Duplicate boot payload key: {$key} from " . get_class($c)
                    );
                }
                $payload[$key] = $value;
            }
        }

        $payload['routing'] = [
            'routeRegistry' => $registry->toArray(),
            'resolution' => $resolution->toArray(),
        ];

        return $payload;
    }
}
