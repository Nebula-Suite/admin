<?php

declare(strict_types=1);

namespace Nebula\Roles\Model\Config;

use Magento\Framework\Config\Reader\Filesystem;

/**
 * Reads and merges every module's etc/roles.xml.
 *
 * `template` is keyed by id in the merge map, so two modules declaring the same
 * id merge into one node rather than producing two. That is what lets an
 * extension add a grant to a Nebula template without redeclaring it.
 */
class Reader extends Filesystem
{
    /**
     * The underscore prefix is Magento's, declared on {@see Filesystem}, so the
     * PSR2.Classes.PropertyDeclaration.Underscore warning here cannot be fixed
     * without breaking the override. Same carve-out as the other 314.
     *
     * @var array<string, string>
     */
    protected $_idAttributes = [
        '/config/template' => 'id',
        '/config/template/grant' => 'resource',
    ];
}
