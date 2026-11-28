<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette;

use Carbon\Carbon;
use Flarum\User\User;

/**
 * Ratings and votes worth a second look, and why. Nothing here removes anything: it flags, and staff
 * decide (a flatmate rating a flatmate is "same network" and may be perfectly fair).
 *
 * - same_network: the rater's network is the entrant's (a second account at home, or a household).
 * - shared_network: three or more raters of one entry from one network.
 * - new_account: the account was made after the contest opened.
 * - mutual: two entrants who gave each other's entries top marks (or votes).
 * - burst: five or more people rated one entry within ten minutes.
 *
 * Four queries for the whole contest, whatever its size.
 */
class Integrity
{
    /** @return list<array{entryId: int, title: string, raters: list<array{userId: int, username: string, reasons: list<string>, voided: bool, at: string}>}> */
    public function review(Contest $contest): array
    {
        $entries = $contest->entries()->with('members')->get(['id', 'title', 'user_id', 'ip_hash'])->keyBy('id');
        $acts = $this->acts($contest);
        $users = User::query()->whereIn('id', array_unique(array_column($acts, 'user')))->get(['id', 'username', 'joined_at'])->keyBy('id');

        $teams = [];
        $byId = [];
        foreach ($entries as $entry) {
            $teams[$entry->id] = $entry->teamIds();
            $byId[$entry->id] = $entry;
        }

        $flags = [];
        $this->networks($acts, $byId, $flags);
        $this->mutual($acts, $teams, $flags);
        $this->bursts($acts, $flags);
        foreach ($acts as $key => $act) {
            $joined = $users->get($act['user'])?->joined_at;
            if ($joined !== null && $joined->gt($contest->opens_at)) {
                $flags[$key][] = 'new_account';
            }
        }

        $out = [];
        foreach ($flags as $key => $reasons) {
            $act = $acts[$key];
            $out[$act['entry']]['entryId'] = $act['entry'];
            $out[$act['entry']]['title'] = (string) $entries->get($act['entry'])?->title;
            $out[$act['entry']]['raters'][] = [
                'userId' => $act['user'],
                'username' => (string) $users->get($act['user'])?->username,
                'reasons' => array_values(array_unique($reasons)),
                'voided' => $act['voided'],
                'at' => $act['at']->toIso8601String(),
            ];
        }

        return array_values($out);
    }

    /**
     * One row per person and entry: their ratings folded together, or their vote.
     *
     * @return array<string, array{entry: int, user: int, ip: string|null, at: Carbon, voided: bool, top: bool}>
     */
    private function acts(Contest $contest): array
    {
        $acts = [];
        $ratings = Rating::query()->where('contest_id', $contest->id)->where('is_judge', false)
            ->select(['id', 'entry_id', 'user_id', 'value', 'ip_hash', 'created_at', 'voided_at'])->lazyById(2000);
        foreach ($ratings as $r) {
            $key = $r->entry_id.'|'.$r->user_id;
            $top = $r->value === $contest->scale && ($acts[$key]['top'] ?? true);
            $acts[$key] = ['entry' => $r->entry_id, 'user' => $r->user_id, 'ip' => $r->ip_hash, 'at' => $r->created_at ?? Carbon::now(), 'voided' => $r->voided_at !== null, 'top' => $top];
        }
        foreach (Vote::query()->where('contest_id', $contest->id)->get(['entry_id', 'user_id', 'ip_hash', 'created_at', 'voided_at']) as $v) {
            $acts[$v->entry_id.'|'.$v->user_id] = ['entry' => $v->entry_id, 'user' => $v->user_id, 'ip' => $v->ip_hash, 'at' => $v->created_at ?? Carbon::now(), 'voided' => $v->voided_at !== null, 'top' => true];
        }

        return $acts;
    }

    /**
     * @param array<string, array{entry: int, user: int, ip: string|null, at: Carbon, voided: bool, top: bool}> $acts
     * @param array<int, Entry> $entries
     * @param array<string, list<string>> $flags
     */
    private function networks(array $acts, array $entries, array &$flags): void
    {
        $crowd = [];
        foreach ($acts as $act) {
            if ($act['ip'] !== null && ! $act['voided']) {
                $crowd[$act['entry'].'|'.$act['ip']] = ($crowd[$act['entry'].'|'.$act['ip']] ?? 0) + 1;
            }
        }
        foreach ($acts as $key => $act) {
            if ($act['ip'] === null) {
                continue;
            }
            if ($act['ip'] === ($entries[$act['entry']]->ip_hash ?? null)) {
                $flags[$key][] = 'same_network';
            }
            if (($crowd[$act['entry'].'|'.$act['ip']] ?? 0) >= 3) {
                $flags[$key][] = 'shared_network';
            }
        }
    }

    /**
     * @param array<string, array{entry: int, user: int, ip: string|null, at: Carbon, voided: bool, top: bool}> $acts
     * @param array<int, list<int>> $teams entry id => its team's user ids
     * @param array<string, list<string>> $flags
     */
    private function mutual(array $acts, array $teams, array &$flags): void
    {
        $backed = [];
        foreach ($acts as $act) {
            foreach ($act['top'] && ! $act['voided'] ? $teams[$act['entry']] ?? [] : [] as $entrant) {
                $backed[$act['user']][$entrant] = true;
            }
        }
        foreach ($acts as $key => $act) {
            foreach ($teams[$act['entry']] ?? [] as $entrant) {
                if ($act['top'] && isset($backed[$entrant][$act['user']])) {
                    $flags[$key][] = 'mutual';
                }
            }
        }
    }

    /**
     * @param array<string, array{entry: int, user: int, ip: string|null, at: Carbon, voided: bool, top: bool}> $acts
     * @param array<string, list<string>> $flags
     */
    private function bursts(array $acts, array &$flags): void
    {
        $byEntry = [];
        foreach ($acts as $key => $act) {
            $byEntry[$act['entry']][$key] = $act['at']->getTimestamp();
        }
        foreach ($byEntry as $times) {
            asort($times);
            $keys = array_keys($times);
            foreach ($this->window(array_values($times)) as $k) {
                $flags[$keys[$k]][] = 'burst';
            }
        }
    }

    /**
     * Positions (in time order) inside any ten-minute window holding five or more of the timestamps.
     *
     * @param list<int> $stamps sorted
     * @return list<int>
     */
    private function window(array $stamps): array
    {
        $hit = [];
        for ($i = 0, $j = 0; $i < count($stamps); $i++) {
            while ($stamps[$i] - $stamps[$j] > 600) {
                $j++;
            }
            if ($i - $j + 1 >= 5) {
                $hit += array_fill_keys(range($j, $i), true);
            }
        }

        return array_keys($hit);
    }
}
