<?php

declare(strict_types=1);

namespace Nebula\ThemeSwitcher\Test\Unit\Observer;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Event\Observer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\ThemeSwitcher\Helper\Config;
use Nebula\ThemeSwitcher\Model\ActiveThemeWriter;
use Nebula\ThemeSwitcher\Observer\MirrorSharedActiveThemeSetting;

/**
 * The guard is the whole point of this observer, so it carries more tests than the mirroring does.
 * The shared path answers MageOS's config.xml default of MageOS/m137-admin-theme when nothing was
 * ever stored, so an observer that mirrored on every Admin-section save would change the admin
 * theme of an install whose merchant only saved a captcha setting.
 */
class MirrorSharedActiveThemeSettingTest extends TestCase
{
    private const SHARED_PATH = Config::XML_PATH_SHARED_ACTIVE_THEME;

    /** @var list<string> themes handed to the writer during one execute() */
    private array $written = [];

    public function testMirrorsTheSavedThemeOntoOurPath(): void
    {
        $this->observer(storedTheme: 'Magento/backend')->execute($this->event([self::SHARED_PATH]));

        $this->assertSame(['Magento/backend'], $this->written);
    }

    /**
     * @param mixed $changedPaths what Magento\Config\Model\Config put in the event
     */
    #[DataProvider('untouchedFieldProvider')]
    public function testDoesNothingWhenTheThemeFieldWasNotTheFieldThatChanged(
        mixed $changedPaths,
        string $because
    ): void {
        $this->observer(storedTheme: 'MageOS/m137-admin-theme')->execute($this->event($changedPaths));

        $this->assertSame([], $this->written, $because);
    }

    /**
     * @return array<string, array{0: mixed, 1: string}>
     */
    public static function untouchedFieldProvider(): array
    {
        return [
            'another field in the same section' => [
                ['admin/captcha/enable'],
                'Saving the Admin section is not the same as choosing an admin theme.',
            ],
            'nothing changed' => [
                [],
                'A save with no changes must not apply a default nobody chose.',
            ],
            'no changed_paths in the event' => [
                null,
                'Reading a missing payload as "everything changed" would flip the theme blind.',
            ],
        ];
    }

    /**
     * A cleared field falls back to MageOS's module default. Mirroring that would write a theme
     * the merchant did not pick; leaving it alone keeps whatever they last chose.
     */
    public function testDoesNothingWhenTheSavedValueIsEmpty(): void
    {
        $this->observer(storedTheme: '')->execute($this->event([self::SHARED_PATH]));

        $this->assertSame([], $this->written);
    }

    private function observer(string $storedTheme): MirrorSharedActiveThemeSetting
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn($storedTheme);

        $writer = $this->createStub(ActiveThemeWriter::class);
        $writer->method('write')->willReturnCallback(
            function (string $themeCode): void {
                $this->written[] = $themeCode;
            }
        );

        return new MirrorSharedActiveThemeSetting($scopeConfig, $writer);
    }

    private function event(mixed $changedPaths): Observer
    {
        $observer = $this->createStub(Observer::class);
        $observer->method('getData')->willReturn($changedPaths);

        return $observer;
    }
}
