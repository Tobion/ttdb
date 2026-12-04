<?php

declare(strict_types=1);

namespace App\Repository;

/**
 * Narrows untyped Doctrine query results (`mixed`) to a list of the expected entity class.
 */
trait TypedResultsTrait
{
    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    private static function resultsOf(mixed $result, string $class): array
    {
        $items = [];

        // Doctrine returns untyped results; narrowing them is the purpose of this method.
        // @mago-expect analysis:mixed-assignment
        foreach (is_iterable($result) ? $result : [] as $item) {
            if (!$item instanceof $class) {
                continue;
            }

            $items[] = $item;
        }

        return $items;
    }
}
