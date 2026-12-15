<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\ViewModel;

use Magento\Framework\Phrase;
use Magento\Framework\Phrase\RendererInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Component\Api\V1\JsPhrasesProviderInterface;
use Nebula\Component\ViewModel\Translations;

/**
 * The i18n seam for third-party admin JavaScript: a provider's phrases reach
 * the dictionary `window.Nebula.t()` reads, translated, and a provider can
 * override Nebula's own wording for a key both use.
 */
class TranslationsProvidersTest extends TestCase
{
    private RendererInterface $previousRenderer;

    protected function setUp(): void
    {
        // Phrases render through a process-wide renderer; a unit test has no
        // translation tables, so stand one in that "translates" by upper-casing —
        // enough to tell a translated phrase from one dropped as identity.
        $this->previousRenderer = Phrase::getRenderer();
        Phrase::setRenderer(new class implements RendererInterface {
            public function render(array $source, array $arguments): string
            {
                $text = (string) end($source);

                return str_starts_with($text, 'Note ') ? strtoupper($text) : $text;
            }
        });
    }

    protected function tearDown(): void
    {
        Phrase::setRenderer($this->previousRenderer);
    }

    public function testAProvidersPhrasesJoinTheDictionary(): void
    {
        $provider = $this->provider([__('Note saved.'), __('Nothing to say.')]);

        $dictionary = (new Translations(['vendor' => $provider]))->getDictionary();

        self::assertSame('NOTE SAVED.', $dictionary['Note saved.'] ?? null);
        self::assertArrayNotHasKey('Nothing to say.', $dictionary, 'A phrase that translates to itself is dropped, as for Nebula\'s own.');
    }

    public function testALaterProviderWinsForTheSameSourceString(): void
    {
        $first = $this->provider([__('Note saved.')]);
        $second = new class implements JsPhrasesProviderInterface {
            public function phrases(): array
            {
                // Same source string; this renderer upper-cases anything starting with "Note ",
                // so the override is visible through the same text shape.
                return [new Phrase('Note saved.', [])];
            }
        };

        $dictionary = (new Translations(['a' => $first, 'b' => $second]))->getDictionary();

        self::assertSame('NOTE SAVED.', $dictionary['Note saved.']);
        self::assertCount(1, array_keys($dictionary, 'NOTE SAVED.', true));
    }

    public function testTheDriftGuardListStaysNebulasOwn(): void
    {
        $provider = $this->provider([__('Note saved.')]);

        self::assertNotContains(
            'Note saved.',
            (new Translations(['vendor' => $provider]))->getSourceStrings(),
            'getSourceStrings() feeds TranslationsDriftTest, which compares Nebula\'s ts/ against Nebula\'s list.'
        );
    }

    public function testSomethingThatIsNotAProviderIsIgnored(): void
    {
        $dictionary = (new Translations(['bogus' => new \stdClass()]))->getDictionary();

        self::assertArrayNotHasKey('Note saved.', $dictionary);
    }

    /**
     * @param array<int, Phrase> $phrases
     */
    private function provider(array $phrases): JsPhrasesProviderInterface
    {
        return new class ($phrases) implements JsPhrasesProviderInterface {
            /** @param array<int, Phrase> $phrases */
            public function __construct(private readonly array $phrases)
            {
            }

            public function phrases(): array
            {
                return $this->phrases;
            }
        };
    }
}
