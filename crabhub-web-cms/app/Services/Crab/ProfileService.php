<?php

namespace App\Services\Crab;

/** Profil tambak (F-09) dan ambang kualitas air (F-10) di hr_organization_units tambak sesi. */
final class ProfileService extends TenantService
{
    public function farm(string $name, string $owner, string $location): array
    {
        return $this->update(['site_name' => $name, 'owner_name' => $owner, 'location' => $location]);
    }

    /** @param array{tempMin: float, tempMax: float, salMin: float, salMax: float, doMin: float} $t */
    public function thresholds(array $t): array
    {
        return $this->update(['water_thresholds' => json_encode($t)]);
    }

    private function update(array $new): array
    {
        return $this->tx(function () use ($new): array {
            $where = ['company_id' => $this->user['company_id'], 'site_id' => $this->user['site_id']];
            $old   = $this->db->table('hr_organization_units')->select(implode(', ', array_keys($new)))->where($where)->get()->getRowArray();
            $this->db->table('hr_organization_units')->where($where)->update($this->touch($new));
            $this->audit('hr_organization_units', $this->user['site_id'], 'UPDATE', $old, $new);

            return $new;
        });
    }
}
