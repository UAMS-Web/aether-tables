<?php

declare(strict_types=1);

use Illuminate\Support\Arr;
use Statamic\Facades\Addon;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;
use UAMSWeb\Aether\Tables\ServiceProvider;
use UAMSWeb\Aether\Tables\Services\TableCellSanitizer;
use UAMSWeb\Aether\Tables\Tests\Support\Doubles\TriggerActivated;

/**
 * The add-on boots inside a minimal Statamic.
 *
 * @command  vendor/bin/pest tests/Integration/ServiceProviderTest.php
 */
it('is discovered by Statamic as an add-on', function (): void {
    // Expect the add-on among those Statamic booted
    expect(Addon::all()->map->package()->all())->toContain('uams-web/aether-tables');
});

it('publishes its config file under the tag the README names', function (): void {
    // Read the paths published under the config tag
    $paths = ServiceProvider::pathsToPublish(null, 'aether-tables-config');

    // Expect the package config to publish to the app's config directory
    expect(array_map(realpath(...), array_keys($paths)))->toBe([realpath(__DIR__.'/../../config/tables.php')])
        ->and(array_values($paths))->toBe([config_path('tables.php')]);
});

it('registers the sanitize_table_cell modifier and shares one sanitizer', function (): void {
    // Expect the modifier under its unchanged handle
    expect(app('statamic.modifiers')->has('sanitize_table_cell'))->toBeTrue()
        // Expect one shared sanitizer instance
        ->and(app(TableCellSanitizer::class))->toBe(app(TableCellSanitizer::class));
});

it('merges its defaults under the unchanged tables config key', function (): void {
    expect(config('tables.cell_sanitizer.cache_path'))->toBeString();
});

it('handles the paste and importer triggers when the configured trigger event is dispatched', function (): void {
    // Dispatch the configured event for the paste trigger and collect the listeners' responses
    $responses = event(new TriggerActivated(null, 'table_data_paste_trigger', ['table_data_paste' => 'a,b
1,2']));

    // Expect the paste listener's parsed table among them
    expect(array_filter($responses ?? []))->toContain(['table_data' => [['cells' => ['a', 'b']], ['cells' => ['1', '2']]]]);
});

/**
 * Boot a fresh copy of the add-on provider against the current config.
 *
 * `bootAddon()` is public, so the trigger and allowlist branches can be driven by
 * config without rebuilding the application.
 */
function bootProviderWith(mixed $triggerEvent, mixed $allowedContentModifiers): void
{
    config([
        'tables.trigger_event' => $triggerEvent,
        'statamic.antlers.allowedContentModifiers' => $allowedContentModifiers,
    ]);

    new ServiceProvider(app())->bootAddon();
}

it('listens with both triggers on the configured event', function (): void {
    // Boot against a distinct event name so the provider booted by the test case does not count
    bootProviderWith('aether-tables.test.event', null);

    // Expect the importer and the paste listener, one each
    expect(app('events')->getListeners('aether-tables.test.event'))->toHaveCount(2);
});

it('registers no listener when the trigger event is empty or unset', function (mixed $event): void {
    bootProviderWith($event, null);

    // Expect nothing under the empty name a mis-guarded string check would listen on
    expect(app('events')->hasListeners(''))->toBeFalse();
})->with([
    'unset' => [null],
    'empty string' => [''],
]);

it('allows the modifier on content beside the defaults when the host sets no list', function (): void {
    bootProviderWith(null, null);

    expect(config('statamic.antlers.allowedContentModifiers'))->toBe(['@default', 'sanitize_table_cell']);
});

it('appends the modifier to the host list and keeps the host entries', function (): void {
    bootProviderWith(null, ['strip_tags']);

    expect(config('statamic.antlers.allowedContentModifiers'))->toBe(['strip_tags', 'sanitize_table_cell']);
});

it('leaves a host list that already allows the modifier unchanged', function (): void {
    bootProviderWith(null, ['sanitize_table_cell', 'strip_tags']);

    expect(config('statamic.antlers.allowedContentModifiers'))->toBe(['sanitize_table_cell', 'strip_tags']);
});

it('leaves a host allowlist that is not a list unchanged', function (): void {
    bootProviderWith(null, '*');

    expect(config('statamic.antlers.allowedContentModifiers'))->toBe('*');
});

/**
 * The sets the registry offers in the text group, by handle.
 *
 * @return array<string, array<string, mixed>>
 */
function textSets(BlockRegistry $registry): array
{
    $group = $registry->grouped(BlockRegistry::SET)['text'] ?? [];

    /** @var array<string, array<string, mixed>> $sets */
    $sets = Arr::array($group, 'sets', []);

    return $sets;
}

/**
 * Run the provider's table set registration, as it runs once every provider has registered.
 *
 * @param  string|null  $directory  A page builder registry directory to read instead of the installed one.
 */
function runTableSetRegistration(?string $directory = null): void
{
    $provider = app()->getProvider(ServiceProvider::class);
    if (! $provider instanceof ServiceProvider) {
        throw new RuntimeException('The add-on provider is not registered.');
    }

    if ($directory !== null) {
        new ReflectionProperty($provider, 'pageBuilderRegistryDirectory')->setValue($provider, $directory);
    }

    new ReflectionMethod($provider, 'registerTableSet')->invoke($provider);
}

it('leaves the table set to a page builder whose shipped list names it', function (): void {
    // Point the provider at a page builder set list that names the set, as a release before v0.5.0 ships it,
    // and give the container an empty registry, as when this provider runs before the page builder fills it
    $directory = sys_get_temp_dir().'/tables-pb-'.uniqid();
    mkdir($directory);
    file_put_contents($directory.'/sets.json', '{"table": {}}');
    $registry = new BlockRegistry;
    app()->instance(BlockRegistry::class, $registry);

    // Run the registration
    runTableSetRegistration($directory);
    unlink($directory.'/sets.json');
    rmdir($directory);

    // Expect no registration here, so the page builder's later registration of the set does not collide
    expect($registry->handles(BlockRegistry::SET))->not->toContain('table');
    $registry->registerSet('table', 'aether-page-builder::uamsweb_set_table', ['group' => 'text', 'order' => 20]);
    expect(textSets($registry)['table']['fields'] ?? null)->toBe([['import' => 'aether-page-builder::uamsweb_set_table']]);
});

it('registers the table set under its own fieldset once the page builder no longer ships it', function (): void {
    // Point the provider at a page builder set list that omits the set
    $directory = sys_get_temp_dir().'/tables-pb-'.uniqid();
    mkdir($directory);
    file_put_contents($directory.'/sets.json', '{}');
    $registry = new BlockRegistry;
    app()->instance(BlockRegistry::class, $registry);

    // Run the registration
    runTableSetRegistration($directory);
    unlink($directory.'/sets.json');
    rmdir($directory);

    // Expect this add-on's fieldset and the picker entry the site shows today
    expect(textSets($registry)['table'] ?? null)->toBe([
        'display' => 'Table',
        'instructions' => 'Add a data table with headers, rows and columns.',
        'icon' => 'layout-grid-dots',
        'fields' => [['import' => 'aether-tables::uamsweb_set_table']],
    ]);
});

it('registers the table set when the page builder list cannot be read', function (): void {
    // Point the provider at a directory with no set list
    $directory = sys_get_temp_dir().'/tables-pb-'.uniqid();
    mkdir($directory);
    $registry = new BlockRegistry;
    app()->instance(BlockRegistry::class, $registry);

    // Run the registration
    runTableSetRegistration($directory);
    rmdir($directory);

    // Expect the set under this add-on's fieldset rather than none
    expect($registry->handles(BlockRegistry::SET))->toContain('table');
});

it('leaves the set alone when the registry already holds it', function (): void {
    // Give the container a registry already holding the page builder's own registration of the set
    $registry = new BlockRegistry;
    $registry->registerSet('table', 'aether-page-builder::uamsweb_set_table', ['group' => 'text', 'order' => 20]);

    app()->instance(BlockRegistry::class, $registry);

    // Run the registration again against a set list that omits it, so only the registry can stop it
    $directory = sys_get_temp_dir().'/tables-pb-'.uniqid();
    mkdir($directory);
    file_put_contents($directory.'/sets.json', '{}');
    runTableSetRegistration($directory);
    unlink($directory.'/sets.json');
    rmdir($directory);

    // Expect the page builder's fieldset to stand, and no exception from a refused second fieldset
    expect(textSets($registry)['table']['fields'] ?? null)->toBe([['import' => 'aether-page-builder::uamsweb_set_table']]);
});

it('registers the table set from register() once the application has booted', function (): void {
    // Point a provider at a page builder set list that omits the set, and give the container an empty registry
    $directory = sys_get_temp_dir().'/tables-pb-'.uniqid();
    mkdir($directory);
    file_put_contents($directory.'/sets.json', '{}');
    $registry = new BlockRegistry;
    app()->instance(BlockRegistry::class, $registry);
    $provider = new class(app()) extends ServiceProvider
    {
        public string $directory = '';

        #[Override]
        protected function shippedRegistryDirectory(): string
        {
            return $this->directory;
        }
    };
    $provider->directory = $directory;

    // Register it; the application is already booted, so the queued registration runs at once
    $provider->register();
    unlink($directory.'/sets.json');
    rmdir($directory);

    // Expect the set registered by the queued callback
    expect($registry->handles(BlockRegistry::SET))->toContain('table');
});

it('lists the table set between the sets ordered either side of it', function (): void {
    // Register one set ordered just before the table set and one just after, named so a tie would sort them wrongly
    $directory = sys_get_temp_dir().'/tables-pb-'.uniqid();
    mkdir($directory);
    file_put_contents($directory.'/sets.json', '{}');
    $registry = new BlockRegistry;
    $registry->registerSet('after_table', 'x::after_table', ['group' => 'text', 'order' => 19, 'display' => 'Zed']);
    $registry->registerSet('before_table', 'x::before_table', ['group' => 'text', 'order' => 21, 'display' => 'Aaa']);

    app()->instance(BlockRegistry::class, $registry);

    // Run the registration
    runTableSetRegistration($directory);
    unlink($directory.'/sets.json');
    rmdir($directory);

    // Expect the picker order the page builder's own copy gives it: order 19, then 20, then 21
    expect(array_keys(textSets($registry)))->toBe(['after_table', 'table', 'before_table']);
});

it('finds the installed page builder registry directory by default', function (): void {
    // Read the directory the provider derives from the registry class
    $provider = app()->getProvider(ServiceProvider::class);
    if (! $provider instanceof ServiceProvider) {
        throw new RuntimeException('The add-on provider is not registered.');
    }

    $directory = new ReflectionMethod($provider, 'shippedRegistryDirectory')->invoke($provider);
    if (! is_string($directory)) {
        throw new RuntimeException('The registry directory is not a string.');
    }

    // Expect the directory holding the page builder's shipped set list
    expect(is_file($directory.'/sets.json'))->toBeTrue();
});
