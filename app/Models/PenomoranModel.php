<?php

namespace App\Models;

use Carbon\Carbon;

//# Numbering policy and counter of a document table (mst_penomoran), see docs/sql/2026-11-12-mst-penomoran.sql.
//# One row = one counter: tabel + tahun + bulan (NULL = whole year) + inisial (NULL = all companies). nomor is the last number used
class PenomoranModel extends ParentModel
{
    //# Policy used when a table has no row yet, and the column length its numbers must fit in
    public const DEFAULT_POLICY = [
        'trn_pelanggaran' => '{YYYY}/{MM}/VIO/{INISIAL}/XXXXX',
    ];

    public const MAX_LENGTH = [
        'trn_pelanggaran' => 30,
    ];

    //# Longest mst_perusahaan.inisial (varchar(5)), used to check that a policy fits the column for every company
    private const INISIAL_MAX_LENGTH = 5;

    private const PLACEHOLDERS = ['{YYYY}', '{YY}', '{MM}', '{DD}', '{INISIAL}'];

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_mst.'mst_penomoran';
    }

    //# The number for a policy, e.g. ("{YYYY}/{MM}/VIO/{INISIAL}/XXXXX", 2026-11-12, "ANJAS", 3) -> "2026/11/VIO/ANJAS/00003".
    //# The X run is replaced first, so an initial that contains X is not taken for the sequence
    public static function render(string $policy, Carbon $tanggal, ?string $inisial, int $nomor): string
    {
        $text = (string) preg_replace_callback('/X+/', fn (array $m): string => '{SEQ:'.strlen($m[0]).'}', $policy, 1);

        $text = strtr($text, [
            '{YYYY}' => $tanggal->format('Y'),
            '{YY}' => $tanggal->format('y'),
            '{MM}' => $tanggal->format('m'),
            '{DD}' => $tanggal->format('d'),
            '{INISIAL}' => (string) $inisial,
        ]);

        return (string) preg_replace_callback('/\{SEQ:(\d+)\}/', fn (array $m): string => str_pad((string) $nomor, (int) $m[1], '0', STR_PAD_LEFT), $text);
    }

    //# Checks a policy for one counter row (its tabel, bulan and inisial). Result: the error messages, empty when the policy can be used.
    //# The rules keep every number unique: the year is always in the number, the month when the counter is monthly, and the
    //# initial exactly when the counter is per company
    public static function policy_errors(string $policy, string $tabel, ?int $bulan, ?string $inisial, int $nomor = 0): array
    {
        $error = [];

        if (trim($policy) === '') {
            return ['Policy is required!'];
        }

        if (mb_strlen($policy) > 100) {
            $error[] = 'Policy must not be more than 100 characters';
        }

        preg_match_all('/\{[^}]*\}/', $policy, $tokens);
        $unknown = array_diff(array_unique($tokens[0]), self::PLACEHOLDERS);
        if (count($unknown) > 0) {
            $error[] = 'Unknown placeholder '.implode(', ', $unknown).'. Use '.implode(' ', self::PLACEHOLDERS).' and one run of X for the number';
        }

        $runs = preg_match_all('/X+/', $policy);
        if ($runs !== 1) {
            $error[] = 'Policy must have exactly one run of X for the number (e.g. XXXXX), and no other X';
        }

        if (! str_contains($policy, '{YYYY}') && ! str_contains($policy, '{YY}')) {
            $error[] = 'Policy must contain the year ({YYYY} or {YY}), the counter restarts every year';
        }

        if ($bulan !== null && ! str_contains($policy, '{MM}')) {
            $error[] = 'Policy must contain the month ({MM}), this counter restarts every month';
        }

        if ($inisial !== null && ! str_contains($policy, '{INISIAL}')) {
            $error[] = 'Policy must contain {INISIAL}, this counter is per company';
        }
        if ($inisial === null && str_contains($policy, '{INISIAL}')) {
            $error[] = 'Policy must not contain {INISIAL}, this counter is shared by all companies';
        }

        if (count($error) === 0 && isset(self::MAX_LENGTH[$tabel])) {
            preg_match('/X+/', $policy, $run);
            $longest = self::render($policy, Carbon::create(2000, 12, 31), str_repeat('W', self::INISIAL_MAX_LENGTH), max($nomor, (int) str_repeat('9', strlen($run[0]))));
            if (mb_strlen($longest) > self::MAX_LENGTH[$tabel]) {
                $error[] = 'A number of this policy can be '.mb_strlen($longest).' characters (e.g. '.$longest.'), '.$tabel.' allows '.self::MAX_LENGTH[$tabel];
            }
        }

        return $error;
    }
}
