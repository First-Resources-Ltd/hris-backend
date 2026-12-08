<?php

namespace App\Http\Controllers;

use App\Models\Roles00EmployeeModel;
use App\Models\SopModel;
use App\Services\AccessKeyService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class SopController extends BaseController
{
	/** The SOP write actions and the access key each one needs (see config/access_routes.php). */
	private const ACTION_KEYS = [
		"create" => "ess_mobile.sop.sop.create",
		"edit" => "ess_mobile.sop.sop.edit",
		"delete" => "ess_mobile.sop.sop.delete",
	];

	/** GET /sop_hr and GET /sop — the active SOPs as {nama_sop, file, kode}, plus sop_actions: the write actions the caller may use. */
	public function list_sop(Request $request)
	{
		$sop = SopModel::where('aktif', 1)->orderBy('kode')->get()->map(fn($item) => [
			"nama_sop" => $item->nama,
			"file" => $item->file_url,
			"kode" => (string)$item->kode,
		])->values();

		return $this->jsonTrue(["data" => $sop, "sop_actions" => $this->sop_actions($request)]);
	}

	/**
	 * The SOP actions the caller holds a key for, in the order create, edit, delete. Empty when the caller is unknown or the
	 * access service gives no answer: reading SOP must never fail because of it, and the write endpoints check the keys themselves.
	 *
	 * @return list<string>
	 */
	private function sop_actions(Request $request): array
	{
		$nik = (string)$request->attributes->get('nik');
		if ($nik === '') return [];

		$keys = app(AccessKeyService::class)->keys($nik, (string)$request->bearerToken());
		if ($keys === null) return [];

		return array_values(array_keys(array_filter(self::ACTION_KEYS, fn(string $key): bool => in_array($key, $keys, true))));
	}

	/** GET /sop_manage — every SOP, active or deleted, as {kode, nama, file_url, aktif}. Needs the edit key (access map). */
	public function list_sop_manage(): void
	{
		$sop = SopModel::orderBy('kode')->get()->map(fn($item) => $this->sop_row($item))->values();

		$this->jsonTrue(["data" => $sop]);
	}

	/** GET /sop/{kode} — one active SOP. */
	public function get_sop(string $kode)
	{
		$sop = SopModel::where('aktif', 1)->find($kode);
		if (!$sop) return $this->jsonFalse(__('domain.sop_not_found_0e7c18'), 404);

		return $this->jsonTrue(["data" => $this->sop_row($sop)]);
	}

	/** POST /sop {kode, nama, file_url} — needs the key ess_mobile.sop.sop.create (access map). */
	public function create_sop(Request $request)
	{
		$token = $request->bearerToken();
		$nik = $this->getNik($token);

		if ($nik === null) return $this->jsonFalse(__('domain.you_are_not_allowed_to_manage_sop_d077fc'), 403);

		$validator = Validator::make($request->all(), [
			"kode" => ["required", "string", "max:10", "regex:/^[A-Za-z0-9_-]+$/"],
			"nama" => "required|string|max:255",
			"file_url" => "required|url:http,https|max:500",
		]);
		if ($validator->fails()) {
			return $this->jsonFalse(["message" => __('domain.create_sop_validation_failed_6e7090'), "data" => $validator->errors()->getMessages()]);
		}
		if (SopModel::whereKey($request->kode)->exists()) {
			return $this->jsonFalse(__('domain.sop_code_already_exists_b75a7d'), 409);
		}

		$sop = SopModel::create([
			"kode" => $request->kode,
			"nama" => $request->nama,
			"file_url" => $request->file_url,
			"aktif" => 1,
			"created_by" => $nik,
			"created_at" => Carbon::now(),
			"updated_by" => $nik,
			"updated_at" => Carbon::now()
		]);

		return $this->jsonTrue(["data" => $this->sop_row($sop->refresh()), "message" => __('domain.sop_created_successfully_77ee31')]);
	}

	/** PUT /sop/{kode} {nama?, file_url?, aktif?} — needs the key ess_mobile.sop.sop.edit. aktif = 1 brings a deleted SOP back. */
	public function update_sop(Request $request, string $kode)
	{
		$token = $request->bearerToken();
		$nik = $this->getNik($token);

		if ($nik === null) return $this->jsonFalse(__('domain.you_are_not_allowed_to_manage_sop_d077fc'), 403);

		$validator = Validator::make($request->all(), [
			"nama" => "sometimes|required|string|max:255",
			"file_url" => "sometimes|required|url:http,https|max:500",
			"aktif" => "sometimes|required|in:0,1",
		]);
		if ($validator->fails()) {
			return $this->jsonFalse(["message" => __('domain.update_sop_validation_failed_04d468'), "data" => $validator->errors()->getMessages()]);
		}

		$sop = SopModel::find($kode);
		if (!$sop) return $this->jsonFalse(__('domain.sop_not_found_0e7c18'), 404);

		$sop->fill($request->only(['nama', 'file_url', 'aktif']));
		$sop->updated_by = $nik;
		$sop->updated_at = Carbon::now();
		$sop->save();

		return $this->jsonTrue(["data" => $this->sop_row($sop->refresh()), "message" => __('domain.sop_updated_successfully_a3d5ff')]);
	}

	/** DELETE /sop/{kode} — needs the key ess_mobile.sop.sop.delete. Sets aktif to 0, the row stays. */
	public function delete_sop(Request $request, string $kode)
	{
		$token = $request->bearerToken();
		$nik = $this->getNik($token);

		if ($nik === null) return $this->jsonFalse(__('domain.you_are_not_allowed_to_manage_sop_d077fc'), 403);

		$sop = SopModel::find($kode);
		if (!$sop) return $this->jsonFalse(__('domain.sop_not_found_0e7c18'), 404);

		if ($sop->aktif !== 0) {
			$sop->aktif = 0;
			$sop->updated_by = $nik;
			$sop->updated_at = Carbon::now();
			$sop->save();
		}

		return $this->jsonTrue(__('domain.sop_deleted_successfully_264373'));
	}

	private function sop_row(SopModel $sop): array
	{
		return [
			"kode" => (string)$sop->kode,
			"nama" => (string)$sop->nama,
			"file_url" => (string)$sop->file_url,
			"aktif" => (int)$sop->aktif,
		];
	}
}
