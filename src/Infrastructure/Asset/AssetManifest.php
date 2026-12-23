<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Infrastructure\Asset;

/**
 * Reads the Vite manifest written by `_dev` into views/.vite/manifest.json.
 *
 * A missing or unreadable manifest (assets not built) is not fatal: the page loads without the
 * module's own scripts and styles, and the diagnostics page reports it (isBuilt()).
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

    public function isBuilt(): bool
    {
        return [] !== $this->load();
    }

    /**
     * Returns the script and style URLs of one Vite entry, styles of its static imports included
     * (Vite backend integration: a chunk's CSS is listed on the chunk, not on the entry).
     *
     * @param string $source Entry source path as written in the manifest, e.g. "src/js/admin/common/index.js"
     *
     * @return array{js: string[], css: string[]}
     */
    public function entry(string $source): array
    {
        $entries = $this->load();

        if (!isset($entries[$source])) {
            return ['js' => [], 'css' => []];
        }

        $js = [];
        $css = [];
        $file = $entries[$source]['file'] ?? null;

        if (is_string($file) && str_ends_with($file, '.js')) {
            $js[] = $this->publicPrefix . $file;
        } elseif (is_string($file) && str_ends_with($file, '.css')) {
            $css[] = $this->publicPrefix . $file;
        }

        $visited = [];
        $this->collectCss($source, $entries, $visited, $css);

        return ['js' => $js, 'css' => array_values(array_unique($css))];
    }

    /**
     * @param array<string, array<string, mixed>> $entries
     * @param array<string, true> $visited
     * @param string[] $css
     */
    private function collectCss(string $key, array $entries, array &$visited, array &$css): void
    {
        if (isset($visited[$key]) || !isset($entries[$key])) {
            return;
        }

        $visited[$key] = true;

        foreach ((array) ($entries[$key]['css'] ?? []) as $file) {
            if (is_string($file)) {
                $css[] = $this->publicPrefix . $file;
            }
        }

        foreach ((array) ($entries[$key]['imports'] ?? []) as $import) {
            if (is_string($import)) {
                $this->collectCss($import, $entries, $visited, $css);
            }
        }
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
            $this->entries = array_filter($decoded, 'is_array');
        }

        return $this->entries;
    }
}
