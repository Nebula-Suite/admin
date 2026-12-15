<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Integration;

use Magento\Catalog\Model\CategoryFactory;
use Magento\Catalog\Test\Fixture\AssignCategories;
use Magento\Catalog\Test\Fixture\Category as CategoryFixture;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\LayoutInterface;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Helper\Bootstrap;
use Nebula\Theme\Test\Integration\Fixture\AdminSession;
use PHPUnit\Framework\TestCase;
use Nebula\Component\Model\Definition\Resolver;
use Nebula\Component\Model\SnippetViewModelRegistry;
use Nebula\Theme\ViewModel\CategoryProducts;

/**
 * Regression guard for the category "Products in Category" tab.
 *
 * The tab used to emit `<input type="hidden" name="category_products">` holding
 * a map built from the rows it had rendered, which is a bounded page.
 * `Catalog\Controller\Adminhtml\Category\Save` treats that map as the complete
 * assignment list and `ResourceModel\Category::_saveCategoryProducts()` deletes
 * every row absent from it, so a 347-product category lost 247 assignments on a
 * save that only changed its name.
 *
 * The field must stay out of this template until Nebula_Merchandiser
 * writes assignments through its own diff endpoint. See
 * docs/superpowers/specs/2026-08-11-nebula-category-merchandiser-design.md §2.2.
 *
 * @magentoAppArea adminhtml
 * @magentoDbIsolation enabled
 */
class CategoryProductsSnippetTest extends TestCase
{
    /**
     * Resolves the snippet the way the form does rather than naming a template,
     * so the guard follows ownership. `Nebula_Merchandiser` took the
     * `category_products` id over and points it at its own summary tab; if it
     * is removed, this resolves back to NebulaTheme's template. Either way the
     * field must not be there.
     */
    #[DataFixture(AdminSession::class)]
    #[DataFixture(ProductFixture::class, as: 'p1')]
    #[DataFixture(ProductFixture::class, as: 'p2')]
    #[DataFixture(ProductFixture::class, as: 'p3')]
    #[DataFixture(CategoryFixture::class, as: 'cat')]
    #[DataFixture(AssignCategories::class, ['product' => '$p1$', 'categories' => ['$cat$']])]
    #[DataFixture(AssignCategories::class, ['product' => '$p2$', 'categories' => ['$cat$']])]
    #[DataFixture(AssignCategories::class, ['product' => '$p3$', 'categories' => ['$cat$']])]
    public function testWhicheverSnippetIsMountedNeverPostsCategoryProducts(): void
    {
        $om = Bootstrap::getObjectManager();
        $fixtures = $om->get(DataFixtureStorageManager::class)->getStorage();
        $categoryId = (int) $fixtures->get('cat')->getId();

        $category = $om->get(CategoryFactory::class)->create()->load($categoryId);

        $definition = $om->get(Resolver::class)->resolve('snippet', 'category_products');
        $template = (string) ($definition['template'] ?? '');
        self::assertNotSame('', $template, 'The `category_products` snippet resolved to no template.');

        $registry = $om->get(SnippetViewModelRegistry::class);

        $layout = $om->get(LayoutInterface::class);
        $snippet = $layout->createBlock(Template::class);
        $snippet->setTemplate($template);
        $snippet->setData('view_model', $registry->get('category_products'));
        $snippet->setData('entity', $category);
        $snippet->setData('form_block', $layout->createBlock(Template::class));

        $html = $snippet->toHtml();

        self::assertNotSame('', $html, 'The snippet rendered nothing, so the assertion below proves nothing.');
        self::assertDoesNotMatchRegularExpression(
            '/name=["\']category_products["\']/',
            $html,
            'The category tab is posting `category_products` again. Magento treats that field as the '
            . 'complete assignment list and deletes every product missing from it.'
        );
    }

    /**
     * The count in the notice must come from the assignment table, not from the
     * bounded set of rows the tab renders.
     */
    #[DataFixture(AdminSession::class)]
    #[DataFixture(ProductFixture::class, as: 'p1')]
    #[DataFixture(ProductFixture::class, as: 'p2')]
    #[DataFixture(ProductFixture::class, as: 'p3')]
    #[DataFixture(CategoryFixture::class, as: 'cat')]
    #[DataFixture(AssignCategories::class, ['product' => '$p1$', 'categories' => ['$cat$']])]
    #[DataFixture(AssignCategories::class, ['product' => '$p2$', 'categories' => ['$cat$']])]
    #[DataFixture(AssignCategories::class, ['product' => '$p3$', 'categories' => ['$cat$']])]
    public function testAssignedCountReadsTheAssignmentTable(): void
    {
        $om = Bootstrap::getObjectManager();
        $fixtures = $om->get(DataFixtureStorageManager::class)->getStorage();
        $categoryId = (int) $fixtures->get('cat')->getId();

        $category = $om->get(CategoryFactory::class)->create()->load($categoryId);

        self::assertSame(3, $om->get(CategoryProducts::class)->getAssignedCount($category));
        self::assertSame(0, $om->get(CategoryProducts::class)->getAssignedCount(null));
    }

    /**
     * The end-to-end invariant: saving the category from this page leaves the
     * assignments alone. Verified by reading the rows back out of the database,
     * not by trusting the save to have done nothing.
     */
    #[DataFixture(AdminSession::class)]
    #[DataFixture(ProductFixture::class, as: 'p1')]
    #[DataFixture(ProductFixture::class, as: 'p2')]
    #[DataFixture(ProductFixture::class, as: 'p3')]
    #[DataFixture(CategoryFixture::class, as: 'cat')]
    #[DataFixture(AssignCategories::class, ['product' => '$p1$', 'categories' => ['$cat$']])]
    #[DataFixture(AssignCategories::class, ['product' => '$p2$', 'categories' => ['$cat$']])]
    #[DataFixture(AssignCategories::class, ['product' => '$p3$', 'categories' => ['$cat$']])]
    public function testSavingTheCategoryKeepsEveryAssignment(): void
    {
        $om = Bootstrap::getObjectManager();
        $fixtures = $om->get(DataFixtureStorageManager::class)->getStorage();
        $categoryId = (int) $fixtures->get('cat')->getId();

        $resource = $om->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $table = $resource->getTableName('catalog_category_product');
        $countRows = static fn (): int => (int) $connection->fetchOne(
            "SELECT COUNT(*) FROM {$table} WHERE category_id = ?",
            [$categoryId]
        );

        self::assertSame(3, $countRows());

        $category = $om->get(CategoryFactory::class)->create()->load($categoryId);
        $category->setName($category->getName() . ' (edited)');
        $category->save();

        self::assertSame(3, $countRows(), 'Saving the category dropped product assignments.');
    }
}
