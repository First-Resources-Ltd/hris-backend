<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Http\Requests\SuratPerusahaanRequest;
use App\Recruitment\Models\MstSuratPerusahaanModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Company details for letters (mst_surat_perusahaan), filled in by HR: address, contact number, header and recruitment
 * manager. The list is every active company (mst_perusahaan) with its entry, empty where HR has not filled one in.
 */
class SuratPerusahaanController extends BaseController
{
	/** Active companies joined to their entry (alias p company, s entry). */
	private function companies()
	{
		return DB::table(resolve('db_prefix') . resolve('db_hr_master') . 'mst_perusahaan as p')
			->leftJoin((new MstSuratPerusahaanModel)->getTable() . ' as s', 's.kode_perusahaan', '=', 'p.kode')
			->where('p.aktif', 1)
			->select(['p.kode as kode_perusahaan', 'p.nama', 'p.inisial', 's.alamat', 's.no_kontak', 's.nama_recruitment_manager', 's.kop', 's.kode_perusahaan as entry']);
	}

	private function row(object $row): array
	{
		return [
			'kode_perusahaan' => $row->kode_perusahaan,
			'nama' => $row->nama,
			'inisial' => $row->inisial,
			'alamat' => $row->alamat,
			'no_kontak' => $row->no_kontak,
			'nama_recruitment_manager' => $row->nama_recruitment_manager,
			'kop' => $row->kop,
			'terisi' => $row->entry !== null,
		];
	}

	/** GET /surat-perusahaan?search=&per_page= — every active company, by name; search matches code, name or initials. */
	public function index(Request $request)
	{
		$page = $this->companies()
			->when($request->query('search'), fn($q, $search) => $q->where(fn($q) => $q
				->where('p.kode', 'like', "%$search%")
				->orWhere('p.nama', 'like', "%$search%")
				->orWhere('p.inisial', 'like', "%$search%")))
			->orderBy('p.nama')
			->paginate($this->perPage($request));

		return $this->jsonTrue([
			'data' => $page->getCollection()->map(fn($row) => $this->row($row))->values(),
			'meta' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
		]);
	}

	/** GET /surat-perusahaan/{kode} — 404 when the company is unknown or inactive. */
	public function show(string $kode)
	{
		$row = $this->companies()->where('p.kode', $kode)->first();
		if (!$row) return $this->jsonFalse('Company not found.', 404);

		return $this->jsonTrue(['data' => $this->row($row)]);
	}

	/** PUT|PATCH /surat-perusahaan/{kode} — creates the entry or updates it; the fields not sent stay as they are. */
	public function upsert(SuratPerusahaanRequest $request, string $kode)
	{
		if (!$this->companies()->where('p.kode', $kode)->exists()) return $this->jsonFalse('Company not found.', 404);

		$nik = $this->nik($request);
		DB::transaction(function () use ($request, $kode, $nik) {
			$entry = MstSuratPerusahaanModel::find($kode) ?? new MstSuratPerusahaanModel(['kode_perusahaan' => $kode, 'created_by' => $nik]);
			$entry->fill([...$request->validated(), 'updated_by' => $nik])->save();
		});

		return $this->jsonTrue(['data' => $this->row($this->companies()->where('p.kode', $kode)->first()), 'message' => 'Company letter details saved successfully.']);
	}

	/** DELETE /surat-perusahaan/{kode} — removes the entry (the company stays); 404 when there is none. */
	public function destroy(string $kode)
	{
		$entry = MstSuratPerusahaanModel::find($kode);
		if (!$entry) return $this->jsonFalse('This company has no letter details.', 404);

		$entry->delete();

		return $this->jsonTrue('Company letter details removed successfully.');
	}
}
