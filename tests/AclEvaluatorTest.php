<?php
declare(strict_types=1);

namespace FG\AdminerJ6\Tests;

use FG\AdminerJ6\AclEvaluator;
use PHPUnit\Framework\TestCase;

/**
 * @covers \FG\AdminerJ6\AclEvaluator
 */
final class AclEvaluatorTest extends TestCase
{
    /** Default Joomla group tree: 1=Public..8=Super Users, +20=a custom subgroup of Managers(6). */
    private function defaultParentTree(): array
    {
        return [
            1 => 0, 2 => 1, 3 => 2, 4 => 3, 5 => 4, 6 => 1, 7 => 6, 8 => 1, 20 => 6,
        ];
    }

    public function testSuperUserGroupIsAllowed(): void
    {
        self::assertTrue(
            AclEvaluator::isSuperUser([8], $this->defaultParentTree(), ['8' => 1])
        );
    }

    public function testManagerGroupIsNotSuperUser(): void
    {
        self::assertFalse(
            AclEvaluator::isSuperUser([6], $this->defaultParentTree(), ['8' => 1])
        );
    }

    public function testRegisteredGroupIsNotSuperUser(): void
    {
        self::assertFalse(
            AclEvaluator::isSuperUser([2], $this->defaultParentTree(), ['8' => 1])
        );
    }

    public function testMultipleGroupsIncludingSuperUsersIsAllowed(): void
    {
        self::assertTrue(
            AclEvaluator::isSuperUser([6, 8], $this->defaultParentTree(), ['8' => 1])
        );
    }

    public function testExplicitDenyOnOneGroupOverridesAllowOnAnother(): void
    {
        self::assertFalse(
            AclEvaluator::isSuperUser([6, 8], $this->defaultParentTree(), ['8' => 0, '6' => 1])
        );
    }

    public function testCustomSubgroupOfAdministratorWithNoExplicitRuleIsNotSuperUser(): void
    {
        $tree   = $this->defaultParentTree();
        $tree[10] = 7; // a custom subgroup placed under Administrator(7)

        self::assertFalse(
            AclEvaluator::isSuperUser([10], $tree, ['8' => 1])
        );
    }

    public function testCustomSubgroupOfSuperUsersInheritsAllow(): void
    {
        $tree   = $this->defaultParentTree();
        $tree[11] = 8; // a custom subgroup placed under Super Users(8)

        self::assertTrue(
            AclEvaluator::isSuperUser([11], $tree, ['8' => 1])
        );
    }

    /**
     * The key regression test — a scenario that the original (buggy,
     * "nearest wins") implementation wrongly evaluated as `true`.
     * The group "Managers"(6) has core.admin=Denied, its subgroup
     * "Managers-DB"(20) has core.admin=Allowed — the real Joomla
     * semantics deny (a deny anywhere among the ancestors beats a nearer
     * allow).
     */
    public function testParentDenyOverridesChildAllow(): void
    {
        self::assertFalse(
            AclEvaluator::isSuperUser(
                [20],
                $this->defaultParentTree(),
                ['8' => 1, '6' => 0, '20' => 1]
            )
        );
    }

    public function testEmptyUserGroupsIsNotSuperUser(): void
    {
        self::assertFalse(
            AclEvaluator::isSuperUser([], $this->defaultParentTree(), ['8' => 1])
        );
    }

    public function testEmptyRulesIsNotSuperUser(): void
    {
        self::assertFalse(
            AclEvaluator::isSuperUser([8], $this->defaultParentTree(), [])
        );
    }

    /** Linear chain of $length groups: 1 <- 2 <- ... <- $length (group 1 is the root, parent 0). */
    private function chain(int $length): array
    {
        $tree = [1 => 0];
        for ($i = 2; $i <= $length; $i++) {
            $tree[$i] = $i - 1;
        }

        return $tree;
    }

    public function testDenyBeyondMaxDepthFailsClosed(): void
    {
        // The user's group (60) has an explicit allow, the root (1) sits more
        // than 50 levels above and holds an explicit deny that is never reached.
        self::assertFalse(
            AclEvaluator::isSuperUser([60], $this->chain(60), ['60' => 1, '1' => 0], 50)
        );
    }

    public function testChainExactlyAtMaxDepthIsStillEvaluated(): void
    {
        // 50 groups in the chain with limit 50: everything is examined.
        self::assertTrue(
            AclEvaluator::isSuperUser([50], $this->chain(50), ['50' => 1], 50)
        );
        self::assertFalse(
            AclEvaluator::isSuperUser([50], $this->chain(50), ['50' => 1, '1' => 0], 50)
        );
    }

    public function testChainOneAboveMaxDepthFailsClosed(): void
    {
        self::assertFalse(
            AclEvaluator::isSuperUser([51], $this->chain(51), ['51' => 1], 50)
        );
    }

    public function testCycleInGroupTreeFailsClosed(): void
    {
        self::assertFalse(
            AclEvaluator::isSuperUser([2], [2 => 3, 3 => 2], ['2' => 1])
        );
        self::assertFalse(
            AclEvaluator::isSuperUser([2], [2 => 2], ['2' => 1])
        );
    }

    public function testSharedAncestorsAcrossGroupsAreNotACycle(): void
    {
        // Two groups sharing the same ancestors must not look like a cycle.
        self::assertTrue(
            AclEvaluator::isSuperUser([8, 6], $this->defaultParentTree(), ['8' => 1])
        );
    }
}
