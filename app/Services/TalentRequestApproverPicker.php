<?php

namespace App\Services;

/**
 * Picks who approves a PTK from the requester's manager chain. No database: the caller reads the chain and its holders.
 * The same file lives in api-portal-recruitment (App\Support\TalentRequestApproverPicker). Change both together.
 */
class TalentRequestApproverPicker
{
    /** Grade-group letter of the lowest eligible node: [requester_group] moved up by [levels_above] letters. Null when unknown. */
    public static function targetGroup(string $requester_group, int $levels_above): ?string
    {
        $requester_group = strtoupper($requester_group);
        if (strlen($requester_group) !== 1 || $requester_group < 'A' || $requester_group > 'Z') return null;
        return chr(ord($requester_group) + max(1, $levels_above));
    }

    /** Whether [group] is the letter [min] or a later one. False when either is not a single letter (a user without grade). */
    public static function groupAtLeast(?string $group, ?string $min): bool
    {
        $group = strtoupper((string)$group);
        $min = strtoupper((string)$min);
        if (strlen($group) !== 1 || strlen($min) !== 1) return false;
        return strcmp($group, $min) >= 0;
    }

    /**
     * @param string $requester_group grade group of the requester's node
     * @param array<int, array{id: int, grup: string, holders: array<int, string>}> $chain nodes above the requester, nearest first;
     *        holders are the NIKs holding the node today, without the requester
     * @param int $count how many people must approve
     * @param int $levels_above how many group letters above the requester a node must be
     * @return array<int, array{nik: string, id_so_detail: int}> nearest first, one entry per NIK, at most [count]; empty when
     *         nobody is eligible (or the requester's group is unknown). Group I is never an approver; nodes nobody holds are skipped.
     */
    public static function pick(string $requester_group, array $chain, int $count, int $levels_above): array
    {
        $target = self::targetGroup($requester_group, $levels_above);
        if ($target === null) return [];

        $approvers = [];
        foreach ($chain as $node) {
            $grup = strtoupper((string)$node['grup']);
            if ($grup === '' || $grup === 'I' || strcmp($grup, $target) < 0) continue;
            foreach ($node['holders'] as $nik) {
                $nik = (string)$nik;
                if (isset($approvers[$nik])) continue;
                $approvers[$nik] = ['nik' => $nik, 'id_so_detail' => (int)$node['id']];
                if (count($approvers) >= max(1, $count)) break 2;
            }
        }
        return array_values($approvers);
    }
}
