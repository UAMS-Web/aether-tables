<?php

declare(strict_types=1);

use Statamic\Facades\Blueprint;
use Statamic\Fields\Blueprint as FieldsBlueprint;
use Statamic\Fields\Field;
use Statamic\Fields\FieldsetRepository;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;
use UAMSWeb\Aether\Tables\ServiceProvider;

/**
 * The add-on serves the `tables` collection's blueprint with the handle and field handles the site uses.
 *
 * The blueprint and the Table set name the host's fieldsets by their bare handles
 * (`uamsweb_common`, `uamsweb_common_table`, `uamsweb_common_table_features`,
 * `uamsweb_common_table_style` and `uamsweb_computed_content_usage`);
 * `tests/Fixtures/HostFieldsets/` stands in for them. The blueprint imports the common block
 * fieldset from the page builder as `aether-page-builder::uamsweb_common_block`.
 *
 * @command  vendor/bin/pest tests/Integration/TablesCollectionTest.php
 */
beforeEach(function (): void {
    // Read host fieldsets from the stand-ins, as the host would from its own directory
    app(FieldsetRepository::class)->setDirectory(__DIR__.'/../Fixtures/HostFieldsets');

    // Serve the page builder's own fieldsets under its namespace, where its provider registers them in a host
    app(FieldsetRepository::class)->addNamespace(
        'aether-page-builder',
        dirname((string) new ReflectionClass(BlockRegistry::class)->getFileName(), 2).'/resources/fieldsets',
    );
});

/**
 * The field handles of the blueprint that the importer, the triggers and stored entries refer to.
 *
 * @return array<int, int|string> Every field handle in the `table` blueprint, in blueprint order.
 */
function tablesBlueprintFieldHandles(): array
{
    /** @var FieldsBlueprint $blueprint */
    $blueprint = Blueprint::in('collections.tables')->get('table');

    return $blueprint->fields()->all()->keys()->values()->all();
}

it('serves the one tables blueprint under its existing handle', function (): void {
    // Read the handles Statamic resolves for the collection's blueprint namespace
    $handles = Blueprint::in('collections.tables')->map->handle()->values()->all();

    // Expect exactly the one handle the site used, not renamed
    expect($handles)->toBe(['table']);
});

it('serves the blueprint from the add-on, not the host', function (): void {
    // Resolve the blueprint's file through the namespace
    /** @var FieldsBlueprint $blueprint */
    $blueprint = Blueprint::in('collections.tables')->get('table');

    // Expect the add-on's collection blueprint directory to hold it
    expect($blueprint->title())->toBe('Table')
        ->and(is_file(ServiceProvider::collectionBlueprintPath().'/table.yaml'))->toBeTrue();
});

it('keeps every field handle the importer and the triggers read', function (): void {
    // Expect the spreadsheet, paste and table-data handles the listeners and stored entries name
    expect(tablesBlueprintFieldHandles())->toContain(
        'title',
        'description',
        'table_data_importer',
        'table_data_importer_trigger',
        'table_data_paste',
        'table_data_paste_trigger',
        'table_data',
        'caption',
        'first_row_headers',
        'first_column_headers',
        'last_row_footers',
        'slug',
    );
});

it('points each trigger at the field it reads', function (string $trigger, string $related): void {
    // Read the trigger field's config
    /** @var FieldsBlueprint $blueprint */
    $blueprint = Blueprint::in('collections.tables')->get('table');
    $field = $blueprint->fields()->all()->get($trigger);

    // Expect the trigger to name the source field its listener reads
    expect($field instanceof Field ? $field->get('related_field') : null)->toBe($related);
})->with([
    'spreadsheet import' => ['table_data_importer_trigger', 'table_data_importer'],
    'paste' => ['table_data_paste_trigger', 'table_data_paste'],
]);

it('resolves the blueprint fields with the page builder common block fieldset and no host copy of it', function (): void {
    // Read the fields, which resolves each imported fieldset; a missing one throws
    $handles = tablesBlueprintFieldHandles();

    // Expect the description field, imported from the page builder's namespaced fieldset
    expect($handles)->toContain('description')
        ->and(is_file(__DIR__.'/../Fixtures/HostFieldsets/uamsweb_common_block.yaml'))->toBeFalse();
});

it('serves the set byte for byte as it was in uams-statamic@6dd3bb2', function (string $path, string $hash): void {
    // Expect the add-on's copy of the file moved from the host to be unchanged
    expect(hash_file('sha256', dirname(__DIR__, 2).'/'.$path))->toBe($hash);
})->with([
    'set' => ['resources/fieldsets/uamsweb_set_table.yaml', '36f96360ba35592bb740c83943b8404eccda2b6557a444e77dd38fe87fb9b2d8'],
]);

it('loads the Table set fieldset with the fields the registry offers', function (): void {
    // Resolve the fieldset the registered set imports, as Statamic does for a namespaced handle
    $fieldset = app(FieldsetRepository::class)->find('aether-tables::uamsweb_set_table');

    // Expect its title and the field that decides how the table is defined
    expect($fieldset?->title())->toBe('UAMSWeb Bard Set, Table')
        ->and($fieldset?->fields()->all()->keys()->all())->toContain('create_query', 'table_entry', 'table_data');
});
