<?php

namespace CoreBank\Master\Support;

use CoreBank\Master\Services\AuditService;
use CoreBank\Master\Services\SensitiveDataService;
use Illuminate\Support\Arr;

/**
 * Hooks Eloquent created/updated/deleted events into AuditService::record().
 * Resolves AuditService via the container (never `new AuditService()`) so
 * tests can swap in a fake that throws, proving CrudActionService's
 * transaction wrapping (Task 10 retrofit) rolls back the whole operation.
 *
 * Retrofit (Task 11): before/after snapshots are masked via
 * SensitiveDataService::mask() for any key the model declares in its
 * (optional) sensitiveKeys(): array method, before ever reaching
 * AuditService::record() — the audit trail itself never sees plaintext PII.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function ($model) {
            app(AuditService::class)->record(
                'created',
                get_class($model),
                $model->getKey(),
                [],
                static::maskSensitiveSnapshot($model, $model->getAttributes()),
                (string) (auth()->id() ?? 'system'),
            );
        });

        static::updated(function ($model) {
            // updated_at is bumped on every save(); excluded so "only the
            // changed fields" holds even though Eloquent's own dirty-tracking
            // always includes it.
            $changes = Arr::except($model->getChanges(), ['updated_at']);

            if (empty($changes)) {
                return;
            }

            $before = array_intersect_key($model->getOriginal(), $changes);

            app(AuditService::class)->record(
                'updated',
                get_class($model),
                $model->getKey(),
                static::maskSensitiveSnapshot($model, $before),
                static::maskSensitiveSnapshot($model, $changes),
                (string) (auth()->id() ?? 'system'),
            );
        });

        static::deleted(function ($model) {
            app(AuditService::class)->record(
                'deleted',
                get_class($model),
                $model->getKey(),
                static::maskSensitiveSnapshot($model, $model->getOriginal()),
                [],
                (string) (auth()->id() ?? 'system'),
            );
        });
    }

    private static function maskSensitiveSnapshot($model, array $attributes): array
    {
        if (! method_exists($model, 'sensitiveKeys')) {
            return $attributes;
        }

        return app(SensitiveDataService::class)->mask($attributes, $model->sensitiveKeys());
    }
}
