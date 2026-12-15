<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Product;

/**
 * Names a bulk selection, so the save can refuse a form rendered for a different one.
 *
 * The selection lives in the backend session, not in the form. A second Update Attributes page opened in another
 * tab replaces it, and the first tab's save would then write the second tab's products. The form's save URL
 * carries this fingerprint of the selection it was rendered for, and the save compares it with the session's.
 */
class BulkSelectionFingerprint
{
    public const PARAM = 'selection';

    /**
     * @param array<int|string> $productIds
     * @return string
     */
    public function of(array $productIds): string
    {
        $ids = array_map('intval', $productIds);
        sort($ids);

        return hash('sha256', implode(',', $ids));
    }

    /**
     * @param array<int|string> $productIds the selection in the session now
     * @param mixed $posted the fingerprint the form was rendered with
     * @return bool
     */
    public function matches(array $productIds, mixed $posted): bool
    {
        return is_string($posted) && hash_equals($this->of($productIds), $posted);
    }
}
