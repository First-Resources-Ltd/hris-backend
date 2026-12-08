<?php

// The HR endpoints of the recruitment process, moved from api-portal-recruitment (routes/api.php, the block that was
// behind validateBearerToken + recruiter.owns). Included inside the authenticated route group of routes/api.php, so
// ValidateBearerToken and CheckAccess run first. Access keys: config/access_routes/recruitment.php.
// Controllers: app/Recruitment. Keep in step with the portal only when the portal gets a change that HRIS needs.

use App\Recruitment\Http\Controllers\AppliedCandidateController;
use App\Recruitment\Http\Controllers\ApplyController;
use App\Recruitment\Http\Controllers\AtasanController;
use App\Recruitment\Http\Controllers\InternalEquityController;
use App\Recruitment\Http\Controllers\CandidateAccountController;
use App\Recruitment\Http\Controllers\CnbApprovalController;
use App\Recruitment\Http\Controllers\ContractLetterController;
use App\Recruitment\Http\Controllers\CnbProposalController;
use App\Recruitment\Http\Controllers\CandidateController;
use App\Recruitment\Http\Controllers\CandidateDatabaseController;
use App\Recruitment\Http\Controllers\CandidateDetailController;
use App\Recruitment\Http\Controllers\CandidateFormController;
use App\Recruitment\Http\Controllers\CandidatePsikotesController;
use App\Recruitment\Http\Controllers\CandidateFamilyController;
use App\Recruitment\Http\Controllers\CandidateCostController;
use App\Recruitment\Http\Controllers\CronController;
use App\Recruitment\Http\Controllers\MstRecruitmentCostController;
use App\Recruitment\Http\Controllers\InternalScreeningReviewController;
use App\Recruitment\Http\Controllers\CandidateHistoryController;
use App\Recruitment\Http\Controllers\CandidateIdentityController;
use App\Recruitment\Http\Controllers\CandidateJobExperienceController;
use App\Recruitment\Http\Controllers\CandidateReferenceController;
use App\Recruitment\Http\Controllers\CandidateStepController;
use App\Recruitment\Http\Controllers\CandidateTrainingController;
use App\Recruitment\Http\Controllers\DocumentAdministrationController;
use App\Recruitment\Http\Controllers\InterviewController;
use App\Recruitment\Http\Controllers\InterviewerController;
use App\Recruitment\Http\Controllers\InterviewInterviewerController;
use App\Recruitment\Http\Controllers\InterviewKriteriaController;
use App\Recruitment\Http\Controllers\InterviewScoreController;
use App\Recruitment\Http\Controllers\InterviewTemplateController;
use App\Recruitment\Http\Controllers\JobVacancyController;
use App\Recruitment\Http\Controllers\KaryawanController;
use App\Recruitment\Http\Controllers\LokasiController;
use App\Recruitment\Http\Controllers\McuController;
use App\Recruitment\Http\Controllers\McuTemplateController;
use App\Recruitment\Http\Controllers\MstAlasanController;
use App\Recruitment\Http\Controllers\MstDokumenController;
use App\Recruitment\Http\Controllers\MstHubunganController;
use App\Recruitment\Http\Controllers\MstSumberKandidatController;
use App\Recruitment\Http\Controllers\MstLabController;
use App\Recruitment\Http\Controllers\BpjsKesTambahanController;
use App\Recruitment\Http\Controllers\CandidateCnbController;
use App\Recruitment\Http\Controllers\OfferingController;
use App\Recruitment\Http\Controllers\OfferingLetterController;
use App\Recruitment\Http\Controllers\OfferingProposalController;
use App\Recruitment\Http\Controllers\PortalController;
use App\Recruitment\Http\Controllers\PortalStatusController;
use App\Recruitment\Http\Controllers\PosisiController;
use App\Recruitment\Http\Controllers\PublicInterviewFormController;
use App\Recruitment\Http\Controllers\PublicInterviewReviewController;
use App\Recruitment\Http\Controllers\PublicJobController;
use App\Recruitment\Http\Controllers\PublicMasterController;
use App\Recruitment\Http\Controllers\PortalDocumentAdministrationController;
use App\Recruitment\Http\Controllers\PortalCnbController;
use App\Recruitment\Http\Controllers\PortalOfferingController;
use App\Recruitment\Http\Controllers\PortalMcuController;
use App\Recruitment\Http\Controllers\PortalTechnicalTestController;
use App\Recruitment\Http\Controllers\TalentRequestController;
use App\Recruitment\Http\Controllers\RecruitmentDashboardController;
use App\Recruitment\Http\Controllers\RecruitmentSlaController;
use App\Recruitment\Http\Controllers\TipeKaryawanController;
use App\Recruitment\Http\Controllers\OnboardingController;
use App\Recruitment\Http\Controllers\PortalProcessController;
use App\Recruitment\Http\Controllers\RecruitmentFormController;
use App\Recruitment\Http\Controllers\RecruitmentFormTemplateController;
use App\Recruitment\Http\Controllers\RecruitmentTemplateController;
use App\Recruitment\Http\Controllers\PesertaPsikotesController;
use App\Recruitment\Http\Controllers\PsikotesController;
use App\Recruitment\Http\Controllers\PsikotesScoreController;
use App\Recruitment\Http\Controllers\ShortlistController;
use App\Recruitment\Http\Controllers\StrukturOrganisasiController;
use App\Recruitment\Http\Controllers\SuratPerusahaanController;
use App\Recruitment\Http\Controllers\TalentPoolController;
use App\Recruitment\Http\Controllers\TechnicalTestController;
use App\Recruitment\Http\Controllers\TechnicalTestResultController;

Route::middleware('recruiter.owns')->group(function () {

#### Masters (each /dropdown is registered before its resource, so it is not read as a kode) ####
Route::get('alasan/dropdown', [MstAlasanController::class, 'dropdown']);
Route::apiResource('alasan', MstAlasanController::class);
Route::apiResource('hubungan', MstHubunganController::class);
Route::apiResource('sumber-kandidat', MstSumberKandidatController::class)->parameters(['sumber-kandidat' => 'sumberKandidat']);
Route::get('interview-kriteria/dropdown', [InterviewKriteriaController::class, 'dropdown']);
Route::apiResource('interview-kriteria', InterviewKriteriaController::class)->parameters(['interview-kriteria' => 'kriteria']);
Route::get('interview-template/dropdown', [InterviewTemplateController::class, 'dropdown']);
Route::apiResource('interview-template', InterviewTemplateController::class)->parameters(['interview-template' => 'template']);
Route::get('mcu-template/dropdown', [McuTemplateController::class, 'dropdown']);
Route::apiResource('mcu-template', McuTemplateController::class)->parameters(['mcu-template' => 'template']);
// recruitment process templates and the slots that use them from a date on
Route::get('recruitment-templates/dropdown', [RecruitmentTemplateController::class, 'dropdown']);
Route::get('recruitment-templates/preview', [RecruitmentTemplateController::class, 'preview']);
Route::apiResource('recruitment-templates', RecruitmentTemplateController::class)->parameters(['recruitment-templates' => 'template'])->where(['template' => '[A-Za-z0-9]+']);
Route::post('recruitment-templates/{template}/duplicate', [RecruitmentTemplateController::class, 'duplicate'])->where('template', '[A-Za-z0-9]+');
// form templates (sets of candidate forms a recruitment template picks) and their forms
Route::get('recruitment-form-templates/dropdown', [RecruitmentFormTemplateController::class, 'dropdown']);
Route::get('recruitment-form-templates/catalog', [RecruitmentFormTemplateController::class, 'catalog']);
Route::get('recruitment-form-templates/payroll-components', [RecruitmentFormController::class, 'payrollComponents']);
Route::apiResource('recruitment-form-templates', RecruitmentFormTemplateController::class)->parameters(['recruitment-form-templates' => 'formTemplate'])->where(['formTemplate' => '[A-Za-z0-9]+']);
Route::post('recruitment-form-templates/{formTemplate}/duplicate', [RecruitmentFormTemplateController::class, 'duplicate'])->where('formTemplate', '[A-Za-z0-9]+');
Route::post('recruitment-form-templates/{formTemplate}/forms', [RecruitmentFormController::class, 'store'])->where('formTemplate', '[A-Za-z0-9]+');
Route::apiResource('recruitment-forms', RecruitmentFormController::class)->only(['show', 'update', 'destroy'])->parameters(['recruitment-forms' => 'form'])->where(['form' => '[A-Za-z0-9]+']);
Route::get('struktur-organisasi/dropdown', [StrukturOrganisasiController::class, 'dropdown']);
Route::apiResource('dokumen', MstDokumenController::class)->parameters(['dokumen' => 'dokumen']);
Route::get('recruitment-sla', [RecruitmentSlaController::class, 'index']);
Route::match(['put', 'patch'], 'recruitment-sla/{recruitmentSla}', [RecruitmentSlaController::class, 'update'])->whereNumber('recruitmentSla');
Route::get('recruitment-dashboard', [RecruitmentDashboardController::class, 'index']);
Route::get('recruitment-dashboard/options', [RecruitmentDashboardController::class, 'options']);
Route::get('recruitment-dashboard/{tab}', [RecruitmentDashboardController::class, 'insights'])->whereIn('tab', ['action', 'process', 'recruiters', 'demand']);
Route::apiResource('recruitment-cost', MstRecruitmentCostController::class)->parameters(['recruitment-cost' => 'recruitmentCost'])->where(['recruitmentCost' => '[A-Za-z0-9]+']);
Route::get('lab/dropdown', [MstLabController::class, 'dropdown']);
Route::apiResource('lab', MstLabController::class);
// company details for letters: every active company with HR's entry; PUT creates or updates it
Route::get('surat-perusahaan', [SuratPerusahaanController::class, 'index']);
Route::get('surat-perusahaan/{kode}', [SuratPerusahaanController::class, 'show']);
Route::match(['put', 'patch'], 'surat-perusahaan/{kode}', [SuratPerusahaanController::class, 'upsert']);
Route::delete('surat-perusahaan/{kode}', [SuratPerusahaanController::class, 'destroy']);
// read-only masters of hr_master
Route::get('posisi/dropdown', [PosisiController::class, 'dropdown']);
Route::get('lokasi/dropdown', [LokasiController::class, 'dropdown']);
Route::get('karyawan/dropdown', [KaryawanController::class, 'dropdown']);
Route::get('tipe-karyawan/dropdown', [TipeKaryawanController::class, 'dropdown']);
Route::get('talent-requests/dropdown', [TalentRequestController::class, 'dropdown']);

#### PTK (created and approved in ESS, read here) and its job vacancy ####
Route::get('talent-requests/recruiters', [TalentRequestController::class, 'recruiters']);
Route::get('talent-requests/prefill',[TalentRequestController::class, 'prefill']);
Route::post('talent-requests', [TalentRequestController::class, 'store']);
Route::get('talent-requests', [TalentRequestController::class, 'index']);
Route::get('talent-requests/{kode}', [TalentRequestController::class, 'show'])->where('kode', '[A-Za-z0-9]+');
Route::get('talent-requests/{kode}/companies', [TalentRequestController::class, 'companies'])->where('kode', '[A-Za-z0-9]+');
Route::get('talent-requests/{kode}/history', [TalentRequestController::class, 'history'])->where('kode', '[A-Za-z0-9]+');
Route::patch('talent-requests/{kode}/flags', [TalentRequestController::class, 'flags'])->where('kode', '[A-Za-z0-9]+');
Route::put('talent-requests/{kode}/recruiter', [TalentRequestController::class, 'assignRecruiter'])->where('kode', '[A-Za-z0-9]+');
// OD verifies (or rejects) an approved PTK before a recruiter is assigned (UAT 2026-11-30)
Route::post('talent-requests/{kode}/od-verify', [TalentRequestController::class, 'odVerify'])->where('kode', '[A-Za-z0-9]+')
	;
Route::post('talent-requests/{kode}/od-reject', [TalentRequestController::class, 'odReject'])->where('kode', '[A-Za-z0-9]+')
	;
Route::put('talent-requests/{kode}/template', [TalentRequestController::class, 'assignTemplate'])->where('kode', '[A-Za-z0-9]+');
Route::post('talent-requests/{kode}/cancel', [TalentRequestController::class, 'cancel'])->where('kode', '[A-Za-z0-9]+');
Route::post('talent-requests/{kode}/vacancy', [JobVacancyController::class, 'store'])->where('kode', '[A-Za-z0-9]+');
Route::match(['put', 'patch'], 'talent-requests/{kode}/vacancy', [JobVacancyController::class, 'update'])->where('kode', '[A-Za-z0-9]+');
Route::get('vacancy', [JobVacancyController::class, 'index']);

Route::get('atasan/dropdown', [AtasanController::class, 'dropdown']);
Route::get('interviewer/dropdown', [InterviewerController::class, 'dropdown']);

#### Applicants ####
Route::post('applied-candidates/check', [CandidateIdentityController::class, 'check']);
Route::post('applied-candidates/review', [AppliedCandidateController::class, 'review']);
Route::apiResource('applied-candidates', AppliedCandidateController::class)->parameters(['applied-candidates' => 'appliedCandidate']);
Route::get('applied-candidates/{appliedCandidate}/cv', [AppliedCandidateController::class, 'cv']);
Route::post('applied-candidates/{appliedCandidate}/to-pool', [AppliedCandidateController::class, 'toPool']);
Route::post('applied-candidates/{appliedCandidate}/reject', [AppliedCandidateController::class, 'reject']);

#### Candidates (HR's picks; picking is final, so no delete) ####
Route::get('candidate-database', [CandidateDatabaseController::class, 'index']);
Route::get('candidate-database/export', [CandidateDatabaseController::class, 'export']);
Route::get('candidate-database/{email}', [CandidateDatabaseController::class, 'show'])->where('email', '[^/]+');
// HRIS Manual Input: the recruiter fills the application form for the candidate, who starts at screening (UAT 2026-12-01)
Route::post('candidates/manual', [CandidateController::class, 'manual']);
Route::apiResource('candidates', CandidateController::class)->except('destroy');
Route::post('candidates/{candidate}/release', [CandidateController::class, 'release']);
Route::get('candidates/{candidate}/cv', [CandidateController::class, 'cv']);
Route::put('candidates/{candidate}/poh', [CandidateController::class, 'poh']);
Route::post('candidates/{candidate}/account', [CandidateAccountController::class, 'generate']);
Route::post('candidates/{candidate}/account/extend', [CandidateAccountController::class, 'extend']);
Route::get('candidates/{candidate}/account/password', [CandidateAccountController::class, 'password']);
Route::post('candidates/{candidate}/withdraw', [CandidateController::class, 'withdraw']);
Route::get('candidates/{candidate}/history', [CandidateHistoryController::class, 'index']);
// the process from the PTK's recruitment template (HR no longer chooses the steps)
Route::get('candidates/{candidate}/steps', [CandidateStepController::class, 'index']);
Route::get('candidates/{candidate}/process', [CandidateStepController::class, 'index']);
Route::put('candidates/{candidate}/costs', [CandidateCostController::class, 'bulk']);
Route::put('candidates/{candidate}/costs/{item}', [CandidateCostController::class, 'update'])->where('item', '[A-Za-z0-9]+');
Route::delete('candidates/{candidate}/costs/{item}', [CandidateCostController::class, 'destroy'])->where('item', '[A-Za-z0-9]+');
Route::post('candidates/{candidate}/steps/{tahapan}/result', [CandidateStepController::class, 'result']);
// the screening notes from Prescreen, editable on the screening step until the Confirm (UAT 2026-12-02)
Route::put('candidates/{candidate}/screening-notes', [CandidateStepController::class, 'screeningNotes']);
// the Shortlist: the Recruitment Asst. Manager / Manager approves confirmed CVs before they go to the PTK users (UAT 2026-12-01)
Route::prefix('shortlist')->group(function () {
	Route::get('/', [ShortlistController::class, 'index']);
	Route::get('history', [ShortlistController::class, 'history']);
	Route::post('approve', [ShortlistController::class, 'approve']);
	Route::get('{review}/cv', [ShortlistController::class, 'cv'])->whereNumber('review');
	Route::get('{review}/profile-form', [ShortlistController::class, 'profileForm'])->whereNumber('review');
	Route::post('{review}/send-back', [ShortlistController::class, 'sendBack'])->whereNumber('review');
});
Route::get('candidates/{candidate}/forms', [CandidateFormController::class, 'index']);
Route::post('candidates/{candidate}/forms/{jenisForm}/review', [CandidateFormController::class, 'review']);
Route::get('candidate-forms', [CandidateFormController::class, 'queue']);

Route::get('candidates/{candidate}/detail', [CandidateDetailController::class, 'show']);
Route::put('candidates/{candidate}/detail', [CandidateDetailController::class, 'update']);
Route::delete('candidates/{candidate}/detail', [CandidateDetailController::class, 'destroy']);

Route::apiResource('candidates.families', CandidateFamilyController::class)->parameters(['families' => 'id']);
Route::apiResource('candidates.trainings', CandidateTrainingController::class)->parameters(['trainings' => 'id']);
Route::apiResource('candidates.job-experiences', CandidateJobExperienceController::class)->parameters(['job-experiences' => 'id']);
Route::apiResource('candidates.references', CandidateReferenceController::class)->parameters(['references' => 'id']);

// HR no longer fills in the candidate's forms (UAT 2026-12-01: the application / C&B form is the candidate's own, on the
// portal); HR still uploads the signed offering letter for them
Route::post('candidates/{candidate}/offering/signed', [PortalOfferingController::class, 'uploadSigned']);

#### Talent pool ####
Route::apiResource('talent-pools', TalentPoolController::class)->parameters(['talent-pools' => 'talentPool']);
Route::post('talent-pools/{talentPool}/blacklist', [TalentPoolController::class, 'blacklist']);
Route::delete('talent-pools/{talentPool}/blacklist', [TalentPoolController::class, 'unblacklist']);
Route::post('talent-pools/{talentPool}/process', [TalentPoolController::class, 'process']);
Route::get('talent-pools/{talentPool}/cv', [TalentPoolController::class, 'cv']);

#### Interviews ####
Route::apiResource('interviews', InterviewController::class);
Route::post('interviews/{interview}/reschedule', [InterviewController::class, 'reschedule']);
// who fills / approves the user report, set apart from the invitation (UAT 2026-11-30)
Route::put('interviews/{interview}/form-roles', [InterviewController::class, 'formRoles']);
Route::get('interviews/{interview}/result', [InterviewController::class, 'result']);
Route::post('interviews/{interview}/user-form/reopen', [InterviewController::class, 'reopenUserForm']);
Route::apiResource('interviews.interviewers', InterviewInterviewerController::class)->parameters(['interviewers' => 'nik']);
Route::apiResource('interviews.scores', InterviewScoreController::class)->scoped();

#### Technical tests ####
// the technical test is only its result files (uploaded by HR), then HR's pass / fail on the step
Route::get('candidates/{candidate}/technical-test-results', [TechnicalTestResultController::class, 'index']);
Route::post('candidates/{candidate}/technical-test-results', [TechnicalTestResultController::class, 'store']);
Route::get('candidates/{candidate}/technical-test-results/{id}/file', [TechnicalTestResultController::class, 'file']);
Route::delete('candidates/{candidate}/technical-test-results/{id}', [TechnicalTestResultController::class, 'destroy']);
Route::get('candidates/{candidate}/technical-tests', [TechnicalTestController::class, 'index']);
Route::post('candidates/{candidate}/technical-tests', [TechnicalTestController::class, 'store']);
Route::get('technical-tests/{technicalTest}', [TechnicalTestController::class, 'show']);
Route::patch('technical-tests/{technicalTest}', [TechnicalTestController::class, 'update']);
Route::post('technical-tests/{technicalTest}/cancel', [TechnicalTestController::class, 'cancel']);
Route::post('technical-tests/{technicalTest}/assess', [TechnicalTestController::class, 'assess']);
Route::get('technical-tests/{technicalTest}/brief', [TechnicalTestController::class, 'brief']);
Route::get('technical-tests/{technicalTest}/answer', [TechnicalTestController::class, 'answer']);

#### MCU ####
Route::get('candidates/{candidate}/mcus', [McuController::class, 'index']);
Route::post('candidates/{candidate}/mcus', [McuController::class, 'store']);
Route::get('mcus/{mcu}', [McuController::class, 'show']);
Route::patch('mcus/{mcu}', [McuController::class, 'update']);
Route::post('mcus/{mcu}/cancel', [McuController::class, 'cancel']);
Route::post('mcus/{mcu}/result', [McuController::class, 'record']);
Route::patch('mcus/{mcu}/result', [McuController::class, 'correct']);
Route::post('mcus/{mcu}/second-opinion', [McuController::class, 'secondOpinion']);
Route::get('mcus/{mcu}/report', [McuController::class, 'report']);
Route::post('mcus/{mcu}/letter', [McuController::class, 'letter']);
Route::patch('candidates/{candidate}/join-date', [McuController::class, 'joinDate']);

#### Document administration ####
Route::get('candidates/{candidate}/document-administrations', [DocumentAdministrationController::class, 'index']);
Route::prefix('document-administrations/{documentAdministration}')->group(function () {
	Route::get('/', [DocumentAdministrationController::class, 'show']);
	Route::post('fail', [DocumentAdministrationController::class, 'fail']);
	Route::post('documents/{item}/upload', [DocumentAdministrationController::class, 'upload']);
	Route::post('documents/{item}/approve', [DocumentAdministrationController::class, 'approve']);
	Route::post('documents/{item}/reject', [DocumentAdministrationController::class, 'reject']);
	Route::get('documents/{item}/file', [DocumentAdministrationController::class, 'file']);
});

#### Offering ####
Route::get('candidates/{candidate}/onboarding', [OnboardingController::class, 'forCandidate']);
Route::post('candidates/{candidate}/onboarding', [OnboardingController::class, 'store']);
// the list and the bulk PKWTT come before the {onboarding} group, so `pkwtt` is not read as an id
Route::get('onboardings', [OnboardingController::class, 'index']);
Route::post('onboardings/pkwtt', [OnboardingController::class, 'generatePkwtt']);
Route::prefix('onboardings/{onboarding}')->group(function () {
	Route::get('/', [OnboardingController::class, 'show']);
	Route::patch('/', [OnboardingController::class, 'update']);
	Route::post('post', [OnboardingController::class, 'post']);
	Route::post('reject', [OnboardingController::class, 'reject']);
	Route::post('cost-submit', [OnboardingController::class, 'submitCost']);
	Route::post('cost-reopen', [OnboardingController::class, 'reopenCost']);
	Route::post('transfer', [OnboardingController::class, 'transfer']);
	Route::get('hris', [OnboardingController::class, 'hris']);
	// Confirmation Data: what Pass would send to HRIS, checked by HRIS, nothing sent (2026-12-04)
	Route::get('hris-preview', [OnboardingController::class, 'hrisPreview']);
	Route::get('letter', [OnboardingController::class, 'letter']);
	// re-download is payroll's (Contract Letters menu), not the recruiter's
	Route::get('letter/pdf', [OnboardingController::class, 'letterPdf']);
	Route::post('letter', [OnboardingController::class, 'issueLetter']);
});
// Contract Letters: every issued PKWT / PKWTT letter, for payroll to download again
Route::get('contract-letters', [ContractLetterController::class, 'index']);
Route::get('candidates/{candidate}/cnb', [CandidateCnbController::class, 'show']);
// payroll edits / adds / removes its own C&B form lines after the recruiter confirmed, then confirms it second (UAT 2026-12-03)
Route::get('candidates/{candidate}/cnb/components', [CandidateCnbController::class, 'components']);
Route::put('candidates/{candidate}/cnb', [CandidateCnbController::class, 'save']);
Route::post('candidates/{candidate}/cnb/confirm', [CandidateCnbController::class, 'confirm']);
Route::post('candidates/{candidate}/cnb/unconfirm', [CandidateCnbController::class, 'unconfirm']);
// the family members added to the BPJS Kesehatan (picked at the offering)
Route::get('candidates/{candidate}/bpjs-kes-tambahan', [BpjsKesTambahanController::class, 'show']);
Route::patch('candidates/{candidate}/bpjs-kes-tambahan', [BpjsKesTambahanController::class, 'update']);
// C&B proposal versions (payroll's proposal, many per candidate); each route needs its hris_web access key (access key: config/access_routes/recruitment.php)
Route::prefix('candidates/{candidate}/cnb-proposals')->group(function () {
	Route::get('/', [CnbProposalController::class, 'index']);
	Route::get('latest', [CnbProposalController::class, 'latest']);
	Route::get('prefill', [CnbProposalController::class, 'prefill']);
	Route::get('options', [CnbProposalController::class, 'options']);
	Route::post('calculate', [CnbProposalController::class, 'calculate']);
	Route::post('generate', [CnbProposalController::class, 'generate']);
	Route::put('penempatan', [CnbProposalController::class, 'savePlacement']);
	Route::get('koreksi', [CnbProposalController::class, 'koreksi']);
	Route::put('koreksi', [CnbProposalController::class, 'saveKoreksi']);
	Route::delete('koreksi/{id}', [CnbProposalController::class, 'deleteKoreksi'])->whereNumber('id');
	Route::post('/', [CnbProposalController::class, 'store']);
	Route::get('{versi}', [CnbProposalController::class, 'show'])->whereNumber('versi');
	Route::put('{versi}', [CnbProposalController::class, 'update'])->whereNumber('versi');
	Route::post('{versi}/duplicate', [CnbProposalController::class, 'duplicate'])->whereNumber('versi');
	Route::post('{versi}/submit', [CnbProposalController::class, 'submit'])->whereNumber('versi');
	Route::post('{versi}/jawaban', [CnbProposalController::class, 'answer'])->whereNumber('versi');
});
// Internal Equity of a candidate (UAT 2026-12-03, before one global set): salary ranges shown on every C&B proposal version of the
// candidate and on its C&B approval, uploaded by payroll; an upload replaces the candidate's rows
Route::get('candidates/{candidate}/internal-equity', [InternalEquityController::class, 'index'])
	;
Route::put('candidates/{candidate}/internal-equity', [InternalEquityController::class, 'replace'])
	;
// VP HR's approval of C&B proposals (hris_web.recruitment.recruitment_cnb_approval.*, seeded 2026-11-24)
Route::prefix('cnb-approvals')->group(function () {
	Route::get('/', [CnbApprovalController::class, 'index']);
	Route::get('{id}', [CnbApprovalController::class, 'show'])->whereNumber('id');
	Route::post('{id}/approve', [CnbApprovalController::class, 'approve'])->whereNumber('id');
	Route::post('{id}/revise', [CnbApprovalController::class, 'revise'])->whereNumber('id');
});
// the benefit names payroll picks from on a C&B proposal
Route::get('candidates/{candidate}/cnb/payslips/{payslip}/file', [CandidateCnbController::class, 'payslip']);
Route::get('offering-proposals/tanda-tangan', [OfferingLetterController::class, 'mySignature']);
Route::get('candidates/{candidate}/offerings', [OfferingController::class, 'index']);
Route::post('candidates/{candidate}/offerings', [OfferingController::class, 'store']);
Route::prefix('offerings/{offering}')->group(function () {
	Route::get('/', [OfferingController::class, 'show']);
	Route::post('cancel', [OfferingController::class, 'cancel']);
	Route::get('proposal-suggestion', [OfferingController::class, 'suggestion']);
	Route::post('proposals', [OfferingProposalController::class, 'store']);
});
Route::prefix('offering-proposals/{offeringProposal}')->group(function () {
	Route::patch('/', [OfferingProposalController::class, 'update']);
	Route::delete('/', [OfferingProposalController::class, 'destroy']);
	foreach (['submit', 'approve', 'revise', 'reject', 'offer', 'negotiate', 'decline'] as $action) {
		Route::post($action, [OfferingProposalController::class, $action]);
	}
	Route::post('letter', [OfferingProposalController::class, 'uploadLetter']);
	Route::post('letter/preview', [OfferingLetterController::class, 'preview']);
	Route::post('letter/send', [OfferingLetterController::class, 'send']);
	Route::get('letter', [OfferingProposalController::class, 'letter']);
	Route::get('signed', [OfferingProposalController::class, 'signed']);
	Route::post('signed/approve', [OfferingProposalController::class, 'approveSigned']);
	Route::post('signed/reject', [OfferingProposalController::class, 'rejectSigned']);
});

#### Psikotes (the psikotes database; copied from api-talent-acquisition) ####
Route::prefix('psikotes')->group(function () {
	Route::post('candidates', [PesertaPsikotesController::class, 'register']);
	Route::post('candidates/{email}/reset-login', [PesertaPsikotesController::class, 'resetTokenPsikotes'])->where('email', '[^/]+');
	Route::get('candidates/{email}/scores/{testType}', [PsikotesScoreController::class, 'getTestScore'])->where('email', '[^/]+');
	Route::get('candidates/{email}/images', [PsikotesScoreController::class, 'getTestImage'])->where('email', '[^/]+');
	Route::get('batches', [PsikotesController::class, 'getAllBatchPsikotest']);
	Route::post('batches', [PsikotesController::class, 'batchPsikotest']);
	Route::get('batches/{batch}', [PsikotesController::class, 'getPesertaByBatch']);
	Route::patch('batches/{batch}', [PsikotesController::class, 'updateBatch']);
	Route::post('invitations', [PsikotesController::class, 'sendEmailPsikotest']);
	Route::post('scores/search', [PsikotesScoreController::class, 'getTestScoreByEmail']);
	Route::post('scores/kpl/search', [PsikotesScoreController::class, 'getTestScoreByEmailKpl']);
});
// a recruitment candidate's psikotes: no batch, HR picks the tests and the schedule; an attempt per psikotes (retest, another PTK)
Route::get('candidates/{candidate}/psikotes/account', [CandidatePsikotesController::class, 'show']);
Route::get('candidates/{candidate}/psikotes/history', [CandidatePsikotesController::class, 'history']);
Route::post('candidates/{candidate}/psikotes', [CandidatePsikotesController::class, 'store']);
// a retest waits for the Recruitment Asst. Manager / Manager (UAT 2026-11-30)
Route::post('candidates/{candidate}/psikotes/retest/{keputusan}', [CandidatePsikotesController::class, 'decideRetest'])
	->whereIn('keputusan', ['approve', 'reject']);
Route::post('candidates/{candidate}/psikotes/use', [CandidatePsikotesController::class, 'useResult']);
Route::patch('candidates/{candidate}/psikotes', [CandidatePsikotesController::class, 'update']);
Route::delete('candidates/{candidate}/psikotes/attempt', [CandidatePsikotesController::class, 'cancel']);
Route::post('candidates/{candidate}/psikotes/invitation', [CandidatePsikotesController::class, 'invitation']);
Route::post('candidates/{candidate}/psikotes/reset-login', [CandidatePsikotesController::class, 'resetLogin']);
Route::get('candidates/{candidate}/psikotes/scores/{test}', [CandidatePsikotesController::class, 'score']);
Route::get('candidates/{candidate}/psikotes/images', [CandidatePsikotesController::class, 'images']);
Route::get('candidates/{candidate}/psikotes', [PsikotesScoreController::class, 'getScore']);
Route::get('candidates/{candidate}/psikotes/report', [PsikotesScoreController::class, 'getScoreCheck']);

});
