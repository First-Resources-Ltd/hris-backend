<?php

namespace App\Http\Controllers\WebHris;

use App\Http\Controllers\BaseController;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Shared helpers of the new web-hris Recruitment / Development screens (routes/web-hris/recruit_dev_sys.php).
 * Tables live in the talent_recruitment, talent_development, hr_master and hr_transaksi databases; they are
 * addressed with the full database prefix, like TalentRequestRuleController does.
 */
abstract class RecruitDevSysBaseController extends BaseController
{
    /** "u1043214_talent_recruitment_ai.mst_lab" for 'rec', 'dev', 'mst', 'trn' + table. */
    protected function t(string $db, string $table): string
    {
        $names = [
            'rec' => 'db_talent_recruitment',
            'dev' => 'db_talent_development',
            'mst' => 'db_hr_master',
            'trn' => 'db_hr_transaksi',
        ];

        return resolve('db_prefix') . resolve($names[$db]) . $table;
    }

    protected function q(string $db, string $table, ?string $alias = null): Builder
    {
        return DB::table($this->t($db, $table) . ($alias !== null ? " as $alias" : ''));
    }

    protected function actor(mixed $request): string
    {
        $nik = (string) $request->attributes->get('nik', '');
        if ($nik === '') {
            throw new HttpException(401, 'Authentication is required');
        }

        return $nik;
    }

    protected function now(): string
    {
        return Carbon::now()->format('Y-m-d H:i:s');
    }

    /** Runs $work in a transaction and answers {success:true, ...payload}, or {success:false, message} on a refused request. */
    protected function respond(callable $work): void
    {
        try {
            DB::beginTransaction();
            /** @var array<string, mixed> $payload */
            $payload = $work();
            DB::commit();
        } catch (ValidationException $e) {
            DB::rollBack();
            $this->jsonFalse(['message' => $e->getMessage(), 'errors' => $e->errors()], 422);

            return;
        } catch (HttpExceptionInterface $e) {
            DB::rollBack();
            $this->jsonFalse($e->getMessage(), $e->getStatusCode());

            return;
        } catch (Throwable $e) {
            DB::rollBack();
            $this->jsonFalse('Failed: ' . $e->getMessage(), 500);

            return;
        }
        $this->jsonTrue($payload);
    }

    /** Request value as a trimmed string, '' when missing. */
    protected function str(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    protected function required(array $input, string $key, string $label): string
    {
        $value = $this->str($input[$key] ?? null);
        if ($value === '') {
            throw ValidationException::withMessages([$key => "$label is required"]);
        }

        return $value;
    }

    protected function date(mixed $value, string $label): ?string
    {
        $value = $this->str($value);
        if ($value === '') {
            return null;
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) || !strtotime($value)) {
            throw ValidationException::withMessages([$label => "$label must use format Y-m-d"]);
        }

        return $value;
    }

    /**
     * Next running code: prefix + the highest numeric tail of the existing codes + 1, padded to $digits.
     * $stamp adds Ymd-like text between prefix and number (e.g. '202611' for CAND202611xxxx); the number keeps running
     * over all codes with the prefix, as the codes in the recruitment tables do.
     */
    protected function nextCode(string $db, string $table, string $column, string $prefix, int $digits, string $stamp = ''): string
    {
        $codes = $this->q($db, $table)->where($column, 'like', $prefix . '%')->lockForUpdate()->pluck($column);
        $max = 0;
        foreach ($codes as $code) {
            $tail = substr((string) $code, -$digits);
            if (ctype_digit($tail)) {
                $max = max($max, (int) $tail);
            }
        }

        return $prefix . $stamp . str_pad((string) ($max + 1), $digits, '0', STR_PAD_LEFT);
    }
}
