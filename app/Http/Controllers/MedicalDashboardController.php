<?php

namespace App\Http\Controllers;

use App\Models\MedicalTypeModel;
use App\Models\TrnMedicalModel;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Medical Dashboard (Office Management, 2026-11-29). GET /dashboard_medical?from=&to=&kode_perusahaan=&kode_department=
 * (Y-m-d; default the cut-off 12th of last month to 11th of this month, like Medical Recap). Claims are counted by the date
 * they were requested (created_at); the queues (waiting for the superior / OM) are the claims waiting now, whatever their
 * date. Amounts: the adjusted claim, else the claim. Company and division come from the employee's current history, like
 * Medical Recap. Copied from api-hris 20be3777 without its data scope filter (hris-backend has none).
 */
class MedicalDashboardController extends BaseController
{
    public function show(Request $request)
    {
        $now = Carbon::now();
        $defaultFrom = $now->copy()->subMonthNoOverflow()->day(12)->startOfDay();
        $from = $this->day($request->input('from')) ?? $defaultFrom;
        $to = $this->day($request->input('to'))?->endOfDay()
            ?? $defaultFrom->copy()->addMonthNoOverflow()->subDay()->endOfDay();
        $company = trim((string) $request->input('kode_perusahaan', ''));
        $department = trim((string) $request->input('kode_department', ''));

        // one load: the 12 cut-offs ending with this one, plus every claim still waiting
        $trendFrom = $from->copy()->subMonthsNoOverflow(11);
        $claims = TrnMedicalModel::query()
            ->where(fn ($q) => $q->whereBetween('created_at', [$trendFrom, $to])
                ->orWhere(fn ($w) => $w->whereNull('canceled_at')->whereNull('approved_hrd_at')
                    ->whereNull('rejected_hrd_at')->whereNull('rejected_superior_at')))
            ->with([
                'keluarga:id,relasi',
                'biodata.riwayat_detail_perusahaan.detail_perusahaan.perusahaan',
                'biodata.riwayat_posisi.trn_posisi.trn_department.department',
            ])
            ->get(['id', 'nik', 'created_at', 'approved_superior_at', 'approved_hrd_at', 'rejected_superior_at', 'rejected_hrd_at',
                'canceled_at', 'klaim_total', 'klaim_total_penyesuaian', 'kode_medical_type', 'pembayaran_muka', 'id_keluarga']);

        $options = ['perusahaan' => [], 'department' => []];
        foreach ($claims as $m) {
            $w = $this->who($m);
            $m->setAttribute('dash_company', $w['kode_perusahaan']);
            $m->setAttribute('dash_company_name', $w['perusahaan']);
            $m->setAttribute('dash_department', $w['kode_department']);
            $m->setAttribute('dash_ss', str_starts_with(strtoupper((string) $w['kode_lokasi']), 'SS'));
            if ($w['kode_perusahaan']) $options['perusahaan'][$w['kode_perusahaan']] = $w['perusahaan'] ?? $w['kode_perusahaan'];
            if ($w['kode_department']) $options['department'][$w['kode_department']] = $w['department'] ?? $w['kode_department'];
        }
        $claims = $claims->filter(fn ($m) => ($company === '' || $m->dash_company === $company)
            && ($department === '' || $m->dash_department === $department))->values();

        $inPeriod = $claims->filter(fn ($m) => $m->created_at && $m->created_at->between($from, $to));
        $approved = $inPeriod->filter(fn ($m) => $this->status($m) === 'approved');
        $prevFrom = $from->copy()->subMonthNoOverflow();
        $prevTo = $to->copy()->subMonthNoOverflow();
        $prevApproved = $claims->filter(fn ($m) => $m->created_at && $m->created_at->between($prevFrom, $prevTo)
            && $this->status($m) === 'approved');
        $waiting = fn (string $s) => $claims->filter(fn ($m) => $this->status($m) === $s);
        $decided = $inPeriod->filter(fn ($m) => in_array($this->status($m), ['approved', 'rejected'], true));
        $rejected = $inPeriod->filter(fn ($m) => $this->status($m) === 'rejected');
        $types = MedicalTypeModel::query()->orderBy('kode')->pluck('medical_type', 'kode');

        $res['from'] = $from->format('Y-m-d');
        $res['to'] = $to->format('Y-m-d');
        $res['kpi'] = [
            'waiting_om' => $this->queue($waiting('waiting_om'), 'approved_superior_at'),
            'waiting_superior' => $this->queue($waiting('pending_superior'), 'created_at'),
            'approved' => ['amount' => $this->sum($approved), 'count' => $approved->count()],
            'avg_per_claim' => $approved->isEmpty() ? 0 : intdiv($this->sum($approved), $approved->count()),
            'prev_avg_per_claim' => $prevApproved->isEmpty() ? null : intdiv($this->sum($prevApproved), $prevApproved->count()),
            'rejected' => ['count' => $rejected->count(), 'decided' => $decided->count()],
        ];
        $res['aging'] = [
            ['stage' => 'waiting_superior'] + $this->buckets($waiting('pending_superior'), 'created_at'),
            ['stage' => 'waiting_om'] + $this->buckets($waiting('waiting_om'), 'approved_superior_at'),
        ];
        $days = $approved->filter(fn ($m) => $m->approved_hrd_at)->map(fn ($m) => $m->created_at->floatDiffInDays(Carbon::parse($m->approved_hrd_at), true));
        $res['submit_to_approved_days'] = $days->isEmpty() ? null : round($days->avg(), 1);
        $adjusted = $approved->filter(fn ($m) => $m->klaim_total_penyesuaian !== null
            && (int) $m->klaim_total_penyesuaian !== (int) $m->klaim_total);
        $res['adjusted_pct'] = $approved->isEmpty() ? null : (int) round($adjusted->count() / $approved->count() * 100);
        $res['by_type'] = $this->by_type($approved, $types);
        $res['trend'] = $this->trend($claims, $from, $to);
        $res['paid_first'] = [
            'employee' => $this->part($approved->filter(fn ($m) => ($m->pembayaran_muka ?? 'Employee') !== 'Perusahaan')),
            'company' => $this->part($approved->filter(fn ($m) => $m->pembayaran_muka === 'Perusahaan')),
        ];
        $res['patients'] = collect(['employee', 'spouse', 'child', 'other'])
            ->map(fn ($key) => ['key' => $key] + $this->part($approved->filter(fn ($m) => $this->patient($m) === $key)))
            ->filter(fn ($p) => $p['count'] > 0 || $p['key'] !== 'other')->values()->all();
        $res['largest'] = $inPeriod->filter(fn ($m) => in_array($this->status($m), ['pending_superior', 'waiting_om', 'approved'], true))
            ->sortByDesc(fn ($m) => (int) $m->klaim_total)->take(10)->map(fn ($m) => [
                'id' => $m->id,
                'nik' => (string) $m->nik,
                'nama' => $m->biodata?->nama,
                'type' => $types[$m->kode_medical_type] ?? $m->kode_medical_type,
                'patient' => $this->patient($m),
                'amount' => (int) $m->klaim_total,
                'status' => $this->status($m),
            ])->values()->all();
        $res['by_company'] = $approved->groupBy(fn ($m) => $m->dash_company ?? '')->map(fn ($g, $kode) => [
            'kode' => (string) $kode,
            'nama' => $g->first()->dash_company_name ?? ($kode ?: '-'),
            'count' => $g->count(),
            'amount' => $this->sum($g),
            'avg' => intdiv($this->sum($g), $g->count()),
        ])->sortByDesc('amount')->values()->all();
        asort($options['perusahaan']);
        asort($options['department']);
        $res['filter_options'] = [
            'perusahaan' => collect($options['perusahaan'])->map(fn ($nama, $kode) => ['kode' => (string) $kode, 'nama' => $nama])->values(),
            'department' => collect($options['department'])->map(fn ($nama, $kode) => ['kode' => (string) $kode, 'nama' => $nama])->values(),
        ];

        return $this->jsonTrue($res);
    }

    private function day($value): ?Carbon
    {
        return is_string($value) && Carbon::hasFormat($value, 'Y-m-d') ? Carbon::parse($value)->startOfDay() : null;
    }

    /** Same order as ESSController::medical_status_scope. */
    private function status($m): string
    {
        return match (true) {
            $m->canceled_at !== null => 'canceled',
            $m->rejected_superior_at !== null || $m->rejected_hrd_at !== null => 'rejected',
            $m->approved_hrd_at !== null => 'approved',
            $m->approved_superior_at !== null => 'waiting_om',
            default => 'pending_superior',
        };
    }

    private function amount($m): int
    {
        return (int) ($m->klaim_total_penyesuaian ?? $m->klaim_total ?? 0);
    }

    private function sum(Collection $claims): int
    {
        return (int) $claims->sum(fn ($m) => $this->amount($m));
    }

    private function part(Collection $claims): array
    {
        return ['amount' => $this->sum($claims), 'count' => $claims->count()];
    }

    /** Employee (no family member), spouse, child or other family, from trn_keluarga.relasi. */
    private function patient($m): string
    {
        if (! $m->id_keluarga) {
            return 'employee';
        }
        $relasi = strtolower(trim((string) $m->keluarga?->relasi));

        return match (true) {
            in_array($relasi, ['istri', 'suami'], true) => 'spouse',
            $relasi === 'anak' => 'child',
            default => 'other',
        };
    }

    /** How many wait and how long the oldest has waited since $since. */
    private function queue(Collection $claims, string $since): array
    {
        $oldest = $claims->map(fn ($m) => $m->{$since})->filter()->min();

        return [
            'count' => $claims->count(),
            'oldest_days' => $oldest ? (int) abs(Carbon::parse($oldest)->startOfDay()->diffInDays(Carbon::today())) : null,
        ];
    }

    private function buckets(Collection $claims, string $since): array
    {
        $age = fn ($m) => $m->{$since} ? (int) abs(Carbon::parse($m->{$since})->startOfDay()->diffInDays(Carbon::today())) : 0;

        return [
            'd0_2' => $claims->filter(fn ($m) => $age($m) <= 2)->count(),
            'd3_5' => $claims->filter(fn ($m) => $age($m) >= 3 && $age($m) <= 5)->count(),
            'd6_plus' => $claims->filter(fn ($m) => $age($m) > 5)->count(),
        ];
    }

    /** Approved per medical type; Rawat Jalan of ship crews (location code SS...) apart, like Medical Recap. */
    private function by_type(Collection $approved, Collection $types): array
    {
        $out = [];
        foreach ($types as $kode => $nama) {
            $split = strtolower(trim((string) $nama)) === 'rawat jalan';
            $own = $approved->filter(fn ($m) => $m->kode_medical_type === $kode && (! $split || ! $m->dash_ss));
            $out[] = ['kode' => $kode, 'nama' => $nama] + $this->part($own);
            if ($split) {
                $out[] = ['kode' => $kode.'_SS', 'nama' => $nama.' Shipping']
                    + $this->part($approved->filter(fn ($m) => $m->kode_medical_type === $kode && $m->dash_ss));
            }
        }

        return $out;
    }

    /** Approved amount of the 12 cut-offs ending with this one (each one month long, the same days as this one). */
    private function trend(Collection $claims, Carbon $from, Carbon $to): array
    {
        $out = [];
        for ($i = 11; $i >= 0; $i--) {
            $f = $from->copy()->subMonthsNoOverflow($i);
            $t = $to->copy()->subMonthsNoOverflow($i);
            $g = $claims->filter(fn ($m) => $m->created_at && $m->created_at->between($f, $t) && $this->status($m) === 'approved');
            $out[] = ['from' => $f->format('Y-m-d'), 'to' => $t->format('Y-m-d'), 'month' => $t->format('Y-m')] + $this->part($g);
        }

        return $out;
    }

    /** Company, division and location from the employee's current history (same as Medical Recap). */
    private function who($m): array
    {
        $dp = $m->biodata?->riwayat_detail_perusahaan?->detail_perusahaan;
        $dept = $m->biodata?->riwayat_posisi?->trn_posisi?->trn_department;

        return [
            'kode_perusahaan' => $dp?->kode_perusahaan,
            'perusahaan' => $dp?->perusahaan?->nama,
            'kode_lokasi' => $dp?->kode_lokasi,
            'kode_department' => $dept?->kode_department,
            'department' => $dept?->department?->nama,
        ];
    }
}
