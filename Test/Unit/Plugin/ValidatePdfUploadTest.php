<?php

declare(strict_types=1);

namespace Nebula\Media\Test\Unit\Plugin;

use Magento\Cms\Model\Wysiwyg\Images\Storage;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Nebula\Media\Plugin\ValidatePdfUpload;
use PHPUnit\Framework\TestCase;

class ValidatePdfUploadTest extends TestCase
{
    private string $dir;

    /** @var array<string, mixed> */
    private array $files;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/nebula-pdf-' . uniqid();
        mkdir($this->dir);
        $this->files = $_FILES;
    }

    protected function tearDown(): void
    {
        $_FILES = $this->files;
        array_map('unlink', glob($this->dir . '/*') ?: []);
        rmdir($this->dir);
    }

    public function testAValidPdfPasses(): void
    {
        $this->upload('brochure.pdf', "%PDF-1.7\n%\xE2\xE3\n1 0 obj\n<<>>\nendobj\n");

        $this->assertSame(['/media', 'file'], $this->plugin()->beforeUploadFile($this->storage(), '/media', 'file'));
    }

    public function testARenamedNonPdfIsRefused(): void
    {
        $this->upload('brochure.pdf', "MZ\x90\x00 not a pdf");

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('is not a valid PDF');
        $this->plugin()->beforeUploadFile($this->storage(), '/media', 'file');
    }

    public function testAPdfSignatureWithTheWrongContentTypeIsRefused(): void
    {
        $this->upload('brochure.pdf', "%PDF-1.7\n", 'image/png');

        $this->expectException(LocalizedException::class);
        $this->plugin()->beforeUploadFile($this->storage(), '/media', 'file');
    }

    public function testAPlainTextFileIsRefusedEvenWithAPdfSignature(): void
    {
        $this->upload('brochure.pdf', "%PDF-1.7\n" . str_repeat('hello ', 10), 'text/plain');

        $this->expectException(LocalizedException::class);
        $this->plugin()->beforeUploadFile($this->storage(), '/media', 'file');
    }

    public function testAnOversizePdfIsRefusedWithTheLimitInTheMessage(): void
    {
        $this->upload('big.pdf', "%PDF-1.7\n" . str_repeat('0', 2 * 1024 * 1024));

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('1 MB');
        $this->plugin(1)->beforeUploadFile($this->storage(), '/media', 'file');
    }

    public function testTheLimitDefaultsToTenMegabytes(): void
    {
        $this->upload('ok.pdf', "%PDF-1.7\n" . str_repeat('0', 2 * 1024 * 1024));

        $this->assertSame(
            ['/media', 'file'],
            $this->plugin(null)->beforeUploadFile($this->storage(), '/media', 'file')
        );
    }

    public function testImageUploadsAreLeftToCore(): void
    {
        $this->upload('hero.png', 'not looked at');

        $this->assertSame(['/media', 'image'], $this->plugin()->beforeUploadFile($this->storage(), '/media', 'image'));
    }

    public function testAMissingUploadIsLeftToCore(): void
    {
        $_FILES = [];

        $this->assertSame(['/media', 'file'], $this->plugin()->beforeUploadFile($this->storage(), '/media', 'file'));
    }

    private function upload(string $name, string $content, ?string $type = null): void
    {
        $tmp = $this->dir . '/' . uniqid('up');
        file_put_contents($tmp, $content);
        $_FILES['image'] = [
            'name' => $name,
            'type' => $type ?? 'application/pdf',
            'tmp_name' => $tmp,
            'error' => UPLOAD_ERR_OK,
            'size' => filesize($tmp),
        ];
    }

    private function plugin(?int $limitMb = 10): ValidatePdfUpload
    {
        $config = $this->createMock(ScopeConfigInterface::class);
        $config->method('getValue')->willReturn($limitMb);

        return new ValidatePdfUpload($config);
    }

    private function storage(): Storage
    {
        return $this->createMock(Storage::class);
    }
}
