<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Import;

use MinPin\Core\Contracts\DataStoreInterface;

/** What has been moved already, so that a second run goes on where the first one stopped. */
class ImportedRecords
{
    private const TABLE = 'minpin_imported_records';

    public function __construct(private readonly DataStoreInterface $store, private readonly string $source)
    {
    }

    public function add(string $kind, int $sourceId, int $localId): void
    {
        $this->store->insert(self::TABLE, ['source' => $this->source, 'kind' => $kind, 'source_id' => $sourceId, 'local_id' => $localId]);
    }

    /**
     * @param list<int>|null $ids null: all of them
     * @return array<int, int> id there => id here
     */
    public function of(string $kind, ?array $ids = null): array
    {
        if ($ids === []) {
            return [];
        }
        $only = $ids === null ? '' : ' AND source_id IN (' . implode(', ', array_map('intval', $ids)) . ')';
        $rows = $this->store->rawQueryOrFail("SELECT source_id, local_id FROM {$this->table()} WHERE source = %s AND kind = %s{$only}", [$this->source, $kind]);

        return array_map('intval', array_column($rows, 'local_id', 'source_id'));
    }

    /** The greatest id there that was looked at. */
    public function last(string $kind): int
    {
        return (int) ($this->store->rawQueryOrFail("SELECT MAX(source_id) AS n FROM {$this->table()} WHERE source = %s AND kind = %s", [$this->source, $kind])[0]['n'] ?? 0);
    }

    /** @return array<string, array{moved: int, skipped: int}> by kind */
    public function counts(): array
    {
        $counts = [];
        foreach ($this->store->rawQueryOrFail("SELECT kind, SUM(local_id > 0) AS moved, SUM(local_id = 0) AS skipped FROM {$this->table()} WHERE source = %s GROUP BY kind", [$this->source]) as $row) {
            $counts[(string) $row['kind']] = ['moved' => (int) $row['moved'], 'skipped' => (int) $row['skipped']];
        }

        return $counts;
    }

    private function table(): string
    {
        return $this->store->tableName(self::TABLE);
    }
}
