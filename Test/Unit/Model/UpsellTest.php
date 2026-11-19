<?php

declare(strict_types=1);

namespace Nebula\Upgrade\Test\Unit\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Nebula\Core\Model\Edition;
use Nebula\Upgrade\Model\Upsell;
use PHPUnit\Framework\TestCase;

/**
 * This class decides whether a merchant is shown an advertisement, and both wrong answers are
 * visible to a customer.
 *
 * Selling Pro to someone who has already bought it is the embarrassing one. Hiding a feature from
 * someone who could buy it is the expensive one. Neither throws, neither logs, and no other gate in
 * the estate can see either: the page renders, it just renders the wrong thing to the wrong person.
 *
 * The edition is the Composer metapackage ({@see Edition}), so a Pro install shows no prompt at all,
 * whatever its modules are doing.
 */
class UpsellTest extends TestCase
{
    public function testAProInstallNeverShowsAPrompt(): void
    {
        $upsell = new Upsell($this->edition(pro: true), $this->scopeConfig());

        $this->assertFalse($upsell->isMarketingEnabled());
        $this->assertFalse($upsell->getUpsell('ai_translate')['enabled']);
    }

    public function testAFreeInstallShowsPromptsUnlessTheResellerTurnedThemOff(): void
    {
        $this->assertTrue((new Upsell($this->edition(), $this->scopeConfig()))->isMarketingEnabled());
        $this->assertFalse((new Upsell($this->edition(), $this->scopeConfig(enabled: false)))->isMarketingEnabled());
    }

    /**
     * The reseller switch. One toggle has to suppress every Pro prompt in the admin — a white-label
     * install showing "Upgrade to Nebula Pro" is the single most visible way this module can be
     * wrong.
     */
    public function testTheGlobalToggleIsReportedSoCallersCanSuppressEveryPrompt(): void
    {
        $off = new Upsell($this->edition(), $this->scopeConfig(enabled: false));
        $on = new Upsell($this->edition(), $this->scopeConfig());

        $this->assertFalse($off->getUpsell('ai_translate')['enabled']);
        $this->assertTrue($on->getUpsell('ai_translate')['enabled']);
    }

    public function testAKnownFeatureFallsBackToItsOwnCopyWhenNothingIsConfigured(): void
    {
        $upsell = new Upsell($this->edition(), $this->scopeConfig());

        $payload = $upsell->getUpsell('ai_translate');

        $this->assertSame('Translate with AI', $payload['title']);
        $this->assertStringContainsString('Nebula Pro', $payload['message']);
        $this->assertSame('Upgrade to Nebula Pro', $payload['ctaLabel']);
        $this->assertSame('https://qoliber.com/nebula-pro', $payload['ctaUrl']);
    }

    /**
     * Configured copy wins, and — the part worth pinning — an EMPTY configured value does not.
     * Magento returns '' for a never-set path just as it does for one a merchant cleared, so
     * treating empty as an override would blank the CTA label on every install that has not touched
     * the config: a button with no text, which looks like a rendering bug rather than a setting.
     */
    public function testConfiguredCopyOverridesTheDefaultsButAnEmptyValueDoesNot(): void
    {
        $configured = new Upsell($this->edition(), $this->scopeConfig(values: [
            'nebula_upgrade/upsell/message' => 'Ask your account manager.',
            'nebula_upgrade/upsell/cta_label' => 'Talk to us',
            'nebula_upgrade/upsell/cta_url' => 'https://example.test/pro',
        ]));

        $payload = $configured->getUpsell('ai_translate');

        $this->assertSame('Ask your account manager.', $payload['message']);
        $this->assertSame('Talk to us', $payload['ctaLabel']);
        $this->assertSame('https://example.test/pro', $payload['ctaUrl']);

        $empty = new Upsell($this->edition(), $this->scopeConfig(values: [
            'nebula_upgrade/upsell/cta_label' => '',
            'nebula_upgrade/upsell/cta_url' => '',
        ]));

        $this->assertSame('Upgrade to Nebula Pro', $empty->getUpsell('ai_translate')['ctaLabel']);
        $this->assertSame('https://qoliber.com/nebula-pro', $empty->getUpsell('ai_translate')['ctaUrl']);
    }

    /**
     * An unknown key still returns a renderable payload rather than a broken one. A caller asking
     * about a feature key that has not been registered yet is a wiring mistake, and it should show
     * a generic prompt, not a page with a missing title.
     */
    public function testAnUnknownFeatureStillProducesSomethingRenderable(): void
    {
        $payload = (new Upsell($this->edition(), $this->scopeConfig()))
            ->getUpsell('not_registered');

        $this->assertSame('Nebula Pro feature', $payload['title']);
        $this->assertSame('', $payload['message']);
        $this->assertNotSame('', $payload['ctaLabel']);
        $this->assertNotSame('', $payload['ctaUrl']);
    }

    /**
     * Every feature in the catalogue must carry its own copy. The failure this pins is the empty
     * dialog #132 described: a key mapped to a module but given no defaults falls through to the
     * generic title with an empty message, and nothing errors — the merchant just sees a prompt
     * that says nothing. The catalogue lives on the free side precisely so this can be asserted
     * without any Pro package installed.
     */
    public function testEveryCataloguedFeatureHasItsOwnTitleAndMessage(): void
    {
        $defaults = (new \ReflectionClassConstant(Upsell::class, 'FEATURE_DEFAULTS'))->getValue();

        $upsell = new Upsell($this->edition(), $this->scopeConfig());
        foreach (array_keys($defaults) as $key) {
            $payload = $upsell->getUpsell($key);
            $this->assertNotSame('Nebula Pro feature', $payload['title'], $key);
            $this->assertNotSame('', $payload['message'], $key);
            $this->assertStringContainsString('Nebula Pro', $payload['message'], $key);
        }
    }

    /**
     * The two constants have to stay in step. FEATURE_DEFAULTS is what the dialog says,
     * FEATURE_DETAILS what the catalogue screen shows — and a key present in the first but missing
     * from the second is a Pro feature that exists,
     * advertises itself in a dialog, and cannot be found on the screen that lists everything.
     */
    public function testTheCatalogueScreenCoversEveryFeatureTheDialogKnows(): void
    {
        $defaults = (new \ReflectionClassConstant(Upsell::class, 'FEATURE_DEFAULTS'))->getValue();
        $details = (new \ReflectionClassConstant(Upsell::class, 'FEATURE_DETAILS'))->getValue();
        $groups = (new \ReflectionClassConstant(Upsell::class, 'GROUPS'))->getValue();

        $cataloguedKeys = array_keys($defaults);
        $screenKeys = array_keys($details);
        sort($cataloguedKeys);
        sort($screenKeys);
        // Order differs on purpose: FEATURE_DEFAULTS reads alphabetically, FEATURE_DETAILS is the
        // order the screen puts them in.
        $this->assertSame($cataloguedKeys, $screenKeys);

        foreach ($details as $key => $detail) {
            $this->assertArrayHasKey($detail['group'], $groups, $key);
            $this->assertNotSame('', $detail['surface'], $key);
            $this->assertNotEmpty($detail['highlights'], $key);
        }
    }

    private function edition(bool $pro = false): Edition
    {
        $edition = $this->createStub(Edition::class);
        $edition->method('isPro')->willReturn($pro);

        return $edition;
    }

    /**
     * @param array<string, string> $values
     */
    private function scopeConfig(bool $enabled = true, array $values = []): ScopeConfigInterface
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('isSetFlag')->willReturn($enabled);
        // Magento returns null for a path that was never set; the class casts to string, and the
        // empty-string fallbacks above are what makes that safe.
        $config->method('getValue')->willReturnCallback(
            static fn (string $path): ?string => $values[$path] ?? null
        );

        return $config;
    }
}
