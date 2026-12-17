<?php

namespace CoreBank\Master\Support;

use CoreBank\Master\Services\AuditService;
use Illuminate\Support\Arr;

/**
 * Hooks Eloquent created/updated/deleted events into AuditService::record().
 * Resolves AuditService via the container (never `new AuditService()`) so
 * tests can swap in a fake that throws, proving CrudActionService's
 * transaction wrapping (Task 10 retrofit) rolls back the whole operation.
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
                $model->getAttributes(),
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
                $before,
                $changes,
                (string) (auth()->id() ?? 'system'),
            );
        });

        static::deleted(function ($model) {
            app(AuditService::class)->record(
                'deleted',
                get_class($model),
                $model->getKey(),
                $model->getOriginal(),
                [],
                (string) (auth()->id() ?? 'system'),
            );
        });
    }
}
