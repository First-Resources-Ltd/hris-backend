# ESS endpoint mapping: api-employee-self-service → hris-backend

Maps each endpoint of `api-employee-self-service` (166 unique paths) to the matching route in `hris-backend`.

**Sources.** ESS column: `routes/api.php` or `routes/web.php` in `api-employee-self-service`. Backend column: `routes/*.php` in `hris-backend`, `api.php` unless noted.

**Status**
- **Same**: same path and a method in common. The route exists, but the payload was not compared.
- **Same path, method differs**: none in this table.
- **Renamed**: same function under a different path. Check the response shape before relying on it.
- **Partial**: only part of the behaviour exists, or the payload may differ.
- **Redesigned**: the feature now works differently (for example, dinas travel items are now rows in a request). Needs a design decision, not a copy.
- **Missing**: no route found in the backend.

**Method and path matching** is literal. `{param}` names are normalised. The table was built from a script. Rows marked Renamed, Partial and Redesigned were mapped by hand after reading the backend route names and controllers. They are not verified against the controllers' logic.

**Totals:** Same 37 · Renamed 13 · Partial 5 · Redesigned 15 · Missing 96

## Table

| # | ESS method(s) | ESS path | ESS source | Status | Backend route | Backend controller@method | Backend source | Note |
|---|---|---|---|---|---|---|---|---|
| 1 | POST | `/internal/notification` | api.php:29 | Missing | `-`  | - | - |  |
| 2 | POST | `/cron/door_sync` | api.php:32 | Missing | `-`  | - | - |  |
| 3 | POST | `/cron/approval_reminder` | api.php:33 | Missing | `-`  | - | - |  |
| 4 | GET | `/employee_option` | api.php:37 | Same | `/employee_option` (GET) | DinasAccessController@employee_option | api.php:119 |  |
| 5 | GET/POST | `/dinas_target_access` | api.php:39 | Same | `/dinas_target_access` (GET/POST) | DinasAccessController@special_access | api.php:122 |  |
| 6 | DELETE/GET/PUT | `/dinas_target_access/{id}` | api.php:40 | Same | `/dinas_target_access/{id}` (GET/PUT/DELETE) | DinasAccessController@special_access | api.php:123 |  |
| 7 | GET/POST | `/dinas_golden_ticket` | api.php:41 | Same | `/dinas_golden_ticket` (GET/POST) | DinasAccessController@golden_ticket | api.php:124 |  |
| 8 | DELETE/GET/PUT | `/dinas_golden_ticket/{id}` | api.php:42 | Same | `/dinas_golden_ticket/{id}` (GET/PUT/DELETE) | DinasAccessController@golden_ticket | api.php:125 |  |
| 9 | GET | `/get_holiday` | api.php:46 | Renamed | `/trn_hari_libur` (GET) | HRTransaksiController@get_transaksi_hari_libur | api.php:343 | ESS GeneralController@get_holiday; check response shape |
| 10 | GET | `/get_city` | api.php:47 | Renamed | `/kota` (GET) | HrMasterController@get_kota | api.php:143 | HrMasterController |
| 11 | GET | `/get_province` | api.php:48 | Renamed | `/provinsi` (GET) | HrMasterController@get_provinsi | api.php:155 | HrMasterController |
| 12 | GET | `/get_hotel` | api.php:49 | Renamed | `/ess_hotel` (GET) | ESSController@get_ess_hotel | api.php:365 | ESS master data |
| 13 | GET | `/sop_hr` | api.php:50 | Missing | `-`  | - | - |  |
| 14 | GET/POST | `/sop` | api.php:51 | Missing | `-`  | - | - |  |
| 15 | GET | `/sop_manage` | api.php:52 | Missing | `-`  | - | - |  |
| 16 | DELETE/GET/PUT | `/sop/{kode}` | api.php:53 | Missing | `-`  | - | - |  |
| 17 | GET | `/get_family_member` | api.php:57 | Renamed | `/family_member` (GET) | ESSTransaksiController@get_family_member | api.php:491 | same method on ESSTransaksiController |
| 18 | GET | `/approver` | api.php:58 | Missing | `-`  | - | - |  |
| 19 | GET | `/get_trn_approval` | api.php:59 | Missing | `-`  | - | - |  |
| 20 | GET | `/get_trn_approval_history` | api.php:60 | Missing | `-`  | - | - |  |
| 21 | PATCH | `/trn_approved` | api.php:61 | Missing | `-` (GET) | - | api.php:49 | generic approval inbox action not found |
| 22 | PATCH | `/trn_rejected` | api.php:62 | Missing | `-` (GET) | - | api.php:49 | generic approval inbox action not found |
| 23 | POST | `/approval/remind` | api.php:63 | Missing | `-`  | - | - |  |
| 24 | GET | `/getFile` | api.php:64 | Partial | `/ess_file (GET)` (GET) | ESSController@ess_file | api.php:507 | ESSController@ess_file; confirm it serves the same files |
| 25 | GET | `/dashboard` | api.php:65 | Same | `dashboard` (GET) | - | hris.php:69 |  |
| 26 | GET | `/daily_activity` | api.php:66 | Missing | `-`  | - | - |  |
| 27 | GET | `/monthly_activity` | api.php:67 | Missing | `-`  | - | - |  |
| 28 | DELETE/POST | `/notification/device` | api.php:71 | Missing | `-`  | - | - |  |
| 29 | POST | `/notification/send` | api.php:73 | Missing | `-`  | - | - |  |
| 30 | GET | `/notification` | api.php:74 | Missing | `-`  | - | - |  |
| 31 | GET | `/notification/unread_count` | api.php:75 | Missing | `-`  | - | - |  |
| 32 | PATCH | `/notification/read_all` | api.php:76 | Missing | `-`  | - | - |  |
| 33 | PATCH | `/notification/{id}/read` | api.php:77 | Missing | `-`  | - | - |  |
| 34 | DELETE | `/notification/{id}` | api.php:78 | Missing | `-`  | - | - |  |
| 35 | POST | `/create_leave` | api.php:82 | Missing | `-`  | - | - |  |
| 36 | GET | `/get_trn_leave` | api.php:83 | Renamed | `/tmt/leave_transactions (GET)` (GET) | TimeMedicalTripController@leave_transactions | web-hris/time_medical_trip.php:9 | TimeMedicalTripController@leave_transactions; check payload |
| 37 | GET | `/leave_type` | api.php:84 | Missing | `-`  | - | - |  |
| 38 | PATCH | `/cancel_leave` | api.php:85 | Renamed | `/tmt/leave_transactions/cancel (PATCH)` (PATCH) | TimeMedicalTripController@cancel_leave | web-hris/time_medical_trip.php:10 | TimeMedicalTripController@cancel_leave; method matches |
| 39 | POST | `/create_dinas` | api.php:89 | Redesigned | `/dinas_request (POST)` (POST) | DinasEmployeeRequestController@create | api.php:86 | employee dinas now created through the request flow |
| 40 | GET | `/get_dinas` | api.php:90 | Redesigned | `/dinas_request (GET)` (POST) | DinasEmployeeRequestController@create | api.php:86 | list flow; check filters |
| 41 | GET | `/get_dinas_aktif` | api.php:91 | Redesigned | `/dinas_request (GET)` (POST) | DinasEmployeeRequestController@create | api.php:86 | no active-only route; filter needed |
| 42 | PATCH | `/cancel_dinas` | api.php:92 | Redesigned | `/dinas_request/cancel (PATCH)` (PATCH) | DinasEmployeeRequestEditController@cancel_trip | api.php:110 | DinasEmployeeRequestEditController@cancel_trip |
| 43 | PUT | `/update_dinas` | api.php:93 | Redesigned | `/dinas_request/header (PUT)` (PUT) | DinasEmployeeRequestEditController@update_header | api.php:90 | DinasEmployeeRequestEditController@update_header |
| 44 | POST | `/create_transport` | api.php:95 | Redesigned | `/dinas_request/transport (POST)` (POST) | DinasEmployeeRequestEditController@insert_transport | api.php:97 | DinasEmployeeRequestEditController@insert_transport |
| 45 | GET | `/get_transport` | api.php:96 | Redesigned | `/dinas_request/detail (GET)` (GET) | DinasEmployeeRequestController@detail | api.php:88 | transport rows are inside the request detail |
| 46 | PATCH | `/cancel_transport` | api.php:97 | Redesigned | `/dinas_request/transport/cancellation (POST)` (POST) | DinasEmployeeBookingController@request_transport_cancellation | api.php:108 | cancellation is requested, not direct |
| 47 | PATCH | `/confirm_transport` | api.php:98 | Redesigned | `/dinas_request/transport/confirm (PATCH)` (PATCH) | DinasEmployeeBookingController@confirm_transport | api.php:106 | DinasEmployeeBookingController@confirm_transport |
| 48 | PATCH | `/reject_transport` | api.php:99 | Missing | `-`  | - | - |  |
| 49 | GET | `/get_transport_by_dinas` | api.php:100 | Redesigned | `/dinas_request/detail (GET)` (GET) | DinasEmployeeRequestController@detail | api.php:88 | transport rows are inside the request detail |
| 50 | POST | `/create_akomodasi` | api.php:102 | Redesigned | `/dinas_request/hotel (POST)` (POST) | DinasEmployeeRequestEditController@insert_hotel | api.php:100 | accommodation = hotel in the new model |
| 51 | GET | `/get_akomodasi` | api.php:103 | Redesigned | `/dinas_request/detail (GET)` (GET) | DinasEmployeeRequestController@detail | api.php:88 | hotel rows are inside the request detail |
| 52 | PATCH | `/cancel_akomodasi` | api.php:104 | Redesigned | `/dinas_request/hotel/cancellation (POST)` (POST) | DinasEmployeeBookingController@request_hotel_cancellation | api.php:109 | cancellation is requested, not direct |
| 53 | PATCH | `/confirm_akomodasi` | api.php:105 | Redesigned | `/dinas_request/hotel/confirm (PATCH)` (PATCH) | DinasEmployeeBookingController@confirm_hotel | api.php:107 | DinasEmployeeBookingController@confirm_hotel |
| 54 | PATCH | `/reject_akomodasi` | api.php:106 | Missing | `-`  | - | - |  |
| 55 | GET | `/get_akomodasi_by_dinas` | api.php:107 | Redesigned | `/dinas_request/detail (GET)` (GET) | DinasEmployeeRequestController@detail | api.php:88 | hotel rows are inside the request detail |
| 56 | GET | `/dinas_request/types` | api.php:111 | Same | `/dinas_request/types` (GET) | DinasEmployeeRequestController@types | api.php:81 |  |
| 57 | PATCH | `/dinas_request/transport/confirm` | api.php:112 | Same | `/dinas_request/transport/confirm` (PATCH) | DinasEmployeeBookingController@confirm_transport | api.php:106 |  |
| 58 | PATCH | `/dinas_request/hotel/confirm` | api.php:113 | Same | `/dinas_request/hotel/confirm` (PATCH) | DinasEmployeeBookingController@confirm_hotel | api.php:107 |  |
| 59 | POST | `/dinas_request/transport/cancellation` | api.php:114 | Same | `/dinas_request/transport/cancellation` (POST) | DinasEmployeeBookingController@request_transport_cancellation | api.php:108 |  |
| 60 | POST | `/dinas_request/hotel/cancellation` | api.php:115 | Same | `/dinas_request/hotel/cancellation` (POST) | DinasEmployeeBookingController@request_hotel_cancellation | api.php:109 |  |
| 61 | PATCH | `/dinas_request/cancellation/approve` | api.php:116 | Partial | `/reject_dinas_booking_cancellation (PATCH)` (PATCH) | - | api.php:536 | only the reject side exists; approve has no equivalent |
| 62 | PATCH | `/dinas_request/cancellation/reject` | api.php:117 | Partial | `/reject_dinas_booking_cancellation (PATCH)` (PATCH) | - | api.php:536 | DinasLifecycleController; check semantics |
| 63 | GET | `/dinas_request/cancellation/inbox` | api.php:118 | Missing | `-`  | - | - |  |
| 64 | GET | `/dinas_request/cancellation/history` | api.php:119 | Missing | `-`  | - | - |  |
| 65 | GET | `/dinas_request/booking/history` | api.php:120 | Missing | `-`  | - | - |  |
| 66 | GET | `/dinas_notification` | api.php:121 | Same | `/dinas_notification` (GET) | DinasNotificationController@index | api.php:520 |  |
| 67 | PATCH | `/dinas_notification/read` | api.php:122 | Same | `/dinas_notification/read` (PATCH) | DinasNotificationController@read | api.php:521 |  |
| 68 | GET | `/dinas_request/locations` | api.php:123 | Same | `/dinas_request/locations` (GET) | DinasEmployeeRequestController@locations | api.php:82 |  |
| 69 | GET | `/dinas_request/operators` | api.php:124 | Same | `/dinas_request/operators` (GET) | DinasEmployeeRequestController@operators | api.php:83 |  |
| 70 | GET | `/dinas_request/hotels` | api.php:125 | Same | `/dinas_request/hotels` (GET) | DinasEmployeeRequestController@hotels | api.php:84 |  |
| 71 | GET | `/dinas_request/companies` | api.php:126 | Same | `/dinas_request/companies` (GET) | DinasEmployeeRequestController@companies | api.php:85 |  |
| 72 | GET/POST | `/dinas_request` | api.php:127 | Same | `/dinas_request` (POST) | DinasEmployeeRequestController@create | api.php:86 |  |
| 73 | GET | `/dinas_request/detail` | api.php:129 | Same | `/dinas_request/detail` (GET) | DinasEmployeeRequestController@detail | api.php:88 |  |
| 74 | GET | `/dinas_request/file` | api.php:130 | Same | `/dinas_request/file` (GET) | DinasEmployeeRequestController@file | api.php:89 |  |
| 75 | PUT | `/dinas_request/header` | api.php:131 | Same | `/dinas_request/header` (PUT) | DinasEmployeeRequestEditController@update_header | api.php:90 |  |
| 76 | DELETE/POST | `/dinas_request/guest` | api.php:132 | Same | `/dinas_request/guest` (POST) | DinasEmployeeRequestEditController@insert_guest | api.php:91 |  |
| 77 | PUT | `/dinas_request/passenger` | api.php:134 | Same | `/dinas_request/passenger` (PUT) | DinasEmployeeRequestEditController@update_passenger | api.php:93 |  |
| 78 | DELETE/POST/PUT | `/dinas_request/destination` | api.php:135 | Same | `/dinas_request/destination` (POST) | DinasEmployeeRequestEditController@insert_destination | api.php:94 |  |
| 79 | POST | `/dinas_request/transport/reschedule` | api.php:137 | Same | `/dinas_request/transport/reschedule` (POST) | DinasRescheduleController@transport | api.php:102 |  |
| 80 | POST | `/dinas_request/hotel/reschedule` | api.php:138 | Same | `/dinas_request/hotel/reschedule` (POST) | DinasRescheduleController@hotel | api.php:103 |  |
| 81 | GET | `/dinas_request/reschedule/approvals` | api.php:139 | Same | `/dinas_request/reschedule/approvals` (GET) | DinasRescheduleController@inbox | api.php:104 |  |
| 82 | PATCH | `/dinas_request/reschedule/decision` | api.php:140 | Same | `/dinas_request/reschedule/decision` (PATCH) | DinasRescheduleController@decide | api.php:105 |  |
| 83 | PATCH | `/dinas_request/transport/change/withdraw` | api.php:141 | Same | `/dinas_request/transport/change/withdraw` (PATCH) | DinasRowChangeController@withdraw_transport | api.php:113 |  |
| 84 | PATCH | `/dinas_request/hotel/change/withdraw` | api.php:142 | Same | `/dinas_request/hotel/change/withdraw` (PATCH) | DinasRowChangeController@withdraw_hotel | api.php:114 |  |
| 85 | DELETE/POST/PUT | `/dinas_request/transport` | api.php:144 | Same | `/dinas_request/transport` (POST) | DinasEmployeeRequestEditController@insert_transport | api.php:97 |  |
| 86 | DELETE/POST/PUT | `/dinas_request/hotel` | api.php:147 | Same | `/dinas_request/hotel` (POST) | DinasEmployeeRequestEditController@insert_hotel | api.php:100 |  |
| 87 | PATCH | `/dinas_request/cancel` | api.php:150 | Same | `/dinas_request/cancel` (PATCH) | DinasEmployeeRequestEditController@cancel_trip | api.php:110 |  |
| 88 | PATCH | `/dinas_request/finish` | api.php:151 | Same | `/dinas_request/finish` (PATCH) | DinasEmployeeRequestEditController@finish_trip | api.php:111 |  |
| 89 | PATCH | `/dinas_request/approve` | api.php:152 | Renamed | `/approve_dinas (POST)` (POST) | DinasOMController@approve_dinas | api.php:525 | DinasOMController@approve_dinas; method differs (ESS PATCH) |
| 90 | PATCH | `/dinas_request/reject` | api.php:153 | Renamed | `/reject_dinas (POST)` (POST) | DinasOMController@reject_dinas | api.php:526 | DinasOMController@reject_dinas; method differs (ESS PATCH) |
| 91 | GET | `/get_medical_type` | api.php:157 | Renamed | `/ess_medical_type` (GET) | ESSController@get_ess_medical_type | api.php:368 | ESS master data |
| 92 | GET | `/get_trn_medical` | api.php:158 | Renamed | `/medical (GET)` (GET) | ESSTransaksiController@get_medical | api.php:489 | ESSTransaksiController@get_medical; /tmt/medical_claims is the web-hris alternative |
| 93 | GET | `/get_medical_balance` | api.php:159 | Renamed | `/saldo_medical` (GET) | ESSTransaksiController@get_saldo_medical | api.php:482 | ESSTransaksiController@get_saldo_medical |
| 94 | POST | `/create_medical` | api.php:160 | Renamed | `/medical (POST)` (GET) | ESSTransaksiController@get_medical | api.php:489 | ESSTransaksiController@create_medical |
| 95 | PATCH | `/cancel_medical` | api.php:161 | Missing | `-`  | - | - |  |
| 96 | GET | `/attendance_correction_setting` | api.php:165 | Missing | `-`  | - | - |  |
| 97 | POST | `/create_attendance` | api.php:166 | Missing | `-`  | - | - |  |
| 98 | GET | `/get_trn_attendance` | api.php:167 | Partial | `/tmt/attendance (GET)` (GET) | TimeMedicalTripController@attendance | web-hris/time_medical_trip.php:11 | read only; ESS payload may differ |
| 99 | POST | `/cancel_attendance` | api.php:168 | Missing | `-`  | - | - |  |
| 100 | GET | `/payslip_gaji` | api.php:171 | Missing | `-`  | - | - |  |
| 101 | GET | `/payslip_gaji_pdf` | api.php:172 | Missing | `-`  | - | - |  |
| 102 | GET | `/team_activity` | api.php:174 | Missing | `-`  | - | - |  |
| 103 | GET | `/basic_info` | api.php:177 | Missing | `-`  | - | - |  |
| 104 | GET | `/pdr/{nik}` | api.php:178 | Missing | `-`  | - | - |  |
| 105 | GET | `/pa_point_by_nik/{nik}` | api.php:179 | Missing | `-`  | - | - |  |
| 106 | GET | `/assessment/{nik}` | api.php:180 | Missing | `-`  | - | - |  |
| 107 | GET | `/team_member_attendance` | api.php:182 | Missing | `-`  | - | - |  |
| 108 | GET | `/team_member_summary` | api.php:183 | Missing | `-`  | - | - |  |
| 109 | POST | `/sync/getSyncDataSize_new` | api.php:186 | Missing | `-`  | - | - |  |
| 110 | POST | `/sync/employee_new` | api.php:187 | Missing | `-`  | - | - |  |
| 111 | POST | `/sync/employeePhoto` | api.php:188 | Missing | `-`  | - | - |  |
| 112 | POST | `/sync/education_new` | api.php:190 | Missing | `-`  | - | - |  |
| 113 | POST | `/sync/jobExperience_new` | api.php:191 | Missing | `-`  | - | - |  |
| 114 | POST | `/sync/jobHistory_new` | api.php:193 | Missing | `-`  | - | - |  |
| 115 | POST | `/sync/assessment_new` | api.php:195 | Missing | `-`  | - | - |  |
| 116 | POST | `/sync/inspection` | api.php:197 | Missing | `-`  | - | - |  |
| 117 | POST | `/sync/inspectionPhoto` | api.php:198 | Missing | `-`  | - | - |  |
| 118 | POST | `/sync/pdr_new` | api.php:200 | Missing | `-`  | - | - |  |
| 119 | POST | `/sync/notes` | api.php:202 | Missing | `-`  | - | - |  |
| 120 | POST | `/sync/pa_point` | api.php:204 | Missing | `-`  | - | - |  |
| 121 | POST | `/sync/talent_development_new` | api.php:206 | Missing | `-`  | - | - |  |
| 122 | POST | `/sync/talentDevelopmentPhoto` | api.php:207 | Missing | `-`  | - | - |  |
| 123 | POST | `/sync/knowledge` | api.php:209 | Missing | `-`  | - | - |  |
| 124 | POST | `/sync/idp_new` | api.php:211 | Missing | `-`  | - | - |  |
| 125 | POST | `/sync/idpPhoto` | api.php:212 | Missing | `-`  | - | - |  |
| 126 | GET | `/idp` | api.php:215 | Same | `/idp` (GET) | IdpController@get_idp | api.php:1058 |  |
| 127 | GET | `/idp_target_by_nik` | api.php:216 | Missing | `-`  | - | - |  |
| 128 | GET | `/idp_actual_new` | api.php:217 | Missing | `-`  | - | - |  |
| 129 | GET | `/idp_actual_by_target_id` | api.php:218 | Missing | `-`  | - | - |  |
| 130 | GET | `/idp_actual_photo/{id}/{index}` | api.php:219 | Missing | `-`  | - | - |  |
| 131 | GET | `/talent_development` | api.php:222 | Same | `/talent_development` (GET) | IdpController@get_talent_development | api.php:1069 |  |
| 132 | GET | `/talent_development_target_by_nik` | api.php:223 | Missing | `-`  | - | - |  |
| 133 | GET | `/talent_development_actual_new` | api.php:224 | Missing | `-`  | - | - |  |
| 134 | GET | `/talent_development_actual_by_target_id` | api.php:225 | Missing | `-`  | - | - |  |
| 135 | GET | `/talent_development_actual_photo/{id}/{index}` | api.php:226 | Missing | `-`  | - | - |  |
| 136 | GET/POST | `/penilaian/{id}` | api.php:228 | Missing | `-`  | - | - |  |
| 137 | POST | `/idp_actual` | api.php:231 | Missing | `-`  | - | - |  |
| 138 | POST | `/idp_actual_review` | api.php:232 | Missing | `-`  | - | - |  |
| 139 | PUT | `/idp_actual_review/{id}` | api.php:233 | Missing | `-`  | - | - |  |
| 140 | POST | `/talent_development_actual` | api.php:234 | Missing | `-`  | - | - |  |
| 141 | POST | `/talent_development_actual_review` | api.php:235 | Missing | `-`  | - | - |  |
| 142 | PUT | `/talent_development_actual_review/{id}` | api.php:236 | Missing | `-`  | - | - |  |
| 143 | GET | `/employee/{nik}` | api.php:241 | Partial | `/user_profile_by_nik/{nik}` (GET) | EmployeeController@user_profile_by_nik | api.php:869 | EmployeeController; check payload |
| 144 | GET | `/dashboard_personal` | api.php:242 | Missing | `-`  | - | - |  |
| 145 | GET | `/talent_request/access` | api.php:245 | Missing | `-`  | - | - |  |
| 146 | GET | `/talent_request/vacant_positions` | api.php:246 | Missing | `-`  | - | - |  |
| 147 | GET | `/talent_request/form_options` | api.php:247 | Missing | `-`  | - | - |  |
| 148 | GET | `/talent_request/prefill` | api.php:248 | Missing | `-`  | - | - |  |
| 149 | GET | `/talent_request/intern_units` | api.php:249 | Missing | `-`  | - | - |  |
| 150 | GET | `/talent_request/intern_positions` | api.php:250 | Missing | `-`  | - | - |  |
| 151 | GET/POST | `/talent_request` | api.php:251 | Missing | `-` (GET) | - | api.php:49 | backend has only talent_request_rule |
| 152 | GET | `/screening_review` | api.php:253 | Missing | `-`  | - | - |  |
| 153 | GET | `/screening_review/{id}` | api.php:254 | Missing | `-`  | - | - |  |
| 154 | GET | `/screening_review/{id}/cv` | api.php:255 | Missing | `-`  | - | - |  |
| 155 | PUT | `/screening_review/{id}/approve` | api.php:256 | Missing | `-`  | - | - |  |
| 156 | PUT | `/screening_review/{id}/reject` | api.php:257 | Missing | `-`  | - | - |  |
| 157 | GET | `/talent_request/{kode}` | api.php:259 | Missing | `-`  | - | - |  |
| 158 | PUT | `/talent_request/{kode}/approve` | api.php:260 | Missing | `-`  | - | - |  |
| 159 | PUT | `/talent_request/{kode}/cancel` | api.php:261 | Missing | `-`  | - | - |  |
| 160 | GET/POST | `/send-email` | api.php:263 | Missing | `-`  | - | - |  |
| 161 | GET | `/` | api.php:267 | Missing | `-` (GET) | - | api.php:49 | ESS landing closure |
| 162 | GET | `/expired` | api.php:275 | Same | `/expired` (GET) | - | api.php:57 |  |
| 163 | GET | `/encrypt` | api.php:285 | Missing | `-` (GET) | - | api.php:49 | utility, intent unclear |
| 164 | GET | `/decrypt` | api.php:298 | Missing | `-` (GET) | - | api.php:49 | utility, intent unclear |
| 165 | GET | `/decrypt_aes` | api.php:307 | Missing | `-` (GET) | - | api.php:49 | utility, intent unclear |
| 166 | GET/POST | `/approval/{token}` | web.php:23 | Missing | `-` (GET) | - | api.php:49 | email approval link not in backend (ESS web.php) |
