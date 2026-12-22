<?php

namespace CoreBank\Master\Support\CrashReporter;

use Illuminate\Support\Facades\Log;

class LogCrashReporter implements CrashReporterContract
{
    public function report(\Throwable $e, array $context = []): void
    {
        Log::channel('crash')->error(json_encode([
            'exception' => $e::class,
            'message' => $e->getMessage(),
            'trace' => $e->getTraceAsString(),
            'context' => $context,
        ]));
    }
}
