<?php

namespace CoreBank\Master\Console\Concerns;

use Symfony\Component\Console\Formatter\OutputFormatter;
use Throwable;

/**
 * For console text this package did not author: exception messages, process
 * output, file names from a patch zip. Printed raw, something like "</info>"
 * makes Symfony's formatter throw, which would abort the command — possibly in
 * the middle of a rollback.
 */
trait WritesUntrustedOutput
{
    /**
     * Escapes $message and prints it; a failure to print never propagates.
     * Pass raw text: escaping it beforehand would show the escape characters.
     *
     * @param  'line'|'info'|'warn'|'error'  $method
     */
    private function safeOutput(string $method, string $message): void
    {
        try {
            $this->{$method}(OutputFormatter::escape($message));
        } catch (Throwable) {
            // A broken output stream must not abort recovery either.
        }
    }
}
