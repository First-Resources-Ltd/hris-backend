<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Models\PengukuranPsikotesModel;
use App\Recruitment\Models\PesertaPsikotesModel;
use App\Recruitment\Models\PsikotesSesiModel;
use App\Recruitment\Models\SoalPsikotesModel;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Support\CandidatePsikotes;
use Carbon\Carbon;
use DateTime;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class PsikotesScoreController extends BaseController
{
	public function getScore($candidate_id)
	{
		$candidate = TrnCandidateModel::find($candidate_id);

		if (!$candidate) {
			$res["message"] = "Kandidat Tidak Ditemukan";
			$this->jsonFalse($res);
		}

		$peserta = $this->pesertaOnAttempt($candidate->email, ['trnPsikotes' => function ($query) {
			$query->with(['soalPsikotes' => function ($query) {
				$query->with('pertanyaanPsikotes')->with('soalPsikotesDetail.opsi');
			}])->with('trnPsikotesDetail.soalPsikotesDetail.opsi');
		}], $this->candidateAttemptId($candidate));

		$result = [
			"PAPI" => [],
			"CFIT1" => null,
			"CFIT1-count" => null,
			"CFIT2" => null,
			"CFIT2-count" => null,
			"CFIT3" => null,
			"CFIT3-count" => null,
			"CFIT4" => null,
			"CFIT4-count" => null,
			"File" => null
		];

		$papi_opsi = [];
		$cfit2_opsi = [];

		if (isset($peserta["trnPsikotes"])) {
			foreach ($peserta["trnPsikotes"] as $trn) {

				// an answer whose question was deleted, or of a test not counted here, is skipped
				if (!$trn->soalPsikotes || !array_key_exists($trn->soalPsikotes->kode_test, $result)) {
					continue;
				}

				if ($trn->soalPsikotes->kode_test == "PAPI") {
					$answer = $trn->trnPsikotesDetail->first()?->id_soal_detail;
					// no pick = unanswered (null): the row is written without an X
					$answer_idx = $answer === null ? null : array_search($answer , $trn->soalPsikotes->soalPsikotesDetail->pluck('id')->toArray());
					$result[$trn->soalPsikotes->kode_test] [] = $answer_idx;
					$papi_opsi [] = $trn->soalPsikotes->soalPsikotesDetail->pluck('opsi.jawaban')->toArray();
				}
				else {

					$count_answer = 0;

					foreach ($trn->trnPsikotesDetail as $trn_detail) {

						if ($trn->soalPsikotes->kode_test == "CFIT2") {
							$cfit2_opsi[$trn->id_soal][] = [$trn_detail->soalPsikotesDetail?->opsi?->jawaban, $trn_detail->soalPsikotesDetail?->kunci_jawaban];
						}

						if ($trn_detail->soalPsikotesDetail?->kunci_jawaban == "1") {

							if ($trn->soalPsikotes->kode_test == "CFIT1") {
								$count_answer += 1;
							}
							else if ($trn->soalPsikotes->kode_test == "CFIT2") {

								if (count($cfit2_opsi[$trn->id_soal]) >= 2) {
									if ($cfit2_opsi[$trn->id_soal][0][1] == "1" && $cfit2_opsi[$trn->id_soal][1][1] == "1") {
										$count_answer += 1;
									}
								}
							}
							else if ($trn->soalPsikotes->kode_test == "CFIT3") {
								$count_answer += 1;
							}
							else {
								$count_answer += 1;
							}
						}
					}

					if ($result[$trn->soalPsikotes->kode_test] == null) {
						$result[$trn->soalPsikotes->kode_test] = 0;
					}

					if ($result[$trn->soalPsikotes->kode_test.'-count'] == null) {
						$result[$trn->soalPsikotes->kode_test.'-count'] = 0;
					}

					if ($count_answer >= 1) {

						$result[$trn->soalPsikotes->kode_test] += 1;
					}

					$result[$trn->soalPsikotes->kode_test.'-count'] += 1;
				}
			}

			$spreadsheet = new Spreadsheet();
			$sheet1 = $spreadsheet->getActiveSheet();
			$sheet1->setTitle('Hasil Ujian CFIT');

			$sheet1->setCellValue('A1', "CFIT1");

			if ($result["CFIT1"] !== null) {
				$sheet1->setCellValue('B1', $result["CFIT1"].'/'.$result["CFIT1-count"]);
			}
			else {
				$sheet1->setCellValue('B1', "CFIT 1 Belum Dikerjakan");
			}

			$sheet1->setCellValue('A2', "CFIT2");

			if ($result["CFIT2"] !== null) {
				$sheet1->setCellValue('B2', $result["CFIT2"].'/'.$result["CFIT2-count"]);
			}
			else {
				$sheet1->setCellValue('B2', "CFIT 2 Belum Dikerjakan");
			}

			$sheet1->setCellValue('A3', "CFIT3");

			if ($result["CFIT3"] !== null) {
				$sheet1->setCellValue('B3', $result["CFIT3"].'/'.$result["CFIT3-count"]);
			}
			else {
				$sheet1->setCellValue('B3', "CFIT 3 Belum Dikerjakan");
			}

			$sheet1->setCellValue('A4', "CFIT4");

			if ($result["CFIT4"] !== null) {
				$sheet1->setCellValue('B4', $result["CFIT4"].'/'.$result["CFIT4-count"]);
			}
			else {
				$sheet1->setCellValue('B4', "CFIT 4 Belum Dikerjakan");
			}

			$sheet2 = $spreadsheet->createSheet();
			$sheet2->setTitle('Hasil Ujian PAPI');

			if (count($result["PAPI"]) > 0) {
				foreach ($result["PAPI"] as $index => $papi) {

					if ($papi !== null && $papi == 0) {
						$sheet2->mergeCells('A'.(3 * $index + 1).':A'.(3 * $index + 2));
						$sheet2->setCellValue('A'.(3 * $index) + 1, $index + 1);
						$sheet2->setCellValue('B'.(3 * $index) + 1, 'X');
						$sheet2->setCellValue('B'.(3 * $index) + 2, '');
						$sheet2->setCellValue('B'.(3 * $index) + 3, '');
						$sheet2->setCellValue('C'.(3 * $index) + 1, 'a.');
						$sheet2->setCellValue('C'.(3 * $index) + 2, 'b.');
						$sheet2->setCellValue('D'.(3 * $index) + 1, $papi_opsi[$index][0] ?? '');
						$sheet2->setCellValue('D'.(3 * $index) + 2, $papi_opsi[$index][1] ?? '');
					}
					else {
						$sheet2->mergeCells('A'.(3 * $index + 1).':A'.(3 * $index + 2));
						$sheet2->setCellValue('A'.(3 * $index) + 1, $index + 1);
						$sheet2->setCellValue('B'.(3 * $index) + 1, '');
						$sheet2->setCellValue('B'.(3 * $index) + 2, $papi === null ? '' : 'X');
						$sheet2->setCellValue('B'.(3 * $index) + 3, '');
						$sheet2->setCellValue('C'.(3 * $index) + 1, 'a.');
						$sheet2->setCellValue('C'.(3 * $index) + 2, 'b.');
						$sheet2->setCellValue('D'.(3 * $index) + 1, $papi_opsi[$index][0] ?? '');
						$sheet2->setCellValue('D'.(3 * $index) + 2, $papi_opsi[$index][1] ?? '');
					}
				}

				$tempFile = tempnam(sys_get_temp_dir(), 'excel_') . '.xlsx';
				$writer = new Xlsx($spreadsheet);
				$writer->save($tempFile);
				$base64_file = base64_encode(file_get_contents($tempFile));
				unlink($tempFile);
			}
			else {
				$sheet2->setCellValue('A1', "PAPI Belum Dikerjakan");

				$tempFile = tempnam(sys_get_temp_dir(), 'excel_') . '.xlsx';
				$writer = new Xlsx($spreadsheet);
				$writer->save($tempFile);
				$base64_file = base64_encode(file_get_contents($tempFile));
				unlink($tempFile);
			}
		}
		else {
			$spreadsheet = new Spreadsheet();
			$sheet1 = $spreadsheet->getActiveSheet();
			$sheet1->setTitle('Hasil Ujian CFIT');

			$sheet1->setCellValue('A1', "CFIT1");
			$sheet1->setCellValue('A2', "CFIT2");
			$sheet1->setCellValue('A3', "CFIT3");
			$sheet1->setCellValue('A4', "CFIT4");
			$sheet1->setCellValue('B1', "CFIT 1 Belum Dikerjakan");
			$sheet1->setCellValue('B2', "CFIT 2 Belum Dikerjakan");
			$sheet1->setCellValue('B3', "CFIT 3 Belum Dikerjakan");
			$sheet1->setCellValue('B4', "CFIT 4 Belum Dikerjakan");

			$sheet2 = $spreadsheet->createSheet();
			$sheet2->setTitle('Hasil Ujian PAPI');
			$sheet2->setCellValue('A1', "PAPI Belum Dikerjakan");

			$tempFile = tempnam(sys_get_temp_dir(), 'excel_') . '.xlsx';
			$writer = new Xlsx($spreadsheet);
			$writer->save($tempFile);
			$base64_file = base64_encode(file_get_contents($tempFile));
			unlink($tempFile);
		}

		$res["data"] = $base64_file;
		$this->jsonTrue($res);
	}

	public function getScoreCheck($candidate_id)
	{
		$candidate = TrnCandidateModel::find($candidate_id);

		if (!$candidate) {
			$res["message"] = "Kandidat Tidak Ditemukan";
			$this->jsonFalse($res);
		}

		$peserta = $this->pesertaOnAttempt($candidate->email, ['trnPsikotes' => function ($query) {
			$query->with(['soalPsikotes' => function ($query) {
				$query->with('pertanyaanPsikotes')->with('soalPsikotesDetail.opsi');
			}])->with('trnPsikotesDetail.soalPsikotesDetail.opsi');
		}], $this->candidateAttemptId($candidate));

		$result = [
			"PAPI" => [],
			"CFIT1" => null,
			"CFIT1-count" => null,
			"CFIT2" => null,
			"CFIT2-count" => null,
			"CFIT3" => null,
			"CFIT3-count" => null,
			"CFIT4" => null,
			"CFIT4-count" => null,
			"File" => null
		];

		$papi_opsi = [];
		$file_name = [];
		$cfit1_opsi = [];
		$cfit2_opsi = [];
		$cfit3_opsi = [];
		$cfit4_opsi = [];

		if (isset($peserta["trnPsikotes"])) {
			foreach ($peserta["trnPsikotes"] as $trn) {

				// an answer whose question was deleted, or of a test not counted here, is skipped
				if (!$trn->soalPsikotes || !array_key_exists($trn->soalPsikotes->kode_test, $result)) {
					continue;
				}

				if ($trn->soalPsikotes->kode_test == "PAPI") {
					$answer = $trn->trnPsikotesDetail->first()?->id_soal_detail;
					// no pick = unanswered (null): the row is written without an X
					$answer_idx = $answer === null ? null : array_search($answer , $trn->soalPsikotes->soalPsikotesDetail->pluck('id')->toArray());
					$result[$trn->soalPsikotes->kode_test] [] = $answer_idx;
					$papi_opsi [] = $trn->soalPsikotes->soalPsikotesDetail->pluck('opsi.jawaban')->toArray();
				}
				else {

					$count_answer = 0;

					foreach ($trn->trnPsikotesDetail as $trn_detail) {

						if ($trn->soalPsikotes->kode_test == "CFIT1") {
							$cfit1_opsi[] = $trn_detail->soalPsikotesDetail?->opsi?->jawaban;
						}
						else if ($trn->soalPsikotes->kode_test == "CFIT2") {
							$cfit2_opsi[$trn->id_soal][] = [$trn_detail->soalPsikotesDetail?->opsi?->jawaban, $trn_detail->soalPsikotesDetail?->kunci_jawaban];
						}
						else if ($trn->soalPsikotes->kode_test == "CFIT3") {
							$cfit3_opsi[] = $trn_detail->soalPsikotesDetail?->opsi?->jawaban;
						}
						else {
							$cfit4_opsi[] = $trn_detail->soalPsikotesDetail?->opsi?->jawaban;
						}

						if ($trn_detail->soalPsikotesDetail?->kunci_jawaban == "1") {

							if ($trn->soalPsikotes->kode_test == "CFIT1") {
								$count_answer += 1;
							}
							else if ($trn->soalPsikotes->kode_test == "CFIT2") {

								if (count($cfit2_opsi[$trn->id_soal]) >= 2) {
									if ($cfit2_opsi[$trn->id_soal][0][1] == "1" && $cfit2_opsi[$trn->id_soal][1][1] == "1") {
										$count_answer += 1;
									}
								}
							}
							else if ($trn->soalPsikotes->kode_test == "CFIT3") {
								$count_answer += 1;
							}
							else {
								$count_answer += 1;
							}
						}
					}

					if ($result[$trn->soalPsikotes->kode_test] == null) {
						$result[$trn->soalPsikotes->kode_test] = 0;
					}

					if ($result[$trn->soalPsikotes->kode_test.'-count'] == null) {
						$result[$trn->soalPsikotes->kode_test.'-count'] = 0;
					}

					if ($count_answer >= 1) {

						$result[$trn->soalPsikotes->kode_test] += 1;
					}

					$result[$trn->soalPsikotes->kode_test.'-count'] += 1;
				}
			}

			$spreadsheet = new Spreadsheet();
			$sheet1 = $spreadsheet->getActiveSheet();
			$sheet1->setTitle('Hasil Ujian CFIT');

			$sheet1->setCellValue('A1', "CFIT1");

			$addition = 0;
			// the option images are written to the temp folder (not the working directory, public/) and deleted after the export
			$tmp_dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR;

			if ($result["CFIT1"] !== null) {

				foreach ($cfit1_opsi as $index => $opsi) {
					if ($opsi === null) {
						continue;
					}

					$image_data = base64_decode($opsi);
					file_put_contents($tmp_dir.$candidate_id."CFIT1-".$index."-Opsi.jpg", $image_data);
					$file_name[] = $tmp_dir.$candidate_id."CFIT1-".$index."-Opsi.jpg";

					$drawing = new Drawing();
					$drawing->setName("CFIT1-".$index."-Opsi");
					$drawing->setDescription("CFIT1-".$index."-Opsi");
					$drawing->setPath($tmp_dir.$candidate_id."CFIT1-".$index."-Opsi.jpg");
					$drawing->setHeight(100);
					$drawing->setCoordinates('A'. $index * 6 + 2);
					$drawing->setWorksheet($sheet1);

				}

				$addition += count($cfit1_opsi) * 6 + 2;

			}
			else {
				$sheet1->setCellValue('A2', "CFIT 1 Belum Dikerjakan");
				$addition += 4;
			}

			$sheet1->setCellValue('A'.$addition, "CFIT2");

			if ($result["CFIT2"] !== null) {

				$cfit2_opsi = array_values($cfit2_opsi);

				foreach ($cfit2_opsi as $index => $opsi) {

					if (isset($opsi[0][0])) {
						$image_data = base64_decode($opsi[0][0]);
						file_put_contents($tmp_dir.$candidate_id."CFIT2-".$index."-Opsi1.jpg", $image_data);
						$file_name[] = $tmp_dir.$candidate_id."CFIT2-".$index."-Opsi1.jpg";

						$drawing = new Drawing();
						$drawing->setName("CFIT2-".$index."-Opsi1");
						$drawing->setDescription("CFIT2-".$index."-Opsi1");
						$drawing->setPath($tmp_dir.$candidate_id."CFIT2-".$index."-Opsi1.jpg");
						$drawing->setHeight(100);
						$drawing->setCoordinates('A'. $index * 6 + 1 + $addition);
						$drawing->setWorksheet($sheet1);
					}

					if (isset($opsi[1][0])) {
						$image_data = base64_decode($opsi[1][0]);
						file_put_contents($tmp_dir.$candidate_id."CFIT2-".$index."-Opsi2.jpg", $image_data);
						$file_name[] = $tmp_dir.$candidate_id."CFIT2-".$index."-Opsi2.jpg";

						$drawing = new Drawing();
						$drawing->setName("CFIT2-".$index."-Opsi2");
						$drawing->setDescription("CFIT2-".$index."-Opsi2");
						$drawing->setPath($tmp_dir.$candidate_id."CFIT2-".$index."-Opsi2.jpg");
						$drawing->setHeight(100);
						$drawing->setCoordinates('C'. $index * 6 + 1 + $addition);
						$drawing->setWorksheet($sheet1);
					}

				}

				$addition += count($cfit2_opsi) * 6 + 1;
			}
			else {
				$sheet1->setCellValue('A'.$addition + 1, "CFIT 2 Belum Dikerjakan");
				$addition += 3;
			}

			$sheet1->setCellValue('A'.$addition, "CFIT3");

			if ($result["CFIT3"] !== null) {

				foreach ($cfit3_opsi as $index => $opsi) {
					if ($opsi === null) {
						continue;
					}
					$image_data = base64_decode($opsi);
					file_put_contents($tmp_dir.$candidate_id."CFIT3-".$index."-Opsi.jpg", $image_data);
					$file_name[] = $tmp_dir.$candidate_id."CFIT3-".$index."-Opsi.jpg";

					$drawing = new Drawing();
					$drawing->setName("CFIT3-".$index."-Opsi");
					$drawing->setDescription("CFIT3-".$index."-Opsi");
					$drawing->setPath($tmp_dir.$candidate_id."CFIT3-".$index."-Opsi.jpg");
					$drawing->setHeight(100);
					$drawing->setCoordinates('A'. $index * 6 + 1 + $addition);
					$drawing->setWorksheet($sheet1);
				}

				$addition += count($cfit3_opsi) * 6 + 1;

			}
			else {
				$sheet1->setCellValue('A'.$addition + 1, "CFIT 3 Belum Dikerjakan");
				$addition += 3;
			}

			$sheet1->setCellValue('A'.$addition, "CFIT4");

			if ($result["CFIT4"] !== null) {
				foreach ($cfit4_opsi as $index => $opsi) {
					if ($opsi === null) {
						continue;
					}
					$image_data = base64_decode($opsi);
					file_put_contents($tmp_dir.$candidate_id."CFIT4-".$index."-Opsi.jpg", $image_data);
					$file_name[] = $tmp_dir.$candidate_id."CFIT4-".$index."-Opsi.jpg";

					$drawing = new Drawing();
					$drawing->setName("CFIT4-".$index."-Opsi");
					$drawing->setDescription("CFIT4-".$index."-Opsi");
					$drawing->setPath($tmp_dir.$candidate_id."CFIT4-".$index."-Opsi.jpg");
					$drawing->setHeight(100);
					$drawing->setCoordinates('A'. $index * 6 + 1 + $addition);
					$drawing->setWorksheet($sheet1);
				}
			}
			else {
				$sheet1->setCellValue('A'.$addition + 1, "CFIT 4 Belum Dikerjakan");
			}

			$sheet2 = $spreadsheet->createSheet();
			$sheet2->setTitle('Hasil Ujian PAPI');

			if (count($result["PAPI"]) > 0) {
				foreach ($result["PAPI"] as $index => $papi) {

					if ($papi !== null && $papi == 0) {
						$sheet2->mergeCells('A'.(3 * $index + 1).':A'.(3 * $index + 2));
						$sheet2->setCellValue('A'.(3 * $index) + 1, $index + 1);
						$sheet2->setCellValue('B'.(3 * $index) + 1, 'X');
						$sheet2->setCellValue('B'.(3 * $index) + 2, '');
						$sheet2->setCellValue('B'.(3 * $index) + 3, '');
						$sheet2->setCellValue('C'.(3 * $index) + 1, 'a.');
						$sheet2->setCellValue('C'.(3 * $index) + 2, 'b.');
						$sheet2->setCellValue('D'.(3 * $index) + 1, $papi_opsi[$index][0] ?? '');
						$sheet2->setCellValue('D'.(3 * $index) + 2, $papi_opsi[$index][1] ?? '');
					}
					else {
						$sheet2->mergeCells('A'.(3 * $index + 1).':A'.(3 * $index + 2));
						$sheet2->setCellValue('A'.(3 * $index) + 1, $index + 1);
						$sheet2->setCellValue('B'.(3 * $index) + 1, '');
						$sheet2->setCellValue('B'.(3 * $index) + 2, $papi === null ? '' : 'X');
						$sheet2->setCellValue('B'.(3 * $index) + 3, '');
						$sheet2->setCellValue('C'.(3 * $index) + 1, 'a.');
						$sheet2->setCellValue('C'.(3 * $index) + 2, 'b.');
						$sheet2->setCellValue('D'.(3 * $index) + 1, $papi_opsi[$index][0] ?? '');
						$sheet2->setCellValue('D'.(3 * $index) + 2, $papi_opsi[$index][1] ?? '');
					}
				}

				$tempFile = tempnam(sys_get_temp_dir(), 'excel_') . '.xlsx';
				$writer = new Xlsx($spreadsheet);
				$writer->save($tempFile);
				$base64_file = base64_encode(file_get_contents($tempFile));
				unlink($tempFile);
			}
			else {
				$sheet2->setCellValue('A1', "PAPI Belum Dikerjakan");

				$tempFile = tempnam(sys_get_temp_dir(), 'excel_') . '.xlsx';
				$writer = new Xlsx($spreadsheet);
				$writer->save($tempFile);
				$base64_file = base64_encode(file_get_contents($tempFile));
				unlink($tempFile);
			}
		}
		else {
			$spreadsheet = new Spreadsheet();
			$sheet1 = $spreadsheet->getActiveSheet();
			$sheet1->setTitle('Hasil Ujian CFIT');

			$sheet1->setCellValue('A1', "CFIT1");
			$sheet1->setCellValue('A2', "CFIT2");
			$sheet1->setCellValue('A3', "CFIT3");
			$sheet1->setCellValue('A4', "CFIT4");
			$sheet1->setCellValue('B1', "CFIT 1 Belum Dikerjakan");
			$sheet1->setCellValue('B2', "CFIT 2 Belum Dikerjakan");
			$sheet1->setCellValue('B3', "CFIT 3 Belum Dikerjakan");
			$sheet1->setCellValue('B4', "CFIT 4 Belum Dikerjakan");

			$sheet2 = $spreadsheet->createSheet();
			$sheet2->setTitle('Hasil Ujian PAPI');
			$sheet2->setCellValue('A1', "PAPI Belum Dikerjakan");

			$tempFile = tempnam(sys_get_temp_dir(), 'excel_') . '.xlsx';
			$writer = new Xlsx($spreadsheet);
			$writer->save($tempFile);
			$base64_file = base64_encode(file_get_contents($tempFile));
			unlink($tempFile);
		}

		foreach ($file_name as $name) {
			unlink($name);
		}

		$res["data"] = $base64_file;
		$this->jsonTrue($res);
	}

	/** The position on the report: the batch's name, or for a recruitment candidate (no batch) the PTK's position. */
	private function positionOf(PesertaPsikotesModel $peserta): ?string
	{
		if ($peserta->batch) return $peserta->batch->nama;
		$candidate = $peserta->kode_candidate ? TrnCandidateModel::find($peserta->kode_candidate) : null;

		return $candidate ? \App\Recruitment\Support\CandidateEmails::position($candidate) : null;
	}

	/**
	 * The participant by email with the answers of one attempt only: $sesiId (an attempt of this account), else ?attempt=, else the
	 * latest. Its data diri (once filled in that attempt), batch and candidate are read from that attempt, so the scores and the
	 * report are of that attempt. Null: no account, or the attempt is not the account's.
	 */
	private function pesertaOnAttempt(?string $email, array $with, $sesiId = null): ?PesertaPsikotesModel
	{
		$peserta = $email ? PesertaPsikotesModel::where('email', $email)->first() : null;
		if (!$peserta) return null;
		$sesiId = $sesiId ?: request()->query('attempt');
		$sesi = $sesiId ? PsikotesSesiModel::where('id_peserta', $peserta->id)->find($sesiId) : $peserta->latestAttempt();
		if (!$sesi) return null;

		$constrained = [];
		foreach ($with as $relation => $constraint) {
			if (is_int($relation)) {
				$constrained[] = $constraint;
				continue;
			}
			$constrained[$relation] = in_array($relation, ['trnPsikotes', 'trnPsikotesIsi'], true)
				? function ($query) use ($constraint, $sesi) {
					$constraint($query->where($query->getModel()->getTable() . '.id_sesi', $sesi->id));
				}
				: $constraint;
		}
		$peserta->load($constrained);

		if ($sesi->tanggal_tes) {
			foreach (['tanggal_tes', 'umur', 'level_edukasi', 'status_pernikahan', 'posisi', 'poh'] as $field) {
				$peserta->{$field} = $sesi->{$field};
			}
		}
		$peserta->kode_candidate = $sesi->kode_candidate;
		$peserta->setRelation('batch', $sesi->batch);
		$peserta->setRelation('sesi', $sesi);

		return $peserta;
	}

	/** ?attempt= (an attempt of the candidate's email), else the attempt the candidate's Psychotest step uses. */
	private function candidateAttemptId(TrnCandidateModel $candidate): ?int
	{
		$id = request()->query('attempt') ?: CandidatePsikotes::attempt($candidate)?->id;

		return $id ? (int) $id : null;
	}

	/**
	 * Limits a batch search's answers to the latest attempt of each participant (old attempts are history, not summed in).
	 * @return \Closure the eager-load constraint wrapping $constraint
	 */
	private static function onLatestAttempt(\Closure $constraint): \Closure
	{
		return function ($query) use ($constraint) {
			$table = $query->getModel()->getTable();
			$sesi = (new PsikotesSesiModel)->getTable();
			$constraint($query->whereRaw("$table.id_sesi = (SELECT MAX(a.id) FROM $sesi a WHERE a.id_peserta = $table.id_peserta)"));
		};
	}

	public function getTestScore($email, $test_type, $sesiId = null)
	{

		$res = [];

		$peserta = $this->pesertaOnAttempt($email, ['trnPsikotes' => function ($query) {
			$query->with('soalPsikotes.soalPsikotesDetail.opsi')->with('trnPsikotesDetail.soalPsikotesDetail');
		}, 'trnPsikotesIsi' => function ($query) {
			$query->with('soalPsikotes')->with('trnPsikotesDetail.soalPsikotesDetail');
		}], $sesiId);

		if (!$peserta) {
			$res["message"] = "Peserta psikotes tidak ditemukan";
			$this->jsonFalse($res);
		}

		$pengukuran_all = PengukuranPsikotesModel::get();

		if (strtoupper($test_type) == "PAPI" || strtoupper($test_type) == "CFIT" || strtoupper($test_type) == "REPORT") {
			$result = [
				"PAPI" => [
					"N" => 0,
					"G" => 0,
					"A" => 0,
					"L" => 0,
					"P" => 0,
					"I" => 0,
					"T" => 0,
					"V" => 0,
					"X" => 0,
					"S" => 0,
					"B" => 0,
					"O" => 0,
					"C" => 0,
					"D" => 0,
					"R" => 0,
					"Z" => 0,
					"E" => 0,
					"K" => 0,
					"F" => 0,
					"W" => 0
				],
				"PAPI-count" => 0,
				"CFIT1" => 0,
				"CFIT1-count" => 0,
				"CFIT2" => 0,
				"CFIT2-count" => 0,
				"CFIT3" => 0,
				"CFIT3-count" => 0,
				"CFIT4" => 0,
				"CFIT4-count" => 0,
			];

			$cfit2_opsi = [];

			foreach ($peserta["trnPsikotes"] as $trn) {

				// an answer whose question was deleted, or of a test not counted here, is skipped
				if (!$trn->soalPsikotes || !array_key_exists($trn->soalPsikotes->kode_test, $result)) {
					continue;
				}

				if ($trn->soalPsikotes->kode_test == "PAPI") {
					$kunci = $trn->trnPsikotesDetail->first()?->soalPsikotesDetail?->kunci_jawaban;

					// an unanswered question or an unknown PAPI key is not counted
					if (!isset($result["PAPI"][$kunci])) {
						continue;
					}

					$result["PAPI"][$kunci] += 1;
					$result["PAPI-count"] += 1;
				}
				else {

					$count_answer = 0;

					foreach ($trn->trnPsikotesDetail as $trn_detail) {

						if ($trn_detail->soalPsikotesDetail?->kunci_jawaban == "1") {
							if ($trn->soalPsikotes->kode_test != "CFIT2") {
								$count_answer += 1;
							}
							else {
								$cfit2_opsi[$trn->id_soal][] = [$trn_detail->soalPsikotesDetail?->opsi?->jawaban, $trn_detail->soalPsikotesDetail?->kunci_jawaban];

								if (count($cfit2_opsi[$trn->id_soal]) >= 2) {
									if ($cfit2_opsi[$trn->id_soal][0][1] == "1" && $cfit2_opsi[$trn->id_soal][1][1] == "1") {
										$count_answer += 1;
									}
								}
							}
						}
					}

					if ($count_answer >= 1) {

						$result[$trn->soalPsikotes->kode_test] += 1;
					}

					$result[$trn->soalPsikotes->kode_test.'-count'] += 1;
				}
			}

			if ($result["PAPI-count"] == 0 && $result["CFIT1-count"] == 0 && $result["CFIT2-count"] == 0 && $result["CFIT3-count"] == 0 && $result["CFIT4-count"] == 0 && strtoupper($test_type) != "REPORT") {
				$res["message"] = "Psikotes belum dikerjakan kandidat";
				$this->jsonFalse($res);
			}

			$tanggal_lahir = new DateTime($peserta->tanggal_lahir);
			$now = new DateTime();

			if (strtoupper($test_type) == "PAPI" || strtoupper($test_type) == "REPORT") {

				$papi_pengukuran = $pengukuran_all->filter(function ($item) {
					return $item->kepribadian != null;
				});

				$papi_keys = array_keys($result["PAPI"]);

				$papi_score = [];

				foreach ($papi_keys as $key) {

					$pengukuran = ($papi_pengukuran->filter(function ($item) use ($key, $test_type) {
						if (strtoupper($test_type) == "REPORT") {
							return $item->kepribadian == $key."-RP";
						}
						else {
							return $item->kepribadian == $key;
						}
					})->sortByDesc('min_value'))->values();

					foreach ($pengukuran as $p_index => $p) {
						if ($result["PAPI"][$key] >= $p["min_value"]) {

							if (strtoupper($test_type) == "REPORT") {
								$find = array_search($p["title"], array_column($papi_score, 'title'));
							}
							else {
								$find = array_search($p["group"], array_column($papi_score, 'group'));
							}

							if (strtoupper($test_type) == "REPORT") {

								if ($p_index > 0 && $p_index < count($pengukuran) - 1 && $key != "G" && $key != "A" && $key != "L" && $key != "P") {
									break;
								}

								if ($find === false) {
									$papi_score[] = [
										"title" => $p["title"],
										"subtitle" => ucwords(strtolower($p["group"])),
										"description" => []
									];

									$find = count($papi_score) - 1;
								}

								$papi_score[$find]["description"][] = $p["deskripsi"];

								break;
							}
							else {
								if ($find === false || $p["group"] == "SOCIAL NATURE" && count($papi_score[$find]["detail"]) >= 2 && !isset($papi_score[$find+1]["group"])) {
									$papi_score[] = [
										"group" => $p["group"],
										"detail" => []
									];

									$find = count($papi_score) - 1;
								}

								if ($p["group"] == "SOCIAL NATURE" && count($papi_score[$find]["detail"]) >= 2) {
									$find += 1;
								}

								$papi_score[$find]["detail"][] = [
									"kepribadian" => $p["kepribadian"],
									"value" => $result["PAPI"][$key],
									"title" => $p["title"],
									"deskripsi" => $p["deskripsi"]
								];
								break;
							}
						}
					}
				}

				if (strtoupper($test_type) == "REPORT") {

					if ($result["PAPI-count"] <= 0) {
						$res["data"] = [
							"nama" => $peserta->nama_lengkap,
							"date" => date('d-M-Y', strtotime($peserta->tanggal_tes)),
							"age" => $tanggal_lahir->diff($now)->y,
							"gender" => $peserta->gender == "Pria" ? "Male" : "Female",
							"education_level" => $peserta->level_edukasi,
							"jabatan" => $this->positionOf($peserta),
							"PAPI" => null,
						];
					}
					else {
						$res["data"] = [
							"nama" => $peserta->nama_lengkap,
							"date" => date('d-M-Y', strtotime($peserta->tanggal_tes)),
							"age" => $tanggal_lahir->diff($now)->y,
							"gender" => $peserta->gender == "Pria" ? "Male" : "Female",
							"education_level" => $peserta->level_edukasi,
							"jabatan" => $this->positionOf($peserta),
							"PAPI" => $papi_score,
						];
					}
				}
				else {
					$res["data"] = [
						"nama" => $peserta->nama_lengkap,
						"date" => date('d-M-Y', strtotime($peserta->tanggal_tes)),
						"age" => $tanggal_lahir->diff($now)->y,
						"gender" => $peserta->gender == "Pria" ? "Male" : "Female",
						"education_level" => $peserta->level_edukasi,
						"PAPI_keys" => $papi_keys,
						"PAPI_value" => array_values($result["PAPI"]),
						"PAPI_score" => $papi_score,
					];
					$this->jsonTrue($res);
				}
			}
			if (strtoupper($test_type) == "CFIT" || strtoupper($test_type) == "REPORT") {
				$cfit_score = [
					"total_score" => $result["CFIT1"] + $result["CFIT2"] + $result["CFIT3"] + $result["CFIT4"],
					"iq" => 0,
					"klasifikasi" => "",
					"deskripsi" => "",
					"detail" => []
				];

				$cfit_keys = [
					"CFIT1",
					"CFIT2",
					"CFIT3",
					"CFIT4"
				];

				$pengukuran = $pengukuran_all->filter(function ($item) {
					return $item->group == "IQ";
				})->sortByDesc('min_value');

				foreach ($pengukuran as $p) {

					if ($cfit_score["total_score"] >= $p["min_value"]) {
						$cfit_score["iq"] = (int) $p["title"];
						$cfit_score["deskripsi"] = $p["deskripsi"];
						break;
					}
				}

				$pengukuran = $pengukuran_all->filter(function ($item) {
					return $item->group == "CFITtotal";
				})->sortByDesc('min_value');

				foreach ($pengukuran as $p) {

					if ($cfit_score["iq"] >= $p["min_value"]) {
						$cfit_score["klasifikasi"] = $p["title"];
						break;
					}

				}

				foreach ($cfit_keys as $key) {
					$pengukuran = $pengukuran_all->filter(function ($item) use ($key) {
						return $item->group == $key;
					})->sortByDesc('min_value');

					foreach ($pengukuran as $p) {

						if ($result[$key] >= $p["min_value"]) {
							$cfit_score["detail"][] = [
								"group" => $key,
								"value" => $result[$key],
								"title" => $p["title"],
								"deskripsi" => $p["deskripsi"]
							];

							if ($key == "CFIT1") {
								$cfit_score["detail"][count($cfit_score["detail"]) - 1]["color"] = ($result[$key] >= 11 ? "blue" : ($result[$key] >= 7 ? "green" : ($result[$key] >= 4 ? "yellow" : "red")));
							}
							else if ($key == "CFIT2") {
								$cfit_score["detail"][count($cfit_score["detail"]) - 1]["color"] = ($result[$key] >= 12 ? "blue" : ($result[$key] >= 7 ? "green" : ($result[$key] >= 4 ? "yellow" : "red")));
							}
							else if ($key == "CFIT3") {
								$cfit_score["detail"][count($cfit_score["detail"]) - 1]["color"] = ($result[$key] >= 11 ? "blue" : ($result[$key] >= 7 ? "green" : ($result[$key] >= 4 ? "yellow" : "red")));
							}
							else {
								$cfit_score["detail"][count($cfit_score["detail"]) - 1]["color"] = ($result[$key] >= 9 ? "blue" : ($result[$key] >= 7 ? "green" : ($result[$key] >= 4 ? "yellow" : "red")));
							}
							break;
						}
					}
				}

				########## Report
				if (strtoupper($test_type) == "REPORT") {

					if ($result["CFIT1-count"] == 0 || $result["CFIT2-count"] == 0 || $result["CFIT3-count"] == 0 || $result["CFIT4-count"] == 0) {
						$res["data"]["CFIT"] = null;
					}
					else {
						$text = $peserta->nama_lengkap.' '.preg_replace_callback('/\b[A-Z]/', fn($match) => strtolower($match[0]), $cfit_score["deskripsi"]);
						$bagus = [];
						$sedang = [];
						$buruk = [];

						foreach ($cfit_score["detail"] as $detail) {
							if ($detail["color"] == "blue" || $detail["color"] == "green") {
								$bagus[] = [
									"value" => $detail["value"],
									"deskripsi" => $detail["deskripsi"]
								];
							}
							else if ($detail["color"] == "yellow") {
								$sedang[] = [
									"value" => $detail["value"],
									"deskripsi" => $detail["deskripsi"]
								];
							}
							else {
								$buruk[] = [
									"value" => $detail["value"],
									"deskripsi" => $detail["deskripsi"]
								];
							}
						}

						usort($bagus, function ($a, $b) {
							return $b['value'] <=> $a['value'];
						});

						usort($sedang, function ($a, $b) {
							return $b['value'] <=> $a['value'];
						});

						usort($buruk, function ($a, $b) {
							return $b['value'] <=> $a['value'];
						});

						$text = $text." Kandidat";

						foreach ($bagus as $index => $t) {
							if ($index == 0 && count($bagus) - 1 == 0) {
								$text = $text." ".preg_replace_callback('/\b[A-Z]/', fn($match) => strtolower($match[0]), $t["deskripsi"]);
							}
							else if ($index == 0) {
								$text = $text." ".preg_replace_callback('/\b[A-Z]/', fn($match) => strtolower($match[0]), rtrim($t["deskripsi"], '.'));
							}
							else if ($index == count($bagus) - 1 && count($bagus) == 2) {
								$text = $text." dan ".preg_replace_callback('/\b[A-Z]/', fn($match) => strtolower($match[0]), $t["deskripsi"]);
							}
							else if ($index == count($bagus) - 1) {
								$text = $text.", dan ".preg_replace_callback('/\b[A-Z]/', fn($match) => strtolower($match[0]), $t["deskripsi"]);
							}
							else {
								$text = $text.", ".preg_replace_callback('/\b[A-Z]/', fn($match) => strtolower($match[0]), rtrim($t["deskripsi"], '.'));
							}
						}

						if (count($bagus) != 0) {
							$text = $text." Namun, kandidat";
						}

						foreach ($sedang as $index => $t) {
							if ($index == 0 && count($sedang) - 1 == 0) {
								$text = $text." ".preg_replace_callback('/\b[A-Z]/', fn($match) => strtolower($match[0]), $t["deskripsi"]);
							}
							else if ($index == 0) {
								$text = $text." ".preg_replace_callback('/\b[A-Z]/', fn($match) => strtolower($match[0]), rtrim($t["deskripsi"], '.'));
							}
							else if ($index == count($sedang) - 1 && count($sedang) == 2) {
								$text = $text." dan ".preg_replace_callback('/\b[A-Z]/', fn($match) => strtolower($match[0]), $t["deskripsi"]);
							}
							else if ($index == count($sedang) - 1) {
								$text = $text.", dan ".preg_replace_callback('/\b[A-Z]/', fn($match) => strtolower($match[0]), $t["deskripsi"]);
							}
							else {
								$text = $text.", ".preg_replace_callback('/\b[A-Z]/', fn($match) => strtolower($match[0]), rtrim($t["deskripsi"], '.'));
							}
						}

						if ((count($bagus) != 0 || count($sedang) != 0) && count($buruk)) {
							$text = $text." Selain itu, kandidat";
						}

						foreach ($buruk as $index => $t) {
							if ($index == 0 && count($buruk) - 1 == 0) {
								$text = $text." ".preg_replace_callback('/\b[A-Z]/', fn($match) => strtolower($match[0]), $t["deskripsi"]);
							}
							else if ($index == 0) {
								$text = $text." ".preg_replace_callback('/\b[A-Z]/', fn($match) => strtolower($match[0]), rtrim($t["deskripsi"], '.'));
							}
							else if ($index == count($buruk) - 1 && count($buruk) == 2) {
								$text = $text." dan ".preg_replace_callback('/\b[A-Z]/', fn($match) => strtolower($match[0]), $t["deskripsi"]);
							}
							else if ($index == count($buruk) - 1) {
								$text = $text.", dan ".preg_replace_callback('/\b[A-Z]/', fn($match) => strtolower($match[0]), $t["deskripsi"]);
							}
							else {
								$text = $text.", ".preg_replace_callback('/\b[A-Z]/', fn($match) => strtolower($match[0]), rtrim($t["deskripsi"], '.'));
							}
						}

						$res["data"]["CFIT"] = [
							"iq" => $cfit_score["iq"],
							"klasifikasi" => $cfit_score["klasifikasi"],
							"text" => $text
						];
					}
				}

				##########
				else {
					$res["data"] = [
						"nama" => $peserta->nama_lengkap,
						"date" => date('d-M-Y', strtotime($peserta->tanggal_tes)),
						"dob" => date('d-M-Y', strtotime($peserta->tanggal_lahir)),
						"age" => $tanggal_lahir->diff($now)->y,
						"gender" => $peserta->gender == "Pria" ? "Male" : "Female",
						"education_level" => $peserta->level_edukasi,
						"status_pernikahan" => ucwords($peserta->status_pernikahan),
						"posisi" => $this->positionOf($peserta),
						"poh" => ucwords($peserta->poh),
						"score" => $cfit_score
					];
					$this->jsonTrue($res);
				}
			}
		}
		if (strtoupper($test_type) == "KPL" || strtoupper($test_type) == "REPORT") {

			$soal_limit = SoalPsikotesModel::whereHas('soalPsikotesDetail', function ($query) {
				$query->where('kunci_jawaban', '-');
			})->where('kode_test', "KPL")->get();

			$result = [];

			foreach ($soal_limit as $index => $limit) {
				$result[] = [
					"limit_id" => $limit->id,
					"correct" => 0,
					"wrong" => 0,
					"skipped" => 0,
					"total" => 0,
					"line" => $index + 1,
				];
			}

			$last_index = -1;
			$curr_line = -1;

			$trn_psikotes = $peserta["trnPsikotesIsi"]->filter(function ($item) {
				return $item->soalPsikotes?->kode_test == "KPL";
			})->sortBy('id_soal')->values();

			foreach ($trn_psikotes as $trn) {

				// an answer outside the known lines is skipped
				if (!isset($result[(int) (($trn->id_soal - 158) / 61)])) {
					continue;
				}

				$count = 0;
				$count_total = 0;

				foreach ($trn->trnPsikotesDetail as $trn_detail) {
					if ($trn_detail->jawaban == $trn_detail->soalPsikotesDetail?->kunci_jawaban) {
						$count++;
					}
					$count_total++;
				}

				if ($count >= $count_total) {
					$result[(int) (($trn->id_soal - 158) / 61)]["correct"] += 1;
					$result[(int) (($trn->id_soal - 158) / 61)]["total"] += 1;
				}
				else {
					$result[(int) (($trn->id_soal - 158) / 61)]["wrong"] += 1;
					$result[(int) (($trn->id_soal - 158) / 61)]["total"] += 1;
				}

				## Last index yang diberikan rumus berikut dikarenakan untuk pembatasan soal pertama
				if ($curr_line == -1 || $curr_line < (int) (($trn->id_soal - 158) / 61)) {
					$curr_line = (int) (($trn->id_soal - 158) / 61);
					$last_index = 159 + 61 * $curr_line;
				}

				if ($last_index == -1) {
					$last_index = $trn->id_soal;
				}

				$curr_index = $trn->id_soal;

				## kondisi kedua itu untuk kalau misalnya dia keskip dari bawah

				if ($curr_index-1 > $last_index && $curr_line == (int) (($trn->id_soal - 158) / 61) || $curr_index - 1 == $last_index && $result[(int) (($trn->id_soal - 158) / 61)]["total"] == 1 && $last_index == 159 + 61 * $curr_line) {

					if ($curr_index - 1 == $last_index && $result[(int) (($trn->id_soal - 158) / 61)]["total"] == 1 && $last_index == 159 + 61 * $curr_line) {
						$result[($trn->id_soal - 158) / 61]["skipped"] += $curr_index - $last_index;
						$result[($trn->id_soal - 158) / 61]["total"] += $curr_index - $last_index;
					}
					else {
						$result[($trn->id_soal - 158) / 61]["skipped"] += $curr_index - $last_index - 1;
						$result[($trn->id_soal - 158) / 61]["total"] += $curr_index - $last_index - 1;
					}
					$last_index = $curr_index;
				}

				if ($curr_index-1 == $last_index) {
					$last_index = $curr_index;
				}

			}

			$kpl_stats = [
				"panker" => 0,
				"hanker" => 0,
				"tianker" => 0,
				"janker" => 0
			];

			## Tianker / Ketelitian
			$kpl_stats["tianker"] = array_sum(array_column($result, 'wrong')) + array_sum(array_column($result, 'skipped'));

			## Panker / Kecepatan
			if (count($result) == 0) {
				$kpl_stats["panker"] = 0;
			}
			else {
				$kpl_stats["panker"] = (double) number_format(array_sum(array_column($result, 'total')) / count($result), 3);
			}

			## Janker / Keajegan
			if (count($result) == 0) {
				$max = 0;
				$min = 0;
			}
			else {
				$max = max(array_column($result, 'correct'));
				$min = min(array_column($result, 'correct'));
			}

			$kpl_stats["janker"] = (double) number_format($max - $min, 3);

			## Hanker / Ketahanan
			if (count($result) == 0) {
				$kpl_stats["hanker"] = 0;
				$x = [];
				$y = [];
			}
			else {
				$x = array_column($result, 'line');
				$y = array_column($result, 'correct');
				$sum_x = array_sum($x);
				$sum_y = array_sum($y);
				$sum_xy = array_sum(array_map(fn($xi, $yi) => $xi * $yi, $x, $y));
				$sum_x_squared = array_sum(array_map(fn($xi) => $xi * $xi, $x));
				// one line gives no slope (division by zero)
				$denominator = count($x) * $sum_x_squared - $sum_x ** 2;
				$b = $denominator == 0 ? 0 : (count($x) * $sum_xy - $sum_x * $sum_y) / $denominator;
				$kpl_stats["hanker"] = (double) number_format(((double) max($y) - $b * (array_search(max($y), $y) + 1)) - ((double) min($y) - $b * (array_search(min($y), $y) + 1)), 3);
			}

			$kpl_score = [];

			foreach(array_keys($kpl_stats) as $key) {

				$kpl_pengukuran = $pengukuran_all->filter(function ($item) use ($key) {
					return $item->title == strtoupper($key);
				})->sortByDesc('min_value');

				foreach ($kpl_pengukuran as $p) {
					if ($kpl_stats[$key] >= $p->min_value) {
						$kpl_score[] = [
							"title" => ucwords($key)."/".($key == "panker" ? "Kecepatan" : ($key == "hanker" ? "Daya" : ($key == "tianker" ? "Ketelitian" : "Keajegan")))." Kerja",
							"description" => [
								number_format($kpl_stats[$key], 3, ',', ','). " ". ($key == "panker" ? "jawaban/jalur" : ($key == "hanker" ? "koefisien kapabilitas intrinsik" : ($key == "tianker" ? "kesilapan jawaban" : "rata-rata perbedaan setiap jalur"))),
								"Predikat : ". $p->deskripsi
							]
						];
						break;
					}
				}
			}

			if (strtoupper($test_type) == "REPORT") {

				if (count($trn_psikotes) <= 0) {
					$res["data"]["KPL"] = null;
				}
				else {
					$res["data"]["KPL"] = $kpl_score;
				}

			}
			else {
				$mean = (double) number_format($y ? (max($y) + min($y)) / 2 : 0, 2);
				$res["data"] = [
					"nama" => $peserta->nama_lengkap,
					"date" => date('d-M-Y', strtotime($peserta->tanggal_tes)),
					"dob" => date('d-M-Y', strtotime($peserta->tanggal_lahir)),
					"education_level" => $peserta->level_edukasi,
					"score" => $kpl_score,
					"jalur" => $x,
					"total" => array_column($result, 'total'),
					"correct" => $y,
					"wrong" => array_column($result, 'wrong'),
					"skipped" => array_column($result, 'skipped'),
					"mean" => $mean,
				];
				$this->jsonTrue($res);
			}


		}
		if (strtoupper($test_type) == "IST" || strtoupper($test_type) == "REPORT") {

			$trn_psikotes = $peserta["trnPsikotesIsi"]->filter(function ($item) {
				return $item->soalPsikotes?->kode_test == "IST-RA" || $item->soalPsikotes?->kode_test == "IST-ZR";
			});

			$score = [
				"IST-RA" => 0,
				"IST-RA_count" => 0,
				"IST-ZR" => 0,
				"IST-ZR_count" => 0
			];

			foreach ($trn_psikotes as $trn) {

				$count = 0;
				$count_total = 0;

				foreach ($trn->trnPsikotesDetail as $trn_detail) {

					if ($trn_detail->jawaban == $trn_detail->soalPsikotesDetail?->kunci_jawaban) {
						$count += 1;
					}

					$count_total++;
				}

				if ($count == $count_total) {
					$score[$trn->soalPsikotes->kode_test] += 1;
				}
				$score[$trn->soalPsikotes->kode_test."_count"] += 1;
			}

			$tanggal_lahir = new Datetime($peserta->tanggal_lahir);
			$now = new Datetime();

			$age = $tanggal_lahir->diff($now)->y;

			$istra_pengukuran = $pengukuran_all->filter(function ($item) use ($age) {
				$type = explode('-', $item->group);
				if ($type[0] == "IST" && $type[1] == "RA") {
					if ((int) $age >= $type[2]) {
						return $item;
					}
				}
			})->sortBy([
				['group', 'desc'],
				['min_value', 'desc']
			]);

			// no IST-RA scale for this age (the scales start at 21) or score: no score
			$istra_score = null;

			foreach ($istra_pengukuran as $p) {
				if ($score["IST-RA"] >= $p->min_value) {
					$istra_score = [
						"score" => $score["IST-RA"],
						"iq" => $p->title,
						"text" => ucwords(strtolower($peserta->nama_lengkap)). " memiliki kemampuan arimatika yang ".strtolower($p->deskripsi).". Kandidat memiliki nilai mentah yakni ". $score["IST-RA"] . "/20 soal dan nilai yang telah dikalibrasi yakni ". $p->title.". Hal ini yang menyebabkan kandidat mendapatkan predikat ". strtolower($p->deskripsi)."."
					];
					break;
				}
			}

			if (strtoupper($test_type) == "REPORT") {

				if (count($trn_psikotes) <= 0) {
					$res["data"]["IST-RA"] = null;
					$res["data"]["IST-ZR"] = null;
				}
				else {
					$res["data"]["IST-RA"] = $istra_score;
					$res["data"]["IST-ZR"] = $score["IST-ZR"];
				}

			}
			else {
				$res["data"] = [
					"nama" => $peserta->nama_lengkap,
					"date" => date('d-M-Y', strtotime($peserta->tanggal_tes)),
					"dob" => date('d-M-Y', strtotime($peserta->tanggal_lahir)),
					"education_level" => $peserta->level_edukasi,
					"ist_ra_score" => $istra_score,
					// "ist_zr_score" => $istzr_score,
				];
				$this->jsonTrue($res);
			}

		}

		$this->jsonTrue($res);

	}

	/** Test code => photo folder / file-name code (mst_soal kode_test; IST-RA and IST-ZR as saved by api-psikotes). */
	private const PHOTO_CODES = ['PAPI', 'CFIT1', 'CFIT2', 'CFIT3', 'CFIT4', 'KPL', 'IST-RA', 'IST-ZR'];

	/**
	 * GET /psikotes/candidates/{email}/images — the camera photos of one attempt ($sesiId, else ?attempt=, else the latest), by test:
	 * {PAPI: {image_base64: [], time}, CFIT1..4: {...}, KPL / IST-RA / IST-ZR when there are photos}. time = when the first photo of
	 * the test was taken (from the file name), "" when unknown. Only the photos there are: a test without photos stays empty.
	 */
	public function getTestImage($email, $sesiId = null)
	{
		$peserta = $this->pesertaOnAttempt($email, [], $sesiId);

		if (!$peserta) {
			$res["message"] = "Peserta psikotes tidak ditemukan";
			$this->jsonFalse($res);
		}
		$sesi = $peserta->sesi;

		$result = [];
		foreach (array_slice(self::PHOTO_CODES, 0, 5) as $code) $result[$code] = ["image_base64" => [], "time" => ""];
		$add = function (string $code, string $file) use (&$result) {
			$result[$code] ??= ["image_base64" => [], "time" => ""];
			$result[$code]["image_base64"][] = $this->base64Image($file);
			if ($result[$code]["time"] === "") $result[$code]["time"] = self::photoTime(basename($file)) ?? "";
		};

		// psikotes_foto/{attempt folder}/{TEST}/
		$root = config('recruitment.psikotes_photo_path');
		$folder = $root ? $root . '/' . $sesi->photoFolder() : null;
		if ($folder && is_dir($folder)) {
			foreach (self::PHOTO_CODES as $code) {
				foreach (self::filesIn("$folder/$code") as $file) $add($code, $file);
			}
		} elseif ((int) $sesi->ke === 1 && ($legacy = config('recruitment.psikotes_image_path'))) {
			// photos saved before the attempts: saveImage/{year of the test date}/{email}/, the test code in the file name
			$path = $legacy . '/' . Carbon::parse($peserta->tanggal_tes ?: $peserta->created_at)->format('Y') . '/' . $peserta->email;
			foreach (self::filesIn($path) as $file) {
				$code = self::photoCode(basename($file));
				if ($code) $add($code, $file);
			}
		}

		$res["data"] = $result;
		$this->jsonTrue($res);
	}

	/** The files of a folder, by name (the name starts with the test code and the time it was taken); none when it is missing. */
	private static function filesIn(string $path): array
	{
		if (!is_dir($path)) return [];
		$files = array_values(array_filter(scandir($path), fn($name) => !str_starts_with($name, '.') && is_file("$path/$name")));
		sort($files);

		return array_map(fn($name) => "$path/$name", $files);
	}

	/** The test code in a photo's file name (IST-RA is saved as IST_RA), or null. */
	private static function photoCode(string $name): ?string
	{
		return preg_match('/(?:^|_)(PAPI|CFIT[1-4]|KPL|IST_RA|IST_ZR)_/', $name, $m) ? str_replace('_', '-', $m[1]) : null;
	}

	/** When a photo was taken, from its file name ({code}_{Y_m_d_H_i_s}_...), as Y-m-d H:i:s, or null. */
	private static function photoTime(string $name): ?string
	{
		return preg_match('/_(\d{4})_(\d{2})_(\d{2})_(\d{2})_(\d{2})_(\d{2})(?:_|\.)/', $name, $m)
			? "{$m[1]}-{$m[2]}-{$m[3]} {$m[4]}:{$m[5]}:{$m[6]}"
			: null;
	}

	public function getTestScoreByEmail(Request $request)
	{
		$pesertas = PesertaPsikotesModel::with([
			'trnPsikotes' => self::onLatestAttempt(function ($query) {
				$query->with('soalPsikotes.soalPsikotesDetail.opsi')->with('trnPsikotesDetail.soalPsikotesDetail');
			}),
			'trnPsikotesIsi' => self::onLatestAttempt(function ($query) {
				$query->with('soalPsikotes.soalPsikotesDetail.opsi')->with('trnPsikotesDetail.soalPsikotesDetail');
			}),
		])->whereIn('email', (array) $request->input('email', []))->get();

		$end_result = [];
		$message = "";

		$pengukuran_all = PengukuranPsikotesModel::get();

		foreach ($pesertas as $peserta) {
			$result = [
				"PAPI" => [
					"N" => 0,
					"G" => 0,
					"A" => 0,
					"L" => 0,
					"P" => 0,
					"I" => 0,
					"T" => 0,
					"V" => 0,
					"X" => 0,
					"S" => 0,
					"B" => 0,
					"O" => 0,
					"C" => 0,
					"D" => 0,
					"R" => 0,
					"Z" => 0,
					"E" => 0,
					"K" => 0,
					"F" => 0,
					"W" => 0
				],
				"PAPI-count" => 0,
				"CFIT1" => 0,
				"CFIT1-count" => 0,
				"CFIT2" => 0,
				"CFIT2-count" => 0,
				"CFIT3" => 0,
				"CFIT3-count" => 0,
				"CFIT4" => 0,
				"CFIT4-count" => 0,
				"IST-ZR" => 0,
				"IST-ZR-count" => 0
			];

			$cfit2_opsi = [];

			if (count($peserta["trnPsikotes"]) <= 0) {
				if ($message = "") {
					$message = "Peserta dengan email ".$peserta->email;
				}
				else {
					$message = $message.", ".$peserta->email;
				}
				continue;
			}

			foreach ($peserta["trnPsikotes"] as $trn) {

				// an answer whose question was deleted, or of a test not counted here, is skipped
				if (!$trn->soalPsikotes || !array_key_exists($trn->soalPsikotes->kode_test, $result)) {
					continue;
				}

				if ($trn->soalPsikotes->kode_test == "PAPI") {
					$kunci = $trn->trnPsikotesDetail->first()?->soalPsikotesDetail?->kunci_jawaban;

					// an unanswered question or an unknown PAPI key is not counted
					if (!isset($result["PAPI"][$kunci])) {
						continue;
					}

					$result["PAPI"][$kunci] += 1;
					$result["PAPI-count"] += 1;
				}
				else {

					$count_answer = 0;

					foreach ($trn->trnPsikotesDetail as $trn_detail) {

						if ($trn_detail->soalPsikotesDetail?->kunci_jawaban == "1") {
							if ($trn->soalPsikotes->kode_test != "CFIT2") {
								$count_answer += 1;
							}
							else {
								$cfit2_opsi[$trn->id_soal][] = [$trn_detail->soalPsikotesDetail?->opsi?->jawaban, $trn_detail->soalPsikotesDetail?->kunci_jawaban];

								if (count($cfit2_opsi[$trn->id_soal]) >= 2) {
									if ($cfit2_opsi[$trn->id_soal][0][1] == "1" && $cfit2_opsi[$trn->id_soal][1][1] == "1") {
										$count_answer += 1;
									}
								}
							}
						}
					}

					if ($count_answer >= 1) {

						$result[$trn->soalPsikotes->kode_test] += 1;
					}

					$result[$trn->soalPsikotes->kode_test.'-count'] += 1;
				}
			}

			if ($result["PAPI-count"] == 0 && $result["CFIT1-count"] == 0 && $result["CFIT2-count"] == 0 && $result["CFIT3-count"] == 0 && $result["CFIT4-count"] == 0) {
				$res["message"] = "Psikotes belum dikerjakan dengan email ". $peserta->email;
				$this->jsonFalse($res);
			}

			$papi_pengukuran = $pengukuran_all->filter(function ($item) {
				return $item->kepribadian != null;
			});

			$papi_keys = array_keys($result["PAPI"]);

			$papi_score = [];

			foreach ($papi_keys as $key) {

				$pengukuran = ($papi_pengukuran->filter(function ($item) use ($key) {
					return $item->kepribadian == $key;
				})->sortByDesc('min_value'))->values();

				foreach ($pengukuran as $p) {
					if ($result["PAPI"][$key] >= $p["min_value"]) {
						$papi_score[$key.'-Score'] = $result["PAPI"][$key];
						$papi_score[$p["title"]] = $p["deskripsi"];
						break;
					}
				}
			}

			$cfit_score = [
				"total_score" => $result["CFIT1"] + $result["CFIT2"] + $result["CFIT3"] + $result["CFIT4"],
				"iq" => 0,
				"klasifikasi" => "",
				"deskripsi" => "",
			];

			$cfit_keys = [
				"CFIT1",
				"CFIT2",
				"CFIT3",
				"CFIT4"
			];

			$pengukuran = $pengukuran_all->filter(function ($item) {
				return $item->group == "IQ";
			})->sortByDesc('min_value');

			foreach ($pengukuran as $p) {

				if ($cfit_score["total_score"] >= $p["min_value"]) {
					$cfit_score["iq"] = (int) $p["title"];
					$cfit_score["deskripsi"] = $p["deskripsi"];
					break;
				}
			}

			$pengukuran = $pengukuran_all->filter(function ($item) {
				return $item->group == "CFITtotal";
			})->sortByDesc('min_value');

			foreach ($pengukuran as $p) {

				if ($cfit_score["iq"] >= $p["min_value"]) {
					$cfit_score["klasifikasi"] = $p["title"];
					break;
				}

			}

			foreach ($cfit_keys as $key) {
				$pengukuran = $pengukuran_all->filter(function ($item) use ($key) {
					return $item->group == $key;
				})->sortByDesc('min_value');

				foreach ($pengukuran as $p) {

					if ($result[$key] >= $p["min_value"]) {
						$cfit_score[$key.'-Score'] = $result[$key];
						$cfit_score[$p["title"]] = $p["deskripsi"];
						break;
					}
				}
			}

			$score = [
				"IST-RA" => 0,
				"IST-RA_count" => 0,
				"IST-ZR" => 0,
				"IST-ZR_count" => 0
			];

			foreach ($peserta["trnPsikotesIsi"] as $trn) {

				// KPL (scored by /scores/kpl/search), a deleted question or another test is skipped
				if (!isset($score[$trn->soalPsikotes?->kode_test])) {
					continue;
				}

				$count = 0;
				$count_total = 0;

				foreach ($trn->trnPsikotesDetail as $trn_detail) {

					if ($trn_detail->jawaban == $trn_detail->soalPsikotesDetail?->kunci_jawaban) {
						$count += 1;
					}

					$count_total++;
				}

				if ($count == $count_total) {
					$score[$trn->soalPsikotes->kode_test] += 1;
				}
				$score[$trn->soalPsikotes->kode_test."_count"] += 1;
			}

			$tanggal_lahir = new Datetime($peserta->tanggal_lahir);
			$now = new Datetime();

			$age = $tanggal_lahir->diff($now)->y;

			$istra_pengukuran = $pengukuran_all->filter(function ($item) use ($age) {
				$type = explode('-', $item->group);
				if ($type[0] == "IST" && $type[1] == "RA") {
					if ((int) $age >= $type[2]) {
						return $item;
					}
				}
			})->sortBy([
				['group', 'desc'],
				['min_value', 'desc']
			]);

			$istra_score = [
				"score_istra" => 0,
				"iq_istra" => 0,
				"text_istra" => ""
			];

			foreach ($istra_pengukuran as $p) {
				if ($score["IST-RA"] >= $p->min_value) {
					$istra_score = [
						"score_istra" => $score["IST-RA"],
						"iq_istra" => $p->title,
						"text_istra" => ucwords(strtolower($peserta->nama_lengkap)). " memiliki kemampuan arimatika yang ".strtolower($p->deskripsi).". Kandidat memiliki nilai mentah yakni ". $score["IST-RA"] . "/20 soal dan nilai yang telah dikalibrasi yakni ". $p->title.". Hal ini yang menyebabkan kandidat mendapatkan predikat ". strtolower($p->deskripsi)."."
					];
					break;
				}
			}

			$istzr_pengukuran = $pengukuran_all->filter(function ($item) use ($age) {
				$type = explode('-', $item->group);
				if ($type[0] == "IST" && $type[1] == "ZR") {
					return $item;
				}
			})->sortBy([
				['group', 'desc'],
				['min_value', 'desc']
			]);

			$istzr_score = [
				"score_istzr" => 0,
				"iq_istzr" => 0,
				"text_istzr" => "0/20"
			];

			foreach ($istzr_pengukuran as $p) {
				if ($score["IST-ZR"] >= $p->min_value) {
					$istzr_score = [
						"score_istzr" => $score["IST-ZR"],
						"iq_istzr" => $p->title,
						"text_istzr" => $score["IST-ZR"] . "/20"
					];
				}
			}

			$end_result [] = array_merge([
				"email/nik" => $peserta->email,
				"nama" => $peserta->nama_lengkap
			], $papi_score, $cfit_score, $istra_score, $istzr_score);

		}

		$res["message"] = $message;
		$res["data"] = $end_result;
		$this->jsonTrue($res);
	}

	public function getTestScoreByEmailKpl(Request $request)
	{
		$pesertas = PesertaPsikotesModel::with(['trnPsikotesIsi' => self::onLatestAttempt(function ($query) {
			$query->with('soalPsikotes')->with('trnPsikotesDetail.soalPsikotesDetail');
		})])->whereIn('email', (array) $request->input('email', []))->get();

		$end_result = [];
		$message = "";

		$pengukuran_all = PengukuranPsikotesModel::get();

		foreach ($pesertas as $peserta) {
			$soal_limit = SoalPsikotesModel::whereHas('soalPsikotesDetail', function ($query) {
				$query->where('kunci_jawaban', '-');
			})->where('kode_test', "KPL")->get();

			$result = [];

			foreach ($soal_limit as $index => $limit) {
				$result[] = [
					"limit_id" => $limit->id,
					"correct" => 0,
					"wrong" => 0,
					"skipped" => 0,
					"total" => 0,
					"line" => $index + 1,
				];
			}

			$last_index = -1;
			$curr_line = -1;

			$trn_psikotes = $peserta["trnPsikotesIsi"]->filter(function ($item) {
				return $item->soalPsikotes?->kode_test == "KPL";
			})->sortBy('id_soal')->values();

			if (count($trn_psikotes) <= 0) {
				continue;
			}

			foreach ($trn_psikotes as $trn) {

				// an answer outside the known lines is skipped
				if (!isset($result[(int) (($trn->id_soal - 158) / 61)])) {
					continue;
				}

				$count = 0;
				$count_total = 0;

				foreach ($trn->trnPsikotesDetail as $trn_detail) {
					if ($trn_detail->jawaban == $trn_detail->soalPsikotesDetail?->kunci_jawaban) {
						$count++;
					}
					$count_total++;
				}

				if ($count >= $count_total) {
					$result[(int) (($trn->id_soal - 158) / 61)]["correct"] += 1;
					$result[(int) (($trn->id_soal - 158) / 61)]["total"] += 1;
				}
				else {
					$result[(int) (($trn->id_soal - 158) / 61)]["wrong"] += 1;
					$result[(int) (($trn->id_soal - 158) / 61)]["total"] += 1;
				}

				## Last index yang diberikan rumus berikut dikarenakan untuk pembatasan soal pertama
				if ($curr_line == -1 || $curr_line < (int) (($trn->id_soal - 158) / 61)) {
					$curr_line = (int) (($trn->id_soal - 158) / 61);
					$last_index = 159 + 61 * $curr_line;
				}

				if ($last_index == -1) {
					$last_index = $trn->id_soal;
				}

				$curr_index = $trn->id_soal;

				## kondisi kedua itu untuk kalau misalnya dia keskip dari bawah

				if ($curr_index-1 > $last_index && $curr_line == (int) (($trn->id_soal - 158) / 61) || $curr_index - 1 == $last_index && $result[(int) (($trn->id_soal - 158) / 61)]["total"] == 1 && $last_index == 159 + 61 * $curr_line) {

					if ($curr_index - 1 == $last_index && $result[(int) (($trn->id_soal - 158) / 61)]["total"] == 1 && $last_index == 159 + 61 * $curr_line) {
						$result[($trn->id_soal - 158) / 61]["skipped"] += $curr_index - $last_index;
						$result[($trn->id_soal - 158) / 61]["total"] += $curr_index - $last_index;
					}
					else {
						$result[($trn->id_soal - 158) / 61]["skipped"] += $curr_index - $last_index - 1;
						$result[($trn->id_soal - 158) / 61]["total"] += $curr_index - $last_index - 1;
					}
					$last_index = $curr_index;
				}

				if ($curr_index-1 == $last_index) {
					$last_index = $curr_index;
				}

			}

			$kpl_stats = [
				"panker" => 0,
				"hanker" => 0,
				"tianker" => 0,
				"janker" => 0
			];

			## Tianker / Ketelitian
			$kpl_stats["tianker"] = array_sum(array_column($result, 'wrong')) + array_sum(array_column($result, 'skipped'));

			## Panker / Kecepatan
			if (count($result) == 0) {
				$kpl_stats["panker"] = 0;
			}
			else {
				$kpl_stats["panker"] = (double) number_format(array_sum(array_column($result, 'total')) / count($result), 3);
			}

			## Janker / Keajegan
			if (count($result) == 0) {
				$max = 0;
				$min = 0;
			}
			else {
				$max = max(array_column($result, 'correct'));
				$min = min(array_column($result, 'correct'));
			}

			$kpl_stats["janker"] = (double) number_format($max - $min, 3);

			## Hanker / Ketahanan
			if (count($result) == 0) {
				$kpl_stats["hanker"] = 0;
			}
			else {
				$x = array_column($result, 'line');
				$y = array_column($result, 'correct');
				$sum_x = array_sum($x);
				$sum_y = array_sum($y);
				$sum_xy = array_sum(array_map(fn($xi, $yi) => $xi * $yi, $x, $y));
				$sum_x_squared = array_sum(array_map(fn($xi) => $xi * $xi, $x));
				// one line gives no slope (division by zero)
				$denominator = count($x) * $sum_x_squared - $sum_x ** 2;
				$b = $denominator == 0 ? 0 : (count($x) * $sum_xy - $sum_x * $sum_y) / $denominator;
				$kpl_stats["hanker"] = (double) number_format(((double) max($y) - $b * (array_search(max($y), $y) + 1)) - ((double) min($y) - $b * (array_search(min($y), $y) + 1)), 3);
			}

			$kpl_score = [];

			$kpl_score["email"] = $peserta->email;

			foreach(array_keys($kpl_stats) as $key) {

				$kpl_pengukuran = $pengukuran_all->filter(function ($item) use ($key) {
					return $item->title == strtoupper($key);
				})->sortByDesc('min_value');

				foreach ($kpl_pengukuran as $p) {
					if ($kpl_stats[$key] >= $p->min_value) {
						$kpl_score[$key] = [
							"title" => ucwords($key)."/".($key == "panker" ? "Kecepatan" : ($key == "hanker" ? "Daya" : ($key == "tianker" ? "Ketelitian" : "Keajegan")))." Kerja",
							"description" => [
								number_format($kpl_stats[$key], 3, ',', ','). " ". ($key == "panker" ? "jawaban/jalur" : ($key == "hanker" ? "koefisien kapabilitas intrinsik" : ($key == "tianker" ? "kesilapan jawaban" : "rata-rata perbedaan setiap jalur"))),
								"Predikat : ". $p->deskripsi
							]
						];
						break;
					}
				}
			}

			$end_result[] = $kpl_score;
		}

		$res["message"] = $message;
		$res["data"] = $end_result;
		$this->jsonTrue($res);
	}

}
