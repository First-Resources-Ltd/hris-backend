<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Support\OrgChain;
use App\Recruitment\Support\OrgSlots;
use Illuminate\Http\Request;

/** Org-structure slots (hr_master.mst_struktur_organisasi_detail), read-only. */
class StrukturOrganisasiController extends BaseController
{
	/**
	 * GET /struktur-organisasi/dropdown?search=&vacant=1 — open slots (no end date, or not yet passed). A slot has `budget` seats; `terisi` is how many people hold it today
	 * (trn_struktur_organisasi) and `sisa` the seats left. It is vacant when `sisa` > 0; vacant=1 keeps only those,
	 * which is where a PTK starts. terisi = 0 means the slot is empty, 0 < terisi < budget means partly filled.
	 */
	public function dropdown(Request $request)
	{
		$today = now(resolve('app_timezone'))->toDateString();
		$slots = OrgSlots::query()
			->where(fn($q) => $q->whereNull('d.end_date')->orWhere('d.end_date', '>=', $today))
			->when($request->query('search'), fn($q, $search) => OrgSlots::search($q, $search))
			->orderBy('so.nama')
			->orderBy('nama')
			->get();

		$held = array_count_values(array_column(OrgChain::holdersOf($slots->pluck('id')->map(fn($id) => (int) $id)->all()), 'slot'));
		$left = fn($slot) => max(0, (int) $slot->budget - ($held[$slot->id] ?? 0));
		if ($request->boolean('vacant')) $slots = $slots->filter(fn($slot) => $left($slot) > 0)->values();

		return $this->jsonTrue(['data' => $slots->map(fn($slot) => [
			'id' => $slot->id,
			'nama' => $slot->nama,
			'posisi' => $slot->posisi,
			'department' => $slot->department,
			'struktur' => $slot->struktur,
			'budget' => (int) $slot->budget,
			'terisi' => $held[$slot->id] ?? 0,
			'sisa' => $left($slot),
			'vacant' => $left($slot) > 0,
		])]);
	}
}
