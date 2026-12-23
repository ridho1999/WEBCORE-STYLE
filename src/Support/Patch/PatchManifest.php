<?php

namespace CoreBank\Master\Support\Patch;

final class PatchManifest
{
    public function __construct(
        public readonly string $patchType,
        public readonly string $fromVersion,
        public readonly string $toVersion,
        public readonly string $changelog,
        public readonly string $createdAt,
        public readonly array $changedFiles,
        public readonly array $addedFiles,
        public readonly array $removedFiles,
        public readonly array $newMigrations,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            patchType: $data['patch_type'],
            fromVersion: $data['from_version'],
            toVersion: $data['to_version'],
            changelog: $data['changelog'],
            createdAt: $data['created_at'],
            changedFiles: $data['changed_files'],
            addedFiles: $data['added_files'],
            removedFiles: $data['removed_files'],
            newMigrations: $data['new_migrations'],
        );
    }
}
