<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Template;

use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\ObjectManagerInterface;
use Nebula\Theme\ViewModel\HeaderDate;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * A layout cached before an upgrade lacks newer block arguments, and the dashboard still has to load.
 */
class DashboardTemplateTest extends TestCase
{
    private const TEMPLATE = __DIR__
        . '/../../../../theme-adminhtml-nebula/Magento_Backend/templates/dashboard/index.phtml';

    private mixed $previousObjectManager;

    protected function setUp(): void
    {
        $this->previousObjectManager = (new ReflectionProperty(ObjectManager::class, '_instance'))->getValue();

        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturn($this->createStub(Session::class));
        ObjectManager::setInstance($objectManager);
    }

    protected function tearDown(): void
    {
        (new ReflectionProperty(ObjectManager::class, '_instance'))->setValue(null, $this->previousObjectManager);
    }

    public function testLoadsWithoutTheLifetimeSalesArgument(): void
    {
        $html = $this->render();

        self::assertStringContainsString('nebula-dashboard-page', $html);
        self::assertStringNotContainsString('nebula-dashboard-lifetime-card', $html);
    }

    /**
     * @return string
     */
    private function render(): string
    {
        $headerDate = $this->createStub(HeaderDate::class);
        $headerDate->method('hour')->willReturn(9);

        $block = new class ($headerDate) {
            public function __construct(private readonly HeaderDate $headerDate)
            {
            }

            public function getData(string $key): ?HeaderDate
            {
                return $key === 'header_date' ? $this->headerDate : null;
            }

            public function getChildBlock(string $alias): bool
            {
                return false;
            }

            public function getChildHtml(string $alias): string
            {
                return '';
            }

            public function getRequest(): object
            {
                return new class {
                    public function getParam(string $name): ?string
                    {
                        return null;
                    }
                };
            }

            public function getLayout(): object
            {
                return new class {
                    public function createBlock(string $class): object
                    {
                        return new class {
                            public function toHtml(): string
                            {
                                return '';
                            }
                        };
                    }
                };
            }

            public function getUrl(string $path, array $params = []): string
            {
                return $path;
            }

            public function getFormKey(): string
            {
                return 'key';
            }

            public function escapeHtml(mixed $value): string
            {
                return (string) $value;
            }

            public function escapeHtmlAttr(mixed $value): string
            {
                return (string) $value;
            }

            public function escapeUrl(string $url): string
            {
                return $url;
            }
        };

        ob_start();
        try {
            include self::TEMPLATE;
        } finally {
            $html = (string) ob_get_clean();
        }

        return $html;
    }
}
