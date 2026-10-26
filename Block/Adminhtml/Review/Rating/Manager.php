<?php

declare(strict_types=1);

namespace Nebula\Theme\Block\Adminhtml\Review\Rating;

use Magento\Review\Block\Adminhtml\Rating;
use Nebula\Form\Block\Form;
use Nebula\Grid\Block\Grid;

class Manager extends Rating
{
    protected $_template = 'Nebula_Theme::review/rating/manager.phtml';
    private readonly \Magento\Framework\Registry $nebulaRegistry;

    /**
     * `$_coreRegistry` was read from the parent, which has never declared it — neither
     * `Magento\\Backend\\Block\\Widget\\Grid\\Container` nor anything above it. Reading it fataled the page
     * ("Undefined property"), and phpstan had the error baselined, so the analysis knew and the
     * suppression is what kept it quiet. Injected properly here instead.
     */
    public function __construct(
        \Magento\Backend\Block\Widget\Context $context,
        \Magento\Framework\Registry $registry,
        array $data = []
    ) {
        $this->nebulaRegistry = $registry;
        parent::__construct($context, $data);
    }

    protected function _construct()
    {
        parent::_construct();
        $this->removeButton('add');
    }

    public function getCreateUrl(): string
    {
        return $this->getUrl('nebula/rating/new');
    }

    public function getGridHtml(): string
    {
        $block = $this->getLayout()->createBlock(
            Grid::class,
            'nebula.rating_listing',
            ['data' => ['grid_id' => 'rating_listing']]
        );

        return $block ? $block->toHtml() : '';
    }

    public function getFormHtml(): string
    {
        if (!$this->shouldOpenModal()) {
            return '';
        }

        $block = $this->getLayout()->createBlock(Form::class, 'nebula.review.rating.form');
        if ($block === false) {
            return '';
        }

        $block->setData('form_id', 'review_rating_edit');

        return $block->toHtml();
    }

    public function shouldOpenModal(): bool
    {
        return in_array($this->getRequest()->getActionName(), ['edit', 'new'], true);
    }

    public function shouldRedirectOnClose(): bool
    {
        return $this->shouldOpenModal() && str_starts_with($this->getRequest()->getFullActionName(), 'nebula_rating_');
    }

    public function isEditing(): bool
    {
        return (int) $this->getRequest()->getParam('id') > 0;
    }

    public function getIndexUrl(): string
    {
        return $this->getUrl('review/rating/index');
    }

    public function getNewUrl(): string
    {
        return $this->getUrl('nebula/rating/new');
    }

    public function getEditUrlTemplate(): string
    {
        return $this->getUrl('nebula/rating/edit', ['id' => '__ID__']);
    }

    public function getRouteBasePath(): string
    {
        $path = (string) parse_url($this->getNewUrl(), PHP_URL_PATH);

        return (string) preg_replace('#/new/.*$#', '/', $path);
    }

    public function getLegacyRouteBasePath(): string
    {
        $path = (string) parse_url($this->getUrl('review/rating/edit'), PHP_URL_PATH);

        return (string) preg_replace('#/edit/.*$#', '/', $path);
    }

    public function getCurrentLoadUrl(): string
    {
        if (!$this->shouldOpenModal()) {
            return '';
        }

        if ($this->isEditing()) {
            return $this->getUrl('nebula/rating/edit', ['id' => (int) $this->getRequest()->getParam('id')]);
        }

        return $this->getNewUrl();
    }

    public function getDeleteUrl(): string
    {
        if (!$this->isEditing()) {
            return '';
        }

        return $this->getUrl('nebula/rating/delete', ['id' => (int) $this->getRequest()->getParam('id')]);
    }

    public function getModalTitle(): string
    {
        return $this->isEditing()
            ? (string) __('Edit Rating')
            : (string) __('Add New Rating');
    }

    public function getModalDescription(): string
    {
        if (!$this->isEditing()) {
            return (string) __('Create a rating without leaving the listing view.');
        }

        $code = $this->getCurrentRatingCode();

        return $code !== ''
            ? (string) __('Editing rating %1.', $code)
            : (string) __('Update this rating without leaving the listing view.');
    }

    private function getCurrentRatingCode(): string
    {
        $rating = $this->nebulaRegistry->registry('rating_data');

        if ($rating === null || !$rating->getId()) {
            return '';
        }

        return (string) $rating->getRatingCode();
    }
}
