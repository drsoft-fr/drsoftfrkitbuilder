<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Infrastructure\Asset;

/**
 * Reads the Vite manifest written by `_dev` into views/.vite/manifest.json.
 *
 * A missing manifest (assets not built yet) is not an error: the page then loads without the
 * module's own scripts and styles.
 */
final class AssetManifest
{
    /**
     * @var array<string, array<string, mixed>>|null
     */
    private ?array $entries = null;

    /**
     * @param string $manifestPath Absolute path of the manifest file
     * @param string $publicPrefix URL prefix of the views directory, relative to the admin directory
     */
    public function __construct(
        private readonly string $manifestPath,
        private readonly string $publicPrefix
    ) {
    }

    /**
     * Returns the script and style URLs of one Vite entry.
     *
     * @param string $source Entry source path as written in the manifest, e.g. "src/js/admin/common/index.js"
     *
     * @return array{js: string[], css: string[]}
     */
    public function entry(string $source): array
    {
        $entries = $this->load();

        if (!isset($entries[$source]) || !is_array($entries[$source])) {
            return ['js' => [], 'css' => []];
        }

        $entry = $entries[$source];
        $js = [];
        $css = [];

        if (isset($entry['file']) && is_string($entry['file']) && str_ends_with($entry['file'], '.js')) {
            $js[] = $this->publicPrefix . $entry['file'];
        }

        if (isset($entry['file']) && is_string($entry['file']) && str_ends_with($entry['file'], '.css')) {
            $css[] = $this->publicPrefix . $entry['file'];
        }

        foreach ((array) ($entry['css'] ?? []) as $file) {
            if (is_string($file)) {
                $css[] = $this->publicPrefix . $file;
            }
        }

        return ['js' => $js, 'css' => $css];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function load(): array
    {
        if (null !== $this->entries) {
            return $this->entries;
        }

        $this->entries = [];

        if (!is_file($this->manifestPath)) {
            return $this->entries;
        }

        $decoded = json_decode((string) file_get_contents($this->manifestPath), true);

        if (is_array($decoded)) {
            $this->entries = $decoded;
        }

        return $this->entries;
    }
}
