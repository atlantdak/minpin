<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Import;

use MinPin\Core\ActivityLog\ActivityLogger;
use MinPin\Core\ActivityLog\ActivityNote;
use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Modules\Appointment\Import\Importer;
use MinPin\Modules\Appointment\Import\ImportedRecords;
use MinPin\Modules\Appointment\Import\ImportSource;
use MinPin\Modules\Appointment\Import\ImportSources;
use MinPin\WordPress\Rest\CapChecker;
use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * GET  /minpin/v1/import — other booking plugins with records on this site, and how much of each is moved.
 * POST /minpin/v1/import/{source} — moves the next portion. Repeated until `done`; it may be stopped and gone on with.
 */
final class ImportController extends WP_REST_Controller
{
    public const CAP = 'manage_options';

    /** @param \Closure(): Importer $importer */
    public function __construct(
        private readonly CapChecker $capChecker,
        private readonly DataStoreInterface $store,
        private readonly ImportSources $sources,
        private readonly \Closure $importer,
        private readonly ActivityLogger $log,
        private readonly string $currency,
    ) {
        $this->namespace = 'minpin/v1';
        $this->rest_base = 'import';
    }

    public function register_routes(): void
    {
        register_rest_route($this->namespace, '/' . $this->rest_base, [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_list'],
                'permission_callback' => [$this, 'permission_callback'],
            ],
        ]);
        register_rest_route($this->namespace, '/' . $this->rest_base . '/(?P<source>[a-z]+)', [
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'move'],
                'permission_callback' => [$this, 'permission_callback'],
            ],
        ]);
    }

    public function permission_callback(): bool|WP_Error
    {
        return $this->capChecker->can(self::CAP) ? true : ErrorFactory::insufficientCapability(self::CAP);
    }

    public function get_list(): WP_REST_Response
    {
        return new WP_REST_Response(['items' => array_values(array_map($this->describe(...), $this->sources->here()))], 200);
    }

    public function move(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $source = $this->sources->here()[(string) $request->get_param('source')] ?? null;
        if ($source === null) {
            return new WP_Error('minpin_import_not_found', __('There is nothing to move from this plugin on this site.', 'minpin'), ['status' => 404]);
        }
        // Two portions at a time would move the same records twice.
        $lock = 'minpin_import_' . md5((defined('DB_NAME') ? (string) DB_NAME : '') . '|' . $this->store->tableName(''));
        if ((int) ($this->store->rawQueryOrFail('SELECT GET_LOCK(%s, 0) AS locked', [$lock])[0]['locked'] ?? 0) !== 1) {
            return new WP_Error('minpin_import_busy', __('The records are being moved already, maybe in another window. Wait until it finishes.', 'minpin'), ['status' => 409]);
        }
        try {
            $before = $this->describe($source)['done'];
            ($this->importer)()->step($source);
            $state = $this->describe($source);
        } finally {
            $this->store->rawQuery('SELECT RELEASE_LOCK(%s)', [$lock]);
        }
        if ($state['done'] && !$before) {
            $this->log->log('import', 0, 'imported', description: new ActivityNote('imported', [
                'plugin' => $source->name(), 'customers' => $state['customers']['moved'], 'bookings' => $state['bookings']['moved'],
            ]), actorType: 'user');
        }

        return new WP_REST_Response($state, 200);
    }

    /** @return array<string, mixed> */
    private function describe(ImportSource $source): array
    {
        $records = (new ImportedRecords($this->store, $source->key()))->counts();
        $state   = [
            'id'       => $source->key(),
            'name'     => $source->name(),
            // Amounts are moved as they are.
            'currency' => $source->currency() === $this->currency ? null : $source->currency(),
        ];
        $left = 0;
        foreach ($source->counts() as $kind => $total) {
            $done          = $records[rtrim($kind, 's')] ?? ['moved' => 0, 'skipped' => 0];
            $state[$kind]  = ['total' => $total] + $done;
            $left         += max(0, $total - $done['moved'] - $done['skipped']);
        }

        return $state + ['started' => $records !== [], 'done' => $left === 0];
    }
}
