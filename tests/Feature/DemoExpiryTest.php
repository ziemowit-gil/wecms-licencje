<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class DemoExpiryTest extends TestCase
{
    use RefreshDatabase;

    private function site(): Site
    {
        $customer = Customer::create(['name' => 'Fundacja', 'email' => 'klient@example.org']);
        $site = Site::create(['customer_id' => $customer->id, 'name' => 'Demo', 'domain' => 'demo.example.org', 'hosting' => 'own']);
        $site->setDemoAccess(true, 'demo', 'tajne-haslo-1');

        return $site;
    }

    public function test_extend_by_days_month_and_date_mails_customer_and_admin(): void
    {
        Carbon::setTestNow('2026-12-11 10:00');
        config(['hub.demo_notify_email' => 'admin@example.org']);
        Mail::fake();
        $site = $this->site();
        $this->actingAs(User::factory()->create());

        $this->post(route('sites.demo-extend', $site), ['mode' => '7'])->assertRedirect(route('sites.show', $site))
            ->assertSessionHas('status', fn ($s) => str_contains($s, '18.12.2026') && str_contains($s, 'w ciągu minuty'));
        $this->assertSame('-', $site->fresh()->demo_extend_notice);
        $this->artisan('hub:demo-expiry')->expectsOutputToContain('klient@example.org, admin@example.org')->assertSuccessful();
        $this->assertNull($site->fresh()->demo_extend_notice);
        $this->post(route('sites.demo-extend', $site), ['mode' => '14']);
        $this->assertSame('2027-01-01', $site->fresh()->demo_until->toDateString());
        $this->post(route('sites.demo-extend', $site), ['mode' => 'month']);
        $this->assertSame('2027-02-01', $site->fresh()->demo_until->toDateString());
        $this->post(route('sites.demo-extend', $site), ['mode' => 'date', 'demo_until' => '2026-12-20']);
        $this->assertSame('2026-12-20', $site->fresh()->demo_until->toDateString());
        $this->post(route('sites.demo-extend', $site), ['mode' => 'date', 'demo_until' => '2026-12-01'])->assertSessionHasErrors('demo_until');

        $this->get(route('sites.show', $site))->assertOk()->assertSee('20.12.2026')->assertSee('+14 dni');
        $this->assertSame('2026-12-20', $site->fresh()->demoForCms()['until']);
    }

    public function test_expired_demo_is_reported_once(): void
    {
        Carbon::setTestNow('2026-12-11 10:00');
        config(['hub.demo_notify_email' => 'admin@example.org']);
        Mail::fake();
        $site = $this->site();
        $site->forceFill(['demo_until' => '2026-12-10'])->save();
        $this->assertTrue($site->fresh()->demoExpired());

        $this->artisan('hub:demo-expiry')->assertSuccessful();
        $this->artisan('hub:demo-expiry')->assertSuccessful();
        $this->assertNotNull($site->fresh()->demo_expired_notified_at);
        $this->assertSame(1, \App\Models\Activity::where('description', 'like', '%straciła ważność%')->count());

        // Przedłużenie po terminie liczy od dziś i kasuje znacznik.
        $site->fresh()->extendDemo('7');
        $this->assertSame('2026-12-18', $site->fresh()->demo_until->toDateString());
        $this->assertNull($site->fresh()->demo_expired_notified_at);
    }
}
