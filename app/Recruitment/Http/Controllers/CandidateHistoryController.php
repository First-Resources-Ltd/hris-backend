<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Models\MstAlasanModel;
use App\Recruitment\Models\TrnCandidateHistoryModel;
use App\Recruitment\Models\TrnCandidateModel;
use Illuminate\Support\Facades\DB;

/** The timeline of a candidate (trn_candidate_history): what happened to the process, in order. Read-only. */
class CandidateHistoryController extends BaseController
{
	/**
	 * GET /candidates/{kode}/history — oldest first, not paged. Each entry: when, what (code and label), which step,
	 * from/to status, who (hr with the name from mst_biodata, the candidate, or the system), the note, the reason and the
	 * id of the interview, test, MCU, document request, offering or proposal it concerns. A NIK that is not in
	 * mst_biodata is shown as the NIK itself.
	 */
	public function index(TrnCandidateModel $candidate)
	{
		$entries = TrnCandidateHistoryModel::where('kode_candidate', $candidate->kode)->orderBy('created_at')->orderBy('id')->get();

		$names = DB::table(resolve('db_prefix') . resolve('db_hr_master') . 'mst_biodata')
			->whereIn('nik', $entries->pluck('nik')->filter()->unique()->all())->pluck('nama', 'nik');
		$reasons = MstAlasanModel::whereIn('kode', $entries->pluck('kode_alasan')->filter()->unique()->all())->pluck('nama', 'kode');

		return $this->jsonTrue(['data' => $entries->map(fn($entry) => [
			'id' => $entry->id,
			'at' => $entry->created_at->format('Y-m-d H:i:s'),
			'aksi' => $entry->aksi->value,
			'label' => $entry->aksi->label(),
			'tahapan' => $entry->tahapan,
			'dari' => $entry->dari,
			'ke' => $entry->ke,
			'pelaku' => [
				'tipe' => $entry->pelaku_tipe,
				'nik' => $entry->nik,
				'nama' => match ($entry->pelaku_tipe) {
					'hr', 'user' => $names[$entry->nik] ?? $entry->nik,
					'candidate' => $candidate->fullName(),
					default => 'System',
				},
			],
			'catatan' => $entry->catatan,
			'alasan' => $entry->kode_alasan ? ['kode' => $entry->kode_alasan, 'nama' => $reasons[$entry->kode_alasan] ?? null] : null,
			'id_referensi' => $entry->id_referensi,
			// the email this entry sent the candidate: sent | failed | null (none)
			'email_status' => $entry->email_status,
			'email_error' => $entry->email_error,
		])->values()]);
	}
}
