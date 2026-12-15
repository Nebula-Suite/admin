<?php

declare(strict_types=1);

namespace Nebula\Core\Plugin\Menu;

use Magento\Backend\Model\Menu\Config\Converter;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Component\ComponentRegistrar;
use Nebula\Core\Api\V1\AdminThemeStateInterface;

/**
 * Takes Nebula's menu back out under a legacy admin theme.
 *
 * Nebula does not decorate the admin menu, it replaces it: `Nebula_Menu` removes 16 stock
 * entries and adds 40 of its own, and three more modules remove another 8 between them. Under
 * Magento's admin theme that leaves a merchant with a menu whose entries lead to Nebula screens
 * rendering without Nebula's stylesheet, and — this is the bug that was filed (#32) — no way to
 * reach the screens the removals took away. Media Gallery was the one that got noticed:
 * `Magento_MediaGalleryUi::media` is removed and replaced by `nebulamedia/gallery`, so a legacy
 * theme had no media manager at all, the stock one unlinked and the Nebula one unusable.
 *
 * Menu XML is declarative, so there is nothing to intercept at the point the removals are applied.
 * The converted command list is the first place the contributions are visible as data, and which
 * of them are Nebula's is answered by reading the Nebula modules' own menu files and matching on
 * id. See `nebulaContributions()` for why the module attribute cannot answer it, and why dropping
 * every removal in the list would be worse than not trying.
 */
class StandDownMenuInLegacyTheme
{
    /**
     * Vendor prefix of the modules whose menu is Nebula's own.
     *
     * `Nebula_Passkey` is deliberately not here. It ships passkey management, which is a
     * feature rather than a surface Nebula redraws, it renders through stock form blocks, and it
     * parents under `Magento_User::system_acl` — so it works under either theme and taking it out
     * would remove working functionality rather than restore any.
     */
    private const NEBULA_MODULE_PREFIX = 'Nebula_';

    private const MENU_FILES = ['etc/adminhtml/menu.xml', 'etc/menu.xml'];

    /** @var array{adds: list<string>, removes: list<string>}|null memoised for the request */
    private ?array $contributions = null;

    public function __construct(
        private readonly AdminThemeStateInterface $themeState,
        private readonly ComponentRegistrarInterface $componentRegistrar
    ) {}

    /**
     * @param array<int, array<string, string>> $result
     * @return array<int, array<string, string>>
     */
    public function afterConvert(Converter $subject, $result)
    {
        if (!is_array($result) || $this->themeState->isNebulaRendering()) {
            return $result;
        }

        $nebula = $this->nebulaContributions();
        $kept = [];
        $dropped = [];

        foreach ($result as $item) {
            $id = (string) ($item['id'] ?? '');

            if (($item['type'] ?? '') === 'remove') {
                if (!in_array($id, $nebula['removes'], true)) {
                    $kept[] = $item;
                }
                continue;
            }

            if (in_array($id, $nebula['adds'], true)) {
                $dropped[$id] = $item;
                continue;
            }

            $kept[] = $item;
        }

        return $this->readmitReferencedParents($kept, $dropped);
    }

    /**
     * A menu item whose parent does not exist makes `Menu::add()` throw, and an exception there is
     * an admin with no page rather than an admin with a wrong menu. Nothing outside this estate is
     * expected to parent under a Nebula id, but "expected" is not a guarantee worth a white screen,
     * so any dropped item another surviving item still points at comes back. Loops until it
     * settles, because a re-admitted parent can have a parent of its own.
     *
     * @param array<int, array<string, string>> $kept
     * @param array<string, array<string, string>> $dropped
     * @return array<int, array<string, string>>
     */
    private function readmitReferencedParents(array $kept, array $dropped): array
    {
        do {
            $present = [];
            foreach ($kept as $item) {
                $present[(string) ($item['id'] ?? '')] = true;
            }

            $readmitted = false;
            foreach ($kept as $item) {
                $parent = (string) ($item['parent'] ?? '');
                if ($parent === '' || isset($present[$parent]) || !isset($dropped[$parent])) {
                    continue;
                }

                $kept[] = $dropped[$parent];
                unset($dropped[$parent]);
                $readmitted = true;
            }
        } while ($readmitted);

        return array_values($kept);
    }

    /**
     * Which menu ids the Nebula modules add and which they remove, read from their own menu files.
     *
     * Attribution cannot come from the converted list. A removal carries no module attribute, and
     * an ADD carries the module of the feature it points at rather than the one contributing it —
     * `Nebula_Menu` declares its Products entry as `module="Magento_Catalog"`, which is
     * correct (that attribute decides which module must be enabled for the entry to exist) and
     * useless for telling whose menu this is. Filtering on it dropped nothing at all, and the
     * legacy Content menu showed Nebula's Pages/Blocks/Widgets beside the stock ones it had just
     * restored. The id is the honest signal, because these files name their own.
     *
     * @return array{adds: list<string>, removes: list<string>}
     */
    private function nebulaContributions(): array
    {
        if ($this->contributions !== null) {
            return $this->contributions;
        }

        $adds = [];
        $removes = [];

        foreach ($this->componentRegistrar->getPaths(ComponentRegistrar::MODULE) as $name => $path) {
            if ($name === 'Nebula_Passkey' || !str_starts_with((string) $name, self::NEBULA_MODULE_PREFIX)) {
                continue;
            }

            foreach (self::MENU_FILES as $file) {
                $found = $this->contributionsIn($path . '/' . $file);
                $adds = array_merge($adds, $found['adds']);
                $removes = array_merge($removes, $found['removes']);
            }
        }

        $this->contributions = [
            'adds' => array_values(array_unique($adds)),
            'removes' => array_values(array_unique($removes)),
        ];

        return $this->contributions;
    }

    /**
     * @return array{adds: list<string>, removes: list<string>}
     */
    private function contributionsIn(string $file): array
    {
        $empty = ['adds' => [], 'removes' => []];

        if (!is_file($file) || !is_readable($file)) {
            return $empty;
        }

        $contents = file_get_contents($file);
        if ($contents === false || $contents === '') {
            return $empty;
        }

        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);

        try {
            if (!$document->loadXML($contents)) {
                return $empty;
            }

            $xpath = new \DOMXPath($document);
            $found = $empty;

            foreach (['adds' => 'add', 'removes' => 'remove'] as $key => $tag) {
                foreach ($xpath->query('/config/menu/' . $tag) ?: [] as $node) {
                    if ($node instanceof \DOMElement && $node->hasAttribute('id')) {
                        $found[$key][] = $node->getAttribute('id');
                    }
                }
            }

            return $found;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}
