<?php

declare(strict_types=1);

use Statamic\Facades\Blueprint;
use Statamic\Fields\Blueprint as FieldsBlueprint;
use Statamic\Fields\Field;
use Statamic\Fields\FieldsetRepository;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;
use UAMSWeb\Aether\Shared\ServiceProvider as SharedServiceProvider;
use UAMSWeb\Aether\Tables\ServiceProvider;

/**
 * The add-on serves the `tables` collection's blueprint with the handle and field handles the site uses.
 *
 * The blueprint names the host's `uamsweb_computed_content_usage` fieldset by its bare handle, and the
 * page builder's common block fieldset still reads the host's `uamsweb_common`; `tests/Fixtures/HostFieldsets/`
 * stands in for both. The Table set names its shared fields as `aether-shared::uamsweb_common`, which
 * `uams-web/aether-shared` serves. The table fieldsets (`uamsweb_common_table`, `uamsweb_common_table_features` and
 * `uamsweb_common_table_style`) are the add-on's own and are named `aether-tables::`. The blueprint
 * imports the common block fieldset from the page builder as `aether-page-builder::uamsweb_common_block`.
 *
 * @command  vendor/bin/pest tests/Integration/TablesCollectionTest.php
 */
beforeEach(function (): void {
    // Read host fieldsets from the stand-ins, as the host would from its own directory
    app(FieldsetRepository::class)->setDirectory(__DIR__.'/../Fixtures/HostFieldsets');

    // Serve the shared add-on's fieldsets under its namespace, where Statamic registers them in a host
    app(FieldsetRepository::class)->addNamespace(
        'aether-shared',
        dirname((string) new ReflectionClass(SharedServiceProvider::class)->getFileName(), 2).'/resources/fieldsets',
    );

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

it('serves each fieldset as pinned: moved from uams-statamic@4fc645a49, bar the noted edits', function (string $path, string $hash): void {
    // Expect the add-on's copy of each moved file to be the one pinned; the features fieldset and
    // the set differ from the host copies only by the edits the decision log names
    expect(hash_file('sha256', dirname(__DIR__, 2).'/'.$path))->toBe($hash);
})->with([
    'common table' => ['resources/fieldsets/uamsweb_common_table.yaml', 'b47d49d30fd062f3dfaf7c636b60f11afd8f9aec50871b171722f8b5b72072e2'],
    'table features' => ['resources/fieldsets/uamsweb_common_table_features.yaml', '4bd38eaf1ea39d9710a2ca38fa469427f8d274ee55b08d55e00f7ce838429556'],
    'table style' => ['resources/fieldsets/uamsweb_common_table_style.yaml', '7e20b7edcc49fc5ad21620fa6943d9781252d0cacf78501545f631c4c0fae136'],
    'set' => ['resources/fieldsets/uamsweb_set_table.yaml', 'cf5f8ae2cdc1a40305b640c7dd35369ae1da73de79d49b8440012ae8d27aa584'],
]);

it('serves each moved fieldset from the add-on under the handles the site used', function (string $fieldset, array $handles): void {
    // Resolve the fieldset through the add-on's namespace, as Statamic does for a namespaced handle
    $resolved = app(FieldsetRepository::class)->find('aether-tables::'.$fieldset);

    // Expect every handle the host served, unchanged and in order
    expect($resolved?->fields()->all()->keys()->all())->toBe($handles);
})->with([
    'common table' => ['uamsweb_common_table', ['caption', 'first_row_headers', 'first_column_headers', 'last_row_footers', 'table_data']],
    'table features' => ['uamsweb_common_table_features', [
        'sorting_enable', 'search_enable', 'pagination_enable', 'pagination_count', 'pagination_change_enable',
        'info_enable', 'horizontal_scroll_enable', 'column_filter_enable', 'column_filter_columns',
        'responsive_stack_enable', 'responsive_stack_breakpoint',
    ]],
    'table style' => ['uamsweb_common_table_style', ['striped', 'fixed_width_table_cells', 'row_hover_highlighting']],
]);

it('serves the blueprint table fields from the add-on, with the real field types', function (): void {
    // Read the fields the blueprint resolves; the host stand-ins no longer define any table field
    /** @var FieldsBlueprint $blueprint */
    $blueprint = Blueprint::in('collections.tables')->get('table');
    $types = $blueprint->fields()->all()->map(fn (mixed $field): mixed => $field instanceof Field ? $field->type() : null);

    // Expect the add-on's definitions, not a stand-in text field
    expect($types->only(['table_data', 'striped', 'responsive_stack_breakpoint', 'pagination_count'])->all())->toBe([
        'table_data' => 'table',
        'striped' => 'toggle',
        'pagination_count' => 'integer',
        'responsive_stack_breakpoint' => 'select',
    ]);
});

it('leaves no table fieldset in the host stand-ins', function (string $fieldset): void {
    // Expect the stand-in directory to hold none of the fieldsets the add-on now serves
    expect(is_file(__DIR__.'/../Fixtures/HostFieldsets/'.$fieldset.'.yaml'))->toBeFalse();
})->with(['uamsweb_common_table', 'uamsweb_common_table_features', 'uamsweb_common_table_style']);

it('loads the Table set fieldset with the fields the registry offers', function (): void {
    // Resolve the fieldset the registered set imports, as Statamic does for a namespaced handle
    $fieldset = app(FieldsetRepository::class)->find('aether-tables::uamsweb_set_table');

    // Expect its title and the field that decides how the table is defined
    expect($fieldset?->title())->toBe('UAMSWeb Bard Set, Table')
        ->and($fieldset?->fields()->all()->keys()->all())->toContain('create_query', 'table_entry', 'table_data');
});

it('serves the shared fields the Table set references from aether-shared, with the real field types', function (): void {
    // Resolve the set through the add-on's namespace, which resolves each shared field it imports
    $fieldset = app(FieldsetRepository::class)->find('aether-tables::uamsweb_set_table');
    $types = $fieldset?->fields()->all()->map(fn (mixed $field): mixed => $field instanceof Field ? $field->type() : null);

    // Expect the shared definitions, not the stand-in's text fields
    expect($types?->only(['heading_query', 'heading_level', 'description_query', 'align'])->all())->toBe([
        'heading_query' => 'true_false',
        'heading_level' => 'select',
        'description_query' => 'true_false',
        'align' => 'button_group',
    ]);
});

it('names every shared field by the aether-shared namespace and none by a bare handle', function (): void {
    // Read the set's source, where each reference to a shared field is written
    $source = (string) file_get_contents(dirname(__DIR__, 2).'/resources/fieldsets/uamsweb_set_table.yaml');

    // Expect four prefixed references and no bare one
    expect(substr_count($source, 'field: aether-shared::uamsweb_common.'))->toBe(4)
        ->and(preg_match('/field:\s*uamsweb_common\./', $source))->toBe(0);
});
