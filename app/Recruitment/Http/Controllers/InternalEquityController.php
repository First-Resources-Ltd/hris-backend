<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Http\Requests\InternalEquityRequest;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnInternalEquityModel;
use Illuminate\Support\Facades\DB;

/**
 * Internal Equity (UAT 2026-12-02): the salary ranges payroll compares a C&B proposal with. One global set, not per candidate or
 * version: payroll uploads it from the Excel template (the screen reads the file and sends the rows), each upload replacing every row.
 * Read on the C&B proposal and the C&B approval.
 */
class InternalEquityController extends BaseController
{
	/**
	 * GET /candidates/{kode}/internal-equity — the candidate's Internal Equity: {groups: [{kelompok, rows: [{keterangan, gp, tp, gp_tp}]}],
	 * uploaded_at, uploaded_by, uploaded_by_nama}, groups and rows in the order of the upload. GP + TP is null only when both are empty.
	 */
	public function index(TrnCandidateModel $candidate)
	{
		return $this->jsonTrue(['data' => self::present($candidate->kode)]);
	}

	/** PUT /candidates/{kode}/internal-equity {rows} — replace the candidate's rows with the uploaded ones (other candidates untouched). */
	public function replace(InternalEquityRequest $request, TrnCandidateModel $candidate)
	{
		$rows = $request->validated('rows');
		$nik = $this->nik($request);
		$now = now(resolve('app_timezone'));
		DB::transaction(function () use ($rows, $nik, $now, $candidate) {
			TrnInternalEquityModel::query()->where('kode_candidate', $candidate->kode)->delete();
			foreach (array_values($rows) as $i => $row) {
				TrnInternalEquityModel::query()->create([
					'kode_candidate' => $candidate->kode, 'kelompok' => trim($row['kelompok']), 'keterangan' => trim($row['keterangan']),
					'urutan' => $i + 1, 'gp' => $row['gp'] ?? null, 'tp' => $row['tp'] ?? null, 'created_at' => $now, 'created_by' => $nik,
				]);
			}
		});

		return $this->jsonTrue(['data' => self::present($candidate->kode), 'message' => count($rows) . ' Internal Equity rows uploaded.']);
	}

	/** A candidate's Internal Equity as the screens show it (see index). */
	public static function present(string $kodeCandidate): array
	{
		$rows = TrnInternalEquityModel::query()->where('kode_candidate', $kodeCandidate)->orderBy('urutan')->get();
		$groups = [];
		foreach ($rows as $row) {
			$at = array_search($row->kelompok, array_column($groups, 'kelompok'), true);
			if ($at === false) {
				$groups[] = ['kelompok' => $row->kelompok, 'rows' => []];
				$at = count($groups) - 1;
			}
			$groups[$at]['rows'][] = [
				'keterangan' => $row->keterangan, 'gp' => $row->gp, 'tp' => $row->tp,
				'gp_tp' => $row->gp === null && $row->tp === null ? null : (float) ($row->gp ?? 0) + (float) ($row->tp ?? 0),
			];
		}
		$first = $rows->first();
		$by = $first?->created_by;

		return [
			'groups' => $groups,
			'uploaded_at' => $first?->created_at?->format('Y-m-d H:i:s'),
			'uploaded_by' => $by,
			'uploaded_by_nama' => $by ? DB::table(resolve('db_prefix') . resolve('db_hr_master') . 'mst_biodata')->where('nik', $by)->value('nama') : null,
		];
	}
}
