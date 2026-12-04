<?php

namespace App\Filament\Concerns;

use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;

/**
 * Filament renders ungrouped tabs before dropdown groups. Project pages keep the order the resource lists them in,
 * and a dropdown's label carries the total of its items' badges.
 */
trait KeepsSubNavigationOrder
{
    /**
     * @return array<NavigationGroup>
     */
    public function getCachedSubNavigation(): array
    {
        if (isset($this->cachedSubNavigation)) {
            return $this->cachedSubNavigation;
        }

        $groups = [];

        foreach ($this->getSubNavigation() as $item) {
            if (! $item instanceof NavigationItem || ! $item->isVisible()) {
                continue;
            }

            $label = $item->getGroup();
            $last = array_key_last($groups);

            if ($last !== null && $groups[$last]['label'] === $label) {
                $groups[$last]['items'][] = $item;

                continue;
            }

            $groups[] = ['label' => $label, 'items' => [$item]];
        }

        return $this->cachedSubNavigation = array_map(function (array $group): NavigationGroup {
            $total = collect($group['items'])->sum(fn (NavigationItem $item): int => (int) $item->getBadge());
            $label = $group['label'] === null ? null : $group['label'].($total > 0 ? " ({$total})" : '');

            return NavigationGroup::make()->label($label)->items($group['items']);
        }, $groups);
    }
}
