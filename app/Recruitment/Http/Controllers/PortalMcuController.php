<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Enums\McuResult;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnMcuModel;
use App\Recruitment\Support\McuLetter;
use Illuminate\Support\Arr;

/**
 * Portal 2 (/portal/mcus): the candidate sees when and where their MCUs are, and the MCU letter once HR issued it. The
 * result, notes and report are never shown; status is only scheduled, cancelled or done.
 */
class PortalMcuController extends BaseController
{
	/** GET /portal/mcus — newest first; has_letter when HR issued the letter and the MCU is not cancelled. */
	public function index(TrnCandidateModel $candidate)
	{
		$mcus = $candidate->mcus()->orderByDesc('id')->get()
			->map(fn($mcu) => [
				...Arr::only($mcu->toArray(), ['id', 'tanggal', 'lab', 'alamat']),
				'status' => $mcu->hasil->portalStatus(),
				'has_letter' => $this->letterVisible($mcu),
			]);

		return $this->jsonTrue(['data' => $mcus]);
	}

	/**
	 * GET /portal/mcus/{id}/letter — the MCU cover letter as a PDF, the same HR generates (dated today); 404 before HR made
	 * the first letter, for a cancelled MCU, or while the data it needs is incomplete.
	 */
	public function letter(TrnCandidateModel $candidate, int $id)
	{
		$mcu = $candidate->mcus()->find($id);
		if (!$mcu || !$this->letterVisible($mcu) || McuLetter::missing($mcu)) return $this->jsonFalse('Letter not found.', 404);

		return McuLetter::response($mcu);
	}

	private function letterVisible(TrnMcuModel $mcu): bool
	{
		return $mcu->candidate->nomor_mcu !== null && $mcu->hasil !== McuResult::Cancelled;
	}
}
