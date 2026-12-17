<?php

namespace App\Services;

use App\Http\Resources\TestResource;
use App\Models\InvoiceTestRel;

/** Resolve the same invoice snapshot for single-assay and CBC device imports. */
final class InvoiceTestItems
{
    public static function resolve(InvoiceTestRel $rel, string $field): array
    {
        $items = $rel->$field;
        for ($i = 0; $i < 2 && is_string($items); $i++) {
            $items = json_decode($items, true);
        }
        if (!is_array($items)) $items = [];
        if (! $items) {
            $models = $field === 'package_tests' ? $rel->package?->tests : $rel->testGroup?->tests;
            $items = TestResource::collection($models ?? [])->resolve();
        }
        // The invoice renderer includes group tests even when a package
        // already has a partial snapshot of its direct tests.
        if ($field === 'package_tests') {
            $seen = array_map(fn ($item) => (string) ($item['test_id_fk'] ?? $item['id'] ?? ''), $items);
            foreach ($rel->package?->testGroups ?? [] as $group) {
                foreach (TestResource::collection($group->tests)->resolve() as $item) {
                    if (! in_array((string) $item['id'], $seen, true)) {
                        $item['test_group_name'] = $group->group_name;
                        $item['test_group_id_fk'] = $group->id;
                        $items[] = $item;
                        $seen[] = (string) $item['id'];
                    }
                }
            }
        }
        return $items;
    }
}
