<?php

namespace EolNetwork\LibreNMS\Support;

use EolNetwork\LibreNMS\Plugin;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;

/**
 * Plugin settings live in the LibreNMS plugins table (JSON). The API key is stored
 * encrypted with the LibreNMS app key and never sent back to the browser.
 */
final class Settings
{
    public function __construct(private PluginManagerInterface $manager)
    {
    }

    public static function make(): self
    {
        return new self(app(PluginManagerInterface::class));
    }

    /** @return array<string, mixed> stored settings merged over defaults (api_key still encrypted) */
    public function all(): array
    {
        return array_merge(Plugin::DEFAULTS, $this->manager->getSettings(Plugin::NAME));
    }

    public function get(string $key): mixed
    {
        return $this->all()[$key] ?? null;
    }

    public function apiKey(): ?string
    {
        $enc = (string) ($this->manager->getSettings(Plugin::NAME)['api_key'] ?? '');
        if ($enc === '') {
            return null;
        }
        try {
            $key = Crypt::decryptString($enc);
        } catch (DecryptException) {
            return null; // app key rotated: treat as not configured
        }

        return $key !== '' ? $key : null;
    }

    public function hasApiKey(): bool
    {
        return $this->apiKey() !== null;
    }

    /** Last four characters of the key, for display. */
    public function keyHint(): ?string
    {
        $k = $this->apiKey();

        return $k === null ? null : substr($k, -4);
    }

    public function syncRequestedAt(): ?string
    {
        $v = $this->manager->getSettings(Plugin::NAME)['sync_requested_at'] ?? null;

        return is_string($v) && $v !== '' ? $v : null;
    }

    public function clearSyncRequest(): void
    {
        $current = $this->manager->getSettings(Plugin::NAME);
        $current['sync_requested_at'] = null;
        $this->manager->setSettings(Plugin::NAME, $current);
    }
}
