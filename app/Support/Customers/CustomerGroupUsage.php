<?php

namespace App\Support\Customers;

use App\Support\Customers\Contracts\GroupUsageSource;

/**
 * What still points at a customer group, from the sources the app registers (discounts,
 * customers, orders and anything of its own). One place counts it, so the delete refusal and
 * a list's use counts always agree. The kinds are listed in the order they were registered.
 */
class CustomerGroupUsage
{
    /** @var array<string, GroupUsageSource> */
    protected array $sources = [];

    /** Adds a source, or replaces the one registered under the same kind. */
    public function register(GroupUsageSource $source): static
    {
        $this->sources[$source->kind()] = $source;

        return $this;
    }

    /** @return array<string, array{0: string, 1: string}> kind => [singular, plural], in order */
    public function kinds(): array
    {
        return array_map(fn (GroupUsageSource $source): array => $source->nouns(), $this->sources);
    }

    /**
     * The counts for each group id; a kind that does not apply is 0.
     *
     * @param  list<int>  $ids
     * @return array<int, array<string, int>>
     */
    public function counts(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $out = [];
        foreach ($ids as $id) {
            $out[$id] = array_fill_keys(array_keys($this->sources), 0);
        }
        if ($ids === []) {
            return $out;
        }

        foreach ($this->sources as $kind => $source) {
            foreach ($source->counts($ids) as $id => $total) {
                if (isset($out[$id])) {
                    $out[$id][$kind] = (int) $total;
                }
            }
        }

        return $out;
    }

    /**
     * The phrases for the kinds in use ("2 discounts", "1 customer"), in listing order.
     *
     * @param  array<string, int>  $counts
     * @return list<string>
     */
    public function phrases(array $counts): array
    {
        $parts = [];
        foreach ($this->kinds() as $kind => [$one, $many]) {
            $n = (int) ($counts[$kind] ?? 0);
            if ($n > 0) {
                $parts[] = $n.' '.($n === 1 ? $one : $many);
            }
        }

        return $parts;
    }

    /** "Resellers is used by 2 discounts and 1 customer.", or null when nothing uses it. */
    public function refusal(string $name, array $counts): ?string
    {
        $parts = $this->phrases($counts);

        return $parts === [] ? null : $name.' is used by '.static::serial($parts).'.';
    }

    /**
     * A serial list: "a", "a and b", "a, b and c".
     *
     * @param  list<string>  $parts
     */
    public static function serial(array $parts): string
    {
        $last = array_pop($parts);

        return $parts === [] ? (string) $last : implode(', ', $parts).' and '.$last;
    }
}
