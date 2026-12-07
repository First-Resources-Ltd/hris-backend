<?php

namespace App\Services;

use App\Models\BiodataModel;
use App\Models\SODetailModel;
use App\Models\TrnSOModel;
use Illuminate\Database\Eloquent\Builder;

class DinasHierarchyService
{
    public function superior_niks(string $requester_nik, string $on_date): array
    {
        $employee = BiodataModel::with('riwayat_tingkat_jabatan.tingkat_jabatan')->where('nik', $requester_nik)->first();
        $group = strtoupper(trim((string) $employee?->riwayat_tingkat_jabatan?->tingkat_jabatan?->kode_grup_tingkat_jabatan));
        if (! preg_match('/^[C-H]$/', $group)) {
            return [];
        }
        $assignments = TrnSOModel::where('start_date', '<=', $on_date)
            ->where(static fn (Builder $q): Builder => $q->whereNull('end_date')->orWhere('end_date', '>', $on_date));
        $seats = (clone $assignments)->where('nik', $requester_nik)->pluck('id_so_detail')->all();
        if (! $seats) {
            return [];
        }
        $nodes = SODetailModel::pluck('id_so_detail', 'id')->all();
        $ancestors = $this->ancestor_ids($seats, $nodes);
        $holders = [];
        foreach ((clone $assignments)->whereIn('id_so_detail', $ancestors)->with('biodata.riwayat_tingkat_jabatan.tingkat_jabatan')->get() as $assignment) {
            $holders[$assignment->id_so_detail][] = [
                'nik' => (string) $assignment->nik,
                'group' => strtoupper(trim((string) $assignment->biodata?->riwayat_tingkat_jabatan?->tingkat_jabatan?->kode_grup_tingkat_jabatan)),
            ];
        }

        return array_values(array_diff($this->select_superiors($group, $seats, $nodes, $holders), [$requester_nik]));
    }

    public function select_superiors(string $requester_group, array $seats, array $nodes, array $holders): array
    {
        if (! preg_match('/^[C-H]$/', $requester_group)) {
            return [];
        }
        $niks = [];
        foreach ($this->ancestor_ids($seats, $nodes) as $id) {
            foreach ($holders[$id] ?? [] as $holder) {
                $group = $holder['group'];
                if (preg_match('/^[C-H]$/', $group) && strcmp($group, $requester_group) > 0) {
                    $niks[] = (string) $holder['nik'];
                }
            }
        }

        return array_values(array_unique($niks));
    }

    private function ancestor_ids(array $seats, array $nodes): array
    {
        $visited = array_fill_keys($seats, true);
        $ancestors = [];
        foreach ($seats as $seat) {
            $parent = $nodes[$seat] ?? null;
            while ($parent && ! isset($visited[$parent])) {
                $visited[$parent] = true;
                $ancestors[] = $parent;
                $parent = $nodes[$parent] ?? null;
            }
        }

        return $ancestors;
    }
}
