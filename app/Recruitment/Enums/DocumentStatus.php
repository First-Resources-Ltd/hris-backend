<?php

namespace App\Recruitment\Enums;

/** Values of trn_document_administration_item.status: one requested document. */
enum DocumentStatus: string
{
	case Requested = 'requested';
	case Uploaded = 'uploaded';
	case Approved = 'approved';
	case Rejected = 'rejected';

	/** A file can be uploaded (or replaced): anything but an approved document, which must be rejected first. */
	public function acceptsUpload(): bool
	{
		return $this !== self::Approved;
	}
}
