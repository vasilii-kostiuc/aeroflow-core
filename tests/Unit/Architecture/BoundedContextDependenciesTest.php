<?php

declare(strict_types=1);

namespace App\Tests\Unit\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class BoundedContextDependenciesTest extends TestCase
{
    /**
     * Bounded contexts and the SystemStatus observation module.
     *
     * @var list<string>
     */
    private const MODULES = [
        'Announcements',
        'AudioCatalog',
        'FlightOperations',
        'Localization',
        'SystemStatus',
        'UserAccess',
    ];

    /**
     * Shared code that knowingly depends on modules (task 039). A path ending with
     * "/" covers the whole directory.
     *
     * @var list<string>
     */
    private const SHARED_MODULE_DEPENDENTS = [
        // Maps every module's domain exceptions to HTTP statuses.
        'src/Shared/Api/Exception/DomainExceptionHttpStatusMapper.php',
        // Seeders and audio library maintenance spanning several modules.
        'src/Shared/Infrastructure/Console/',
    ];

    public function testBoundedContextsDoNotImportEachOtherOutsideIntegrationAdapters(): void
    {
        $actualViolations = [];

        foreach (self::MODULES as $module) {
            foreach ($this->phpFiles('src/'.$module) as $path => $contents) {
                if (str_contains($path, '/Infrastructure/Integration/')) {
                    continue;
                }

                foreach ($this->importedModuleClasses($contents, $module) as $import) {
                    $actualViolations[] = sprintf('%s -> %s', $path, $import);
                }
            }
        }

        sort($actualViolations);

        self::assertSame([], $actualViolations, sprintf(
            "Bounded contexts must interact through ports and integration adapters.\n"
            ."Actual dependencies:\n%s",
            implode("\n", $actualViolations),
        ));
    }

    public function testSharedDoesNotImportModules(): void
    {
        $actualViolations = [];

        foreach ($this->phpFiles('src/Shared') as $path => $contents) {
            if ($this->isKnownSharedModuleDependent($path)) {
                continue;
            }

            foreach ($this->importedModuleClasses($contents, null) as $import) {
                $actualViolations[] = sprintf('%s -> %s', $path, $import);
            }
        }

        sort($actualViolations);

        self::assertSame([], $actualViolations, sprintf(
            "Shared is the bottom layer and must not depend on modules.\n"
            ."Actual dependencies:\n%s",
            implode("\n", $actualViolations),
        ));
    }

    /**
     * @return iterable<string, string> project-relative path => file contents
     */
    private function phpFiles(string $directory): iterable
    {
        $projectDirectory = dirname(__DIR__, 3);
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($projectDirectory.'/'.$directory, FilesystemIterator::SKIP_DOTS),
        );

        foreach ($files as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $contents = file_get_contents($file->getPathname());
            if ($contents === false) {
                continue;
            }

            yield substr($file->getPathname(), strlen($projectDirectory) + 1) => $contents;
        }
    }

    private function isKnownSharedModuleDependent(string $path): bool
    {
        foreach (self::SHARED_MODULE_DEPENDENTS as $known) {
            if (str_ends_with($known, '/') ? str_starts_with($path, $known) : $path === $known) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function importedModuleClasses(string $contents, ?string $currentModule): array
    {
        preg_match_all(
            '/^use (App\\\\(?:'.implode('|', self::MODULES).')\\\\[^;]+);$/m',
            $contents,
            $matches,
        );

        return array_values(array_filter(
            $matches[1],
            static fn (string $import): bool => $currentModule === null
                || !str_starts_with($import, 'App\\'.$currentModule.'\\'),
        ));
    }
}
