<?php

declare(strict_types=1);

namespace Fleetbase\Quickbooks\ReleaseCheck;

/**
 * What the release check expects to find in a Fleetbase install, read from this package's own
 * files so the lists never need updating by hand. Pure functions, unit tested in
 * server/tests/FleetbaseReleaseCheckTest.php.
 */
final class ReleaseChecks
{
    private const OWN_NAMESPACE = 'Fleetbase\\Quickbooks\\';

    /**
     * Fleetbase classes the extension names that only newer releases have, with the package and
     * the first version of it that has each. The extension listens for them by name, so on an
     * older release they are simply never fired; the check expects them only where they exist.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const INTRODUCED = [
        'Fleetbase\\Ledger\\Events\\InvoiceStatusChanged' => ['fleetbase/ledger-api', '0.1.2'],
    ];

    /**
     * Fleetbase classes and events the extension names in a string, such as the models the
     * provider observes only when class_exists() is true. A rename upstream would turn that
     * part of the extension off without an error, so the check asks for each one.
     *
     * @return array<int, string> sorted, without this package's own classes
     */
    public static function externalClassNames(string $sourceDir): array
    {
        $names = [];
        foreach (self::phpFiles($sourceDir) as $file) {
            $source = (string) file_get_contents($file);
            preg_match_all('/[\'"](Fleetbase(?:\\\\\\\\[A-Za-z][A-Za-z0-9_]*)+)[\'"]/', $source, $found);
            foreach ($found[1] as $literal) {
                $name = str_replace('\\\\', '\\', $literal);
                if (str_starts_with($name, self::OWN_NAMESPACE) === false) {
                    $names[$name] = true;
                }
            }
        }
        $names = array_keys($names);
        sort($names);

        return $names;
    }

    /**
     * The names to expect in an install: a class listed in INTRODUCED is left out when the
     * installed version of its package is older. An unknown version (no package, or a branch)
     * keeps it, so a missing package is still reported.
     *
     * @param array<int, string>              $names
     * @param callable(string): (string|null) $installedVersion package name => version, or null
     *
     * @return array<int, string>
     */
    public static function expectedClassNames(array $names, callable $installedVersion): array
    {
        return array_values(array_filter($names, static function (string $name) use ($installedVersion): bool {
            if (isset(self::INTRODUCED[$name]) === false) {
                return true;
            }
            [$package, $since] = self::INTRODUCED[$name];
            $version           = ltrim((string) $installedVersion($package), 'vV');

            // A branch such as dev-main has no number to compare, so it is treated as unknown.
            return preg_match('/^\d/', $version) !== 1 || version_compare($version, $since, '>=');
        }));
    }

    /**
     * Routes the routes file declares with $router->get(...) or $router->post(...), comments left out.
     */
    public static function declaredRouteCount(string $routesPhp): int
    {
        $code = preg_replace('#^\s*//.*$#m', '', $routesPhp) ?? $routesPhp;

        return preg_match_all('/\$router->(?:get|post|put|patch|delete)\(/', $code);
    }

    /**
     * @return array<int, string> migration names as Laravel records them (file name without .php)
     */
    public static function migrationNames(string $migrationDir): array
    {
        $files = glob(rtrim($migrationDir, '/') . '/*.php');
        $names = array_map(
            static fn (string $file): string => basename($file, '.php'),
            $files === false ? [] : $files
        );
        sort($names);

        return $names;
    }

    /**
     * Permission names the extension's policies grant. fleetbase:create-permissions has to have
     * created each one, or the policies and roles grant nothing.
     *
     * @return array<int, string>
     */
    public static function policyPermissions(object $schema): array
    {
        $names = [];
        foreach ((array) ($schema->policies ?? []) as $policy) {
            foreach ((array) ($policy['permissions'] ?? []) as $permission) {
                $names[(string) $permission] = true;
            }
        }

        return array_keys($names);
    }

    /**
     * @param array<int, string> $expected
     * @param array<int, string> $actual
     *
     * @return array<int, string> the expected items not in $actual, in their order
     */
    public static function missing(array $expected, array $actual): array
    {
        return array_values(array_diff($expected, $actual));
    }

    /**
     * @return array<int, string>
     */
    private static function phpFiles(string $dir): array
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        );
        $files = [];
        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        return $files;
    }
}
