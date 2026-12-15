<?php

/**
 * @license GNU/GPLv3
 *
 * A pure (no DB/IO dependency) reimplementation of Joomla's core.admin ACL
 * evaluation — separated from Authenticator::resolveSuperUserViaAclManual()
 * specifically so that it is directly and trivially unit-testable (it takes
 * ready-made arrays and loads nothing itself).
 *
 * The semantics match Joomla's own Rule::allow(): for EVERY group of the
 * user the WHOLE branch of ancestors is taken (not just the nearest
 * explicit setting along one path), and over this WHOLE merged set of
 * identities the rule "a false value ALWAYS beats true, a true value does
 * not beat an existing false" applies at once.
 */

namespace FG\AdminerJ6;

defined('_JEXEC') or die;

class AclEvaluator
{
    /**
     * @param int[]        $userGroupIds   IDs of the groups the user directly belongs to.
     * @param array<int,int> $parentOf     Map group_id => parent_id for the WHOLE group tree.
     * @param array<string,int> $coreAdminRules Map group_id (as string key) => 0/1,
     *                                      exactly in the format from #__assets.rules['core.admin'].
     * @param int          $maxDepth       Maximum length of one ancestor chain. Exceeding it, or a
     *                                      cycle in the tree, makes the result false (fail closed).
     */
    public static function isSuperUser(
        array $userGroupIds,
        array $parentOf,
        array $coreAdminRules,
        int $maxDepth = 50
    ): bool {
        if (empty($userGroupIds)) {
            return false;
        }

        $fullIdentitySet = [];

        foreach ($userGroupIds as $gid) {
            $current = $gid;
            $depth   = 0;
            $visited = [];

            while ($current !== null) {
                // Fail closed: a cycle in the group hierarchy, or a chain
                // longer than $maxDepth, means ancestors that were never
                // examined — one of them could hold an explicit deny, which
                // beats any allow found so far. Answering from a partial set
                // could wrongly grant access.
                if (isset($visited[$current]) || $depth >= $maxDepth) {
                    return false;
                }

                $visited[$current]         = true;
                $fullIdentitySet[$current] = true;
                $current                   = $parentOf[$current] ?? null;
                $depth++;

                // The root group has parent_id 0, which is not a group but
                // the end of the chain (it must not count towards the depth).
                if ($current !== null && (int) $current === 0) {
                    $current = null;
                }
            }
        }

        $sawExplicitDeny  = false;
        $sawExplicitAllow = false;

        foreach (array_keys($fullIdentitySet) as $gid) {
            if (array_key_exists((string) $gid, $coreAdminRules)) {
                $value = (int) $coreAdminRules[(string) $gid];
                if ($value === 1) {
                    $sawExplicitAllow = true;
                } else {
                    $sawExplicitDeny = true;
                }
            }
        }

        return $sawExplicitAllow && !$sawExplicitDeny;
    }
}
