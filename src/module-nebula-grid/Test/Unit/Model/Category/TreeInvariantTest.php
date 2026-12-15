<?php

declare(strict_types=1);

namespace Nebula\Grid\Test\Unit\Model\Category;

use PHPUnit\Framework\TestCase;
use Nebula\Grid\Model\Category\TreeInvariant;

/**
 * The vote that decides which of three columns drifted.
 *
 * The two named cases are the two real corruptions this codebase has seen, and they pull in opposite
 * directions — which is the entire reason the rule is a vote and not a preference.
 */
class TreeInvariantTest extends TestCase
{
    private TreeInvariant $invariant;

    protected function setUp(): void
    {
        $this->invariant = new TreeInvariant();
    }

    /**
     * 1 (root) → 2 → 3 → 4, plus 38 directly under 2.
     *
     * @return array<int, array{parent_id:int, path:string, level:int}>
     */
    private function tree(): array
    {
        return [
            1 => ['parent_id' => 0, 'path' => '1', 'level' => 0],
            2 => ['parent_id' => 1, 'path' => '1/2', 'level' => 1],
            3 => ['parent_id' => 2, 'path' => '1/2/3', 'level' => 2],
            4 => ['parent_id' => 3, 'path' => '1/2/3/4', 'level' => 3],
            38 => ['parent_id' => 2, 'path' => '1/2/38', 'level' => 2],
        ];
    }

    public function testAHealthyTreeReportsNothing(): void
    {
        self::assertSame([], $this->invariant->inspect($this->tree()));
    }

    public function testParentDriftIsTheD26Signature(): void
    {
        // What Category\Save did: re-parent to the tree root while the observer kept the path.
        $rows = $this->tree();
        $rows[38]['parent_id'] = 1;

        $findings = $this->invariant->inspect($rows);

        self::assertArrayHasKey(38, $findings);
        self::assertSame(TreeInvariant::PARENT_DRIFT, $findings[38]['kind']);
        self::assertSame(2, $findings[38]['correct_parent']);
        // The path is the evidence, not something to be rewritten.
        self::assertNull($findings[38]['correct_path']);
    }

    public function testPathDriftPullsTheOtherWay(): void
    {
        // A malformed path, with parent_id and level agreeing that it is wrong.
        $rows = $this->tree();
        $rows[38]['path'] = '1/38';

        $findings = $this->invariant->inspect($rows);

        self::assertSame(TreeInvariant::PATH_DRIFT, $findings[38]['kind']);
        self::assertSame('1/2/38', $findings[38]['correct_path']);
        self::assertSame(2, $findings[38]['correct_level']);
        self::assertNull($findings[38]['correct_parent']);
    }

    public function testTheSameRowIsNotClassifiedBothWays(): void
    {
        // The regression that matters: the two repairs must never both claim a row, because
        // running them in either order would then move the category.
        foreach ([['parent_id', 1], ['path', '1/38']] as [$column, $value]) {
            $rows = $this->tree();
            $rows[38][$column] = $value;
            $kinds = array_column($this->invariant->inspect($rows), 'kind');
            self::assertNotContains(TreeInvariant::UNRESOLVABLE, $kinds);
            self::assertCount(1, array_unique($kinds));
        }
    }

    public function testTwoColumnsGoneLeavesNoMajorityAndIsLeftAlone(): void
    {
        $rows = $this->tree();
        $rows[38]['parent_id'] = 1;
        $rows[38]['level'] = 7;

        self::assertSame(TreeInvariant::UNRESOLVABLE, $this->invariant->inspect($rows)[38]['kind']);
    }

    public function testAPathNamingAnAncestorThatDoesNotExistIsNotTrusted(): void
    {
        $rows = $this->tree();
        $rows[38]['path'] = '1/2/999/38';
        $rows[38]['level'] = 3;

        // parent_id still walks to the root, so the path is the outlier and gets rebuilt.
        self::assertSame(TreeInvariant::PATH_DRIFT, $this->invariant->inspect($rows)[38]['kind']);
    }

    public function testAPathWhoseAncestorSitsElsewhereIsNotTrusted(): void
    {
        // 3's own path says 1/2/3, so a path claiming 1/3/38 is only chain-shaped, not a chain.
        $rows = $this->tree();
        $rows[38]['path'] = '1/3/38';

        $findings = $this->invariant->inspect($rows);
        self::assertSame(TreeInvariant::PATH_DRIFT, $findings[38]['kind']);
        self::assertSame('1/2/38', $findings[38]['correct_path']);
    }

    public function testACycleTerminatesAndIsResolvedFromThePaths(): void
    {
        // 3 and 4 point at each other, so walking parents never reaches the root. The paths still
        // corroborate each other and the levels, which is enough to name the one column that moved.
        $rows = $this->tree();
        $rows[3]['parent_id'] = 4;
        $rows[4]['parent_id'] = 3;

        $findings = $this->invariant->inspect($rows);

        self::assertSame(TreeInvariant::PARENT_DRIFT, $findings[3]['kind']);
        self::assertSame(2, $findings[3]['correct_parent']);
        // 4's own three columns already agree; the cycle was 3's doing.
        self::assertArrayNotHasKey(4, $findings);
    }

    public function testTheRootItselfIsConsistent(): void
    {
        self::assertArrayNotHasKey(1, $this->invariant->inspect($this->tree()));
    }

    public function testDriftInAnAncestorDoesNotSilentlyCondemnItsChildren(): void
    {
        // 2's parent is wrong; 3 and 4 are untouched and their paths still corroborate each other.
        $rows = $this->tree();
        $rows[2]['parent_id'] = 0;

        $findings = $this->invariant->inspect($rows);

        self::assertSame(TreeInvariant::PARENT_DRIFT, $findings[2]['kind']);
        self::assertSame(1, $findings[2]['correct_parent']);
        self::assertArrayNotHasKey(3, $findings);
        self::assertArrayNotHasKey(4, $findings);
    }

    public function testChildrenOutvoteAPathAndLevelCorruptedTogether(): void
    {
        // The case the majority vote cannot see on its own: core's bad branch writes path and level
        // as a matching pair, so the row tells a coherent lie. 3's children still say where 3 is.
        $rows = $this->tree();
        $rows[3]['path'] = '1/3';
        $rows[3]['level'] = 1;

        $findings = $this->invariant->inspect($rows);

        self::assertSame(TreeInvariant::PATH_DRIFT, $findings[3]['kind']);
        self::assertSame('1/2/3', $findings[3]['correct_path']);
        self::assertSame(2, $findings[3]['correct_level']);
    }

    public function testChildrenAlsoConfirmTheD26Direction(): void
    {
        // Same shape of evidence, pointing the other way: 3's path is intact and its child agrees,
        // so the parent is the column that moved.
        $rows = $this->tree();
        $rows[3]['parent_id'] = 1;

        $findings = $this->invariant->inspect($rows);

        self::assertSame(TreeInvariant::PARENT_DRIFT, $findings[3]['kind']);
        self::assertSame(2, $findings[3]['correct_parent']);
    }

    public function testALeafHasNoChildrenToAskAndFallsBackToTheVote(): void
    {
        // 38 is a leaf, so this is the vote alone — which is right for D26 and is all there is.
        $rows = $this->tree();
        $rows[38]['parent_id'] = 1;

        self::assertSame(TreeInvariant::PARENT_DRIFT, $this->invariant->inspect($rows)[38]['kind']);
    }

    public function testCollapsedRootPathCannotUseOtherRootCategoriesAsDescendantEvidence(): void
    {
        $rows = $this->tree();
        $rows[38]['parent_id'] = 1;
        $rows[38]['path'] = '1';

        $finding = $this->invariant->inspect($rows)[38];

        self::assertSame(TreeInvariant::UNRESOLVABLE, $finding['kind']);
        self::assertNull($finding['correct_parent']);
        self::assertNull($finding['correct_path']);
        self::assertNull($finding['correct_level']);
    }

    public function testLostPathUnderTreeRootDoesNotTurnADeepCategoryIntoARootCategory(): void
    {
        $rows = $this->tree();
        $rows[38]['parent_id'] = 1;
        $rows[38]['path'] = '';

        self::assertSame(TreeInvariant::UNRESOLVABLE, $this->invariant->inspect($rows)[38]['kind']);
    }
}
