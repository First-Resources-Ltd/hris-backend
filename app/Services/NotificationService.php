<?php

namespace App\Services;

use App\Enums\NotificationTargetType;
use App\Enums\NotificationType;
use App\Enums\PushStatus;
use App\Http\Controllers\BaseController;
use App\Models\NotificationModel;
use App\Models\NotificationRecipientModel;
use App\Models\NotificationTargetModel;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * The one way to notify employees: saves the notification to their inbox (notification*) and, for type push, sends it
 * to their phones. Usable from anywhere, e.g. after an approval request is saved:
 *   app(NotificationService::class)->send(
 *       ['type' => 'push', 'title' => 'Pengajuan cuti', 'subtitle' => 'Ada 1 pengajuan menunggu approval', 'redirect_route' => '/approval'],
 *       [['nik' => $superior_nik]],
 *       $user_nik
 *   );
 */
class NotificationService
{
	/** notification.context of a notification not about a transaction (a broadcast) */
	const GENERAL = 'general';

	public function __construct(protected PushNotificationService $push)
	{
	}

	/**
	 * Recipients are resolved now from [targets]: an employee who joins a department later does not get it.
	 * Never throws, so a notification that did not go out does not undo the caller's work: a failure is logged and gives null.
	 * Call it after the caller's own transaction is committed, a push cannot be taken back.
	 *
	 * @param array $content type (in_app / push), title, subtitle, description?, image_url?, redirect_route?, redirect_params?,
	 *                       payload? ['type' => context, 'id' => transaction id]: what it is about, general without it
	 * @param array $targets each one is [NotificationTargetType value => code or codes], e.g.
	 *                       ['department' => 'A', 'lokasi' => 'B', 'negara' => ['A', 'C']]: the types must all match (AND),
	 *                       one of the codes of a type is enough (OR), any target matching is enough (OR), [] is every
	 *                       active employee. Check them first with target_errors().
	 * @param string $created_by nik of the sender
	 * @return array{id: int|null, recipients: int, push: array<string, int>|null}|null id is null when no active employee matches,
	 *                       push counts recipients by PushStatus value (null for in_app)
	 */
	public function send(array $content, array $targets, string $created_by): ?array
	{
		try {
			$groups = $this->target_groups($targets);
			$niks = $this->recipient_niks($groups);
			if (!$niks) return ['id' => null, 'recipients' => 0, 'push' => null];

			$notification = DB::transaction(function () use ($content, $groups, $niks, $created_by) {
				$context = (string)($content['payload']['type'] ?? '');
				$context_id = $content['payload']['id'] ?? null;
				$notification = NotificationModel::create([
					'type' => $content['type'],
					'context' => $context !== '' ? $context : self::GENERAL,
					'context_id' => $context !== '' && $context !== self::GENERAL && $context_id !== null && $context_id !== '' ? (string)$context_id : null,
					'title' => $content['title'],
					'subtitle' => $content['subtitle'],
					'description' => $content['description'] ?? null,
					'image_url' => $content['image_url'] ?? null,
					'redirect_route' => $content['redirect_route'] ?? null,
					'redirect_params' => $content['redirect_params'] ?? null,
					'created_by' => $created_by,
				]);
				$now = Carbon::now();
				$rows = [];
				foreach ($groups as $index => $group) {
					if (!$group) $group = [NotificationTargetType::All->value => [null]];
					foreach ($group as $type => $values) {
						foreach ($values as $value) {
							$rows[] = [
								'id_notification' => $notification->id,
								'target_group' => $index + 1,
								'target_type' => $type,
								'target_value' => $value,
								'created_at' => $now,
							];
						}
					}
				}
				DB::table((new NotificationTargetModel)->getTable())->insert($rows);

				$recipients = (new NotificationRecipientModel)->getTable();
				foreach (array_chunk($niks, 500) as $chunk) {
					DB::table($recipients)->insert(array_map(fn($nik) => [
						'id_notification' => $notification->id,
						'nik' => $nik,
						'created_at' => $now,
						'updated_at' => $now,
					], $chunk));
				}
				return $notification;
			});
		} catch (Throwable $e) {
			Log::error('Notification not saved: ' . $e->getMessage(), ['content' => $content, 'targets' => $targets, 'created_by' => $created_by]);
			return null;
		}

		$push = $notification->type === NotificationType::Push ? $this->push($notification, $niks) : null;
		return ['id' => (int)$notification->id, 'recipients' => count($niks), 'push' => $push];
	}

	/**
	 * Sends [notification] to the phones of [niks] and writes each one's push_status.
	 *
	 * @return array<string, int> count by PushStatus value
	 */
	private function push(NotificationModel $notification, array $niks): array
	{
		$status_by_nik = $this->push->sendToNiks($niks, $notification->title, $notification->subtitle, $notification->image_url, array_filter([
			'notification_id' => $notification->id,
			'context' => $notification->context,
			'context_id' => $notification->context_id,
			'redirect_route' => $notification->redirect_route,
			'redirect_params' => $notification->redirect_params,
		], fn($value) => $value !== null));

		$counts = array_fill_keys(array_map(fn($case) => $case->value, PushStatus::cases()), 0);
		$niks_by_status = [];
		foreach ($status_by_nik as $nik => $status) {
			$niks_by_status[$status->value][] = (string)$nik;
			$counts[$status->value]++;
		}
		foreach ($niks_by_status as $status => $status_niks) {
			foreach (array_chunk($status_niks, 500) as $chunk) {
				NotificationRecipientModel::where('id_notification', $notification->id)->whereIn('nik', $chunk)->update(['push_status' => $status]);
			}
		}
		return $counts;
	}

	/**
	 * What is wrong with [targets] (the request's targets[]), by field: an unknown type, a value that is not a code or a list of
	 * codes, or a code missing from its master table. Empty when they can be sent.
	 *
	 * @return array<string, string[]>
	 */
	public function target_errors(array $targets): array
	{
		$errors = [];
		$codes = []; // type => [code => [fields]]
		foreach (array_values($targets) as $index => $target) {
			if (!is_array($target)) {
				$errors["targets.$index"][] = __('domain.targets_value_must_be_an_object_ed33ed', ['arg1' => ($index)]);
				continue;
			}
			foreach ($target as $key => $value) {
				$field = "targets.$index.$key";
				$type = NotificationTargetType::tryFrom((string)$key);
				if (!$type || $type === NotificationTargetType::All) {
					$errors[$field][] = __('domain.unknown_target_type_value_8e30d6', ['arg1' => ($key)]);
					continue;
				}
				$values = is_array($value) ? $value : [$value];
				if (!$values || count($values) > 500 || array_filter($values, fn($code) => !is_string($code) || $code === '')) {
					$errors[$field][] = __('domain.value_must_be_a_code_or_a_list_of_1_to_500_codes_3fdf1c', ['arg1' => ($field)]);
					continue;
				}
				foreach ($values as $code) $codes[$type->value][$code][] = $field;
			}
		}

		$hr_mst = resolve('db_prefix') . resolve('db_hr_master');
		foreach ($codes as $type => $fields_by_code) {
			[$table, $column] = NotificationTargetType::from($type)->master();
			$found = DB::table($hr_mst . $table)->whereIn($column, array_map('strval', array_keys($fields_by_code)))->pluck($column)->all();
			foreach (array_diff(array_map('strval', array_keys($fields_by_code)), array_map('strval', $found)) as $code) {
				foreach (array_unique($fields_by_code[$code]) as $field) $errors[$field][] = __('domain.value_value_not_found_4be046', ['arg1' => ($type), 'arg2' => ($code)]);
			}
		}
		return $errors;
	}

	/**
	 * [targets] as groups of [type => unique codes], [] for every active employee.
	 *
	 * @throws InvalidArgumentException for an unknown type
	 */
	private function target_groups(array $targets): array
	{
		return array_map(function ($target) {
			$group = [];
			foreach ((array)$target as $key => $value) {
				$type = NotificationTargetType::tryFrom((string)$key);
				if (!$type || $type === NotificationTargetType::All) throw new InvalidArgumentException("Unknown target type $key");
				$values = array_values(array_unique(array_filter(array_map('strval', (array)$value), fn($code) => $code !== '')));
				if ($values) $group[$type->value] = $values;
			}
			return $group;
		}, array_values($targets));
	}

	/**
	 * Active employees (not resigned) in any of [groups]: all the types of a group must match, one of the codes of a type is
	 * enough. The groups come from the employee's current data, see NotificationTargetType::column() for the aliases below.
	 *
	 * @param array $groups from target_groups()
	 * @return string[]
	 */
	private function recipient_niks(array $groups): array
	{
		if (!$groups) return [];

		$any = [];
		$bindings = [];
		foreach ($groups as $group) {
			$all = [];
			foreach ($group as $type => $codes) {
				$type = NotificationTargetType::from($type);
				if ($type === NotificationTargetType::Superior) {
					$base = new BaseController();
					$codes = array_values(array_unique(array_merge(...array_map(fn($nik) => $base->subordinate_niks($nik), $codes))));
					if (!$codes) {
						$all[] = '1 = 0';
						continue;
					}
				}
				$all[] = ($type->column() ?? 'bio.nik') . ' IN (' . implode(', ', array_fill(0, count($codes), '?')) . ')';
				array_push($bindings, ...$codes);
			}
			$any[] = $all ? '(' . implode(' AND ', $all) . ')' : '1 = 1';
		}

		$hr_mst = resolve('db_prefix') . resolve('db_hr_master');
		$hr_trn = resolve('db_prefix') . resolve('db_hr_transaksi');
		// id of the employee's current row of a trn_riwayat_* table
		$current = fn($table) => "(SELECT x.id FROM {$hr_trn}$table x
			WHERE x.nik = bio.nik AND (x.tanggal_akhir IS NULL OR x.tanggal_akhir = '0000-00-00' OR x.tanggal_akhir >= NOW())
			ORDER BY x.tanggal_awal DESC, x.id DESC LIMIT 1)";

		$rows = DB::select("SELECT DISTINCT bio.nik
			FROM {$hr_mst}mst_biodata bio
			LEFT JOIN {$hr_trn}trn_riwayat_posisi rp ON rp.id = {$current('trn_riwayat_posisi')}
			LEFT JOIN {$hr_trn}trn_posisi tp ON tp.id = rp.id_posisi
			LEFT JOIN {$hr_trn}trn_department td ON td.id = tp.id_trn_department
			LEFT JOIN {$hr_mst}mst_lokasi lok ON lok.kode = td.kode_lokasi
			LEFT JOIN {$hr_mst}mst_kota kota ON kota.kode = lok.kode_kota
			LEFT JOIN {$hr_mst}mst_provinsi prov ON prov.kode = kota.kode_provinsi
			LEFT JOIN {$hr_trn}trn_riwayat_detail_perusahaan rdp ON rdp.id = {$current('trn_riwayat_detail_perusahaan')}
			LEFT JOIN {$hr_trn}trn_detail_perusahaan dp ON dp.id = rdp.id_detail_perusahaan
			LEFT JOIN {$hr_mst}mst_perusahaan per ON per.kode = dp.kode_perusahaan
			LEFT JOIN {$hr_trn}trn_riwayat_tingkat_jabatan rtj ON rtj.id = {$current('trn_riwayat_tingkat_jabatan')}
			LEFT JOIN {$hr_mst}mst_tingkat_jabatan tj ON tj.kode = rtj.kode_tingkat_jabatan
			LEFT JOIN {$hr_trn}trn_riwayat_tipe_karyawan rtk ON rtk.id = {$current('trn_riwayat_tipe_karyawan')}
			WHERE (bio.tanggal_resign IS NULL OR bio.tanggal_resign = '0000-00-00' OR bio.tanggal_resign >= CURDATE())
			AND (" . implode(' OR ', $any) . ")", $bindings);

		return array_map(fn($row) => (string)$row->nik, $rows);
	}
}
