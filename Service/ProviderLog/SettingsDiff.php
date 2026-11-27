<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\ProviderLog;

/**
 * Reduces the old and new JSON settings of a provider change log entry to the keys that changed.
 *
 * Each side becomes one "path: value" line for each changed key. Dots join the nested keys, and the values are in JSON,
 * so null, false and "" stay different. A key that one side does not have shows as "(not set)" on that side. When one
 * side has no settings, as for a create or a delete, the other side lists all its keys.
 */
readonly class SettingsDiff
{
    /**
     * Get the changed keys of the old and new settings.
     *
     * @param string|null $old The old settings in JSON
     * @param string|null $new The new settings in JSON
     * @return array{old:string|null,new:string|null}|null Null when a side is not a JSON object or nothing changed
     */
    public function diff(?string $old, ?string $new): ?array
    {
        $oldPaths = $this->flatten($old);
        $newPaths = $this->flatten($new);
        if ($oldPaths === false || $newPaths === false || ($oldPaths === null && $newPaths === null)) {
            return null;
        }

        $oldPaths ??= [];
        $newPaths ??= [];
        $changed = [];
        foreach (array_keys($oldPaths + $newPaths) as $path) {
            if (($oldPaths[$path] ?? null) !== ($newPaths[$path] ?? null)) {
                $changed[] = (string)$path;
            }
        }

        if (!$changed) {
            return null;
        }

        return [
            'old' => $old === null ? null : $this->lines($changed, $oldPaths),
            'new' => $new === null ? null : $this->lines($changed, $newPaths),
        ];
    }

    /**
     * Flatten JSON settings to their leaf values.
     *
     * @param string|null $json
     * @return array<string,string>|false|null The JSON leaf values with the dotted path as the key, null for no
     *     settings, false when the value is not a JSON object
     */
    private function flatten(?string $json): array|false|null
    {
        if ($json === null || $json === '') {
            return null;
        }

        try {
            $value = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return false;
        }

        if (!is_array($value)) {
            return false;
        }

        $paths = [];
        $this->collect($value, '', $paths);

        return $paths;
    }

    /**
     * Add the leaf values of a decoded JSON value to a list of paths.
     *
     * @param mixed $value
     * @param string $prefix The path of the value
     * @param array<string,string> $paths
     */
    private function collect(mixed $value, string $prefix, array &$paths): void
    {
        if (is_array($value) && $value !== []) {
            foreach ($value as $key => $child) {
                $this->collect($child, $prefix === '' ? (string)$key : $prefix . '.' . $key, $paths);
            }

            return;
        }

        $paths[$prefix] = (string)json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Build the lines of the changed keys of one side.
     *
     * @param string[] $changed The changed paths
     * @param array<string,string> $paths The leaf values of the side
     */
    private function lines(array $changed, array $paths): string
    {
        $lines = [];
        foreach ($changed as $path) {
            $lines[] = $path . ': ' . ($paths[$path] ?? (string)__('(not set)'));
        }

        return implode("\n", $lines);
    }
}
