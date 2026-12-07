<?php
// Live check of the access middleware against running servers. Run from the api-hris folder.
//   php tests/e2e/access_check.php smoke    api-hris with ACCESS_CHECK=log: a full-access user calls read endpoints,
//                                            expects no 403/503 and no new "access would deny" log lines. Read only.
//   php tests/e2e/access_check.php enforce  api-hris with ACCESS_CHECK=enforce: narrows E2E_TEST_NIK to
//                                            hris_web.hr_setup.agama.view and payroll_setup.pph_template.create,
//                                            checks 200/403/400, then restores the test user's grants. Writes grants
//                                            to the access database; the API calls use invalid ids, so no data changes.
// Env: E2E_NIK / E2E_PASSWORD (an admin with access.admin.user_access.manage), for enforce also E2E_TEST_NIK /
//      E2E_TEST_PASSWORD. E2E_USERS_URL (default http://127.0.0.1:8125/api), E2E_HRIS_URL (default
//      http://127.0.0.1:8126/api).
date_default_timezone_set('Asia/Jakarta');
$users = rtrim(getenv('E2E_USERS_URL') ?: 'http://127.0.0.1:8125/api', '/');
$hris = rtrim(getenv('E2E_HRIS_URL') ?: 'http://127.0.0.1:8126/api', '/');
$part = $argv[1] ?? '';
$pass = 0; $fail = 0;

function req($method, $url, $body = null, $bearer = null) {
	$ch = curl_init($url);
	$h = ['User-Agent: PostmanRuntime/7.0', 'Accept: application/json'];
	if ($bearer) $h[] = "Authorization: Bearer $bearer";
	if ($body !== null) { $h[] = 'Content-Type: application/json'; $body = json_encode($body); }
	curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 60]);
	if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
	$raw = (string) curl_exec($ch);
	return ['code' => curl_getinfo($ch, CURLINFO_HTTP_CODE), 'json' => json_decode($raw, true), 'raw' => $raw];
}
function check($label, $ok, $r = null) {
	global $pass, $fail;
	$ok ? $pass++ : $fail++;
	echo ($ok ? '  PASS ' : '  FAIL ') . $label . (!$ok && $r ? '  -> ' . $r['code'] . ' ' . substr($r['raw'], 0, 200) : '') . "\n";
}
function login($nik, $password) {
	global $users;
	$r = req('POST', "$users/login", ['nik' => $nik, 'password' => $password, 'app_name' => 'hris_web', 'notification_id' => '']);
	check("login $nik", $r['code'] === 200 && !empty($r['json']['remember_token']), $r);
	return $r['json']['remember_token'] ?? exit(1);
}

$nik = getenv('E2E_NIK') ?: '9900000001';
$password = getenv('E2E_PASSWORD');
if (!in_array($part, ['smoke', 'enforce'], true) || !$password) {
	fwrite(STDERR, "Usage: E2E_PASSWORD=... php tests/e2e/access_check.php smoke|enforce (see the header)\n");
	exit(2);
}
$admin = login($nik, $password);

if ($part === 'smoke') {
	$log = __DIR__ . '/../../storage/logs/laravel.log';
	$start = is_file($log) ? filesize($log) : 0;
	$calls = [
		['GET', '/agama?page=1&limit=5'], ['GET', '/bank?page=1&limit=5'], ['GET', '/perusahaan?page=1&limit=5'],
		['GET', '/lokasi?page=1&limit=5'], ['POST', '/personal_data_center', ['page' => 1, 'limit' => 5]],
		['GET', "/user_profile_by_nik/$nik"], ['GET', "/user_compensation/$nik"], ['GET', "/employee_workforce?nik=$nik"],
		['GET', "/komponen_gaji_by_nik?nik=$nik"], ['GET', '/struktur_organisasi'], ['GET', '/idp?page=1&limit=5'],
	];
	echo "== smoke (ACCESS_CHECK=log, full-access user)\n";
	foreach ($calls as $c) {
		$r = req($c[0], $hris . $c[1], $c[2] ?? null, $admin);
		check("$c[0] $c[1] is not refused (got {$r['code']})", !in_array($r['code'], [0, 401, 403, 503], true), $r);
	}
	clearstatcache();
	$new = is_file($log) ? substr((string) file_get_contents($log), $start) : '';
	$denies = preg_match_all('/access would deny[^\n]*/', $new, $m) ? $m[0] : [];
	check('no "access would deny" lines in storage/logs/laravel.log', !$denies);
	foreach (array_slice($denies, 0, 10) as $d) echo "    $d\n";
	if (preg_match('/access check: users API[^\n]*/', $new, $m)) echo "    {$m[0]}\n";
}

if ($part === 'enforce') {
	$test = getenv('E2E_TEST_NIK'); $testPassword = getenv('E2E_TEST_PASSWORD');
	if (!$test || !$testPassword) { fwrite(STDERR, "Set E2E_TEST_NIK and E2E_TEST_PASSWORD\n"); exit(2); }
	echo "== enforce (ACCESS_CHECK=enforce, $test narrowed to agama.view + pph_template.create)\n";
	$before = req('GET', "$users/access/users/$test/grants", null, $admin);
	check('read the test user grants', $before['code'] === 200, $before);
	if ($before['code'] !== 200) exit(1);
	$restore = [
		'action_ids' => array_column($before['json']['data']['actions'], 'id'),
		'role_ids' => array_column($before['json']['data']['roles'], 'id'),
	];
	$catalog = req('GET', "$users/access/catalog", null, $admin)['json']['data'] ?? [];
	$actionId = function ($key) use ($catalog) {
		[$app, $module, $feature, $action] = explode('.', $key);
		foreach ($catalog as $a) if ($a['kode'] === $app) foreach ($a['modules'] as $m) if ($m['kode'] === $module)
			foreach ($m['features'] as $f) if ($f['kode'] === $feature) foreach ($f['actions'] as $x) if ($x['kode'] === $action) return $x['id'];
		return null;
	};
	$agamaView = $actionId('hris_web.hr_setup.agama.view');
	$pphCreate = $actionId('hris_web.payroll_setup.pph_template.create');
	check('found hris_web.hr_setup.agama.view in the catalog', (bool) $agamaView);
	check('found hris_web.payroll_setup.pph_template.create in the catalog', (bool) $pphCreate);
	if (!$agamaView || !$pphCreate) exit(1);

	$r = req('PUT', "$users/access/users/$test/grants", ['action_ids' => [$agamaView, $pphCreate], 'role_ids' => []], $admin);
	check('narrow the test user to agama.view + pph_template.create', $r['code'] === 200, $r);
	try {
		$token = login($test, $testPassword);
		$r = req('GET', "$hris/agama?page=1&limit=5", null, $token); check('GET /agama is allowed', $r['code'] === 200, $r);
		$r = req('GET', "$hris/bank?page=1&limit=5", null, $token); check('GET /bank is 403', $r['code'] === 403, $r);
		// a kode that does not exist, so nothing is deleted even if the check were wrong
		$r = req('DELETE', "$hris/agama", ['kode' => 'SIM_NONE'], $token); check('DELETE /agama is 403', $r['code'] === 403, $r);
		$r = req('GET', "$hris/lokasi?page=1&limit=5", null, $token); check('GET /lokasi (shared lookup) is allowed', $r['code'] === 200, $r);
		$r = req('POST', "$hris/approved_so/0", [], $token); check('POST /approved_so (no screen) is 403', $r['code'] === 403, $r);
		// the routes added for web-hris paths, again with invalid ids or empty bodies
		$r = req('DELETE', "$hris/trn_posisi", ['id' => 0], $token); check('DELETE /trn_posisi is 403', $r['code'] === 403, $r);
		$r = req('PUT', "$hris/pph_template", [], $token); check('PUT /pph_template (no edit key) is 403', $r['code'] === 403, $r);
		$r = req('POST', "$hris/npp_bpjs_kesehatan", [], $token); check('POST /npp_bpjs_kesehatan is 403', $r['code'] === 403, $r);
		$r = req('POST', "$hris/tingkat_pelanggaran", [], $token); check('POST /tingkat_pelanggaran is 403', $r['code'] === 403, $r);
		// with the create key the call passes the check and the handler refuses the empty body
		$r = req('POST', "$hris/pph_template", [], $token);
		check('POST /pph_template with the create key reaches the handler (400 Nama is required!)',
			$r['code'] === 400 && ($r['json']['message'] ?? '') === 'Nama is required!', $r);
	} finally {
		$r = req('PUT', "$users/access/users/$test/grants", $restore, $admin);
		check('restore the test user grants', $r['code'] === 200, $r);
		echo "  note: api-hris keeps the narrowed key list cached for up to 60 s\n";
	}
}

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
