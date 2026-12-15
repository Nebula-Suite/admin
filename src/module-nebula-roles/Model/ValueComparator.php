<?php

declare(strict_types=1);

namespace Nebula\Roles\Model;

/**
 * Compares a submitted value with a stored one the way a form or CSV cell is written.
 *
 * Loose on purpose: a form posts "9.9900" where the database holds 9.99, and "1" where it holds
 * true. A strict comparison would call every save a change and lock a permitted admin out of
 * their own product.
 */
final class ValueComparator
{
    /**
     * @param mixed $new submitted value
     * @param mixed $old stored value
     * @return bool true when saving $new would not change $old
     */
    public static function same(mixed $new, mixed $old): bool
    {
        if ($new === null || $new === '') {
            return $old === null || $old === '';
        }

        if (is_numeric($new) && is_numeric($old)) {
            return abs((float) $new - (float) $old) < 0.00001;
        }

        return (string) $new === (string) $old;
    }
}
