<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Import;

use MinPin\Core\Contracts\DataStoreInterface;

/** The booking plugins whose records can be moved here. */
class ImportSources
{
    /** @param \DateTimeImmutable $now in the time zone of the site */
    public function __construct(private readonly DataStoreInterface $store, private readonly \DateTimeImmutable $now)
    {
    }

    /** @return array<string, ImportSource> by key, only those with tables on this site */
    public function here(): array
    {
        $amelia = get_option('amelia_settings', []);
        $amelia = is_string($amelia) ? json_decode($amelia, true) : $amelia;
        $bookly = (string) get_option('bookly_pmt_currency', '');

        $sources = [];
        foreach ([
            new AmeliaSource(new SourceTables($this->store, 'amelia_'), is_array($amelia) ? $amelia : [], $this->now),
            new BooklySource(new SourceTables($this->store, 'bookly_'), $bookly !== '' ? $bookly : null, $this->now),
            new LatePointSource(new SourceTables($this->store, 'latepoint_'), $this->now),
            new MotoPressSource(new SourcePosts($this->store), new SourceTables($this->store, 'mpa_'), (string) get_option('mpa_currency', 'EUR'), $this->now),
        ] as $source) {
            if ($source->isHere()) {
                $sources[$source->key()] = $source;
            }
        }

        return $sources;
    }
}
