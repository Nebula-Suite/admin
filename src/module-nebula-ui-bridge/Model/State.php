<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Model;

/** Shared singleton coordinating re-entrant suppression of DB queries during UiBridge transform pass via depth counter. */
class State
{
    private int $depth = 0;

    public function startSuppressing(): void
    {
        $this->depth++;
    }

    public function stopSuppressing(): void
    {
        if ($this->depth > 0) {
            $this->depth--;
        }
    }

    public function isSuppressing(): bool
    {
        return $this->depth > 0;
    }
}
