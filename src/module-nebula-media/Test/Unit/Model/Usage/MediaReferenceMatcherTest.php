<?php

declare(strict_types=1);

namespace Nebula\Media\Test\Unit\Model\Usage;

use Nebula\Media\Model\Usage\MediaReferenceMatcher;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MediaReferenceMatcherTest extends TestCase
{
    private const PATH = 'wysiwyg/a.jpg';

    /**
     * @return array<string, array{string}>
     */
    public static function references(): array
    {
        return [
            'directive, double quotes' => ['<img src="{{media url="wysiwyg/a.jpg"}}">'],
            'directive, single quotes' => ["<img src=\"{{media url='wysiwyg/a.jpg'}}\">"],
            'directive, quot entity' => ['<img src="{{media url=&quot;wysiwyg/a.jpg&quot;}}">'],
            'directive, no quotes' => ['{{media url=wysiwyg/a.jpg}}'],
            'directive, leading slash' => ['{{media url="/wysiwyg/a.jpg"}}'],
            'escaped in JSON' => ['{\"image\":\"{{media url=wysiwyg\/a.jpg}}\"}'],
            'media URL' => ['<img src="https://shop.test/media/wysiwyg/a.jpg">'],
            'pub media URL with query' => ['<img src="/pub/media/wysiwyg/a.jpg?v=2">'],
            'CSS url' => ['background: url(/media/wysiwyg/a.jpg);'],
            'rendition' => ['{{media url=".renditions/wysiwyg/a.jpg"}}'],
            'end of sentence' => ['See /media/wysiwyg/a.jpg.'],
        ];
    }

    #[DataProvider('references')]
    public function testFindsAReference(string $content): void
    {
        $this->assertTrue((new MediaReferenceMatcher())->contains($content, self::PATH));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function others(): array
    {
        return [
            'longer file name' => ['{{media url="wysiwyg/aa.jpg"}}'],
            'longer extension' => ['{{media url="wysiwyg/a.jpg.png"}}'],
            'longer suffix' => ['<img src="/media/wysiwyg/a.jpg-large.jpg">'],
            'other folder' => ['{{media url="old/wysiwyg/a.jpg"}}'],
            'plain text' => ['The file wysiwyg/a.jpg was replaced.'],
        ];
    }

    #[DataProvider('others')]
    public function testIgnoresAnotherFile(string $content): void
    {
        $this->assertFalse((new MediaReferenceMatcher())->contains($content, self::PATH));
    }

    public function testFindsEncodedNames(): void
    {
        $matcher = new MediaReferenceMatcher();
        $path = 'wysiwyg/Été 1.jpg';

        $this->assertTrue($matcher->contains('<img src="/media/wysiwyg/%C3%89t%C3%A9%201.jpg">', $path));
        $this->assertTrue($matcher->contains('<img src="/media/wysiwyg/&Eacute;t&eacute;%201.jpg">', $path));
        $this->assertTrue($matcher->contains('{{media url="wysiwyg/Été 1.jpg"}}', $path));
        $this->assertContains('%C3%89t%C3%A9%201.jpg', $matcher->spellings('Été 1.jpg'));
    }

    public function testReadsAnImageFieldValue(): void
    {
        $matcher = new MediaReferenceMatcher();

        $this->assertTrue($matcher->isValueOf('a.jpg', 'catalog/category/a.jpg', 'catalog/category'));
        $this->assertTrue($matcher->isValueOf('/media/wysiwyg/a.jpg', self::PATH, 'catalog/category'));
        $this->assertTrue($matcher->isValueOf('/pub/media/wysiwyg/a.jpg', self::PATH));
        $this->assertFalse($matcher->isValueOf('aa.jpg', 'catalog/category/a.jpg', 'catalog/category'));
        $this->assertFalse($matcher->isValueOf('a.jpg', 'catalog/category/a.jpg'));
    }
}
