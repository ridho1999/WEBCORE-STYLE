<?php

namespace CoreBank\Master\Support\Patch;

final class PatchInspectionReport
{
    public function __construct(
        public readonly PatchManifest $manifest,
        public readonly bool $versionMatches,
        public readonly array $driftWarnings,
        public readonly array $forbiddenFiles,
        public readonly bool $safeToApply,
    ) {}
}
