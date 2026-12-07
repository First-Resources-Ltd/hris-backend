<?php

namespace Tests\Unit;

use App\Http\Controllers\DinasLifecycleController;
use Illuminate\Support\Facades\App;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Tests\TestCase;

/**
 * The reason of a transport / hotel re-book (replace_*_offer): optional, and an empty one becomes a default text
 * in the caller's language. No database.
 */
class DinasReplaceReasonTest extends TestCase
{
    /** @param array<string, mixed> $input */
    private function reason(array $input): string
    {
        $method = new ReflectionMethod(DinasLifecycleController::class, 'replace_reason');

        return $method->invoke(new DinasLifecycleController(), $input);
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function emptyInputs(): array
    {
        return [
            'missing' => [[]],
            'null' => [['reason' => null]],
            'empty' => [['reason' => '']],
            'spaces' => [['reason' => '   ']],
            'not text' => [['reason' => ['x']]],
        ];
    }

    /** @param array<string, mixed> $input */
    #[DataProvider('emptyInputs')]
    public function test_empty_reason_becomes_the_english_default(array $input): void
    {
        App::setLocale('en');

        $this->assertSame('Re-booked by Office Management', $this->reason($input));
    }

    public function test_empty_reason_becomes_the_indonesian_default(): void
    {
        App::setLocale('id');

        $this->assertSame('Dipesan ulang oleh Office Management', $this->reason([]));
    }

    public function test_given_reason_is_trimmed_and_kept(): void
    {
        App::setLocale('en');

        $this->assertSame('Flight changed', $this->reason(['reason' => '  Flight changed ']));
    }
}
