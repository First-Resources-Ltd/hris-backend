<?php

namespace App\Recruitment\Models;

use App\Recruitment\Enums\DocumentStatus;
use App\Recruitment\Support\CandidateFiles;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Table trn_document_administration_item in the talent_recruitment database: one document of a request; an optional
 * one (wajib false) never holds the step back.
 * The file path stays hidden: the file is served only through the download endpoints.
 */
class TrnDocumentAdministrationItemModel extends ParentModel
{
	protected $fillable = [
		'id_document_administration', 'kode_dokumen', 'wajib', 'status', 'file_url', 'nama_file', 'data', 'uploaded_at', 'uploaded_by',
		'alasan_ditolak', 'reviewed_at', 'reviewed_by', 'created_by', 'updated_by',
	];

	protected $hidden = ['file_url'];

	protected $appends = ['has_file'];

	protected $casts = [
		'wajib' => 'boolean',
		'data' => 'array',
		'status' => DocumentStatus::class,
		'uploaded_at' => 'datetime:Y-m-d H:i:s',
		'reviewed_at' => 'datetime:Y-m-d H:i:s',
	];

	/** Disk the documents live on (storage/document_administration). */
	public const DISK = 'document_administration';

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_document_administration_item';
	}

	/** Store an upload in candidate_process/dokumen (CandidateFiles), named after the candidate; returns the path. */
	public static function storeFile(UploadedFile $file, string $kodeCandidate): string
	{
		return CandidateFiles::store($file, CandidateFiles::DOKUMEN, $kodeCandidate);
	}

	/**
	 * Store a new upload and run $save with its columns (file_url, nama_file, uploaded_at) inside a transaction.
	 * The new file is deleted when the write fails, the old one once it succeeded.
	 */
	public function replaceFile(UploadedFile $upload, callable $save): void
	{
		$oldFile = $this->file_url;
		$path = self::storeFile($upload, (string) $this->documentAdministration?->kode_candidate);

		try {
			DB::transaction(fn() => $save([
				'file_url' => $path,
				'nama_file' => $upload->getClientOriginalName(),
				'uploaded_at' => now(resolve('app_timezone')),
			]));
		} catch (\Throwable $e) {
			CandidateFiles::delete($path, self::DISK);
			throw $e;
		}
		if ($oldFile) CandidateFiles::delete($oldFile, self::DISK);
	}

	public function getHasFileAttribute(): bool
	{
		return filled($this->file_url);
	}

	/** Whether $uploadedAt (sent back by HR) is the upload HR looked at; false once a newer file arrived. */
	public function isSameUpload(string $uploadedAt): bool
	{
		return $this->uploaded_at?->format('Y-m-d H:i:s') === $uploadedAt;
	}

	public function administration(): BelongsTo
	{
		return $this->belongsTo(TrnDocumentAdministrationModel::class, 'id_document_administration', 'id');
	}

	public function dokumen(): BelongsTo
	{
		return $this->belongsTo(MstDokumenModel::class, 'kode_dokumen', 'kode');
	}
}
