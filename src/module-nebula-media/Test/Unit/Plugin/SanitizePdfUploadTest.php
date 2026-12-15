<?php

declare(strict_types=1);

namespace Nebula\Media\Test\Unit\Plugin;

use Magento\Cms\Model\Wysiwyg\Images\Storage;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Nebula\Media\Model\Pdf\PdfSanitizerInterface;
use Nebula\Media\Plugin\SanitizePdfUpload;
use PHPUnit\Framework\TestCase;

class SanitizePdfUploadTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $files;

    private string $tmp;

    protected function setUp(): void
    {
        $this->files = $_FILES;
        $this->tmp = (string) tempnam(sys_get_temp_dir(), 'nebula-up');
        $_FILES['image'] = [
            'name' => 'brochure.pdf',
            'type' => 'application/pdf',
            'tmp_name' => $this->tmp,
            'error' => UPLOAD_ERR_OK,
            'size' => 10,
        ];
    }

    protected function tearDown(): void
    {
        $_FILES = $this->files;
        @unlink($this->tmp);
    }

    public function testTheFlagOffLeavesTheUploadAlone(): void
    {
        $sanitizer = $this->createMock(PdfSanitizerInterface::class);
        $sanitizer->expects($this->never())->method('sanitize');

        $this->assertSame(['/media', 'file'], $this->plugin($sanitizer, false)->beforeUploadFile($this->storage(), '/media', 'file'));
    }

    public function testTheFlagOnSanitizesTheTemporaryFile(): void
    {
        $sanitizer = $this->createMock(PdfSanitizerInterface::class);
        $sanitizer->expects($this->once())->method('sanitize')->with($this->tmp)->willReturn(true);

        $this->assertSame(['/media', 'file'], $this->plugin($sanitizer, true)->beforeUploadFile($this->storage(), '/media', 'file'));
    }

    public function testImageUploadsAreNeverSanitized(): void
    {
        $sanitizer = $this->createMock(PdfSanitizerInterface::class);
        $sanitizer->expects($this->never())->method('sanitize');

        $this->plugin($sanitizer, true)->beforeUploadFile($this->storage(), '/media', 'image');
    }

    public function testAFailedUploadIsNotSanitized(): void
    {
        $_FILES['image']['error'] = UPLOAD_ERR_PARTIAL;
        $sanitizer = $this->createMock(PdfSanitizerInterface::class);
        $sanitizer->expects($this->never())->method('sanitize');

        $this->plugin($sanitizer, true)->beforeUploadFile($this->storage(), '/media', 'file');
    }

    private function plugin(PdfSanitizerInterface $sanitizer, bool $enabled): SanitizePdfUpload
    {
        $config = $this->createMock(ScopeConfigInterface::class);
        $config->method('isSetFlag')->with(SanitizePdfUpload::XML_PATH_ENABLED)->willReturn($enabled);

        return new SanitizePdfUpload($config, $sanitizer);
    }

    private function storage(): Storage
    {
        return $this->createMock(Storage::class);
    }
}
