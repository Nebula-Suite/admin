<?php

declare(strict_types=1);

namespace Nebula\UiTransformer\Model;

use Nebula\UiTransformer\Model\Layout\LayoutDraftGenerator;
use Nebula\UiTransformer\Model\Layout\LayoutReferenceFinder;
use Nebula\UiTransformer\Model\Output\DraftWriter;
use Nebula\UiTransformer\Model\Transform\FormTransformer;
use Nebula\UiTransformer\Model\Transform\ListingTransformer;
use Nebula\UiTransformer\Model\Xml\UiComponentReader;

class MigrationRunner
{
    public function __construct(
        private readonly UiComponentSourceResolver $sourceResolver,
        private readonly UiComponentReader $reader,
        private readonly FormTransformer $formTransformer,
        private readonly ListingTransformer $listingTransformer,
        private readonly LayoutReferenceFinder $layoutReferenceFinder,
        private readonly LayoutDraftGenerator $layoutDraftGenerator,
        private readonly DraftWriter $draftWriter
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function run(string $path, ?string $outputDirectory = null): array
    {
        $source = $this->sourceResolver->resolve($path);
        $components = [];

        foreach ($source['files'] as $filePath) {
            $document = $this->reader->read($filePath);
            $rootName = $document->getRootName();

            $transformed = match ($rootName) {
                'form' => $this->formTransformer->transform($document),
                'listing' => $this->listingTransformer->transform($document),
                default => [
                    'componentName' => $document->getComponentName(),
                    'draftType' => 'unsupported',
                    'jsonDirectory' => 'unsupported',
                    'json' => [
                        '_meta' => [
                            'transformer' => 'Nebula_UiTransformer',
                            'sourceFile' => $document->getFilePath(),
                            'sourceRoot' => $rootName,
                            'warnings' => ['Unsupported UI component root node: ' . $rootName],
                        ],
                    ],
                    'warnings' => ['Unsupported UI component root node: ' . $rootName],
                ],
            };

            $layoutDrafts = [];
            if ($transformed['draftType'] !== 'unsupported') {
                $layoutReferences = $this->layoutReferenceFinder->find(
                    $source['modulePath'],
                    $transformed['componentName']
                );
                $layoutDrafts = $this->layoutDraftGenerator->generate(
                    $transformed['componentName'],
                    $transformed['draftType'],
                    $layoutReferences
                );

                if ($layoutDrafts === []) {
                    $transformed['warnings'][] = 'No layout XML reference to this uiComponent was found in the source module.';
                    $transformed['json']['_meta']['warnings'] = $transformed['warnings'];
                }
            }

            $jsonPath = $transformed['jsonDirectory'] . '/' . $transformed['componentName'] . '.json';
            $layoutPaths = array_map(
                static fn (array $layoutDraft): string => $layoutDraft['path'],
                $layoutDrafts
            );

            $components[] = $transformed + [
                'jsonPath' => $jsonPath,
                'layoutDrafts' => $layoutDrafts,
                'layoutPaths' => $layoutPaths,
            ];
        }

        $resolvedOutputDirectory = $outputDirectory !== null && $outputDirectory !== ''
            ? $outputDirectory
            : $this->buildDefaultOutputDirectory($source['name']);

        $this->draftWriter->write($resolvedOutputDirectory, $source, $components);

        return [
            'source' => $source,
            'outputDir' => $resolvedOutputDirectory,
            'components' => $components,
        ];
    }

    private function buildDefaultOutputDirectory(string $sourceName): string
    {
        $basePath = defined('BP') ? BP : (getcwd() ?: '.');
        $sanitizedName = preg_replace('/[^A-Za-z0-9_.-]+/', '-', $sourceName) ?: 'source';

        return rtrim($basePath, '/') . '/var/nebula-ui-transformer/' . $sanitizedName;
    }
}
