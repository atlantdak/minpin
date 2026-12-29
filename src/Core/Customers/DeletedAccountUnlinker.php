<?php

declare(strict_types=1);

namespace MinPin\Core\Customers;

use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Core\Log;

/** A customer outlives their WordPress account: only the link to it goes. */
final class DeletedAccountUnlinker
{
    private const TABLE = 'minpin_customers';

    public function __construct(private readonly DataStoreInterface $store)
    {
    }

    /** deleted_user */
    public function unlink(int $userId): void
    {
        if ($userId <= 0) {
            return;
        }

        try {
            foreach ($this->store->query(self::TABLE, ['wp_user_id' => $userId]) as $row) {
                $this->store->update(
                    self::TABLE,
                    // The column moves on every update, and this one is not an edit of the customer.
                    ['wp_user_id' => null, 'updated_at' => $row['updated_at']],
                    ['id' => (int) $row['id'], 'wp_user_id' => $userId],
                );
            }
        } catch (\RuntimeException $e) {
            // The user is already gone; an error page here would help nobody.
            Log::error('MinPin could not unlink the customer of a deleted user: ' . $e->getMessage());
        }
    }
}
