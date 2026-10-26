<?php

declare(strict_types=1);

namespace Nebula\Media\Test\Unit\Plugin;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Validation\ValidationException;
use Magento\Framework\Image\Adapter\AdapterInterface;
use Magento\Framework\Image\Adapter\ConfigInterface;
use Magento\Framework\Image\AdapterFactory;
use Magento\MediaStorage\Model\File\Validator\Image;
use PHPUnit\Framework\TestCase;
use Nebula\Media\Plugin\NameTheImageAdapterFailure;

/**
 * The whole point of the plugin is which of two causes a rejection is blamed on,
 * so every test here is about the message rather than about the boolean.
 */
class NameTheImageAdapterFailureTest extends TestCase
{
    /**
     * @param \Throwable|null $adapterError What AdapterFactory::create() does.
     * @param string $alias The configured adapter alias.
     */
    private function plugin(?\Throwable $adapterError, string $alias = 'IMAGEMAGICK'): NameTheImageAdapterFailure
    {
        $factory = $this->createMock(AdapterFactory::class);
        if ($adapterError === null) {
            $factory->method('create')->willReturn($this->createMock(AdapterInterface::class));
        } else {
            $factory->method('create')->willThrowException($adapterError);
        }

        $config = $this->createMock(ConfigInterface::class);
        $config->method('getAdapterAlias')->willReturn($alias);

        return new NameTheImageAdapterFailure($factory, $config);
    }

    /**
     * The common case by a wide margin: nothing is wrong with the adapter, so the
     * plugin must not touch a valid upload at all.
     */
    public function testAValidFileIsLeftAlone(): void
    {
        $plugin = $this->plugin(new \RuntimeException('never asked'));

        $this->assertTrue($plugin->afterIsValid($this->createMock(Image::class), true));
    }

    /**
     * A rejection with a working adapter is a rejection about the file, and core's
     * own message is the right one. The plugin must not invent a second cause.
     */
    public function testARejectionWithAWorkingAdapterPassesThrough(): void
    {
        $plugin = $this->plugin(null);

        $this->assertFalse($plugin->afterIsValid($this->createMock(Image::class), false));
    }

    /**
     * The case that cost an afternoon: `IMAGEMAGICK` configured, Imagick not loaded,
     * and a PNG that `getimagesize` reads happily refused as "not a valid image".
     */
    public function testAMissingExtensionIsNamedRatherThanBlamedOnTheFile(): void
    {
        $plugin = $this->plugin(
            new LocalizedException(__('Required PHP extension "Imagick" was not loaded.'))
        );

        try {
            $plugin->afterIsValid($this->createMock(Image::class), false);
            $this->fail('Expected the plugin to name the adapter.');
        } catch (ValidationException $e) {
            $message = $e->getMessage();
            $this->assertStringContainsString('IMAGEMAGICK', $message);
            $this->assertStringContainsString('Imagick', $message);
            $this->assertStringContainsString('not a problem with the file', $message);
        }
    }

    /**
     * The factory's own failures are \InvalidArgumentException, not LocalizedException,
     * which is why the plugin catches Throwable.
     */
    public function testAnAdapterThatIsNotSetUpIsAlsoNamed(): void
    {
        $plugin = $this->plugin(
            new \InvalidArgumentException("Image adapter for 'GD3' is not setup."),
            'GD3'
        );

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/GD3/');

        $plugin->afterIsValid($this->createMock(Image::class), false);
    }

    /**
     * "No adapter selected" is a real configuration state and the factory rejects it,
     * so the message has to say something rather than leaving an empty bracket.
     */
    public function testAnUnsetAdapterStillReadsAsASentence(): void
    {
        $plugin = $this->plugin(new \InvalidArgumentException('Image adapter is not selected.'), '');

        try {
            $plugin->afterIsValid($this->createMock(Image::class), false);
            $this->fail('Expected the plugin to name the adapter.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('(none selected)', $e->getMessage());
        }
    }

    /**
     * The adapter's own message is the useful half, and core's ends with a full stop
     * while the factory's does not. One trailing stop either way.
     */
    public function testTheAdaptersMessageIsPunctuatedOnce(): void
    {
        $plugin = $this->plugin(new \InvalidArgumentException('Image adapter is not selected'));

        try {
            $plugin->afterIsValid($this->createMock(Image::class), false);
            $this->fail('Expected the plugin to name the adapter.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('is not selected. This is not a problem', $e->getMessage());
        }
    }
}
