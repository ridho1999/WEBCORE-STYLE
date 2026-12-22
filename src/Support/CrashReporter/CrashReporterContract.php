<?php

namespace CoreBank\Master\Support\CrashReporter;

interface CrashReporterContract
{
    /**
     * @param  array<string, mixed>  $context  Technical metadata only (e.g. bank code,
     *                                          master version, exception class) — callers
     *                                          must never pass customer/business data.
     */
    public function report(\Throwable $e, array $context = []): void;
}
