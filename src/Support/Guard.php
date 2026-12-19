<?php

namespace EolNetwork\LibreNMS\Support;

use Illuminate\Support\Facades\Log;

/**
 * LibreNMS disables a plugin for everyone the first time one of its hooks throws.
 * Hooks build their data through here: on failure the error is logged and the view
 * gets $eolFailed, so the card or page says the data is unavailable instead.
 */
final class Guard
{
    public static function run(callable $build, array $fallback): array
    {
        try {
            return $build() + ['eolFailed' => false];
        } catch (\Throwable $e) {
            Log::error('eol-network plugin: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());

            return $fallback + ['eolFailed' => true];
        }
    }
}
