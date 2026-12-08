<?php

namespace App\Recruitment\Enums;

/** Values of trn_mcu.hasil. Only a scheduled MCU can be edited or cancelled; a recorded result can be corrected. */
enum McuResult: string
{
	case Scheduled = 'scheduled';
	case Fit = 'fit';
	case FitWithNote = 'fit_with_note';
	case Unfit = 'unfit';
	case Cancelled = 'cancelled';

	/** The clinic's result has been recorded. */
	public function isRecorded(): bool
	{
		return in_array($this, [self::Fit, self::FitWithNote, self::Unfit], true);
	}

	/** What the candidate sees in Portal 2: never the result itself. */
	public function portalStatus(): string
	{
		return match ($this) {
			self::Scheduled, self::Cancelled => $this->value,
			default => 'done',
		};
	}
}
