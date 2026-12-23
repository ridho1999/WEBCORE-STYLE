<?php

namespace CoreBank\Master\Support\Patch;

use RuntimeException;
use ZipArchive;

final class PatchInspector
{
    public function inspect(string $zipPath): PatchInspectionReport
    {
        $zip = new ZipArchive();

        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException("Unable to open patch zip: {$zipPath}");
        }

        try {
            $manifestJson = $zip->getFromName('manifest.json');

            if ($manifestJson === false) {
                throw new RuntimeException("Patch zip is missing manifest.json: {$zipPath}");
            }

            $manifest = PatchManifest::fromArray(json_decode($manifestJson, true));

            $installedVersion = InstalledMasterVersion::current();
            $versionMatches = $installedVersion === $manifest->fromVersion;

            $driftWarnings = $this->driftWarnings($manifest);
            $forbiddenFiles = $this->forbiddenFiles($zip);

            return new PatchInspectionReport(
                manifest: $manifest,
                versionMatches: $versionMatches,
                driftWarnings: $driftWarnings,
                forbiddenFiles: $forbiddenFiles,
                safeToApply: $versionMatches && $forbiddenFiles === [],
            );
        } finally {
            $zip->close();
        }
    }

    private function driftWarnings(PatchManifest $manifest): array
    {
        // PatchInspector must work standalone/unit-tested without
        // MasterServiceProvider::boot() having run, so this reads config with
        // its own inline default rather than relying on the provider having
        // filled it in — same reasoning as the 'master.backup.*' keys, but
        // this one is never filled by the provider at all.
        $installPath = rtrim(
            config('master.patch.install_path', base_path('vendor/core-bank/master')),
            DIRECTORY_SEPARATOR
        );

        $warnings = [];

        foreach ([...$manifest->changedFiles, ...$manifest->removedFiles] as $entry) {
            $path = $entry['path'];
            $installedFile = $installPath.'/'.$path;

            if (! is_file($installedFile)) {
                $warnings[] = "Missing installed file: {$path}";

                continue;
            }

            if (hash_file('sha256', $installedFile) !== ($entry['from_sha256'] ?? null)) {
                $warnings[] = "Installed file has drifted from the expected content: {$path}";
            }
        }

        return $warnings;
    }

    private function forbiddenFiles(ZipArchive $zip): array
    {
        $forbidden = [];

        // Both payload prefixes are scanned — a forbidden filename smuggled in
        // via migrations/ (e.g. a `.pem` dropped alongside a migration's
        // filename) is just as much a leak as one under files/.
        foreach (['files/', 'migrations/'] as $prefix) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);

                if (! str_starts_with($name, $prefix)) {
                    continue;
                }

                $relative = substr($name, strlen($prefix));

                if ($relative === '' || str_ends_with($relative, '/')) {
                    continue;
                }

                if (basename($relative) === '.env' || preg_match('/\.(key|pem)$/i', $relative) === 1) {
                    $forbidden[] = $relative;
                }
            }
        }

        return $forbidden;
    }
}
