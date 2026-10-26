<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\Model\Component;

use PHPUnit\Framework\TestCase;
use Nebula\Component\Api\V1\ReferenceResolverInterface;
use Nebula\Component\Api\V1\ReferenceResolverRegistryInterface;
use Nebula\Component\Model\Component\ReferenceValidator;

/**
 * The `references` map is checked here rather than by the schema, because both of the things
 * that can be wrong with it live outside the file: the field it names belongs to this
 * component, and the type it names belongs to a resolver registered by another module.
 *
 * It is checked HERE rather than inside LintCommand because `nebula:lint` needs a Magento
 * install and so never runs in CI, while this suite does. A contract whose only gate is a
 * command nobody runs on a pull request is not gated.
 */
final class ReferenceValidatorTest extends TestCase
{
    private function registry(array $resolvers): ReferenceResolverRegistryInterface
    {
        $registry = $this->createMock(ReferenceResolverRegistryInterface::class);
        $registry->method('has')->willReturnCallback(
            static fn (string $alias): bool => isset($resolvers[$alias])
        );
        $registry->method('all')->willReturn(array_map(static fn () => 'Stub', $resolvers));
        $registry->method('get')->willReturnCallback(
            function (string $alias) use ($resolvers): ReferenceResolverInterface {
                $resolver = $this->createMock(ReferenceResolverInterface::class);
                $resolver->method('getSupportedMatches')->willReturn($resolvers[$alias]);

                return $resolver;
            }
        );

        return $registry;
    }

    private function component(array $references, array $fields = ['content' => ['category_id' => []]]): array
    {
        return ['name' => 'thing', 'label' => 'Thing', 'fields' => $fields, 'references' => $references];
    }

    public function testAComponentWithNoReferencesIsValid(): void
    {
        $validator = new ReferenceValidator($this->registry([]));

        self::assertSame([], $validator->validate(['name' => 'thing', 'fields' => ['content' => []]]));
    }

    public function testAWellFormedReferenceIsAccepted(): void
    {
        $validator = new ReferenceValidator($this->registry(['catalog_category' => ['url_key']]));

        $errors = $validator->validate($this->component([
            'category_id' => ['type' => 'catalog_category', 'match' => 'url_key'],
        ]));

        self::assertSame([], $errors);
    }

    public function testAReferenceIsMatchedAgainstEverySection(): void
    {
        $validator = new ReferenceValidator($this->registry(['media' => ['path']]));

        $errors = $validator->validate($this->component(
            ['author_image' => ['type' => 'media', 'match' => 'path']],
            ['content' => ['title' => []], 'design' => [], 'advanced' => ['author_image' => []]]
        ));

        self::assertSame([], $errors);
    }

    public function testAReferenceNamingAFieldTheComponentDoesNotHaveIsRejected(): void
    {
        $validator = new ReferenceValidator($this->registry(['catalog_category' => ['url_key']]));

        $errors = $validator->validate($this->component([
            'categry_id' => ['type' => 'catalog_category', 'match' => 'url_key'],
        ]));

        self::assertCount(1, $errors);
        self::assertStringContainsString('no field "categry_id" exists', $errors[0]);
    }

    public function testAnUnregisteredReferenceTypeIsRejected(): void
    {
        $validator = new ReferenceValidator($this->registry(['cms_block' => ['identifier']]));

        $errors = $validator->validate($this->component([
            'category_id' => ['type' => 'catalog_category', 'match' => 'url_key'],
        ]));

        self::assertCount(1, $errors);
        self::assertStringContainsString('no resolver is registered', $errors[0]);
        self::assertStringContainsString('cms_block', $errors[0], 'the error must name what IS registered');
    }

    public function testAMatchTheResolverDoesNotSupportIsRejected(): void
    {
        $validator = new ReferenceValidator($this->registry(['catalog_product' => ['sku']]));

        $errors = $validator->validate($this->component([
            'category_id' => ['type' => 'catalog_product', 'match' => 'url_key'],
        ]));

        self::assertCount(1, $errors);
        self::assertStringContainsString('does not support match "url_key"', $errors[0]);
        self::assertStringContainsString('sku', $errors[0]);
    }

    public function testAMissingTypeOrMatchIsNamedRatherThanIgnored(): void
    {
        $validator = new ReferenceValidator($this->registry(['catalog_category' => ['url_key']]));

        $noType = $validator->validate($this->component(['category_id' => ['match' => 'url_key']]));
        self::assertCount(1, $noType);
        self::assertStringContainsString('/type] is required', $noType[0]);

        $noMatch = $validator->validate($this->component(['category_id' => ['type' => 'catalog_category']]));
        self::assertCount(1, $noMatch);
        self::assertStringContainsString('/match] is required', $noMatch[0]);
    }

    public function testAKeyThatIsNotAValidFieldKeyIsRejected(): void
    {
        $validator = new ReferenceValidator($this->registry(['catalog_category' => ['url_key']]));

        $errors = $validator->validate($this->component([
            'Category-Id' => ['type' => 'catalog_category', 'match' => 'url_key'],
        ]));

        self::assertCount(1, $errors);
        self::assertStringContainsString('is not a valid field key', $errors[0]);
    }

    /**
     * Every reference is reported, not just the first. A merchant-facing export that drops
     * three of four references is worse than one that refuses to run.
     */
    public function testEveryBadReferenceIsReported(): void
    {
        $validator = new ReferenceValidator($this->registry([]));

        $errors = $validator->validate($this->component(
            [
                'category_id' => ['type' => 'catalog_category', 'match' => 'url_key'],
                'image'       => ['type' => 'media', 'match' => 'path'],
            ],
            ['content' => ['category_id' => [], 'image' => []]]
        ));

        self::assertCount(2, $errors);
    }
}
