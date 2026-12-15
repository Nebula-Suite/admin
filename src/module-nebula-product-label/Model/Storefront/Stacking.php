<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Model\Storefront;

/**
 * Orders the labels of one product per corner and keeps as many as a corner shows.
 */
class Stacking
{
    /**
     * Highest priority first; equal priorities keep the order they came in, which is label id order,
     * so the result does not change from one render to the next.
     *
     * @param list<array{position: string, priority: int}&array<string, mixed>> $labels
     * @param int $maxPerPosition
     * @return array<string, list<array<string, mixed>>> keyed by corner
     */
    public function stack(array $labels, int $maxPerPosition): array
    {
        $byPosition = [];
        foreach ($labels as $label) {
            $byPosition[$label['position']][] = $label;
        }

        foreach ($byPosition as $position => $cornerLabels) {
            usort($cornerLabels, static fn (array $a, array $b): int => $b['priority'] <=> $a['priority']);
            $byPosition[$position] = array_slice($cornerLabels, 0, max(1, $maxPerPosition));
        }

        return $byPosition;
    }

    /**
     * The same, as one list in corner order, for callers that group by corner themselves.
     *
     * @param list<array{position: string, priority: int}&array<string, mixed>> $labels
     * @param int $maxPerPosition
     * @return list<array<string, mixed>>
     */
    public function stackFlat(array $labels, int $maxPerPosition): array
    {
        $flat = [];
        foreach ($this->stack($labels, $maxPerPosition) as $cornerLabels) {
            foreach ($cornerLabels as $label) {
                $flat[] = $label;
            }
        }

        return $flat;
    }
}
