<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Model\Preview;

use Magento\Framework\DataObject;

/**
 * Layers author-supplied "test data" values over the resolved preview vars so a
 * conditional/{{var}} can be exercised in the live preview. Preview-only: never
 * reaches a sent email, never relaxes the record/ACL gate (it runs after $vars is
 * already resolved). Defensive by construction — admin-trusted input, but bounded.
 */
class OverrideVarsMerger
{
    /** Hard cap on how many overrides we apply (defensive against a huge body). */
    private const MAX_OVERRIDES = 200;

    /**
     * Only plain data paths: identifier, or dotted identifiers. No method calls,
     * no `this.`, no array subscripts — those are computed, not settable. The `D`
     * modifier pins `$` to the very end of the string (not before a trailing
     * newline), so a code like "is_vip\n" is rejected — matching the JS regex in
     * testData.ts's `isSettableVar`, whose `$` never matches before a `\n`.
     */
    private const PLAIN_PATH_RE = '/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)*$/D';

    /**
     * @param array<string, mixed> $vars      resolved preview vars (sample or record)
     * @param mixed                $overrides the request body's `overrideVars` (untrusted-shaped)
     * @return array<string, mixed>           $vars with scalar overrides applied
     */
    public function merge(array $vars, mixed $overrides): array
    {
        if (!is_array($overrides) || $overrides === []) {
            return $vars;
        }

        $applied = 0;
        foreach ($overrides as $code => $value) {
            if ($applied >= self::MAX_OVERRIDES) {
                break;
            }
            if (!is_string($code) || $code === '') {
                continue;
            }
            // Only scalar values (bool/int/float/string). Reject arrays/objects/null —
            // no injecting an object graph into the render vars.
            if (!is_scalar($value)) {
                continue;
            }
            // `this.*` is a computed, editor-scoped reference (mirrors the TS
            // `isSettableVar` in testData.ts) — never an assignable data path.
            if (str_starts_with($code, 'this.')) {
                continue;
            }
            if (!preg_match(self::PLAIN_PATH_RE, $code)) {
                continue;
            }
            $this->assign($vars, explode('.', $code), $value);
            $applied++;
        }

        return $vars;
    }

    /**
     * Assign $value at the dotted $path within $vars. Walks/creates nested arrays;
     * when it meets a Magento DataObject mid-path, uses setData/getData so the
     * email filter (which reads DataObjects via getData) sees the value. A path
     * segment that collides with an existing scalar is overwritten with a
     * container so the assignment can proceed.
     *
     * @param array<string, mixed> $vars
     * @param string[]             $path  non-empty
     */
    private function assign(array &$vars, array $path, mixed $value): void
    {
        $key = array_shift($path);
        if ($path === []) {
            $vars[$key] = $value;
            return;
        }
        $child = $vars[$key] ?? null;
        if ($child instanceof DataObject) {
            $this->assignIntoDataObject($child, $path, $value);
            return;
        }
        if (!is_array($child)) {
            $child = [];
        }
        $this->assign($child, $path, $value);
        $vars[$key] = $child;
    }

    /**
     * @param string[] $path non-empty
     */
    private function assignIntoDataObject(DataObject $obj, array $path, mixed $value): void
    {
        $key = array_shift($path);
        if ($path === []) {
            $obj->setData($key, $value);
            return;
        }
        $child = $obj->getData($key);
        if ($child instanceof DataObject) {
            $this->assignIntoDataObject($child, $path, $value);
            return;
        }
        if (!is_array($child)) {
            $child = [];
        }
        $this->assign($child, $path, $value);
        $obj->setData($key, $child);
    }
}
