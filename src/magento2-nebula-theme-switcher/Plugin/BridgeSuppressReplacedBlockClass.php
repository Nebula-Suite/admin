<?php

declare(strict_types=1);

namespace Nebula\ThemeSwitcher\Plugin;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\View\Layout;
use Nebula\Component\Api\V1\DefinitionResolverInterface;
use Nebula\Form\Model\Form\RouteFormMap;
use Nebula\Form\Plugin\SuppressReplacedBlockClass;
use Nebula\ThemeSwitcher\Helper\Config;

/**
 * Replaces Nebula\Form\Plugin\SuppressReplacedBlockClass via preference.
 *
 * In legacy mode the legacy block classes a definition `replacesClass` are built as themselves.
 */
class BridgeSuppressReplacedBlockClass extends SuppressReplacedBlockClass
{
    public function __construct(
        RequestInterface $request,
        RouteFormMap $routeFormMap,
        DefinitionResolverInterface $definitionResolver,
        private readonly Config $config
    ) {
        parent::__construct($request, $routeFormMap, $definitionResolver);
    }

    /**
     * @param mixed $type
     * @param mixed $name
     * @param array<string, mixed> $arguments
     * @return mixed
     */
    public function aroundCreateBlock(
        Layout $subject,
        callable $proceed,
        $type,
        $name = '',
        array $arguments = []
    ) {
        if (!$this->config->isNebulaActive()) {
            return $proceed($type, $name, $arguments);
        }

        return parent::aroundCreateBlock($subject, $proceed, $type, $name, $arguments);
    }
}
