<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Model;

use Magento\Ui\Config\Reader\FileResolver;

/** Uses Magento's ordered, enabled-module and theme source collection. */
class SourceConfiguration
{
    public function __construct(private readonly FileResolver $fileResolver)
    {
    }

    /** @return array<string, string> Absolute filename => XML, in Magento merge order. */
    public function files(string $name): array
    {
        if (!preg_match('/^[a-zA-Z0-9_]+$/D', $name)) {
            return [];
        }
        return $this->fileResolver->get($name . '.xml', 'adminhtml');
    }

    /** @param array<string, string> $files @return list<string> */
    public function aclResources(array $files): array
    {
        $resources = [];
        foreach ($files as $contents) {
            $xml = simplexml_load_string($contents, \SimpleXMLElement::class, LIBXML_NONET);
            if ($xml === false) {
                throw new \UnexpectedValueException('Invalid UI component XML.');
            }
            foreach ($xml->xpath('//aclResource | //item[@name="aclResource"]') ?: [] as $acl) {
                $parents = $acl->xpath('ancestor::dataSource');
                $key = $parents ? (string) $parents[0]['name'] : 'component';
                $resources[$key] = trim((string) $acl);
            }
        }
        return array_values(array_unique(array_filter($resources)));
    }
}
