<?php

namespace Tests\Feature\ThemeCanvas;

use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;
use SaaSPlatform\ThemeRuntime\Inspector\InspectorFieldRegistry;
use Tests\TestCase;

/**
 * ADR-091 host proof: adding a social icon to a header converted from authored
 * HTML/Tailwind must not empty the Content tab. The tab's repeater renders with
 * Alpine's x-for, which throws on a keyed bag or a scalar item — and a thrown
 * loop takes the whole tab down with it.
 *
 * The contract asserted here:
 *  - social_links and every other header repeater are indexed arrays
 *    (array_values), whatever shape the payload carried;
 *  - a newly added item carries every schema field with a valid default, so no
 *    control reads undefined;
 *  - the field registry reindexes a legacy keyed bag instead of rejecting it.
 */
class HeaderSocialRepeaterContractTest extends TestCase
{
    public function test_social_links_is_an_indexed_repeater_with_complete_defaults(): void
    {
        $field = SharedHeaderSchema::schema()['social_links'];

        $this->assertSame('repeater', $field['type']);
        $this->assertSame('array', $field['storage'], 'stored as an array, not a JSON string');
        $this->assertSame([], $field['default']);

        foreach (['url', 'label', 'network', 'custom_color'] as $key) {
            $this->assertArrayHasKey($key, $field['fields'], 'the item declares ' . $key);
            $this->assertArrayHasKey('default', $field['fields'][$key], $key . ' has a default');
        }
        $this->assertSame('auto', $field['fields']['network']['default']);
    }

    public function test_a_new_repeater_item_carries_every_field(): void
    {
        $fields = SharedHeaderSchema::schema()['social_links']['fields'];
        $item = InspectorFieldRegistry::newRepeaterItem($fields);

        $this->assertIsString($item['_id']);
        foreach (array_keys($fields) as $key) {
            $this->assertArrayHasKey($key, $item, 'a new item carries ' . $key);
            $this->assertNotSame(null, $item[$key]);
        }
        $this->assertSame('auto', $item['network']);
        $this->assertSame('#', $item['url']);
    }

    public function test_the_registry_reindexes_a_keyed_bag_instead_of_rejecting_it(): void
    {
        $field = SharedHeaderSchema::schema()['social_links'];

        // A PHP associative array serialises to a JSON object, which x-for
        // cannot iterate as a list.
        $value = InspectorFieldRegistry::normalizeValue($field, [
            'first' => ['url' => 'https://instagram.com/x', 'network' => 'instagram'],
            'second' => ['url' => 'https://t.me/x', 'network' => 'telegram'],
        ]);

        $this->assertSame([0, 1], array_keys($value), 'reindexed with array_values');
        $this->assertSame('instagram', $value[0]['network']);
        $this->assertSame('telegram', $value[1]['network']);
    }

    public function test_a_json_string_list_is_normalized_to_an_indexed_array(): void
    {
        $field = SharedHeaderSchema::schema()['social_links'];

        $value = InspectorFieldRegistry::normalizeValue($field, '[{"url":"https://t.me/x"}]');

        $this->assertSame([0], array_keys($value));
        $this->assertSame('https://t.me/x', $value[0]['url']);
    }

    public function test_every_header_repeater_has_a_usable_default_shape(): void
    {
        foreach (SharedHeaderSchema::schema() as $key => $field) {
            if (($field['type'] ?? null) !== 'repeater') {
                continue;
            }
            $this->assertIsArray($field['default'] ?? null, $key . ' defaults to an array');
            $this->assertIsArray($field['fields'] ?? null, $key . ' declares its item fields');

            $item = InspectorFieldRegistry::newRepeaterItem($field['fields']);
            foreach (array_keys($field['fields']) as $fieldKey) {
                $this->assertArrayHasKey($fieldKey, $item, $key . '.' . $fieldKey . ' is present on a new item');
            }
        }
    }
}
