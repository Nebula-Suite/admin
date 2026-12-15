<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Plugin;

use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Phrase;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Api\V1\LandingPageRepositoryInterface;
use Nebula\LandingPage\Model\LandingPage;
use Nebula\LandingPage\Model\LandingPageFactory;
use Nebula\LandingPage\Model\OgImage;
use Nebula\LandingPage\Model\SavePayload;

/**
 * Gives a REST or SOAP save the admin form's guards, applied onto the stored page.
 *
 * The web API builds the page from the request body alone, so without this a PUT that sends three
 * fields would blank the rest, and a PUT to an unknown id would report success. Fields left out
 * keep their stored value, store views and hub pages included. The created and updated timestamps
 * are read only: they are never copied from the body, so a read body can be sent back unchanged.
 * Campaign dates travel in UTC, as the API returns them, rather than in the store's local time the
 * form posts.
 */
class PrepareApiSave
{
    private const DATES = [
        LandingPageInterface::ACTIVE_FROM,
        LandingPageInterface::ACTIVE_TO,
    ];

    public function __construct(
        private readonly LandingPageFactory $pageFactory,
        private readonly SavePayload $payload,
        private readonly OgImage $ogImage
    ) {
    }

    /**
     * Swap the body-built page for the stored one with the sent fields applied.
     *
     * @param LandingPageRepositoryInterface $subject
     * @param LandingPageInterface $page
     * @return array{0: LandingPageInterface}
     * @throws NoSuchEntityException when the page id names no page
     * @throws InputException when a new page has no title or a campaign date is not a date
     * @throws \Magento\Framework\Exception\LocalizedException when SavePayload refuses the page
     */
    public function beforeSave(LandingPageRepositoryInterface $subject, LandingPageInterface $page): array
    {
        /** @var LandingPage $page */
        $sent = $page->getData();
        $pageId = (int) $page->getPageId();
        $target = $pageId > 0 ? $subject->getById($pageId) : $this->pageFactory->create();

        if ($pageId <= 0 && trim((string) ($sent[LandingPageInterface::TITLE] ?? '')) === '') {
            throw new InputException(new Phrase('"%1" is required. Enter and try again.', ['title']));
        }

        // The form posts the image as upload rows, the API sends a path, so it is applied below.
        $post = array_diff_key($sent, array_flip([...self::DATES, LandingPageInterface::OG_IMAGE]));
        $post['store_id'] = $sent[LandingPageInterface::STORE_IDS] ?? $target->getStoreIds();
        $post[LandingPageInterface::HUB_PAGE_IDS] = $sent[LandingPageInterface::HUB_PAGE_IDS]
            ?? $target->getHubPageIds();
        // An unsent key posts back the stored one, which SavePayload keeps, or generates one for a new page.
        $post[LandingPageInterface::URL_KEY] = $sent[LandingPageInterface::URL_KEY] ?? (string) $target->getUrlKey();

        $this->payload->applyTo($target, $post);

        if (array_key_exists(LandingPageInterface::OG_IMAGE, $sent)) {
            $target->setOgImage(
                $this->ogImage->fromApi($sent[LandingPageInterface::OG_IMAGE], $target->getOgImage())
            );
        }

        $from = LandingPageInterface::ACTIVE_FROM;
        $to = LandingPageInterface::ACTIVE_TO;
        if (array_key_exists($from, $sent)) {
            $target->setActiveFrom($this->utc($from, $sent[$from]));
        }
        if (array_key_exists($to, $sent)) {
            $target->setActiveTo($this->utc($to, $sent[$to]));
        }

        return [$target];
    }

    /**
     * @param string $field
     * @param mixed $value
     * @return string|null
     * @throws InputException when the value is not a date and time
     */
    private function utc(string $field, mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        try {
            $date = new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
        } catch (\Exception) {
            throw new InputException(new Phrase('"%1" is not a date and time: %2', [$field, $value]));
        }

        return $date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
