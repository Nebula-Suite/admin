<?php

declare(strict_types=1);

namespace Nebula\Media\Test\Unit\Model\Pdf;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Nebula\Media\Model\Pdf\GhostscriptPdfSanitizer;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class GhostscriptPdfSanitizerTest extends TestCase
{
    private string $dir;

    private string|false $originalPath;

    protected function setUp(): void
    {
        $this->originalPath = getenv('PATH');
        $this->dir = sys_get_temp_dir() . '/nebula-gs-' . uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        putenv('PATH=' . $this->originalPath);
        array_map('unlink', glob($this->dir . '/*') ?: []);
        rmdir($this->dir);
    }

    public function testThePdfIsRewrittenThroughGhostscript(): void
    {
        $gs = $this->fakeGhostscript('printf "%%PDF-1.7 clean" > "$OUT"');
        $pdf = $this->pdf("%PDF-1.7 /JavaScript (app.alert(1))");

        $this->assertTrue($this->sanitizer($gs, $this->silentLogger())->sanitize($pdf));
        $this->assertSame('%PDF-1.7 clean', file_get_contents($pdf));
    }

    public function testAMissingBinaryKeepsTheFileAndWarns(): void
    {
        $pdf = $this->pdf('%PDF-1.7 original');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning');

        $this->assertFalse($this->sanitizer($this->dir . '/no-such-gs', $logger)->sanitize($pdf));
        $this->assertSame('%PDF-1.7 original', file_get_contents($pdf));
    }

    public function testAFailingGhostscriptKeepsTheFileAndWarns(): void
    {
        $gs = $this->fakeGhostscript('echo broken >&2; exit 1');
        $pdf = $this->pdf('%PDF-1.7 original');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning');

        $this->assertFalse($this->sanitizer($gs, $logger)->sanitize($pdf));
        $this->assertSame('%PDF-1.7 original', file_get_contents($pdf));
    }

    public function testOutputThatIsNotAPdfIsDiscarded(): void
    {
        $gs = $this->fakeGhostscript('printf "garbage" > "$OUT"');
        $pdf = $this->pdf('%PDF-1.7 original');

        $this->assertFalse($this->sanitizer($gs, $this->createStub(LoggerInterface::class))->sanitize($pdf));
        $this->assertSame('%PDF-1.7 original', file_get_contents($pdf));
    }

    public function testNoTemporaryFileIsLeftBehind(): void
    {
        $gs = $this->fakeGhostscript('exit 1');
        $pdf = $this->pdf('%PDF-1.7 original');

        $this->sanitizer($gs, $this->createStub(LoggerInterface::class))->sanitize($pdf);

        $this->assertSame([$gs, $pdf], glob($this->dir . '/*'));
    }

    public function testABinaryMissingFromPathIsFoundInAFallbackDirectory(): void
    {
        $this->fakeGhostscript('printf "%%PDF-1.7 clean" > "$OUT"');
        putenv('PATH=' . $this->dir . '/empty');
        $pdf = $this->pdf('%PDF-1.7 original');

        $sanitizer = new GhostscriptPdfSanitizer($this->silentLogger(), $this->config(''), [$this->dir]);

        $this->assertTrue($sanitizer->sanitize($pdf));
        $this->assertSame('%PDF-1.7 clean', file_get_contents($pdf));
    }

    public function testNoBinaryAnywhereKeepsTheFileAndWarns(): void
    {
        putenv('PATH=' . $this->dir . '/empty');
        $pdf = $this->pdf('%PDF-1.7 original');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning');

        $sanitizer = new GhostscriptPdfSanitizer($logger, $this->config(''), [$this->dir . '/nowhere']);

        $this->assertFalse($sanitizer->sanitize($pdf));
        $this->assertSame('%PDF-1.7 original', file_get_contents($pdf));
    }

    public function testTheConfiguredBinaryWinsOverPathAndFallbacks(): void
    {
        $gs = $this->fakeGhostscript('printf "%%PDF-1.7 configured" > "$OUT"');
        $pdf = $this->pdf('%PDF-1.7 original');

        $sanitizer = new GhostscriptPdfSanitizer($this->silentLogger(), $this->config($gs), ['/nowhere']);

        $this->assertTrue($sanitizer->sanitize($pdf));
        $this->assertSame('%PDF-1.7 configured', file_get_contents($pdf));
    }

    public function testAGhostscriptThatRunsTooLongIsKilledAndTheFileKept(): void
    {
        $gs = $this->fakeGhostscript('exec sleep 10');
        $pdf = $this->pdf('%PDF-1.7 original');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning');
        $sanitizer = new GhostscriptPdfSanitizer($logger, $this->config($gs), timeoutSeconds: 1);

        $started = microtime(true);

        $this->assertFalse($sanitizer->sanitize($pdf));
        $this->assertLessThan(5, microtime(true) - $started);
        $this->assertSame('%PDF-1.7 original', file_get_contents($pdf));
        $this->assertSame([$gs, $pdf], glob($this->dir . '/*'));
    }

    public function testOutputLargerThanTheSizeCapIsDiscarded(): void
    {
        $gs = $this->fakeGhostscript('{ printf "%%PDF-1.7 "; head -c 2097152 /dev/zero; } > "$OUT"');
        $pdf = $this->pdf('%PDF-1.7 original');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning');

        $this->assertFalse((new GhostscriptPdfSanitizer($logger, $this->config($gs, '1')))->sanitize($pdf));
        $this->assertSame('%PDF-1.7 original', file_get_contents($pdf));
    }

    public function testOutputWithinTheSizeCapIsKept(): void
    {
        $gs = $this->fakeGhostscript('{ printf "%%PDF-1.7 "; head -c 2097152 /dev/zero; } > "$OUT"');
        $pdf = $this->pdf('%PDF-1.7 original');

        $this->assertTrue($this->sanitizer($gs, $this->silentLogger())->sanitize($pdf));
    }

    public function testRealGhostscriptDropsAnOpenActionScript(): void
    {
        $gs = (new GhostscriptPdfSanitizer($this->silentLogger(), $this->config('')))->binary();

        if ($gs === null) {
            $this->markTestSkipped('Ghostscript is not installed.');
        }

        $pdf = $this->pdf(
            "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R/OpenAction<</S/JavaScript/JS(app.alert(1))>>>>endobj\n"
            . "2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n"
            . "3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 100 100]>>endobj\ntrailer<</Root 1 0 R>>\n"
        );

        $this->assertTrue($this->sanitizer($gs, $this->silentLogger())->sanitize($pdf));
        $this->assertStringNotContainsString('JavaScript', (string) file_get_contents($pdf));
    }

    private function sanitizer(string $binary, LoggerInterface $logger): GhostscriptPdfSanitizer
    {
        return new GhostscriptPdfSanitizer($logger, $this->config($binary));
    }

    private function config(string $binary, string $maxSizeMb = ''): ScopeConfigInterface
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturnCallback(
            static fn (string $path) => $path === GhostscriptPdfSanitizer::XML_PATH_BINARY ? $binary : $maxSizeMb
        );

        return $config;
    }

    private function silentLogger(): LoggerInterface
    {
        return $this->createStub(LoggerInterface::class);
    }

    private function pdf(string $content): string
    {
        $path = $this->dir . '/upload.pdf';
        file_put_contents($path, $content);

        return $path;
    }

    /**
     * A stand-in for gs that finds its -sOutputFile argument and runs the given shell line.
     */
    private function fakeGhostscript(string $body): string
    {
        $path = $this->dir . '/gs';
        $script = "#!/bin/sh\nfor a in \"\$@\"; do case \"\$a\" in -sOutputFile=*) OUT=\"\${a#-sOutputFile=}\";; esac; done\n$body\n";
        file_put_contents($path, $script);
        chmod($path, 0755);

        return $path;
    }
}
