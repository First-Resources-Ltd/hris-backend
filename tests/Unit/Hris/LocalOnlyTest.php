<?php

namespace Tests\Unit\Hris;

use App\Providers\HrisServiceProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class LocalOnlyTest extends TestCase
{
    public function test_connections_on_this_computer_are_allowed(): void
    {
        HrisServiceProvider::assertLocal(['a' => ['driver' => 'mariadb', 'host' => '127.0.0.1'], 'b' => ['driver' => 'sqlite']]);
        $this->addToAssertionCount(1);
    }

    #[DataProvider('remote')]
    public function test_any_other_connection_stops_the_application(array $c): void
    {
        $this->expectException(RuntimeException::class);
        HrisServiceProvider::assertLocal(['ok' => ['driver' => 'mariadb', 'host' => '127.0.0.1'], 'x' => $c]);
    }

    public static function remote(): array
    {
        return [
            'host' => [['driver' => 'mariadb', 'host' => 'db.example.test']],
            'one of several hosts' => [['driver' => 'mariadb', 'host' => ['127.0.0.1', '10.0.0.1']]],
            'read host' => [['driver' => 'mariadb', 'host' => '127.0.0.1', 'read' => ['host' => ['10.0.0.1']]]],
            'url' => [['driver' => 'mariadb', 'host' => '127.0.0.1', 'url' => 'mysql://db.example.test/x']],
            'no host' => [['driver' => 'mariadb']],
        ];
    }
}
