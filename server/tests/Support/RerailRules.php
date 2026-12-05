<?php

namespace Fleetbase\Quickbooks\Tests\Support;

/**
 * Reads the Rerail rules kept in .rerail: the committed rule files and the drafts that hold the
 * cases each rule was proven with.
 */
class RerailRules
{
    /**
     * @return array<int, string> rule names (file names without .json) in a folder, sorted
     */
    public static function names(string $folder): array
    {
        $names = [];
        $files = glob(self::root() . '/' . $folder . '/*.json');
        foreach (is_array($files) === true ? $files : [] as $file) {
            $names[] = basename($file, '.json');
        }
        sort($names);

        return $names;
    }

    /**
     * @return array<string, mixed>
     */
    public static function read(string $folder, string $name): array
    {
        $decoded = json_decode((string) file_get_contents(self::root() . '/' . $folder . '/' . $name . '.json'), true);

        return is_array($decoded) === true ? $decoded : [];
    }

    private static function root(): string
    {
        return dirname(__DIR__, 3) . '/.rerail';
    }
}
