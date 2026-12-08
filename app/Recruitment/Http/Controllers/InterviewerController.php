<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Support\OrgChain;
use App\Recruitment\Support\OrgSlots;
use App\Recruitment\Support\TalentRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Suggested interviewers for a PTK: the people above the requester in the org structure. Read-only. */
class InterviewerController extends BaseController
{
	/**
	 * GET /interviewer/dropdown?kode_talent_request=&level= — the current holders of the slots 1..level above the
	 * requester's own slot (the requester is trn_talent_request.created_by), level default 2. The row at the requested
	 * level is marked suggested. No slot or a broken chain gives an empty list, not an error.
	 */
	public function dropdown(Request $request)
	{
		$kode = (string) $request->query('kode_talent_request');
		if ($kode === '') return $this->jsonFalse('kode_talent_request is required.');

		$level = $request->query('level', 2);
		if (filter_var($level, FILTER_VALIDATE_INT) === false || $level < 1 || $level > OrgChain::MAX_LEVEL) {
			return $this->jsonFalse('level must be a whole number from 1 to ' . OrgChain::MAX_LEVEL . '.');
		}
		$level = (int) $level;

		$requester = DB::table(TalentRequest::table())->where('kode', $kode)->value('created_by');
		if ($requester === null) return $this->jsonFalse('Talent request not found.', 404);

		// slot id => the lowest level it is reached at, over every slot the requester holds
		$parentOf = OrgChain::parentMap();
		$levelOf = [];
		foreach (OrgChain::slotsOf($requester) as $slot) {
			foreach (OrgChain::climb($parentOf, $slot, $level) as $at => $slotId) {
				$levelOf[$slotId] = min($at, $levelOf[$slotId] ?? $at);
			}
		}

		// a person reached through several slots appears once, at the lowest level, suggested if any path hit $level
		$people = [];
		foreach (OrgChain::holdersOf(array_keys($levelOf)) as $holder) {
			$nik = $holder['nik'];
			if ($nik === $requester) continue;

			$at = $levelOf[$holder['slot']];
			$people[$nik] ??= ['level' => $at, 'slot' => $holder['slot'], 'suggested' => false];
			if ($at < $people[$nik]['level']) $people[$nik] = [...$people[$nik], 'level' => $at, 'slot' => $holder['slot']];
			$people[$nik]['suggested'] = $people[$nik]['suggested'] || $at === $level;
		}

		$bio = DB::table(resolve('db_prefix') . resolve('db_hr_master') . 'mst_biodata')
			->whereIn('nik', array_keys($people))->get(['nik', 'nama', 'tanggal_resign'])->keyBy('nik');
		$slots = OrgSlots::find(array_column($people, 'slot'));
		$today = now(resolve('app_timezone'))->toDateString();

		$rows = [];
		foreach ($people as $nik => $person) {
			$resign = $bio[$nik]->tanggal_resign ?? null;
			if ($resign !== null && $resign <= $today) continue;

			$rows[] = ['level' => $person['level'], 'nik' => (string) $nik, 'nama' => $bio[$nik]->nama ?? null,
				'jabatan' => $slots[$person['slot']]->nama ?? null, 'suggested' => $person['suggested']];
		}
		usort($rows, fn($a, $b) => $a['level'] <=> $b['level'] ?: strcasecmp((string) $a['nama'], (string) $b['nama']));

		return $this->jsonTrue(['data' => $rows]);
	}
}
