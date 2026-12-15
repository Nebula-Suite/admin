<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Model;

use Magento\Backend\Model\Session;

/**
 * Holds a failed save's posted data in the admin session until the form is shown again.
 */
class FormDataKeeper
{
    public function __construct(private readonly Session $session)
    {
    }

    /**
     * @param array<string, mixed> $post
     * @return void
     */
    public function keep(array $post): void
    {
        $this->session->setNebulaProductLabelForm($post);
    }

    /**
     * The kept data, once: reading it clears it.
     *
     * @return array<string, mixed>
     */
    public function take(): array
    {
        $kept = $this->session->getNebulaProductLabelForm(true);

        return is_array($kept) ? $kept : [];
    }
}
