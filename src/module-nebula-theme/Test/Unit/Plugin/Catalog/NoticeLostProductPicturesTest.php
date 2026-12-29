<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Plugin\Catalog;

use Magento\Catalog\Controller\Adminhtml\Product\Save;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Message\ManagerInterface;
use Nebula\Theme\Model\Product\RefusedNewProduct;
use Nebula\Theme\Plugin\Catalog\NoticeLostProductPictures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class NoticeLostProductPicturesTest extends TestCase
{
    /**
     * @param array<string, mixed> $posted
     */
    #[DataProvider('saves')]
    public function testItAsksForThePicturesAgainOnlyWhenTheyAreLost(array $posted, bool $loses, int $notices): void
    {
        $request = $this->createStub(Http::class);
        $request->method('getPostValue')->willReturn($posted);
        $save = $this->createStub(Save::class);
        $save->method('getRequest')->willReturn($request);
        $refused = $this->createStub(RefusedNewProduct::class);
        $refused->method('losesPictures')->willReturn($loses);
        $messages = $this->createMock(ManagerInterface::class);
        $messages->expects(self::exactly($notices))->method('addNoticeMessage');

        self::assertSame('redirect', (new NoticeLostProductPictures($refused, $messages))->afterExecute($save, 'redirect'));
    }

    /**
     * @return array<string, array{array<string, mixed>, bool, int}>
     */
    public static function saves(): array
    {
        $pictures = ['media_gallery' => ['images' => ['n0' => ['file' => '/a/l/alpha.jpg.tmp']]]];

        return [
            'pictures lost' => [$pictures, true, 1],
            'pictures kept' => [$pictures, false, 0],
            'no pictures posted' => [['name' => 'Typed'], true, 0],
        ];
    }
}
