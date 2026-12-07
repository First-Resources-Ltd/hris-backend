<?php

// Dev-only manual SQL runner. Invoke with a reviewed docs/sql file; never runs implicitly in PHPUnit.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! in_array($app->environment(), ['local', 'lcoalhost', 'testing'], true)) {
    throw new RuntimeException('This runner is restricted to the development environment');
}
$path = realpath($argv[1] ?? '');
if (! $path || ! str_starts_with($path, realpath(__DIR__.'/../docs/sql').DIRECTORY_SEPARATOR)) {
    throw new RuntimeException('Expected a reviewed docs/sql script');
}
$pdo = Illuminate\Support\Facades\DB::connection('ess_transaction')->getPdo();
$pdo->exec(file_get_contents($path));
echo basename($path)." executed on configured dev database\n";
