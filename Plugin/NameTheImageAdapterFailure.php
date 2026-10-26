<?php

declare(strict_types=1);

namespace Nebula\Media\Plugin;

use Magento\Framework\Validation\ValidationException;
use Magento\Framework\Image\Adapter\ConfigInterface;
use Magento\Framework\Image\AdapterFactory;
use Magento\MediaStorage\Model\File\Validator\Image;

/**
 * Say which image adapter is unavailable, instead of blaming the file.
 *
 * `Image::isValid()` builds the configured adapter and opens the file inside a
 * `catch (\Exception)` that turns EVERY failure into "not a valid image". The
 * uploader then reports "File validation failed. Check Image Processing
 * Settings in the Store Configuration." So a store whose `dev/image/default_adapter`
 * names an adapter with no PHP extension behind it refuses every upload, on every
 * surface that shares this uploader — the product gallery, the media manager and
 * the WYSIWYG browser — and the message names the config section without naming
 * anything in it. The one thing it rules out is the one thing that is wrong.
 *
 * That is #23. It cost an afternoon on an install where `IMAGEMAGICK` was
 * configured and Imagick was not loaded, with a PNG that `getimagesize` and
 * `imagecreatefrompng` both read happily.
 *
 * So: when the validator says no, ask the adapter whether it could have said yes.
 * `AdapterFactory::create()` answers in one call — it resolves the alias, builds
 * the class and runs `checkDependencies()`, which is the extension check. If that
 * throws, the file was never the subject and the message says so. If it succeeds,
 * the file really is the problem and core's message stands unchanged.
 *
 * A plugin on the validator rather than on the uploader, because the validator is
 * where the cause is swallowed and it is the piece every affected surface shares.
 */
class NameTheImageAdapterFailure
{
    public function __construct(
        private readonly AdapterFactory $adapterFactory,
        private readonly ConfigInterface $imageConfig
    ) {
    }

    /**
     * @param Image $subject Core's image validator.
     * @param bool $result Whether it accepted the file.
     * @return bool `$result`, unchanged. The failing case throws instead.
     * @throws ValidationException When the configured adapter cannot be built.
     */
    public function afterIsValid(Image $subject, bool $result): bool
    {
        if ($result) {
            return $result;
        }

        try {
            $this->adapterFactory->create();
        } catch (\Throwable $e) {
            // Catching Throwable rather than Exception on purpose: the failure
            // this exists to name is an \InvalidArgumentException from the
            // factory or a LocalizedException from checkDependencies(), and a
            // future adapter that fails some third way should still be named
            // rather than falling back to blaming the file.
            throw new ValidationException(
                __(
                    'The configured image adapter (%1) is not available: %2 '
                    . 'This is not a problem with the file. Install what the adapter needs, or '
                    . 'choose another one under Stores > Configuration > Advanced > Developer > '
                    . 'Image Processing Settings.',
                    $this->adapterAlias(),
                    rtrim($e->getMessage(), '.') . '.'
                ),
                // ValidationException's cause is typed \Exception, and the catch above is
                // deliberately wider than that, so an \Error arrives with no cause rather
                // than replacing this message with a TypeError from the constructor.
                $e instanceof \Exception ? $e : null
            );
        }

        return $result;
    }

    /**
     * @return string The configured adapter alias, or a stand-in when none is set.
     */
    private function adapterAlias(): string
    {
        $alias = (string) $this->imageConfig->getAdapterAlias();

        // Empty is itself a valid answer to "which adapter", and the one the
        // factory rejects with "Image adapter is not selected."
        return $alias !== '' ? $alias : (string) __('none selected');
    }
}
