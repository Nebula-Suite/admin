<?php

declare(strict_types=1);

namespace Nebula\Media\Model\Pdf;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Nebula\Media\Plugin\ValidatePdfUpload;
use Psr\Log\LoggerInterface;

/**
 * Rebuilds a PDF through a PostScript round trip (ps2write, then pdfwrite). PostScript cannot
 * carry JavaScript, actions or embedded files, so they are dropped while text stays selectable.
 * A single pdfwrite pass copies actions through, which is why there are two.
 */
class GhostscriptPdfSanitizer implements PdfSanitizerInterface
{
    public const XML_PATH_BINARY = 'nebula_media/upload/pdf_sanitize_binary';

    private const SIGNATURE = '%PDF-';
    private const DEFAULT_MAX_SIZE_MB = 10;

    /**
     * @param LoggerInterface $logger
     * @param ScopeConfigInterface $scopeConfig
     * @param string[] $fallbackDirectories Searched after PATH, which PHP-FPM rarely carries Homebrew on.
     * @param int $timeoutSeconds Wall-clock limit per Ghostscript pass, so a crafted PDF cannot hold a worker.
     */
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly array $fallbackDirectories = ['/opt/homebrew/bin', '/usr/local/bin', '/usr/bin'],
        private readonly int $timeoutSeconds = 60
    ) {
    }

    /**
     * The configured binary, else the first executable `gs` on PATH or in the fallback directories.
     *
     * @return string|null Null when Ghostscript cannot be found.
     */
    public function binary(): ?string
    {
        $configured = trim((string) $this->scopeConfig->getValue(self::XML_PATH_BINARY));

        if ($configured !== '') {
            return $configured;
        }

        $path = (string) getenv('PATH');
        $directories = array_merge($path === '' ? [] : explode(PATH_SEPARATOR, $path), $this->fallbackDirectories);

        foreach ($directories as $directory) {
            $candidate = rtrim($directory, '/') . '/gs';

            if (is_file($candidate) && is_executable($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @inheritDoc
     */
    public function sanitize(string $path): bool
    {
        $binary = $this->binary();

        if ($binary === null) {
            $this->logger->warning('Nebula Media: PDF kept as uploaded, Ghostscript was not found.');

            return false;
        }

        $output = $path . '.gs-' . bin2hex(random_bytes(4));
        $intermediate = $output . '.ps';

        try {
            $error = $this->run($binary, $path, $intermediate, $output);

            if ($error !== null) {
                $this->logger->warning('Nebula Media: PDF kept as uploaded, Ghostscript sanitizing skipped.', [
                    'reason' => $error,
                ]);

                return false;
            }

            return rename($output, $path);
        } finally {
            foreach ([$intermediate, $output] as $temporary) {
                if (is_file($temporary)) {
                    unlink($temporary);
                }
            }
        }
    }

    /**
     * @param string $binary
     * @param string $input
     * @param string $intermediate
     * @param string $output
     * @return string|null Why no clean PDF came out, or null when $output is one.
     */
    private function run(string $binary, string $input, string $intermediate, string $output): ?string
    {
        $error = $this->ghostscript($binary, 'ps2write', $input, $intermediate)
            ?? $this->ghostscript($binary, 'pdfwrite', $intermediate, $output);

        if ($error !== null) {
            return $error;
        }

        $head = is_file($output) ? (string) file_get_contents($output, false, null, 0, strlen(self::SIGNATURE)) : '';

        if ($head !== self::SIGNATURE) {
            return 'Ghostscript did not produce a PDF.';
        }

        $limitMb = (int) $this->scopeConfig->getValue(ValidatePdfUpload::XML_PATH_MAX_SIZE_MB)
            ?: self::DEFAULT_MAX_SIZE_MB;

        return filesize($output) > $limitMb * 1024 * 1024
            ? 'The sanitized PDF is larger than the ' . $limitMb . ' MB limit.'
            : null;
    }

    /**
     * @param string $binary
     * @param string $device
     * @param string $input
     * @param string $output
     * @return string|null The failure, or null when Ghostscript exited cleanly.
     */
    private function ghostscript(string $binary, string $device, string $input, string $output): ?string
    {
        $process = @proc_open(
            [
                $binary, '-q', '-dSAFER', '-dBATCH', '-dNOPAUSE', '-dNOOUTERSAVE', '-dAutoRotatePages=/None',
                '-sDEVICE=' . $device, '-sOutputFile=' . $output, $input,
            ],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );

        if (!is_resource($process)) {
            return 'Ghostscript binary "' . $binary . '" could not be started.';
        }

        foreach ([1, 2] as $pipe) {
            stream_set_blocking($pipes[$pipe], false);
        }

        $stderr = '';
        $deadline = microtime(true) + $this->timeoutSeconds;
        $open = [1 => $pipes[1], 2 => $pipes[2]];

        while ($open !== []) {
            if (microtime(true) >= $deadline) {
                proc_terminate($process, 9);
                array_map('fclose', $pipes);
                proc_close($process);

                return 'Ghostscript timed out after ' . $this->timeoutSeconds . ' seconds.';
            }

            $read = $open;
            $write = $except = null;

            if (stream_select($read, $write, $except, 0, 200000) === false) {
                break;
            }

            foreach ($read as $stream) {
                $chunk = (string) fread($stream, 8192);

                if ($stream === $pipes[2]) {
                    $stderr .= $chunk;
                }

                if ($chunk === '' && feof($stream)) {
                    unset($open[array_search($stream, $open, true)]);
                }
            }
        }

        array_map('fclose', $pipes);

        return proc_close($process) === 0 ? null : 'Ghostscript failed: ' . trim($stderr);
    }
}
