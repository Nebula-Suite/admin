<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Test\Unit\ViewModel;

use PHPUnit\Framework\TestCase;
use Nebula\LandingPage\ViewModel\PageWorkflow;

class PageWorkflowTest extends TestCase
{
    private PageWorkflow $workflow;

    protected function setUp(): void
    {
        $this->workflow = new PageWorkflow();
    }

    /**
     * @param array<string, mixed> $entityData
     * @return array<string, string>
     */
    private function statesFor(array $entityData): array
    {
        $states = [];
        foreach ($this->workflow->getSteps($entityData) as $step) {
            $states[$step['key']] = $step['state'];
        }

        return $states;
    }

    public function testAnEmptyFormHasEverythingLeftToDo(): void
    {
        $states = $this->statesFor([]);

        self::assertSame(PageWorkflow::STATE_TODO, $states['general']);
        self::assertSame(PageWorkflow::STATE_TODO, $states['content']);
        self::assertSame(PageWorkflow::STATE_TODO, $states['products']);
        self::assertSame(PageWorkflow::STATE_TODO, $states['seo']);
    }

    /**
     * A page with no hub and no campaign window is a finished page. Reporting those two as
     * outstanding work teaches merchants to ignore the panel.
     */
    public function testHubAndScheduleReadAsOptionalRatherThanIncomplete(): void
    {
        $states = $this->statesFor([]);

        self::assertSame(PageWorkflow::STATE_OPTIONAL, $states['hub']);
        self::assertSame(PageWorkflow::STATE_OPTIONAL, $states['schedule']);
    }

    public function testAnOptionalStepStillReadsAsDoneOnceItIsUsed(): void
    {
        $states = $this->statesFor(['hub_page_ids' => [3, 5], 'active_to' => '2026-12-01 00:00:00']);

        self::assertSame(PageWorkflow::STATE_DONE, $states['hub']);
        self::assertSame(PageWorkflow::STATE_DONE, $states['schedule']);
    }

    public function testGeneralNeedsTheTitleTheUrlKeyAndAStoreView(): void
    {
        self::assertSame(
            PageWorkflow::STATE_TODO,
            $this->statesFor(['title' => 'Black Friday', 'url_key' => 'black-friday'])['general']
        );

        self::assertSame(
            PageWorkflow::STATE_DONE,
            $this->statesFor([
                'title' => 'Black Friday',
                'url_key' => 'black-friday',
                'store_id' => [0],
            ])['general']
        );
    }

    /** The free tier picks SKUs, Pro writes a rule, and either one settles the step. */
    public function testProductsIsDoneByAHandPickedListOrByARule(): void
    {
        self::assertSame(
            PageWorkflow::STATE_DONE,
            $this->statesFor(['sku_list' => "24-MB01\n24-WB04"])['products']
        );

        self::assertSame(
            PageWorkflow::STATE_DONE,
            $this->statesFor([
                'conditions_serialized' => '{"type":"catalog","conditions":[{"attribute":"price"}]}',
            ])['products']
        );
    }

    /**
     * An untouched rule editor posts an empty tree. Counting that as a decision would mark the
     * step done on every Pro page before anyone had chosen anything.
     */
    public function testAnEmptyRuleDoesNotCountAsChoosingProducts(): void
    {
        foreach (['', '[]', '{}', '   '] as $empty) {
            self::assertSame(
                PageWorkflow::STATE_TODO,
                $this->statesFor(['conditions_serialized' => $empty])['products'],
                sprintf('Serialised rule %s should not count', var_export($empty, true))
            );
        }
    }

    public function testProgressCountsTheEssentialsAndIgnoresTheOptionalSteps(): void
    {
        $steps = $this->workflow->getSteps([]);

        self::assertSame(['done' => 0, 'total' => 4], $this->workflow->getProgress($steps));
    }

    public function testProgressRisesAsTheEssentialsAreFilledIn(): void
    {
        $steps = $this->workflow->getSteps([
            'title' => 'Black Friday',
            'url_key' => 'black-friday',
            'store_id' => [0],
            'content' => '<p>Hello</p>',
        ]);

        self::assertSame(['done' => 2, 'total' => 4], $this->workflow->getProgress($steps));
    }

    /**
     * The regression this guards: progress was counted by filtering out steps whose STATE was
     * optional, so an optional step that had been used counted as an essential and the denominator
     * moved as the merchant worked. A page with a hub read "4 of 5", the same page without it "3 of 4".
     */
    public function testTheDenominatorDoesNotMoveWhenAnOptionalStepIsUsed(): void
    {
        $bare = $this->workflow->getProgress($this->workflow->getSteps([]));
        $withHub = $this->workflow->getProgress($this->workflow->getSteps([
            'hub_page_ids' => [3, 5],
            'active_to' => '2026-12-01 00:00:00',
        ]));

        self::assertSame(4, $bare['total']);
        self::assertSame(4, $withHub['total']);
        self::assertSame(0, $withHub['done']);
    }

    public function testEveryStepNamesTheTabItLivesOn(): void
    {
        foreach ($this->workflow->getSteps([]) as $step) {
            self::assertNotSame('', $step['tab'], $step['key'] . ' has no tab name');
            self::assertNotSame('', $step['hint'], $step['key'] . ' has no hint');
        }
    }

    /**
     * The panel sends the merchant to a tab by node id. A step whose id does not name a real tab
     * in the tabbed definition is a dead card: it looks clickable and does nothing.
     */
    public function testEveryStepNamesATabThatExistsInTheTabbedDefinition(): void
    {
        $definition = json_decode(
            (string) file_get_contents(
                __DIR__ . '/../../../view/adminhtml/form/nebula_landing_page_edit_tabs.json'
            ),
            true
        );

        $tabIds = array_column($definition['layout'][0]['children'], 'id');
        $this->assertNotEmpty($tabIds, 'The tabbed definition declares no tabs.');

        foreach ((new PageWorkflow())->getSteps([]) as $step) {
            $this->assertContains(
                $step['tab_id'],
                $tabIds,
                sprintf('Step "%s" points at a tab that does not exist.', $step['key'])
            );
        }
    }
}
