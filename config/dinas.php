<?php

return [
    'include_superiors' => true,
    'access_prefix' => 'hris_web.ess',

    // mst_kota rows that are a whole province or a whole country, not a city. Hidden from the city pickers when the caller sends city_only=1
    // (GET kota). The rows stay in the table: offices, schools, UMR and old trips still point at them.
    // The last line holds the country rows (Brunei Darussalam, Malaysia, Myanmar, Saudi Arabia, Switzerland, Timor Leste, Canada);
    // Singapore (SIN) is a city-state with its own airport, so it stays.
    // Keep in sync with api-employee-self-service/config/dinas.php
    // JAKA (Jakarta) is not listed: since 2026-11-13 it is the one Jakarta city on offer. The five sub-cities (JAKBAR, JAKPUS, JAKSEL,
    // JAKTIM, JAKUT) are aktif = 0: hidden from the pickers and refused for new records, old records keep them.
    'province_level_kota' => [
        'ACEH', 'BALI', 'BENGKULU', 'JAMBI', 'JAWA BARAT', 'JWTGH', 'JWTMR', 'KALBAR', 'KALTIM', 'NTB', 'NTT', 'PAPUA', 'RIAU',
        'WIDBTN', 'YOGYA',
        'BRSALLAM', 'MALAYSIA', 'Myanmar', 'SAUDIARAB', 'SWI', 'TLESTE', 'KANADA',
    ],

    // mst_negara.kode of Indonesia. A city is domestic when its province (mst_provinsi) belongs to this country.
    // Used by the domestic=1 flag of GET kota. Keep in sync with api-employee-self-service/config/dinas.php
    'domestic_negara' => 'INA',

    // mst_negara.kode (our own codes) -> two-letter country code shown behind a curated city name in GET get_city of
    // api-employee-self-service ("Jakarta (ID)"). Not used by api-hris itself yet; kept here so the two files stay equal.
    // '000' is the "(none)" country: those curated rows are almost all Indonesian places, so they get ID.
    // Keep in sync with api-employee-self-service/config/dinas.php
    'negara_iso2' => [
        'INA' => 'ID', 'MAL' => 'MY', 'CHN' => 'CN', 'AUS' => 'AU', 'IND' => 'IN', 'ENG' => 'GB', 'SKL' => 'GB', 'BRZ' => 'BR',
        'MYM' => 'MM', 'USA' => 'US', 'FLP' => 'PH', 'ASA' => 'SA', 'KSL' => 'KR', 'TWN' => 'TW', 'BRD' => 'BN', 'SIN' => 'SG',
        'FRA' => 'FR', 'NZ' => 'NZ', 'JPN' => 'JP', 'GRM' => 'DE', 'AUT' => 'AT', 'BEL' => 'BE', 'CAN' => 'CA', '000' => 'ID',
    ],

    // mst_kota.kode -> country code, for a city whose province does not give the right country.
    // WGNG is Wageningen in the Netherlands, but its province EUR is "Europe", not a country.
    // KAILI has no province ("(none)", which would give ID), but it is Kaili in Guizhou, China.
    // Keep in sync with api-employee-self-service/config/dinas.php
    'kota_country_override' => [
        'WGNG' => 'NL',
        'KAILI' => 'CN',
    ],
];
