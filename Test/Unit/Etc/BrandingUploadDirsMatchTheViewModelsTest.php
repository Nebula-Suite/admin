<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Etc;

use PHPUnit\Framework\TestCase;
use Nebula\Core\ViewModel\AdminBranding;
use Nebula\Core\ViewModel\LoginBranding;

/**
 * Every image field in this module's system.xml uploads to the directory the matching view model
 * reads from. Three fields shipped with core's Backend\Image\Logo / \Favicon, which write to
 * `media/logo` and `media/favicon` regardless of the field's configuration, while the view models
 * built URLs under `media/nebula/login` and `media/nebula/admin` — a broken image on the login
 * screen, and nothing in any gate to say so. This reads the XML and the view models' own
 * constants, so the two cannot disagree again without this test naming the field.
 */
class BrandingUploadDirsMatchTheViewModelsTest extends TestCase
{
    /** field path => the view-model constant that reads it */
    private const READERS = [
        'nebula/login/logo' => [LoginBranding::class, 'MEDIA_SUBPATH'],
        'nebula/admin/logo' => [AdminBranding::class, 'UPLOAD_DIR'],
        'nebula/admin/favicon' => [AdminBranding::class, 'UPLOAD_DIR'],
    ];

    public function testEveryImageFieldUploadsWhereItsViewModelLooks(): void
    {
        $xml = simplexml_load_file(dirname(__DIR__, 3) . '/etc/adminhtml/system.xml');
        self::assertNotFalse($xml);

        $seen = [];
        foreach ($xml->system->section as $section) {
            foreach ($section->group as $group) {
                foreach ($group->field as $field) {
                    if ((string) $field['type'] !== 'image') {
                        continue;
                    }
                    $path = $section['id'] . '/' . $group['id'] . '/' . $field['id'];
                    $seen[] = $path;

                    $model = (string) $field->backend_model;
                    self::assertStringStartsWith(
                        'Nebula\Core\Model\Config\Backend\Branding',
                        $model,
                        "$path: core's Image\\Logo and Image\\Favicon ignore <upload_dir>; use a Branding* model."
                    );
                    self::assertNotNull($field->upload_dir[0] ?? null, "$path must declare <upload_dir>.");
                    self::assertSame('1', (string) $field->upload_dir['scope_info'], "$path: upload_dir needs scope_info=\"1\" to match base_url.");
                    self::assertSame(
                        (string) $field->base_url,
                        (string) $field->upload_dir,
                        "$path: the upload directory and the preview base_url must be the same directory."
                    );

                    self::assertArrayHasKey($path, self::READERS, "$path is an image field no view model in this test reads — add it.");
                    [$class, $constant] = self::READERS[$path];
                    $reads = rtrim((string) (new \ReflectionClassConstant($class, $constant))->getValue(), '/');
                    self::assertSame($reads, (string) $field->upload_dir, "$path uploads to a directory $class::$constant does not read.");
                }
            }
        }

        self::assertSame(array_keys(self::READERS), $seen, 'The image fields in system.xml and the readers table above must list the same fields.');
    }
}
