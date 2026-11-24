<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\ScopeHint;

use Magento\Config\Model\Config\Backend\Encrypted;
use Magento\Config\Model\Config\Structure\Element\Field;
use Nebula\Theme\Model\ScopeHint\ValueFormatter;
use PHPUnit\Framework\TestCase;

/**
 * The scope hint shows labels for options, a mask for secrets and short plain text otherwise.
 */
class ValueFormatterTest extends TestCase
{
    public function testSelectValuesShowTheirOptionLabels(): void
    {
        $field = $this->field('multiselect', [['value' => '0', 'label' => 'Sunday'], ['value' => '6', 'label' => 'Saturday']]);

        self::assertSame('Sunday, Saturday', (new ValueFormatter())->format('0,6', $field));
    }

    public function testSecretsAreMaskedAndEmptyStaysEmpty(): void
    {
        $formatter = new ValueFormatter();

        self::assertSame('●●●●●●', $formatter->format('s3cret', $this->field('obscure')));
        self::assertSame('', $formatter->format('', $this->field('obscure')));
        self::assertSame('', $formatter->format(null, null));
    }

    public function testEncryptedBackendModelIsMaskedWhateverTheFrontendType(): void
    {
        $field = $this->field('text', [], Encrypted::class);

        self::assertSame('●●●●●●', (new ValueFormatter())->format('0:3:abc==', $field));
        self::assertSame('plain', (new ValueFormatter())->format('plain', $this->field('text', [], 'Some\\Other\\Backend')));
    }

    public function testMarkupIsStrippedAndLongTextCut(): void
    {
        $text = (new ValueFormatter())->format('<p>' . str_repeat('a', 200) . '</p>', null);

        self::assertSame(120, mb_strlen($text));
        self::assertStringEndsWith('…', $text);
        self::assertSame('(complex value)', (new ValueFormatter())->format(['a' => 1], null));
    }

    /**
     * @param list<array{value: string, label: string}> $options
     */
    private function field(string $type, array $options = [], ?string $backendModel = null): Field
    {
        $field = $this->createStub(Field::class);
        $field->method('getType')->willReturn($type);
        $field->method('getPath')->willReturn('section/group/' . $type);
        $field->method('hasOptions')->willReturn($options !== []);
        $field->method('getOptions')->willReturn($options);
        $field->method('getAttribute')->with('backend_model')->willReturn($backendModel);

        return $field;
    }
}
