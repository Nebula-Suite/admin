<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Model;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Nebula\UiBridge\Engine\ConverterEngine;
use Nebula\UiBridge\Engine\FormSettingsExtractor;
use Nebula\UiBridge\Engine\ListingButtonExtractor;
use Nebula\UiBridge\Engine\OptionSourceExtractor;
use Nebula\UiBridge\Engine\Walker\AssembledConfigExtractor;
use Nebula\UiBridge\Exception\MissingAclException;
use Nebula\UiBridge\Exception\UnsupportedFieldsException;

/** Prepared components contain user, locale, URL and entity data: cache only within this request. */
class RuntimeDefinitionResolver
{
    private array $definitions = [];

    public function __construct(
        private readonly SourceConfiguration $sources,
        private readonly AuthorizationInterface $authorization,
        private readonly UiComponentFactory $factory,
        private readonly AssembledConfigExtractor $extractor,
        private readonly ConverterEngine $engine,
        private readonly State $state,
        private readonly OptionSourceExtractor $options,
        private readonly ListingButtonExtractor $buttons,
        private readonly FormSettingsExtractor $formSettings
    ) {
    }

    public function resolve(string $type, string $name): array
    {
        $files = $this->sources->files($name);
        if ($files === []) {
            return [];
        }
        $root = simplexml_load_string(reset($files), \SimpleXMLElement::class, LIBXML_NONET);
        $actualType = $root !== false && $root->getName() === 'form' ? 'form' : 'grid';
        if ($type !== $actualType) {
            return [];
        }
        $resources = $this->sources->aclResources($files);
        if ($resources === []) {
            throw new MissingAclException(__('The UI component must declare an ACL resource before conversion.'));
        }
        foreach ($resources as $resource) {
            if (!$this->authorization->isAllowed($resource)) {
                // Preserve a denied definition so endpoint authorization returns 403 without creating a provider.
                return ['id' => $name, 'acl' => $resources[0], '_requiredAcl' => $resources,
                    $type === 'form' ? 'fieldsets' : 'columns' => ['_denied' => ['fields' => ['_denied' => ['type' => 'hidden']]]]];
            }
        }
        if (isset($this->definitions[$name])) {
            return $this->definitions[$name];
        }
        $paths = array_keys($files);
        $this->options->load($name, $paths);
        $this->buttons->load($name, $paths);
        $this->formSettings->load($name, $paths);

        $this->state->startSuppressing();
        try {
            $component = $this->factory->create($name);
            // A failed prepare must never yield a seemingly successful, editable form.
            $this->prepareComponent($component);
            $assembled = $this->extractor->extract($component);
            $result = $this->engine->transform($assembled, $name, $type === 'form' ? 'form' : 'listing');
            if ($result->markers !== []) {
                $paths = array_map(static fn ($marker): string => $marker->path, $result->markers);
                throw new UnsupportedFieldsException('Unsupported UI component fields: ' . implode(', ', $paths));
            }
            $definition = $result->definition;
            $definition['acl'] = $resources[0];
            $definition['_requiredAcl'] = $resources;
            $definition['_bridge'] = true;
            return $this->definitions[$name] = $definition;
        } finally {
            $this->state->stopSuppressing();
        }
    }

    /** Match Magento's UI generator: prepare children before their parent, including wrapped fields. */
    private function prepareComponent(\Magento\Framework\View\Element\UiComponentInterface $component): void
    {
        foreach ($component->getChildComponents() as $child) {
            $this->prepareComponent($child);
        }
        $component->prepare();
    }
}
