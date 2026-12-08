<?php

namespace App\Services;

use App\Models\BiodataModel;
use App\Models\TrnTalentRequestModel;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Push notifications and emails about a PTK (talent request), sent after the change is saved. The payload carries the PTK kode
 * (type ptk) so tapping one opens the PTK detail. Never throws, like NotificationService::send(). Call it before jsonTrue(), which exits.
 */
class TalentRequestNotificationService
{
	const CONTEXT = 'ptk';

	public function __construct(protected NotificationService $notifications)
	{
	}

	/** Created: every approver is asked to approve. */
	public function created(TrnTalentRequestModel $ptk, string $actor_nik): void
	{
		$requester = $this->name($actor_nik) ?? 'Someone';
		$position = $ptk->loadMissing('struktur_organisasi_detail.trn_posisi.posisi')->posisi?->nama ?? 'a position';
		$this->send($ptk, $actor_nik, $ptk->approvers->pluck('nik')->all(), 'New PTK',
			"$requester requested $position × $ptk->jumlah_kebutuhan ($ptk->kode). Your approval is needed.");
	}

	/** One approver approved, but the PTK is still pending: tells the requester. */
	public function approved(TrnTalentRequestModel $ptk, string $actor_nik): void
	{
		$this->send($ptk, $actor_nik, [$ptk->created_by], 'PTK Approved',
			($this->name($actor_nik) ?? 'An approver') . " approved $ptk->kode ({$ptk->approvalCount()} of " . $ptk->requiredApprovals() . ').');
	}

	/** The last approval came in: tells the requester and the approvers. */
	public function fullyApproved(TrnTalentRequestModel $ptk, string $actor_nik): void
	{
		$this->send($ptk, $actor_nik, [$ptk->created_by, ...$ptk->approvers->pluck('nik')->all()], 'PTK Approved', "$ptk->kode is approved.");
	}

	/** Canceled by an approver: tells the requester and the other approvers. */
	public function canceled(TrnTalentRequestModel $ptk, string $actor_nik): void
	{
		$this->send($ptk, $actor_nik, [$ptk->created_by, ...$ptk->approvers->pluck('nik')->all()], 'PTK Canceled',
			"$ptk->kode was cancelled by " . ($this->name($actor_nik) ?? 'an approver') . '.');
	}

	private function name(string $nik): ?string
	{
		return BiodataModel::where('nik', $nik)->value('nama');
	}

	/** Pushes and emails [niks] without the actor, nothing when no one is left. */
	private function send(TrnTalentRequestModel $ptk, string $actor_nik, array $niks, string $title, string $subtitle): void
	{
		try {
			$niks = array_values(array_unique(array_filter(array_map(fn($nik) => trim((string)$nik), $niks), fn($nik) => $nik !== '' && $nik !== $actor_nik)));
			if (!$niks) return;
		} catch (Throwable $e) {
			Log::error("PTK notification not sent: {$e->getMessage()}", ['kode' => $ptk->kode]);
			return;
		}

		try {
			$this->notifications->send([
				'type' => 'push',
				'title' => mb_substr($title, 0, 100),
				'subtitle' => mb_substr($subtitle, 0, 255),
				'payload' => ['type' => self::CONTEXT, 'id' => $ptk->kode],
			], [['nik' => $niks]], $actor_nik);
		} catch (Throwable $e) {
			Log::error("PTK notification not sent: {$e->getMessage()}", ['kode' => $ptk->kode]);
		}

		$this->email($ptk, $niks, $title, $subtitle);
	}

	/** Emails [niks] (mst_biodata.email_kantor, else email_pribadi; no address = skipped). One failing address never blocks the others. */
	private function email(TrnTalentRequestModel $ptk, array $niks, string $title, string $text): void
	{
		(new StaffEmailService())->send($niks, $title, $text, ['PTK' => $ptk->kode], ['kode' => $ptk->kode]);
	}
}
