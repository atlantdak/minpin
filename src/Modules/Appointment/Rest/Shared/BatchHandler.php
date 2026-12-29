<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Shared;

use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;

class BatchHandler
{
    private const MAX_ITEMS = 100;

    /**
     * @param callable(array):array|WP_Error  $onCreate  Receives payload; returns entity dict or WP_Error.
     * @param callable(int,array):array|WP_Error $onUpdate Receives id + payload.
     * @param callable(int):array|WP_Error    $onDelete  Receives id.
     */
    public function __construct(
        private readonly \Closure $onCreate,
        private readonly \Closure $onUpdate,
        private readonly \Closure $onDelete,
    ) {
    }

    /**
     * @param array{create?: list<array>, update?: list<array>, delete?: list<int|string>} $payload
     * @return array{create: list<array>, update: list<array>, delete: list<array>}|WP_Error
     */
    public function dispatch(array $payload): array|WP_Error
    {
        $creates = $payload['create'] ?? [];
        $updates = $payload['update'] ?? [];
        $deletes = $payload['delete'] ?? [];

        $total = count($creates) + count($updates) + count($deletes);
        if ($total > self::MAX_ITEMS) {
            return ErrorFactory::custom(
                'minpin_batch_too_large',
                sprintf('Batch exceeds %d items.', self::MAX_ITEMS),
                400,
            );
        }

        return [
            'create' => $this->run($creates, fn($item) => ($this->onCreate)($item)),
            'update' => $this->run($updates, function ($item) {
                $id = (int) ($item['id'] ?? 0);
                return ($this->onUpdate)($id, $item);
            }),
            'delete' => $this->run($deletes, fn($id) => ($this->onDelete)((int) $id)),
        ];
    }

    /**
     * @param list<mixed>          $items
     * @param callable(mixed):mixed $fn
     * @return list<array>
     */
    private function run(array $items, callable $fn): array
    {
        $out = [];
        foreach ($items as $item) {
            $result = $fn($item);
            if ($result instanceof WP_Error) {
                $out[] = [
                    'error' => [
                        'code'    => $result->get_error_code(),
                        'message' => $result->get_error_message(),
                        'data'    => $result->get_error_data(),
                    ],
                ];
                continue;
            }
            $out[] = $result;
        }
        return $out;
    }
}
