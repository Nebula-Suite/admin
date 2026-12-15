<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit\Model;

use Magento\Framework\Acl\AclResource\ProviderInterface as AclResourceProviderInterface;
use Magento\Framework\Acl\RootResource;
use PHPUnit\Framework\TestCase;
use Nebula\Roles\Model\Config\Data as RolesConfig;
use Nebula\Roles\Model\TemplateRegistry;

/**
 * The registry's job is drift, so that is what these prove.
 *
 * A template written today references ACL ids that will not exist on some
 * install and will miss ids a later Magento adds. The requirement from the plan
 * is that unknown ids are skipped, not fatal, **and reported** — silently
 * granting 68 of 71 is the bug.
 */
class TemplateRegistryTest extends TestCase
{
    /**
     * A small ACL tree in the shape ProviderInterface::getAclResources() returns:
     * nested arrays with `id` and `children`.
     *
     * @return array<int, array<string, mixed>>
     */
    private function aclTree(): array
    {
        return [
            [
                'id' => 'Magento_Backend::admin',
                'children' => [
                    [
                        'id' => 'Magento_Sales::sales',
                        'children' => [
                            ['id' => 'Magento_Sales::actions_view', 'children' => []],
                            ['id' => 'Magento_Sales::ship', 'children' => []],
                        ],
                    ],
                    ['id' => 'Magento_Catalog::catalog', 'children' => []],
                ],
            ],
        ];
    }

    /**
     * The same tree with `Magento_TwoFactorAuth` installed, and with the root resource above it.
     *
     * Kept separate from {@see aclTree()} so the two halves of the sign-in floor are both
     * exercised deliberately: the tree without two-step proves the floor is skipped in silence,
     * this one proves it is granted.
     *
     * @return array<int, array<string, mixed>>
     */
    private function aclTreeWithTwoStep(): array
    {
        return [
            [
                'id' => 'Magento_Backend::all',
                'children' => [
                    [
                        'id' => 'Magento_Backend::admin',
                        'children' => [
                            [
                                'id' => 'Magento_Sales::sales',
                                'children' => [
                                    ['id' => 'Magento_Sales::actions_view', 'children' => []],
                                    ['id' => 'Magento_Sales::ship', 'children' => []],
                                ],
                            ],
                            ['id' => 'Magento_Catalog::catalog', 'children' => []],
                            ['id' => 'Magento_TwoFactorAuth::tfa', 'children' => []],
                            ['id' => 'Magento_TwoFactorAuth::config', 'children' => []],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $declarations
     * @param array<int, array<string, mixed>>|null $tree defaults to the tree without two-step
     */
    private function registry(array $declarations, ?array $tree = null): TemplateRegistry
    {
        $config = $this->createMock(RolesConfig::class);
        $config->method('get')->willReturn($declarations);

        $acl = $this->createMock(AclResourceProviderInterface::class);
        $acl->method('getAclResources')->willReturn($tree ?? $this->aclTree());

        return new TemplateRegistry($config, $acl, new RootResource('Magento_Backend::all'));
    }

    public function testAResourceThatExistsOnThisInstallIsGranted(): void
    {
        $registry = $this->registry([
            'sales_agent' => [
                'label' => 'Sales Agent',
                'grants' => ['Magento_Sales::sales', 'Magento_Sales::ship'],
            ],
        ]);

        $template = $registry->get('sales_agent');

        self::assertNotNull($template);
        self::assertSame(['Magento_Sales::sales', 'Magento_Sales::ship'], $template->getGrants());
        self::assertSame([], $template->getMissingResources());
        self::assertTrue($template->isComplete());
    }

    public function testAnUnknownResourceIsSkippedRatherThanFatal(): void
    {
        // Magento_Company is Adobe Commerce; on this Open Source install the id
        // simply is not there. The template must still be usable.
        $registry = $this->registry([
            'sales_agent' => [
                'label' => 'Sales Agent',
                'grants' => ['Magento_Sales::sales', 'Magento_Company::index', 'Magento_Sales::ship'],
            ],
        ]);

        $template = $registry->get('sales_agent');

        self::assertNotNull($template);
        self::assertSame(['Magento_Sales::sales', 'Magento_Sales::ship'], $template->getGrants());
    }

    public function testAnUnknownResourceIsReportedRatherThanSwallowed(): void
    {
        $registry = $this->registry([
            'sales_agent' => [
                'label' => 'Sales Agent',
                'grants' => ['Magento_Sales::sales', 'Magento_Company::index'],
            ],
        ]);

        $template = $registry->get('sales_agent');

        self::assertNotNull($template);
        self::assertSame(['Magento_Company::index'], $template->getMissingResources());
        self::assertFalse(
            $template->isComplete(),
            'A template missing a resource must not claim to be complete — that is the silent-drift bug.'
        );
    }

    public function testTheHealthViewListsOnlyTheTemplatesThatCannotBeAppliedInFull(): void
    {
        $registry = $this->registry([
            'analyst' => [
                'label' => 'Analyst',
                'grants' => ['Magento_Catalog::catalog'],
            ],
            'sales_agent' => [
                'label' => 'Sales Agent',
                'grants' => ['Magento_Sales::sales', 'Magento_Company::index'],
            ],
        ]);

        self::assertSame(
            ['sales_agent' => ['Magento_Company::index']],
            $registry->getDrift(),
            'A complete template has nothing to report; an incomplete one reports exactly what is missing.'
        );
    }

    public function testGrantsSurviveTheMergeMapKeyingResourcesByAttribute(): void
    {
        // After Magento's config merge, `grant` nodes are keyed by their
        // `resource` attribute, so the id arrives as the array key rather than
        // the value. Both shapes have to resolve identically.
        $registry = $this->registry([
            'merged' => [
                'label' => 'Merged',
                'grants' => [
                    'Magento_Sales::sales' => ['resource' => 'Magento_Sales::sales'],
                    'Magento_Company::index' => ['resource' => 'Magento_Company::index'],
                ],
            ],
        ]);

        $template = $registry->get('merged');

        self::assertNotNull($template);
        self::assertSame(['Magento_Sales::sales'], $template->getGrants());
        self::assertSame(['Magento_Company::index'], $template->getMissingResources());
    }

    public function testADeeplyNestedResourceIsFound(): void
    {
        // The tree is walked recursively; a leaf three levels down is installed
        // just as much as a top-level one.
        $registry = $this->registry([
            'deep' => ['label' => 'Deep', 'grants' => ['Magento_Sales::actions_view']],
        ]);

        $template = $registry->get('deep');

        self::assertNotNull($template);
        self::assertSame(['Magento_Sales::actions_view'], $template->getGrants());
    }

    public function testASubtreeGrantExpandsToEveryDescendant(): void
    {
        // Checking a parent in the role form cascades to every descendant, so a
        // template granting a parent has to save the same set a human would.
        $registry = $this->registry([
            'manager' => [
                'label' => 'Manager',
                'grants' => [['resource' => 'Magento_Sales::sales', 'subtree' => true]],
            ],
        ]);

        $template = $registry->get('manager');

        self::assertNotNull($template);
        self::assertSame(
            ['Magento_Sales::sales', 'Magento_Sales::actions_view', 'Magento_Sales::ship'],
            $template->getGrants()
        );
    }

    public function testWithoutSubtreeOnlyTheNamedResourceIsGranted(): void
    {
        $registry = $this->registry([
            'narrow' => [
                'label' => 'Narrow',
                'grants' => [['resource' => 'Magento_Sales::sales', 'subtree' => false]],
            ],
        ]);

        $template = $registry->get('narrow');

        self::assertNotNull($template);
        self::assertSame(['Magento_Sales::sales'], $template->getGrants());
    }

    public function testAnExceptionRemovesItsOwnSubtreeFromTheGrant(): void
    {
        // "Everything except the things that break a live site" — Store Owner.
        $registry = $this->registry([
            'owner' => [
                'label' => 'Owner',
                'grants' => [[
                    'resource' => 'Magento_Backend::admin',
                    'subtree' => true,
                    'except' => ['Magento_Sales::sales'],
                ]],
            ],
        ]);

        $template = $registry->get('owner');

        self::assertNotNull($template);
        self::assertSame(['Magento_Backend::admin', 'Magento_Catalog::catalog'], $template->getGrants());
        self::assertNotContains(
            'Magento_Sales::actions_view',
            $template->getGrants(),
            'An exception must take its descendants with it, matching the form cascade on untick.'
        );
    }

    public function testASubtreeGrantWhoseRootIsAbsentReportsOnlyTheRoot(): void
    {
        // Listing descendants that were never going to resolve would be noise;
        // the actionable fact is that the root is not on this installation.
        $registry = $this->registry([
            'commerce' => [
                'label' => 'Commerce only',
                'grants' => [['resource' => 'Magento_Company::index', 'subtree' => true]],
            ],
        ]);

        $template = $registry->get('commerce');

        self::assertNotNull($template);
        self::assertSame([], $template->getGrants());
        self::assertSame(['Magento_Company::index'], $template->getMissingResources());
    }

    /**
     * Every other test here asks what a template *grants* and none asked who it
     * *is*, so a subtree loop that reused the id parameter renamed nine of the
     * ten shipped templates to their own last resource and 12 green tests said
     * nothing. Lookup by array key hid it too, because `get()` never reads
     * getId(). Assert identity, not only payload.
     */
    public function testATemplateKeepsItsIdAfterASubtreeGrantExpands(): void
    {
        $registry = $this->registry([
            'store_manager' => [
                'label' => 'Store Manager',
                'grants' => [['resource' => 'Magento_Sales::sales', 'subtree' => true]],
            ],
        ]);

        $template = $registry->get('store_manager');

        self::assertNotNull($template);
        self::assertSame('store_manager', $template->getId());
        self::assertSame('Store Manager', $template->getLabel());
    }

    public function testTwoTemplatesEndingOnTheSameResourceKeepDistinctIds(): void
    {
        // The rendered symptom: the picker keys its list on the id, so two
        // templates sharing one made Alpine drop a card entirely — ten
        // templates, nine visible.
        $registry = $this->registry([
            'sales_agent' => [
                'label' => 'Sales Agent',
                'grants' => [['resource' => 'Magento_Sales::sales', 'subtree' => true]],
            ],
            'sales_supervisor' => [
                'label' => 'Sales Supervisor',
                'grants' => [['resource' => 'Magento_Sales::sales', 'subtree' => true]],
            ],
        ]);

        $ids = array_map(
            static fn ($t): string => $t->getId(),
            array_values($registry->getAll())
        );

        self::assertSame(['sales_agent', 'sales_supervisor'], $ids);
        self::assertCount(2, array_unique($ids), 'Colliding ids make the picker render one card for two templates.');
    }

    public function testAnUnknownTemplateIdIsNullRatherThanAnError(): void
    {
        self::assertNull($this->registry([])->get('does_not_exist'));
    }

    /**
     * #287: eight of the ten shipped templates could not sign in on an install with two-step on.
     *
     * The template declares a job, and the resources that answer Magento's two-step challenge are
     * not part of any job description — which is exactly why every template but the two holding
     * broad access omitted them. The registry adds them, so a template written next year cannot
     * repeat it.
     */
    public function testATemplateIsGrantedTheTwoStepResourcesNoJobDescriptionMentions(): void
    {
        $registry = $this->registry(
            ['analyst' => ['label' => 'Analyst', 'grants' => ['Magento_Catalog::catalog']]],
            $this->aclTreeWithTwoStep()
        );

        $template = $registry->get('analyst');

        self::assertNotNull($template);
        self::assertSame(
            ['Magento_Catalog::catalog', 'Magento_TwoFactorAuth::tfa', 'Magento_TwoFactorAuth::config'],
            $template->getGrants(),
            'Without these the role is refused the two-step screens and reaches no route at all.'
        );
    }

    public function testTheFloorIsSkippedInSilenceWhenTwoStepIsNotInstalled(): void
    {
        // No Magento_TwoFactorAuth on this install means no challenge to answer, so there is
        // nothing to grant — and nothing to report either. Drift answers "what did this template
        // promise that I could not deliver", and no template promises the floor.
        $registry = $this->registry(
            ['analyst' => ['label' => 'Analyst', 'grants' => ['Magento_Catalog::catalog']]]
        );

        $template = $registry->get('analyst');

        self::assertNotNull($template);
        self::assertSame(['Magento_Catalog::catalog'], $template->getGrants());
        self::assertSame([], $template->getMissingResources());
        self::assertTrue($template->isComplete());
        self::assertSame([], $registry->getDrift());
    }

    /**
     * The Developer template must post the root id and nothing else.
     *
     * Magento writes a single allow row only when the posted set is exactly the root resource
     * (`Rules::saveRel`). A second id turns that into an explicit allow/deny row per resource, so
     * "All" would quietly become "everything that exists today" and a later Magento upgrade would
     * leave the role short.
     */
    public function testARootTemplateIsLeftExactlyAsDeclared(): void
    {
        $registry = $this->registry(
            ['developer' => ['label' => 'Developer', 'grants' => ['Magento_Backend::all']]],
            $this->aclTreeWithTwoStep()
        );

        $template = $registry->get('developer');

        self::assertNotNull($template);
        self::assertSame(['Magento_Backend::all'], $template->getGrants());
    }

    public function testATemplateWhoseSubtreeAlreadyCoversTheFloorDoesNotRepeatIt(): void
    {
        // Store Owner's shape: everything under admin, so the two-step resources arrive through
        // the expansion rather than through the floor.
        $registry = $this->registry(
            ['owner' => [
                'label' => 'Owner',
                'grants' => [['resource' => 'Magento_Backend::admin', 'subtree' => true]],
            ]],
            $this->aclTreeWithTwoStep()
        );

        $template = $registry->get('owner');

        self::assertNotNull($template);
        self::assertSame(
            ['Magento_TwoFactorAuth::tfa'],
            array_values(array_filter(
                $template->getGrants(),
                static fn (string $id): bool => $id === 'Magento_TwoFactorAuth::tfa'
            ))
        );
    }

    public function testDuplicateGrantsAreCollapsed(): void
    {
        $registry = $this->registry([
            'dupes' => [
                'label' => 'Dupes',
                'grants' => ['Magento_Sales::sales', 'Magento_Sales::sales'],
            ],
        ]);

        $template = $registry->get('dupes');

        self::assertNotNull($template);
        self::assertSame(['Magento_Sales::sales'], $template->getGrants());
    }
}
