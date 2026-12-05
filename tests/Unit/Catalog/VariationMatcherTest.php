<?php

namespace Tests\Unit\Catalog;

use App\Support\Catalog\VariationMatcher;
use PHPUnit\Framework\TestCase;

/**
 * Which stored Variation each posted row of a product save is: by id, then SKU, then option
 * values, else new. Plain arrays in and out; no database.
 */
class VariationMatcherTest extends TestCase
{
    /** Two stored Variations of one product: Red (id 11) and Blue (id 12). */
    private function stored(): array
    {
        return [
            ['id' => 11, 'sku' => 'DEMO-001-RED', 'values' => [101]],
            ['id' => 12, 'sku' => 'DEMO-001-BLUE', 'values' => [102]],
        ];
    }

    public function test_a_row_with_a_stored_id_is_that_variation(): void
    {
        $match = VariationMatcher::match($this->stored(), [
            ['id' => 12, 'sku' => 'DEMO-001-CHANGED', 'values' => [103]],
        ]);

        $this->assertSame([0 => 12], $match->matches);
        $this->assertSame([0 => VariationMatcher::BY_ID], $match->reasons);
        $this->assertSame([11], $match->unmatched);
    }

    public function test_an_id_posted_as_a_string_still_matches(): void
    {
        $match = VariationMatcher::match($this->stored(), [['id' => '11', 'sku' => '', 'values' => []]]);

        $this->assertSame(11, $match->idFor(0));
    }

    public function test_a_row_matches_by_sku_ignoring_case_and_surrounding_spaces(): void
    {
        $match = VariationMatcher::match($this->stored(), [
            ['sku' => '  demo-001-blue ', 'values' => [999]],
            ['sku' => 'DEMO-001-RED', 'values' => []],
        ]);

        $this->assertSame([0 => 12, 1 => 11], $match->matches);
        $this->assertSame([0 => VariationMatcher::BY_SKU, 1 => VariationMatcher::BY_SKU], $match->reasons);
        $this->assertSame([], $match->unmatched);
    }

    public function test_an_exact_sku_wins_over_one_that_differs_only_in_case(): void
    {
        $stored = [
            ['id' => 11, 'sku' => 'demo-001', 'values' => [101]],
            ['id' => 12, 'sku' => 'DEMO-001', 'values' => [102]],
        ];

        // The case-folded pass would hand the first row id 11, the lower one; the exact pass
        // runs first, so each row finds the SKU it really carries, in either posted order.
        $match = VariationMatcher::match($stored, [['sku' => 'DEMO-001'], ['sku' => 'demo-001']]);
        $this->assertSame([0 => 12, 1 => 11], $match->matches);

        $match = VariationMatcher::match($stored, [['sku' => 'demo-001'], ['sku' => 'DEMO-001']]);
        $this->assertSame([0 => 11, 1 => 12], $match->matches);
    }

    public function test_a_blank_sku_matches_nothing(): void
    {
        $stored = [['id' => 11, 'sku' => '', 'values' => [101]], ['id' => 12, 'sku' => null, 'values' => [102]]];

        $match = VariationMatcher::match($stored, [['sku' => '   ', 'values' => []], ['sku' => null]]);

        $this->assertSame([0 => null, 1 => null], $match->matches);
        $this->assertSame([11, 12], $match->unmatched);
    }

    public function test_a_row_matches_by_its_option_values_in_any_order(): void
    {
        $stored = [
            ['id' => 21, 'sku' => '', 'values' => ['size:s', 'color:red']],
            ['id' => 22, 'sku' => '', 'values' => ['size:m', 'color:red']],
        ];

        $match = VariationMatcher::match($stored, [
            ['sku' => '', 'values' => ['color:red', 'size:m']],
            ['sku' => '', 'values' => ['color:red', 'size:s']],
        ]);

        $this->assertSame([0 => 22, 1 => 21], $match->matches);
        $this->assertSame([0 => VariationMatcher::BY_VALUES, 1 => VariationMatcher::BY_VALUES], $match->reasons);
    }

    public function test_integer_and_string_value_ids_are_the_same_value(): void
    {
        $match = VariationMatcher::match([['id' => 5, 'sku' => null, 'values' => [7, 3]]], [['values' => ['3', '7']]]);

        $this->assertSame(5, $match->idFor(0));
    }

    public function test_a_row_that_matches_nothing_is_new(): void
    {
        $match = VariationMatcher::match($this->stored(), [
            ['sku' => 'DEMO-001-GREEN', 'values' => [103]],
            ['sku' => 'DEMO-001-RED', 'values' => [101]],
        ]);

        $this->assertNull($match->idFor(0));
        $this->assertNull($match->reasons[0]);
        $this->assertSame(11, $match->idFor(1));
        $this->assertSame([12], $match->unmatched);
    }

    public function test_a_stored_variation_no_row_names_is_left_for_removal(): void
    {
        $match = VariationMatcher::match($this->stored(), [['id' => 11, 'sku' => 'DEMO-001-RED', 'values' => [101]]]);

        $this->assertSame([12], $match->unmatched);
        $this->assertSame([11], $match->kept());
    }

    public function test_no_rows_leave_every_stored_variation_unmatched(): void
    {
        $this->assertSame([11, 12], VariationMatcher::match($this->stored(), [])->unmatched);
    }

    public function test_a_row_removed_and_added_back_in_one_save_keeps_its_id(): void
    {
        // The re-added row comes back with no id and, here, no SKU: its option values alone
        // say it is the same Variation, so its specials, costs and links stay with it.
        $match = VariationMatcher::match($this->stored(), [
            ['id' => 11, 'sku' => 'DEMO-001-RED', 'values' => [101]],
            ['sku' => '', 'values' => [102]],
        ]);

        $this->assertSame([0 => 11, 1 => 12], $match->matches);
        $this->assertSame(VariationMatcher::BY_VALUES, $match->reasons[1]);
        $this->assertSame([], $match->unmatched);
    }

    public function test_two_stored_variations_with_the_same_values_go_lowest_id_first(): void
    {
        $stored = [
            ['id' => 32, 'sku' => '', 'values' => [101]],
            ['id' => 31, 'sku' => '', 'values' => [101]],
        ];

        $match = VariationMatcher::match($stored, [['values' => [101]], ['values' => [101]], ['values' => [101]]]);

        $this->assertSame([0 => 31, 1 => 32, 2 => null], $match->matches);
        $this->assertSame([], $match->unmatched);

        $one = VariationMatcher::match($stored, [['values' => [101]]]);
        $this->assertSame([0 => 31], $one->matches);
        $this->assertSame([32], $one->unmatched);
    }

    public function test_a_sku_match_beats_a_values_match_whatever_the_row_order(): void
    {
        // Row "a" has no SKU and Red's values; row "b" carries Red's SKU with Blue's values.
        // The SKU pass runs over every row before the values pass, so "b" is Red, and "a"
        // finds no unclaimed Red and is new. Blue is matched by nobody.
        foreach ([['a', 'b'], ['b', 'a']] as $order) {
            $rows = [
                'a' => ['sku' => '', 'values' => [101]],
                'b' => ['sku' => 'DEMO-001-RED', 'values' => [102]],
            ];
            $rows = array_replace(array_flip($order), $rows);

            $match = VariationMatcher::match($this->stored(), $rows);

            $this->assertSame(11, $match->idFor('b'));
            $this->assertNull($match->idFor('a'));
            $this->assertSame([12], $match->unmatched);
        }
    }

    public function test_a_posted_sku_matching_one_variation_while_its_values_match_another_takes_the_sku_one(): void
    {
        $match = VariationMatcher::match($this->stored(), [['sku' => 'DEMO-001-BLUE', 'values' => [101]]]);

        $this->assertSame(12, $match->idFor(0));
        $this->assertSame(VariationMatcher::BY_SKU, $match->reasons[0]);
        $this->assertSame([11], $match->unmatched);
    }

    public function test_an_id_wins_over_another_rows_sku(): void
    {
        // Row 0 carries Red's SKU, row 1 carries Red's id: the id pass runs first.
        $match = VariationMatcher::match($this->stored(), [
            ['sku' => 'DEMO-001-RED', 'values' => [103]],
            ['id' => 11, 'sku' => 'DEMO-001-NEW', 'values' => [101]],
        ]);

        $this->assertSame([0 => null, 1 => 11], $match->matches);
        $this->assertSame([12], $match->unmatched);
    }

    public function test_an_id_posted_twice_is_kept_by_the_first_row_only(): void
    {
        $match = VariationMatcher::match($this->stored(), [
            ['id' => 11, 'sku' => 'DEMO-001-RED', 'values' => [101]],
            ['id' => 11, 'sku' => 'DEMO-001-BLUE', 'values' => [102]],
        ]);

        // The second row goes on to the SKU pass and finds Blue.
        $this->assertSame([0 => 11, 1 => 12], $match->matches);
        $this->assertSame([0 => VariationMatcher::BY_ID, 1 => VariationMatcher::BY_SKU], $match->reasons);
    }

    public function test_two_rows_with_one_sku_claim_one_variation(): void
    {
        $match = VariationMatcher::match($this->stored(), [
            ['sku' => 'DEMO-001-RED', 'values' => [103]],
            ['sku' => 'demo-001-red', 'values' => [104]],
        ]);

        $this->assertSame([0 => 11, 1 => null], $match->matches);
    }

    public function test_an_id_of_another_product_is_ignored_and_never_matched(): void
    {
        // 99 is not among this product's stored Variations (it belongs to another product).
        $match = VariationMatcher::match($this->stored(), [
            ['id' => 99, 'sku' => 'DEMO-002-RED', 'values' => [201]],
            ['id' => 99, 'sku' => 'DEMO-001-BLUE', 'values' => [201]],
        ]);

        $this->assertNull($match->idFor(0), 'a foreign id is not a match');
        $this->assertSame(12, $match->idFor(1), 'a foreign id falls through to the SKU');
        $this->assertNotContains(99, $match->kept());
        $this->assertSame([11], $match->unmatched);
    }

    public function test_ids_that_are_not_positive_whole_numbers_are_ignored(): void
    {
        $stored = [['id' => 1, 'sku' => 'DEMO-001', 'values' => []]];

        foreach ([0, -1, '1.5', '1abc', '', null, [1], true] as $id) {
            $this->assertNull(VariationMatcher::match($stored, [['id' => $id]])->idFor(0), var_export($id, true));
        }
    }

    public function test_row_keys_come_back_unchanged(): void
    {
        $match = VariationMatcher::match($this->stored(), [7 => ['sku' => 'DEMO-001-BLUE'], 'x' => ['sku' => 'DEMO-001-NEW']]);

        $this->assertSame([7 => 12, 'x' => null], $match->matches);
    }
}
