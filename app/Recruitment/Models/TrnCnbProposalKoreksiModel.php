<?php

namespace App\Recruitment\Models;

/**
 * Table trn_cnb_proposal_koreksi in the talent_recruitment database: one correction payroll made to a line of the candidate's C&B
 * form (pindah / ubah / abaikan / nol), applied by Generate (CnbProposalGenerator). Only corrected lines have a row.
 */
class TrnCnbProposalKoreksiModel extends ParentModel
{
	/** nol (UAT 2026-12-02): an "other" line kept on the sheet with proposal 0 instead of being left off; to pay it, move it to a component. */
	public const AKSI = ['pindah', 'ubah', 'abaikan', 'nol'];

	protected $fillable = [
		'kode_candidate', 'kode_field', 'urutan', 'sisi', 'aksi', 'kode_komponen_gaji', 'mode', 'jumlah', 'basis', 'alasan', 'created_by', 'updated_by',
	];

	protected $casts = ['urutan' => 'integer', 'jumlah' => 'float'];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_cnb_proposal_koreksi';
	}

	/** The shape Generate and the screen read. */
	public function present(): array
	{
		return [
			'id' => $this->id, 'kode_field' => $this->kode_field, 'urutan' => $this->urutan, 'sisi' => $this->sisi, 'aksi' => $this->aksi,
			'kode_komponen_gaji' => $this->kode_komponen_gaji, 'mode' => $this->mode, 'jumlah' => $this->jumlah, 'basis' => $this->basis,
			'alasan' => $this->alasan, 'updated_at' => $this->updated_at?->format('Y-m-d H:i:s'), 'updated_by' => $this->updated_by,
		];
	}
}
