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
}
