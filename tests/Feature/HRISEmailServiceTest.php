<?php

namespace Tests\Feature;

use App\Mail\HRISEmail;
use App\Services\HRISEmailService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Tests\Support\DinasDatabaseTestCase;

class HRISEmailServiceTest extends DinasDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->table('mst_biodata', ['nik', 'nama', 'email_kantor', 'email_pribadi']);
        Mail::fake();
    }

    private function person(string $nik, ?string $office, ?string $private = null): void
    {
        DB::table('mst_biodata')->insert(['nik' => $nik, 'nama' => "Name $nik", 'email_kantor' => $office, 'email_pribadi' => $private]);
    }

    public function test_sends_to_the_office_address(): void
    {
        $this->person('A', 'a@office.test', 'a@home.test');
        $this->assertTrue((new HRISEmailService())->send(['A'], 'Subject', 'Body'));
        Mail::assertSent(HRISEmail::class, 1);
        Mail::assertSent(HRISEmail::class, fn (HRISEmail $mail): bool => $mail->hasTo('a@office.test') && $mail->subjectLine === 'Subject');
    }

    public function test_falls_back_to_the_private_address(): void
    {
        $this->person('A', null, 'a@home.test');
        (new HRISEmailService())->send(['A'], 'Subject', 'Body');
        Mail::assertSent(HRISEmail::class, fn (HRISEmail $mail): bool => $mail->hasTo('a@home.test'));
    }

    public function test_skips_an_invalid_address_and_logs_it(): void
    {
        $this->person('A', 'not-an-email');
        Log::shouldReceive('warning')->once()->withArgs(fn (string $message, array $context): bool => $context['nik'] === 'A' && $context['request'] === 'R1');
        $this->assertTrue((new HRISEmailService())->send(['A'], 'Subject', 'Body', [], ['request' => 'R1']));
        Mail::assertNothingSent();
    }

    public function test_one_failing_address_does_not_stop_the_others(): void
    {
        $this->person('A', 'a@office.test');
        $this->person('B', 'b@office.test');
        Mail::shouldReceive('to')->with('a@office.test')->andThrow(new \RuntimeException('smtp down'));
        $sent = \Mockery::mock();
        $sent->shouldReceive('send')->once();
        Mail::shouldReceive('to')->with('b@office.test')->andReturn($sent);
        Log::shouldReceive('error')->once();
        $this->assertTrue((new HRISEmailService())->send(['A', 'B'], 'Subject', 'Body'));
    }

    public function test_returns_false_when_every_delivery_failed(): void
    {
        $this->person('A', 'a@office.test');
        $this->person('B', 'b@office.test');
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp down'));
        Log::shouldReceive('error')->twice();
        $this->assertFalse((new HRISEmailService())->send(['A', 'B'], 'Subject', 'Body'));
    }

    public function test_nobody_to_send_to_is_true(): void
    {
        $this->assertTrue((new HRISEmailService())->send([], 'Subject', 'Body'));
        $this->assertTrue((new HRISEmailService())->send(['MISSING'], 'Subject', 'Body'));
        Mail::assertNothingSent();
    }

    public function test_template_renders_with_details_and_buttons(): void
    {
        config(['ess.hris_web_url' => 'https://hris.test', 'ess.mobile_url' => 'https://ess.test']);
        $html = (new HRISEmail('Hello **world**', 'Subject', 'Ann', ['Trip' => 'TRP-1', 'Empty' => ''], actions: ['Open HRIS Web' => 'https://hris.test']))->render();
        $this->assertStringContainsString('Dear Ann,', $html);
        $this->assertStringContainsString('<strong style="color:#0000FF;">world</strong>', $html);
        $this->assertStringContainsString('TRP-1', $html);
        $this->assertStringContainsString('https://hris.test', $html);
    }
}
