<?php
// Makes .env.hrislocal from .env.hrislocal.example with new random keys. Never overwrites a file and never shows a key.
// Usage (in the backend folder): php scripts/make-env.php
$dir = dirname(__DIR__);
$src = $dir.'/.env.hrislocal.example';
$dst = $dir.'/.env.hrislocal';
if (is_file($dst)) {
    fwrite(STDERR, ".env.hrislocal already exists: nothing was changed (its keys open the data, never replace them).\n");
    exit(1);
}
if (is_file($dir.'/.env')) {
    fwrite(STDERR, "Remove the general .env file first: HRIS reads .env.hrislocal.\n");
    exit(1);
}
$keys = [
    'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
    'HRIS_DATA_KEY' => base64_encode(random_bytes(32)),
    'HRIS_SALARY_KEY' => base64_encode(random_bytes(32)),
    'HRIS_HASH_KEY' => base64_encode(random_bytes(32)),
    'HRIS_AUDIT_KEY' => bin2hex(random_bytes(32)),
];
$text = file_get_contents($src);
foreach ($keys as $k => $v) {
    $text = preg_replace('/^'.$k.'=.*$/m', $k.'='.$v, $text, 1);
}
file_put_contents($dst, $text);
echo ".env.hrislocal is made with new keys. Now fill in HRIS_DB_* and HRIS_OWNER_* in it, and keep a copy of the file in a safe place.\n";
