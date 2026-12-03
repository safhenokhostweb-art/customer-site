<?php

namespace Tests\Feature\ThemeCanvas;

use Tests\TestCase;

/**
 * Phase 2 (Axis 1, part A) — the tenant must run the EXACT theme-runtime
 * package the platform ships. `composer.json` installs it from the sibling
 * checkout with `"symlink": false`, so the vendor copy is a plain directory
 * that can silently drift. This test is the CI guard: any byte difference
 * between the package source and the installed copy fails the build.
 *
 * It is skipped in environments where the sibling source checkout does not
 * exist (e.g. a packaged tenant deployment), so it never produces a false
 * failure there.
 */
class ThemeRuntimePackageDriftTest extends TestCase
{
    private const DIRS = ['src', 'resources', 'routes', 'config'];

    public function test_installed_theme_runtime_is_byte_identical_to_the_package_source(): void
    {
        $source = base_path('../saas-platform/packages/saas-platform/modules/theme-runtime');
        $vendor = base_path('vendor/saas-platform/modules-theme-runtime');

        if (!is_dir($source)) {
            $this->markTestSkipped('Sibling theme-runtime source checkout is not available.');
        }

        $this->assertDirectoryExists($vendor);

        $differences = [];

        foreach (self::DIRS as $dir) {
            $sourceDir = $source . DIRECTORY_SEPARATOR . $dir;
            if (!is_dir($sourceDir)) {
                continue;
            }

            foreach ($this->relativeFiles($sourceDir) as $relative) {
                $sourceFile = $sourceDir . DIRECTORY_SEPARATOR . $relative;
                $vendorFile = $vendor . DIRECTORY_SEPARATOR . $dir . DIRECTORY_SEPARATOR . $relative;

                if (!is_file($vendorFile)) {
                    $differences[] = "missing in vendor: {$dir}/{$relative}";
                    continue;
                }

                if (sha1_file($sourceFile) !== sha1_file($vendorFile)) {
                    $differences[] = "content differs: {$dir}/{$relative}";
                }
            }

            foreach ($this->relativeFiles($vendor . DIRECTORY_SEPARATOR . $dir) as $relative) {
                if (!is_file($sourceDir . DIRECTORY_SEPARATOR . $relative)) {
                    $differences[] = "extra in vendor: {$dir}/{$relative}";
                }
            }
        }

        $sourceComposer = $source . DIRECTORY_SEPARATOR . 'composer.json';
        $vendorComposer = $vendor . DIRECTORY_SEPARATOR . 'composer.json';
        if (is_file($sourceComposer) && is_file($vendorComposer)
            && sha1_file($sourceComposer) !== sha1_file($vendorComposer)) {
            $differences[] = 'content differs: composer.json';
        }

        $this->assertSame(
            [],
            $differences,
            "theme-runtime drift detected:\n" . implode("\n", $differences)
                . "\nRun the package sync (robocopy src/resources/routes/config + composer.json) before committing."
        );
    }

    /**
     * @return list<string>
     */
    private function relativeFiles(string $root): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $files[] = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            }
        }

        sort($files);

        return $files;
    }
}
