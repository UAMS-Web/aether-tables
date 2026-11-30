<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Tables;

use Illuminate\Support\Facades\Event;
use Statamic\Facades\Blueprint;
use Statamic\Modifiers\Modifier;
use Statamic\Providers\AddonServiceProvider;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;
use UAMSWeb\Aether\Tables\Listeners\HandlePasteTableDataTrigger;
use UAMSWeb\Aether\Tables\Listeners\HandleTableDataImporterTrigger;
use UAMSWeb\Aether\Tables\Modifiers\SanitizeTableCell;
use UAMSWeb\Aether\Tables\Services\TableCellSanitizer;

/**
 * Service provider for the add-on.
 *
 * The host application discovers it through `extra.laravel.providers` in
 * `composer.json`. It registers the `sanitize_table_cell` modifier, shares one
 * table-cell sanitizer, and listens for the host's trigger event to handle the
 * table paste and spreadsheet-import triggers.
 */
class ServiceProvider extends AddonServiceProvider
{
    /**
     * The handle of the collection whose blueprint this add-on serves.
     */
    public const string COLLECTION = 'tables';

    /**
     * The handle the table Bard set is registered under.
     */
    public const string TABLE_SET = 'table';

    /**
     * The namespaced fieldset that defines the table Bard set.
     */
    public const string TABLE_SET_FIELDSET = 'aether-tables::uamsweb_set_table';

    /**
     * The directory of the page builder's shipped registry data, which names the sets it registers itself.
     */
    private string $pageBuilderRegistryDirectory;

    /**
     * Antlers modifiers this add-on provides.
     *
     * @var list<class-string<Modifier>>
     */
    // The coverage driver attributes no executable line to a property default, so a mutant
    // here is reported uncovered whatever the tests assert; ServiceProviderTest pins the
    // registered modifier.
    // @pest-mutate-ignore: RemoveArrayItem
    protected $modifiers = [
        SanitizeTableCell::class,
    ];

    /**
     * The add-on merges and publishes its config itself, under the `tables` key
     * the sanitizer has always read, rather than under the package handle.
     *
     * @var bool
     */
    // A property default carries no executable line for the coverage driver; ServiceProviderTest
    // pins the unchanged `tables` key and the publish tag this setting stands in for.
    // @pest-mutate-ignore: FalseToTrue
    protected $config = false;

    /**
     * The Vite build of the Control Panel assets. `input` and `publicDirectory`
     * must match `vite.config.js`; the built files are committed under
     * `resources/dist`.
     *
     * @var array{input: list<string>, publicDirectory: string}
     */
    // A property default carries no executable line for the coverage driver; ViteBuildTest pins
    // these inputs and the output directory against vite.config.js and the committed manifest.
    // @pest-mutate-ignore: RemoveArrayItem
    protected $vite = [
        'input' => [
            'resources/js/cp.js',
            'resources/css/cp.css',
        ],
        'publicDirectory' => 'resources/dist',
    ];

    /**
     * Register the config defaults and share the sanitizer, so its compiled
     * HTML definition is built once and reused across every cell in a request.
     */
    public function register(): void
    {
        // Merge the defaults under the `tables` key; the host's own keys win
        $this->mergeConfigFrom(__DIR__.'/../config/tables.php', 'tables');

        // Share one sanitizer
        $this->app->singleton(TableCellSanitizer::class);

        // Find the page builder's shipped registry data, which names the sets it registers itself
        $this->pageBuilderRegistryDirectory = $this->shippedRegistryDirectory();

        // Register the set once every provider has registered
        $this->app->booted(fn () => $this->registerTableSet());
    }

    /**
     * Boot the add-on once Statamic has booted.
     */
    public function bootAddon(): void
    {
        // Serve the blueprint as the collection's own, with its handle unchanged
        Blueprint::addNamespace('collections.'.self::COLLECTION, self::collectionBlueprintPath());

        // Offer the config file for publishing to the host's config directory
        $this->publishes([
            __DIR__.'/../config/tables.php' => config_path('tables.php'),
        ], 'aether-tables-config');

        // Allow the modifier on user content. Statamic runs only an allowlisted
        // modifier on content data and otherwise skips it, silently returning the
        // raw value; its default allowlist includes modifiers under `App\Modifiers`
        // but not an add-on's. Table cells are content data, so without this the
        // sanitizer would not run and a cell would render without sanitizing.
        $this->allowModifierOnContent('sanitize_table_cell');

        // Listen for the host's trigger event, when the host names one
        $event = config('tables.trigger_event');

        if (is_string($event) && $event !== '') {
            Event::listen($event, HandleTableDataImporterTrigger::class);
            Event::listen($event, HandlePasteTableDataTrigger::class);
        }
    }

    /**
     * The directory holding the `tables` collection's blueprint.
     */
    public static function collectionBlueprintPath(): string
    {
        return __DIR__.'/../resources/collection-blueprints/'.self::COLLECTION;
    }

    /**
     * The directory of the installed page builder's shipped registry data.
     */
    protected function shippedRegistryDirectory(): string
    {
        // A class loaded from disk always has a file name; the cast narrows `string|false` for analysis
        // @pest-mutate-ignore: RemoveStringCast
        return dirname((string) new \ReflectionClass(BlockRegistry::class)->getFileName(), 2).'/resources/registry';
    }

    /**
     * Register the table Bard set with the page builder.
     *
     * A page builder release that still ships the set registers it under its own copy of
     * the fieldset, and the registry refuses a second fieldset for a handle, whichever
     * registers first. This provider can run before or after the page builder fills its
     * registry, so the registry alone cannot say whether the page builder will register the
     * set; the page builder's shipped `sets.json` does. The set is left alone when either
     * names it. Both copies define the same fields.
     */
    private function registerTableSet(): void
    {
        // Leave the set to the page builder release that registers it
        $registry = $this->app->make(BlockRegistry::class);
        if (in_array(self::TABLE_SET, $registry->handles(BlockRegistry::SET), true) || $this->pageBuilderShipsTableSet()) {
            return;
        }

        // Register the set under this add-on's fieldset, with the picker entry the site shows today
        // (the registry derives the display name `Table` from the handle)
        $registry->registerSet(self::TABLE_SET, self::TABLE_SET_FIELDSET, [
            'instructions' => 'Add a data table with headers, rows and columns.',
            'icon' => 'layout-grid-dots',
            'group' => 'text',
            'order' => 20,
        ]);
    }

    /**
     * Whether the installed page builder registers the table set by default.
     *
     * @return bool True when its `sets.json` names the handle.
     */
    private function pageBuilderShipsTableSet(): bool
    {
        // Read the page builder's shipped set list, from the directory its default registrations read
        $file = $this->pageBuilderRegistryDirectory.'/sets.json';
        // A file `is_file` accepts is read whole; the cast narrows `string|false` for analysis
        // @pest-mutate-ignore: RemoveStringCast
        $sets = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($sets) && array_key_exists(self::TABLE_SET, $sets);
    }

    /**
     * Add a modifier handle to Statamic's allowlist for modifiers run on content.
     *
     * Leaves a host's own list intact: an unset list becomes the defaults plus the
     * handle, and a configured list gains the handle if it lacks it.
     *
     * @param  string  $handle  The modifier handle to allow.
     */
    private function allowModifierOnContent(string $handle): void
    {
        // Read the host's list; unset means Statamic's defaults
        $configured = config('statamic.antlers.allowedContentModifiers') ?? ['@default'];

        // Keep a list that already allows the handle
        if (! is_array($configured) || in_array($handle, $configured, true)) {
            return;
        }

        // Append the handle to the list
        config(['statamic.antlers.allowedContentModifiers' => [...$configured, $handle]]);
    }
}
