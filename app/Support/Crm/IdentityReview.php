<?php

namespace App\Support\Crm;

/**
 * Build review candidates from existing lead IDs without making identity links.
 * No raw contact values are returned. Caller controls the authorized input scope.
 */
final class IdentityReview
{
    public function candidates(iterable $leads): array
    {
        $groups = ['mobile'=>[], 'cnic'=>[]];
        foreach ($leads as $lead) {
            $id = (int) $lead->id;
            foreach ([$lead->phone_number, $lead->mobile_number] as $raw) {
                $key = LegacyIdentity::mobile($raw);
                if ($key !== null) $groups['mobile'][$key][$id] = $lead->project_id;
            }
            $key = LegacyIdentity::cnic($lead->nic_number);
            if ($key !== null) $groups['cnic'][$key][$id] = $lead->project_id;
        }

        $result = [];
        foreach ($groups as $kind => $matches) {
            foreach ($matches as $members) {
                if (count($members) < 2) continue;
                ksort($members, SORT_NUMERIC);
                $projects = array_unique(array_map(
                    fn ($p) => $p === null ? 'missing' : (string) $p, $members
                ));
                $result[] = [
                    'kind' => $kind,
                    'lead_ids' => array_keys($members),
                    'scope_review' => count($projects) > 1 || in_array('missing', $projects, true),
                ];
            }
        }
        usort($result, fn ($a,$b) => [$a['kind'],$a['lead_ids']] <=> [$b['kind'],$b['lead_ids']]);
        return $result;
    }
}
