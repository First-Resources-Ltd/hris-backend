<?php

/*
|--------------------------------------------------------------------------
| Recruitment roles
|--------------------------------------------------------------------------
|
| Who may act on an offering, read from the organisation structure (hr_transaksi.trn_struktur_organisasi:
| current holders of a position). Empty means the check is skipped and any HR login passes.
|
| TODO: confirm both ids with HR before production (dummy server: C&B department 4, VP HR position 3).
|
*/

return [

    // mst_struktur_organisasi.id of the C&B/Payroll department: its current members draft offering proposals
    'cnb_so_id' => env('RECRUITMENT_CNB_SO_ID') ?: null,

    // mst_posisi.kode of the VP HR (JD003001 on the dummy server, confirmed in the DB 2026-11-22): OfferingRoles::vpHrSlot() finds its
    // slot in the organisation structure. Its current holder approves offering proposals and signs the contract letters
    'vp_hr_kode_posisi' => env('RECRUITMENT_VP_HR_KODE_POSISI', 'JD003001'),

    // mst_struktur_organisasi_detail.id of the Talent Management Manager (confirmed by the user, not an env value): only its
    // current holder may post a vacancy to the web portal and edit a posted one
    'posting_so_detail_id' => 17,

    // mst_struktur_organisasi_detail.id at the top of the recruitment tree (dummy server: 17, R&S Manager): its current holder and
    // the holders of every slot below it can be assigned to a PTK as its recruiter
    // TODO: confirm the id with HR before production
    'recruiter_root_so_detail_id' => 17,

    // The Recruitment Manager's slot (mst_struktur_organisasi_detail.id): its holder signs the MCU cover letter (UAT 2026-11-30;
    // the recruiter's superior signed before, which was the VP HR when the manager was the PTK's recruiter). Default: the root of
    // the recruitment tree.
    'recruitment_manager_so_detail_id' => (int) env('RECRUITMENT_MANAGER_SO_DETAIL_ID', 17),

    // number of the PKWTT letters the bulk generates (POST /onboardings/pkwtt); {company} = initials, {year}, {seq} = 4 digits per
    // company and year; must end with {seq}
    // TODO: the business has not confirmed the format (spec 2026-11-21-onboarding-bulk-pkwtt-design)
    'pkwtt_number_format' => env('PKWTT_NUMBER_FORMAT', 'PKWTT/{company}/{year}/{seq}'),
    // the same for the PKWT letters (fixed-term employees), its own running number
    'pkwt_number_format' => env('PKWT_NUMBER_FORMAT', 'PKWT/{company}/{year}/{seq}'),

    // days of written notice before a resignation (Pasal VI ayat 3 of the PKWTT letter): 30, confirmed by the user 2026-11-22, one
    // number for every jabatan. Emptying it (PKWTT_NOTICE_DAYS=) makes a PKWTT letter fail with `lama_waktu_resign` missing
    'pkwtt_notice_days' => env('PKWTT_NOTICE_DAYS', 30) ?: null,

    // most onboardings one bulk PKWTT call handles
    'pkwtt_bulk_max' => 50,

    /*
    |--------------------------------------------------------------------------
    | Candidate accounts (Portal 2 login, served by api-recruitment-login)
    |--------------------------------------------------------------------------
    */

    // same value as api-recruitment-login: encrypts the passwords HR generates. Not APP_KEY.
    'candidate_password_key' => env('CANDIDATE_PASSWORD_KEY'),

    // Generate and Extend set the expiry to now + this many days
    'account_days' => 14,

    // a posted vacancy closes (tanggal_nonaktif) this many days after the posting day; HR can change it with Edit
    'vacancy_days' => 30,

    // a failed or withdrawn candidate's account is deleted this many days later
    'account_delete_days' => 7,

    // TODO: the Portal 2 login page, put in the email sent to the candidate
    'portal_login_url' => env('PORTAL2_LOGIN_URL') ?: null,

    // the web-career page where the chosen user fills the interview form without login; the email link is this URL + '/' + token
    'interview_form_url' => env('INTERVIEW_FORM_URL') ?: null,

    // the career site's cache refresh (web-career POST /api/revalidate, its REVALIDATE_SECRET): called when a vacancy is posted,
    // edited or closed so the portal shows it at once (App\Support\CareerSite); empty = not called (the 5-minute cache only)
    'career_revalidate_url' => env('CAREER_REVALIDATE_URL') ?: null,
    'career_revalidate_secret' => env('CAREER_REVALIDATE_SECRET') ?: null,

    // the web-career page where the chosen user approves or rejects the user interview form (link + '/' + token); empty = the
    // interview form URL with interview-review in place of interview-form
    'interview_review_url' => env('INTERVIEW_REVIEW_URL')
        ?: (env('INTERVIEW_FORM_URL') ? preg_replace('#interview-form/?$#', 'interview-review', rtrim(env('INTERVIEW_FORM_URL'), '/')) : null),

    // base URL of api-hris, where a posted onboarding is sent as a new employee draft; empty = the transfer answers 422
    'hris_api_url' => rtrim((string) env('HRIS_API_URL'), '/') ?: null,

    // the psikotes site (psikotest.fr-chr.com), the button of the psikotes invitation email
    'psikotes_url' => env('PSIKOTES_URL') ?: null,

    // the camera photos api-psikotes saves per attempt: psikotes_foto/ in api-hris's shared storage (HRIS_STORAGE_PATH, else
    // ../api-hris/storage next to this project), like the CVs; PsikotesSesiModel::photoFolder() is the folder of one attempt
    'psikotes_photo_path' => env('HRIS_STORAGE_PATH')
        ? rtrim(env('HRIS_STORAGE_PATH'), '/') . '/psikotes_foto'
        : (is_dir(base_path('../api-hris/storage')) ? base_path('../api-hris/storage/psikotes_foto') : null),

    // the photos saved before the attempts (api-psikotes storage/saveImage/{year}/{email}), read for an attempt 1 without a
    // psikotes_foto folder; empty = ../api-psikotes/storage/saveImage next to this API
    'psikotes_image_path' => rtrim((string) env('PSIKOTES_IMAGE_PATH'), '/')
        ?: (is_dir(base_path('../api-psikotes/storage/saveImage')) ? base_path('../api-psikotes/storage/saveImage') : null),

    // the secret of POST /cron/run (header X-Cron-Key), curled every minute by the host's cron; empty = the URL is off (404)
    'cron_key' => (string) env('CRON_KEY', ''),

    // the secret between this API and api-employee-self-service (header X-Internal-Key, the same value in both .env files): MSS's
    // screening approvals come in through /internal/*, and the MSS pushes go out to ESS's /internal/notification. Empty = off (404)
    'internal_api_key' => (string) env('INTERNAL_API_KEY', ''),

    // base URL of api-employee-self-service (…/public/api), where the MSS pushes are sent; empty = pushes are skipped and logged
    'ess_api_url' => rtrim((string) env('ESS_API_URL'), '/') ?: null,

    /*
    |--------------------------------------------------------------------------
    | POST /apply limits (public, no login)
    |--------------------------------------------------------------------------
    |
    | Every request counts, refused ones too. The career site calls /apply from its own server, so the IP limit caps the whole
    | site; the email limit stops one person submitting again and again. Fixed values, not env (the user's choice, 2026-10-25).
    |
    */

    'apply_limit_per_ip_per_minute' => 30,

    'apply_limit_per_email_per_hour' => 5,

];
