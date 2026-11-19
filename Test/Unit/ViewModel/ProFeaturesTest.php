<?php

declare(strict_types=1);

namespace Nebula\Upgrade\Test\Unit\ViewModel;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Nebula\Core\Model\Edition;
use Nebula\Upgrade\Model\Upsell;
use Nebula\Upgrade\ViewModel\ProFeatures;
use PHPUnit\Framework\TestCase;

/**
 * The catalogue screen is the one place a merchant on free can see the whole of Pro, so the ways it
 * can be wrong are all ways it misinforms: advertising what they already bought, hiding what they
 * could buy, or surviving the reseller switch that is supposed to remove it.
 */
class ProFeaturesTest extends TestCase
{
    /**
     * The whole point of the screen. Every catalogued feature must reach it, or the merchant is
     * back to discovering Pro by stumbling onto a locked control.
     */
    public function testEveryCataloguedFeatureReachesTheScreen(): void
    {
        $viewModel = $this->viewModel();

        $keys = [];
        foreach ($viewModel->getGroupedFeatures() as $features) {
            foreach ($features as $feature) {
                $keys[] = $feature['key'];
                foreach ($feature['includes'] as $included) {
                    $keys[] = $included['key'];
                }
            }
        }

        $catalogued = array_keys((new \ReflectionClassConstant(Upsell::class, 'FEATURE_DEFAULTS'))->getValue());
        sort($catalogued);
        sort($keys);

        $this->assertSame($catalogued, $keys);
    }

    /**
     * Every card has to say something specific. A feature with no highlights and no surface renders
     * as a title and a chip, which reads as a product nobody bothered to describe.
     */
    public function testEveryFeatureCarriesCopyAndAPlaceItAppears(): void
    {
        foreach ($this->viewModel()->getGroupedFeatures() as $groupLabel => $features) {
            $this->assertNotSame('', $groupLabel);
            foreach ($features as $feature) {
                $this->assertNotSame('', $feature['title'], $feature['key']);
                $this->assertNotSame('', $feature['message'], $feature['key']);
                $this->assertNotSame('', $feature['surface'], $feature['key']);
                $this->assertNotEmpty($feature['highlights'], $feature['key']);
            }
        }
    }

    /**
     * A Pro install must not be sold Pro: the screen answers 404 and renders nothing there.
     */
    public function testAProInstallHasNoScreen(): void
    {
        $this->assertFalse($this->viewModel(pro: true)->isEnabled());
    }

    /**
     * The folded entry. Nebula Content and its storefront renderer are one purchase, so the screen
     * lists the renderer inside the content card rather than as a twelfth product.
     */
    public function testTheStorefrontRendererIsListedInsideNebulaContent(): void
    {
        $cards = [];
        foreach ($this->viewModel()->getGroupedFeatures() as $features) {
            foreach ($features as $feature) {
                $cards[$feature['key']] = $feature;
            }
        }

        $this->assertArrayNotHasKey('cms_frontend', $cards);
        $this->assertSame(
            ['cms_frontend'],
            array_column($cards['cms']['includes'], 'key')
        );
    }

    /**
     * The reseller switch, at the screen's own level. `isEnabled()` false is what the controller
     * turns into a 404 and what the template returns on, so a white-label install has no Pro
     * catalogue at all rather than one behind an unlinked URL.
     */
    public function testTheMasterSwitchTurnsTheWholeScreenOff(): void
    {
        $this->assertFalse($this->viewModel(marketingEnabled: false)->isEnabled());
        $this->assertTrue($this->viewModel()->isEnabled());
    }

    /**
     * A reseller's CTA reaches the screen, and their message becomes the introduction rather than
     * being repeated under every feature.
     */
    public function testTheResellersOwnWordingWins(): void
    {
        $viewModel = $this->viewModel(values: [
            'nebula_upgrade/upsell/cta_label' => 'Talk to us',
            'nebula_upgrade/upsell/cta_url' => 'https://example.test/pro',
            'nebula_upgrade/upsell/message' => 'Ask your account manager.',
        ]);

        $this->assertSame('Talk to us', $viewModel->getCtaLabel());
        $this->assertSame('https://example.test/pro', $viewModel->getCtaUrl());
        $this->assertSame('Ask your account manager.', $viewModel->getIntro());

        $messages = [];
        foreach ($viewModel->getGroupedFeatures() as $features) {
            foreach ($features as $feature) {
                $messages[] = $feature['message'];
            }
        }

        $this->assertNotContains('Ask your account manager.', $messages);
    }

    /**
     * @param array<string, string> $values
     */
    private function viewModel(bool $pro = false, bool $marketingEnabled = true, array $values = []): ProFeatures
    {
        $edition = $this->createStub(Edition::class);
        $edition->method('isPro')->willReturn($pro);

        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('isSetFlag')->willReturn($marketingEnabled);
        $config->method('getValue')->willReturnCallback(
            static fn (string $path): ?string => $values[$path] ?? null
        );

        return new ProFeatures(new Upsell($edition, $config));
    }
}
