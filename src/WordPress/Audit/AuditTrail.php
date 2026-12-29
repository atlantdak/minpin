<?php

declare(strict_types=1);

namespace MinPin\WordPress\Audit;

use MinPin\Core\ActivityLog\AuditFields;
use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Core\Log;
use MinPin\WordPress\Rest\AuditPipelineStage;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Writes the audit log for every changing minpin/v1 request from one place: reads the records before
 * the callback, reads them again after it, and keeps the difference. A failure to write the log never
 * fails the request, which has already done its work.
 */
final class AuditTrail
{
    /** Fired by the settings handlers: group id, list of changed field names (empty when unknown). */
    public const SETTINGS_CHANGED = 'minpin_settings_changed';

    /** @var \WeakMap<WP_REST_Request, array{acts: list<AuditedAct>, before: array<string, array<int, array{fields: array<string, mixed>, details: array<string, mixed>}>>}> */
    private \WeakMap $pending;

    private readonly AuditSnapshots $snapshots;

    public function __construct(DataStoreInterface $store, private readonly AuditPipelineStage $log)
    {
        $this->pending   = new \WeakMap();
        $this->snapshots = new AuditSnapshots($store);
    }

    public function register(): void
    {
        add_filter('rest_request_before_callbacks', $this->before(...), 10, 3);
        add_filter('rest_request_after_callbacks', $this->after(...), 10, 3);
        add_action(self::SETTINGS_CHANGED, $this->settingsChanged(...), 10, 2);
    }

    public function before(mixed $response, mixed $handler, mixed $request): mixed
    {
        if ($request instanceof WP_REST_Request && !$response instanceof WP_Error) {
            $this->quietly(function () use ($request): void {
                $acts = AuditedRoutes::actsOf($request);
                // Visitors have no rights here: their requests are refused before anything changes.
                if ($acts !== [] && get_current_user_id() > 0) {
                    $this->pending[$request] = ['acts' => $acts, 'before' => $this->read($acts)];
                }
            });
        }

        return $response;
    }

    public function after(mixed $response, mixed $handler, mixed $request): mixed
    {
        if ($request instanceof WP_REST_Request && isset($this->pending[$request])) {
            ['acts' => $acts, 'before' => $before] = $this->pending[$request];
            unset($this->pending[$request]);
            $this->quietly(function () use ($response, $acts, $before): void {
                $status = $this->failureStatus($response);
                if ($status !== null) {
                    $this->failed($response, $status, $acts[0]);
                } elseif ($response instanceof WP_REST_Response && ($response->get_headers()['Idempotency-Replayed'] ?? '') !== 'true') {
                    $this->done($response, $acts, $before);
                }
            });
        }

        return $response;
    }

    /** @param mixed $fields list of field names: settings are recorded without values */
    public function settingsChanged(mixed $group, mixed $fields = []): void
    {
        $this->quietly(fn () => $this->log->record(
            'settings',
            0,
            'updated',
            get_current_user_id() > 0 ? 'user' : 'system',
            after: array_fill_keys(array_map('strval', (array) $fields), true),
            details: ['label' => (string) $group],
        ));
    }

    /** A refused attempt on access, money or personal data, and a refund the gateway did not make. */
    private function failed(mixed $response, int $status, AuditedAct $act): void
    {
        if ($status === 403 && $act->sensitive) {
            $attempt = $act->action ?? match ($act->kind) {
                AuditedAct::CREATE => 'created',
                AuditedAct::DELETE => 'deleted',
                default            => 'updated',
            };
            $this->log->record($act->entityType, $act->id, 'denied', details: ['attempt' => $attempt] + $act->details);
        } elseif ($response instanceof WP_Error && $response->get_error_code() === 'minpin_refund_gateway_failed') {
            $this->log->record($act->entityType, $act->id, 'refund_failed', details: $act->details);
        }
    }

    /**
     * @param list<AuditedAct> $acts
     * @param array<string, array<int, array{fields: array<string, mixed>, details: array<string, mixed>}>> $before
     */
    private function done(WP_REST_Response $response, array $acts, array $before): void
    {
        $answer = $response->get_data();
        $happened = [];
        foreach ($acts as $act) {
            $id = $act->id;
            if ($act->kind === AuditedAct::CREATE) {
                $part = $act->batchPart === null ? $answer : ($answer[$act->batchPart][$act->batchIndex] ?? null);
                // POST /customers answers 200 with an existing customer instead of a new one.
                if (!is_array($part) || isset($part['error']) || ($act->batchPart === null && $response->get_status() !== 201)) {
                    continue;
                }
                $id = (int) ($part['id'] ?? 0);
            }
            // A batch may name one record twice; its two readings show both changes at once.
            $happened[$id > 0 ? $act->entityType . $act->kind . $id : 'new' . count($happened)] = [$act, $id];
        }

        $ids = [];
        foreach ($happened as [$act, $id]) {
            $ids[$act->entityType][] = $id;
        }
        $after = array_map(fn (string $type, array $list): array => $this->snapshots->of($type, $list), array_keys($ids), $ids);
        $after = array_combine(array_keys($ids), $after);

        foreach ($happened as [$act, $id]) {
            $this->recordAct($act, $id, $before[$act->entityType][$id] ?? null, $after[$act->entityType][$id] ?? null);
        }
    }

    /**
     * @param array{fields: array<string, mixed>, details: array<string, mixed>}|null $before
     * @param array{fields: array<string, mixed>, details: array<string, mixed>}|null $after
     */
    private function recordAct(AuditedAct $act, int $id, ?array $before, ?array $after): void
    {
        $details = $act->details;
        $details = ($after['details'] ?? $before['details'] ?? []) + $details;
        $write   = fn (string $action, array $was = [], array $is = []) => $this->log
            ->record($act->entityType, $id, $action, 'user', $was, $is, $details);

        if ($act->kind === AuditedAct::NOTE) {
            $write((string) $act->action);
            return;
        }
        if ($act->kind === AuditedAct::CREATE) {
            $write('created', [], AuditFields::openValues($act->entityType, $after['fields'] ?? []));
            return;
        }
        if ($act->kind === AuditedAct::DELETE && $before !== null && $after === null) {
            $write('deleted');
            return;
        }
        if ($act->kind === AuditedAct::ELSEWHERE || $before === null || $after === null || $before['fields'] === $after['fields']) {
            return;
        }
        if ($act->kind === AuditedAct::DELETE) {
            if ($act->entityType !== 'booking') { // a cancelled booking is recorded by BookingWritePipeline
                $write(in_array($act->entityType, ['payment', 'refund'], true) ? 'voided' : 'trashed', $before['fields'], $after['fields']);
            }
            return;
        }

        $write($act->action ?? $this->updateAction($act->entityType, $before['fields'], $after['fields']), $before['fields'], $after['fields']);
    }

    /**
     * @param array<string, mixed> $was
     * @param array<string, mixed> $is
     */
    private function updateAction(string $entityType, array $was, array $is): string
    {
        if ($entityType !== 'customer' || ($was['wp_user_id'] ?? null) === ($is['wp_user_id'] ?? null)) {
            return 'updated';
        }

        return ($is['wp_user_id'] ?? null) === null ? 'customer_account_unlinked' : 'customer_account_linked';
    }

    /**
     * @param list<AuditedAct> $acts
     * @return array<string, array<int, array{fields: array<string, mixed>, details: array<string, mixed>}>>
     */
    private function read(array $acts): array
    {
        $ids = [];
        foreach ($acts as $act) {
            if (in_array($act->kind, [AuditedAct::UPDATE, AuditedAct::DELETE], true)) {
                $ids[$act->entityType][] = $act->id;
            }
        }
        $out = [];
        foreach ($ids as $type => $list) {
            $out[$type] = $this->snapshots->of($type, $list);
        }

        return $out;
    }

    private function failureStatus(mixed $response): ?int
    {
        if ($response instanceof WP_Error) {
            $data = $response->get_error_data();

            return is_array($data) && isset($data['status']) ? (int) $data['status'] : 500;
        }

        return $response instanceof WP_REST_Response && $response->get_status() >= 400 ? $response->get_status() : null;
    }

    private function quietly(\Closure $do): void
    {
        try {
            $do();
        } catch (\Throwable $e) {
            Log::error('MinPin: the audit log missed an action: ' . $e->getMessage());
        }
    }
}
