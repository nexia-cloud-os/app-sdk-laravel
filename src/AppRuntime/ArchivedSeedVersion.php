<?php

declare(strict_types=1);

namespace Nexia\AppRuntime;

use InvalidArgumentException;

/** Non-executable source history. The original class order, paths and bytes determine its fingerprint. */
final readonly class ArchivedSeedVersion
{
    public function __construct(public int $replacedBy) {}

    public static function path(int $version): string
    {
        return 'database/seed-history/'.$version.'.json';
    }

    public function inventory(int $version, string $json): array
    {
        if ($version < 1 || $this->replacedBy <= $version || $this->replacedBy > 2147483647 || strlen($json) > 1048576) {
            throw new InvalidArgumentException('An archived version requires a later replacement and bounded source history.');
        }
        $data = json_decode($json, true, 8, JSON_THROW_ON_ERROR);
        $classes = $data['seeders'] ?? null;
        $sources = $data['sources'] ?? null;
        if (! is_array($data) || count($data) !== 2 || ! is_array($classes) || ! array_is_list($classes)
            || $classes === [] || count($classes) > 100 || ! is_array($sources) || $sources === [] || count($sources) > 200
            || ! array_all($classes, fn ($name) => is_string($name) && $name !== '' && strlen($name) <= 240)
            || count(array_unique($classes)) !== count($classes)) {
            throw new InvalidArgumentException('Invalid archived Seeder inventory.');
        }
        $files = [];
        foreach ($sources as $path => $source) {
            if (! is_string($path) || ! preg_match('~\\A(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_.-]+\\.php\\z~D', $path)
                || ! is_string($source) || $source === '' || strlen($source) > 262144) {
                throw new InvalidArgumentException('Invalid archived Seeder source.');
            }
            $files[$path] = hash('sha256', $source);
        }
        ksort($files);

        return ['version' => $version, 'seeders' => $classes, 'files' => $files,
            'sha256' => hash('sha256', json_encode([$classes, $files], JSON_THROW_ON_ERROR)), 'replaced_by' => $this->replacedBy];
    }
}
