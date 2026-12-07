<?php

namespace Tests\Feature\Hris;

/** The logo and the name of the company on the screens (the user, 05-12-2026). */
class BrandTest extends HrisTestCase
{
    public function test_the_company_uploads_its_logo_and_everyone_sees_it(): void
    {
        $png = 'data:image/png;base64,'.base64_encode(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
        // before anyone signs in
        $this->getJson('/hris-api/brand')->assertOk()->assertJsonPath('data.logo', '')->assertJsonPath('data.name', '');

        $this->account('admin1', $this->group('ADM', 'Administrator'));
        $this->signIn('admin1')->assertOk();
        $put = fn (array $value, int $version = 0) => $this->api('PUT', 'settings/values/brand', ['version' => $version, 'value' => $value]);
        $put(['logo' => 'data:image/svg+xml;base64,PHN2Zz48L3N2Zz4=', 'name' => 'PT Contoh'])->assertStatus(422);
        $put(['logo' => 'data:image/png;base64,'.base64_encode('not a picture'), 'name' => 'PT Contoh'])->assertStatus(422);
        $put(['logo' => '', 'name' => '<b>x</b>'])->assertStatus(422);
        $put(['logo' => $png, 'name' => 'PT Contoh'])->assertOk();
        $this->getJson('/hris-api/brand')->assertOk()->assertJsonPath('data.logo', $png)->assertJsonPath('data.name', 'PT Contoh');

        // only the menu of the logo may change it
        $this->account('user1', $this->group('ORD', 'Ordinary', ['/hr_reminders' => []]));
        $this->signIn('user1')->assertOk();
        $put(['logo' => '', 'name' => 'X'], 1)->assertStatus(403);
    }
}
