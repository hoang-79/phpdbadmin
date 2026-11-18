<?php

namespace Tests\Unit\Services\Catalog;

use App\Services\Catalog\NameGroups;
use PHPUnit\Framework\TestCase;

/**
 * Gruppen im Navigator nach dem Namensanfang bis zum ersten «_» (wie phpMyAdmin): erst ab zwei Namen, der Name ohne
 * Trennzeichen in der Gruppe gleichen Namens, flach, wenn alles in eine Gruppe fiele.
 */
class NameGroupsTest extends TestCase
{
    public function test_names_with_a_shared_prefix_form_a_group_in_the_order_of_their_first_name(): void
    {
        $entries = NameGroups::of(['basalto_test', 'basalto_test_ci', 'clauxi', 'clauxihq', 'fristo', 'fristo_testing', 'hws_init', 'krelora']);

        $this->assertSame([
            ['group' => 'basalto', 'names' => ['basalto_test', 'basalto_test_ci']],
            ['group' => null, 'names' => ['clauxi']],
            ['group' => null, 'names' => ['clauxihq']],
            ['group' => 'fristo', 'names' => ['fristo', 'fristo_testing']],
            ['group' => null, 'names' => ['hws_init']],
            ['group' => null, 'names' => ['krelora']],
        ], $entries);
    }

    public function test_a_list_that_would_fall_into_one_group_stays_flat(): void
    {
        $this->assertSame([
            ['group' => null, 'names' => ['shop']],
            ['group' => null, 'names' => ['shop_test']],
        ], NameGroups::of(['shop', 'shop_test']));
        $this->assertSame([['group' => null, 'names' => ['main']]], NameGroups::of(['main']));
        $this->assertSame([], NameGroups::of([]));
    }

    public function test_a_leading_separator_and_numeric_prefixes_are_names_like_any_other(): void
    {
        $this->assertSame([
            ['group' => null, 'names' => ['_tmp']],
            ['group' => null, 'names' => ['_tmp_alt']],
            ['group' => '2024', 'names' => ['2024_a', '2024_b']],
        ], NameGroups::of(['_tmp', '_tmp_alt', '2024_a', '2024_b']));
    }
}
