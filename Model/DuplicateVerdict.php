<?php

declare(strict_types=1);

namespace Nebula\Media\Model;

/**
 * What the duplicate check found, and whether it was in a position to find anything.
 *
 * Three states, not two, and the third is the point. "No duplicate" and "cannot tell" are
 * different answers that a boolean collapses into the reassuring one, and a merchant told "no
 * duplicates" about a folder nothing has hashed has been given a fact that was never checked.
 *
 * The same shape as {@see Usage\UsageReport}, for the same reason: an absence of evidence is not
 * evidence of absence, and the only way to stop callers forgetting that is to make the type
 * refuse to say so.
 */
class DuplicateVerdict
{
    public const STATE_NONE = 'none';
    public const STATE_DUPLICATE = 'duplicate';
    public const STATE_UNKNOWN = 'unknown';

    /**
     * @param array<int, array<string, mixed>> $matches
     */
    private function __construct(
        public readonly string $state,
        public readonly array $matches = [],
        public readonly int $unhashedCount = 0
    ) {
    }

    /** Checked, and this file is not already here. */
    public static function none(): self
    {
        return new self(self::STATE_NONE);
    }

    /**
     * @param array<int, array<string, mixed>> $matches
     */
    public static function duplicate(array $matches): self
    {
        return new self(self::STATE_DUPLICATE, $matches);
    }

    /**
     * Not checked, or not checkable. `$unhashedCount` is how many files in the folder have never
     * been hashed, which is what turns "cannot tell" into something a merchant can act on.
     */
    public static function unknown(int $unhashedCount = 0): self
    {
        return new self(self::STATE_UNKNOWN, [], $unhashedCount);
    }

    public function isDuplicate(): bool
    {
        return $this->state === self::STATE_DUPLICATE;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'state' => $this->state,
            'matches' => $this->matches,
            'unhashedCount' => $this->unhashedCount,
        ];
    }
}
