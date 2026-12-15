<?php

declare(strict_types=1);

namespace Nebula\User\Test\Unit\ViewModel;

use Magento\Authorization\Model\Acl\AclRetriever;
use Magento\Framework\Acl\AclResource\ProviderInterface as AclResourceProviderInterface;
use Magento\Framework\Acl\RootResource;
use Magento\Framework\App\RequestInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\User\ViewModel\RoleResourcesTree;

/**
 * The permission tree on the role edit page.
 *
 * Two properties here decide whether an admin can grant the right permissions.
 * The root `Magento_Backend::admin` must never render as a checkbox, because
 * ticking it grants everything regardless of what else is selected and the
 * All/Custom toggle is the only thing that should do that. And a checked
 * resource must not be hidden inside a collapsed parent, or the page shows a
 * role as having fewer permissions than it does.
 *
 * The tree building lives in `NebulaTheme\ViewModel\AbstractAclResourceTree`,
 * shared with the API integration form; it is exercised here through the
 * concrete subclass because that is how it actually runs.
 */
class RoleResourcesTreeTest extends TestCase
{
    /** @var list<string> */
    private array $logged = [];

    /** The shape `AclResourceProvider` returns: one root with nested children. */
    private const RESOURCES = [
        [
            'id'       => 'Magento_Backend::admin',
            'title'    => 'Admin',
            'children' => [
                [
                    'id'       => 'Magento_Catalog::catalog',
                    'title'    => 'Catalog',
                    'children' => [
                        [
                            'id'       => 'Magento_Catalog::products',
                            'title'    => 'Products',
                            'children' => [
                                ['id' => 'Magento_Catalog::edit', 'title' => 'Edit'],
                            ],
                        ],
                    ],
                ],
                ['id' => 'Magento_Sales::sales', 'title' => 'Sales'],
            ],
        ],
    ];

    /**
     * @param array<int, string>|\Throwable $allowed
     * @param array<int, array<string, mixed>>|null $resources
     */
    private function tree(
        array|\Throwable $allowed = [],
        int $rid = 5,
        ?array $resources = null
    ): RoleResourcesTree {
        $provider = $this->createStub(AclResourceProviderInterface::class);
        $provider->method('getAclResources')->willReturn($resources ?? self::RESOURCES);

        $root = $this->createStub(RootResource::class);
        $root->method('getId')->willReturn('Magento_Backend::all');

        $retriever = $this->createStub(AclRetriever::class);
        if ($allowed instanceof \Throwable) {
            $retriever->method('getAllowedResourcesByRole')->willThrowException($allowed);
        } else {
            $retriever->method('getAllowedResourcesByRole')->willReturn($allowed);
        }

        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturn($rid);

        $logger = $this->createStub(LoggerInterface::class);
        $logger->method('error')->willReturnCallback(
            function (string|\Stringable $message): void {
                $this->logged[] = (string) $message;
            }
        );

        return new RoleResourcesTree($provider, $root, $retriever, $request, $logger);
    }

    /**
     * Rendering the root as a checkbox would let the form post the implicit
     * "you are an admin" flag, which grants everything.
     */
    public function testTheTreeStartsBelowTheAdminRootRatherThanAtIt(): void
    {
        $tree = $this->tree()->getTree();

        $this->assertSame(
            ['Magento_Catalog::catalog', 'Magento_Sales::sales'],
            array_column($tree, 'id')
        );
    }

    public function testVendorTitleBecomesLabel(): void
    {
        $this->assertSame('Catalog', $this->tree()->getTree()[0]['label']);
    }

    public function testANodeWithNoTitleFallsBackToItsIdRatherThanRenderingBlank(): void
    {
        $tree = $this->tree([], 5, [
            ['id' => 'Magento_Backend::admin', 'children' => [['id' => 'Vendor_Module::thing']]],
        ])->getTree();

        $this->assertSame('Vendor_Module::thing', $tree[0]['label']);
    }

    /** An id-less node cannot be saved against, so it must not be offered. */
    public function testNodesWithoutAnIdAreDropped(): void
    {
        $tree = $this->tree([], 5, [
            [
                'id'       => 'Magento_Backend::admin',
                'children' => [['title' => 'Orphan'], ['id' => '', 'title' => 'Blank'], ['id' => 'Real::one']],
            ],
        ])->getTree();

        $this->assertSame(['Real::one'], array_column($tree, 'id'));
    }

    public function testNestingIsPreservedToEveryDepth(): void
    {
        $tree = $this->tree()->getTree();

        $this->assertSame('Magento_Catalog::products', $tree[0]['children'][0]['id']);
        $this->assertSame('Magento_Catalog::edit', $tree[0]['children'][0]['children'][0]['id']);
        $this->assertSame([], $tree[1]['children'], 'a leaf gets an empty list, not a missing key');
    }

    public function testTheFlatIndexRecordsEachNodesParent(): void
    {
        $flat = $this->tree()->getFlatIndex();

        $this->assertSame('', $flat['Magento_Catalog::catalog']['parent_id'], 'a top node has no parent');
        $this->assertSame('Magento_Catalog::catalog', $flat['Magento_Catalog::products']['parent_id']);
        $this->assertSame('Magento_Catalog::products', $flat['Magento_Catalog::edit']['parent_id']);
        $this->assertCount(4, $flat);
    }

    /**
     * The visibility property: a checked leaf three levels down must expand
     * every ancestor, or the role looks less privileged than it is.
     */
    public function testEveryAncestorOfASelectedResourceIsExpanded(): void
    {
        $expanded = $this->tree(['Magento_Catalog::edit'])->getExpandedAncestors();

        $this->assertSame(
            ['Magento_Catalog::products', 'Magento_Catalog::catalog'],
            array_keys($expanded)
        );
    }

    public function testASelectedTopLevelResourceExpandsNothing(): void
    {
        $this->assertSame([], $this->tree(['Magento_Sales::sales'])->getExpandedAncestors());
    }

    /** A stale id left on a role after a module is removed must not loop or fatal. */
    public function testASelectedResourceThatIsNoLongerInTheTreeIsIgnored(): void
    {
        $this->assertSame([], $this->tree(['Gone_Module::thing'])->getExpandedAncestors());
    }

    public function testTheAllPermissionsFlagIsDetectedByTheRootResourceId(): void
    {
        $this->assertTrue($this->tree(['Magento_Backend::all'])->isEverythingAllowed());
        $this->assertFalse($this->tree(['Magento_Catalog::catalog'])->isEverythingAllowed());
    }

    public function testTheCreateFormHasNothingSelected(): void
    {
        $this->assertSame([], $this->tree(['Magento_Catalog::catalog'], 0)->getSelectedResources());
    }

    /**
     * A failed ACL lookup renders an unchecked tree rather than breaking the
     * page. Worth pinning because the safe direction is "grant nothing".
     *
     * It is only the safe direction to RENDER, though. `SaveRole` writes the
     * posted `resource[]` set verbatim, so an administrator who opens this page
     * after a failed lookup and presses Save strips the role of everything it
     * had. The fallback is pinned here as it stands; whether it should become a
     * refusal is P2-B3 and the owner's call.
     */
    public function testAFailedLookupSelectsNothingRatherThanErroring(): void
    {
        $this->assertSame([], $this->tree(new \RuntimeException('acl down'))->getSelectedResources());
    }

    /**
     * And it says so. A tree that was read and found empty and a tree that was
     * guessed after a failure look identical in the admin, so this line is the
     * only thing that tells an operator which one they are looking at — and the
     * only warning that the next Save is about to revoke a role.
     */
    public function testAFailedLookupIsRecorded(): void
    {
        $this->tree(new \RuntimeException('acl down'))->getSelectedResources();

        $this->assertCount(1, $this->logged);
        $this->assertStringContainsString('role 5', $this->logged[0]);
        $this->assertStringContainsString('could not be read', $this->logged[0]);
    }

    /** And a role that genuinely has nothing granted is not reported as a failure. */
    public function testAnEmptyRoleIsNotReportedAsAFailure(): void
    {
        $this->tree([])->getSelectedResources();

        $this->assertSame([], $this->logged);
    }

    public function testSelectedIdsAreNormalisedToStrings(): void
    {
        $this->assertSame(['1', '2'], $this->tree([1, 2])->getSelectedResources());
    }
}
