<?php

namespace App\Services;

/**
 * The name of a city with its two-letter country code behind it, for the Dinas city pickers ("Jakarta (ID)", "Los Angeles (US)").
 * The imported cities already carry the code in mst_kota.nama ("Seoul (KR)"); the curated ones do not, so the code is added here,
 * in the response only. mst_kota is not changed.
 */
class CityCountryLabel
{
    /**
     * @param string $nama mst_kota.nama
     * @param string $kode mst_kota.kode
     * @param ?string $kode_negara mst_provinsi.kode_negara of the city's province, null when the province is unknown
     * @param bool $domestic true for a Domestic trip: the name is returned without a trailing country code
     */
    public function label(string $nama, string $kode, ?string $kode_negara, bool $domestic = false): string
    {
        if ($domestic) {
            return preg_replace('/\s*\([A-Z]{2}\)$/', '', $nama) ?? $nama;
        }

        // Already ends with a country code, such as "Seoul (KR)".
        if (preg_match('/\([A-Z]{2}\)$/', $nama) === 1) {
            return $nama;
        }

        /** @var array<string, string> $override */
        $override = (array) config('dinas.kota_country_override');
        /** @var array<string, string> $by_negara */
        $by_negara = (array) config('dinas.negara_iso2');

        $iso = $override[$kode] ?? ($kode_negara === null ? null : ($by_negara[$kode_negara] ?? null));

        return $iso === null ? $nama : $nama . ' (' . $iso . ')';
    }
}
