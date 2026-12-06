<?php

declare(strict_types=1);

use UAMSWeb\Aether\Tables\ServiceProvider;
use UAMSWeb\Aether\Tables\Tests\TestCase;

/**
 * Structural rules for `src/` that a review of one pull request cannot keep true.
 *
 * `arch()` reads direct references only: a class name built in a string, or reached by dynamic
 * dispatch, is not seen, and a language construct such as `die` or `eval` has no class to name
 * in a control. Each rule is followed by a control that names a class known to contain the
 * forbidden kind of reference, so a matcher that sees nothing fails the control, and by the
 * coverage check below, so a namespace that matches no class cannot pass the rule unnoticed.
 *
 * No rule names a vendor namespace prefix (`Illuminate`, `Statamic`, `Maatwebsite`): `arch()`
 * loads every class under a prefix it resolves, which costs about 13 to 18 seconds per
 * process for each of the first two, and loading a `Maatwebsite` class is a fatal error.
 *
 * @command  vendor/bin/pest tests/Unit/ArchitectureTest.php
 */

/**
 * The namespaces and classes the rules read, together every class under `src/`.
 *
 * @var array<int, string>
 */
$addOnCode = [
    ServiceProvider::class,
    'UAMSWeb\Aether\Tables\Imports',
    'UAMSWeb\Aether\Tables\Listeners',
    'UAMSWeb\Aether\Tables\Modifiers',
    'UAMSWeb\Aether\Tables\Services',
];

arch('the add-on code calls no debugging function')
    ->expect($addOnCode)
    ->not->toUse(['dd', 'dump', 'var_dump', 'print_r', 'var_export', 'ray']);

// Control: the matcher sees a function call where one is made
arch('the function check sees a function call where one is made')
    ->expect(ServiceProvider::class)
    ->toUse('file_get_contents');

arch('the add-on code uses no test class')
    ->expect($addOnCode)
    ->not->toUse('UAMSWeb\Aether\Tables\Tests');

// Control: the matcher sees a class of the test namespace where one is used
arch('the test namespace check sees a test class where one is used')
    ->expect(TestCase::class)
    ->toUse('UAMSWeb\Aether\Tables\Tests');

/**
 * Every class declared under `src/`, from each PHP file's PSR-4 path.
 *
 * @return array<int, string> The fully qualified class names.
 */
function addOnClasses(): array
{
    $root = dirname(__DIR__, 2).'/src/';
    $classes = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
            $classes[] = 'UAMSWeb\Aether\Tables\\'.str_replace(['/', '\\', '.php'], ['\\', '\\', ''], substr($file->getPathname(), strlen($root)));
        }
    }

    return $classes;
}

/**
 * Whether a class is the subject itself or sits under the subject namespace.
 *
 * @param  string  $class  A fully qualified class name.
 * @param  string  $subject  A class or a namespace.
 */
function isCoveredBy(string $class, string $subject): bool
{
    return $class === $subject || str_starts_with($class, $subject.'\\');
}

it('reads every class under src/ in the rules above', function () use ($addOnCode): void {
    // Keep each class that no listed class or namespace covers, as one in a new directory would be
    $unread = array_filter(addOnClasses(), fn (string $class): bool => array_filter($addOnCode, fn (string $subject): bool => isCoveredBy($class, $subject)) === []);

    // Expect every class to fall under a listed subject
    expect(array_values($unread))->toBe([]);
});

it('lists only subjects that cover a class under src/', function () use ($addOnCode): void {
    // Keep each listed subject that no class falls under, as a misspelled namespace would
    $classes = addOnClasses();
    $empty = array_filter($addOnCode, fn (string $subject): bool => array_filter($classes, fn (string $class): bool => isCoveredBy($class, $subject)) === []);

    // Expect no listed subject to match nothing
    expect(array_values($empty))->toBe([]);
});
