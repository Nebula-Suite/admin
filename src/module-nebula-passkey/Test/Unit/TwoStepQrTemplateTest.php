<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit;

use Magento\Framework\Escaper;
use Magento\Framework\ZendEscaper;
use Magento\Framework\Translate\InlineInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Magento's escapeUrl() filters link targets and rejects the `data:` scheme, so a QR code passed
 * through it renders as a broken image. The admin template is rendered with the real Escaper and
 * the QR data URI must reach the img src intact.
 */
class TwoStepQrTemplateTest extends TestCase
{
    private const QR = 'data:image/svg+xml;base64,PHN2Zy8+';

    public function testAdminTemplateKeepsTheQrDataUriInTheImageSource(): void
    {
        $block = new class (self::QR) {
            public function __construct(private readonly string $qr)
            {
            }

            /** @return array<int, string> */
            public function consumeFreshRecoveryCodes(): array
            {
                return [];
            }

            public function isOn(): bool
            {
                return false;
            }

            public function isEnrolling(): bool
            {
                return true;
            }

            public function getQrCodeDataUri(): string
            {
                return $this->qr;
            }

            public function getEnrolmentSecret(): ?string
            {
                return null;
            }

            public function getActionUrl(string $action): string
            {
                return '/admin/' . $action;
            }

            public function getFormKey(): string
            {
                return 'KEY';
            }

            public function getRemainingRecoveryCodeCount(): int
            {
                return 0;
            }
        };

        $this->assertSame(
            self::QR,
            $this->qrSource(__DIR__ . '/../../view/adminhtml/templates/totp/index.phtml', $block)
        );
    }

    public function testCustomerTemplateEscapesTheQrAsAnAttribute(): void
    {
        $source = (string) file_get_contents(__DIR__ . '/../../view/frontend/templates/customer/two-step.phtml');
        $this->assertStringContainsString('<img src="<?= $escaper->escapeHtmlAttr($qr) ?>"', $source);
    }

    /**
     * @param string $template
     * @param object $block
     * @return string
     */
    private function qrSource(string $template, object $block): string
    {
        $escaper = new Escaper();
        $inline = $this->createStub(InlineInterface::class);
        (new \ReflectionProperty(Escaper::class, 'translateInline'))->setValue($escaper, $inline);
        (new \ReflectionProperty(Escaper::class, 'logger'))->setValue($escaper, new NullLogger());
        (new \ReflectionProperty(Escaper::class, 'escaper'))->setValue($escaper, new ZendEscaper());
        $level = ob_get_level();
        ob_start();
        try {
            (static function () use ($template, $block, $escaper): void {
                include $template;
            })();
            $html = (string) ob_get_contents();
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }

        $this->assertMatchesRegularExpression('~<img[^>]*src="~', $html);
        preg_match('/<img[^>]*src="([^"]*)"/', $html, $m);

        return html_entity_decode($m[1] ?? '');
    }
}
