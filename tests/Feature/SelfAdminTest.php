<?php

namespace Tests\Feature;

use App\Hub\SiteSnapshot;
use App\Models\Customer;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SelfAdminTest extends TestCase
{
    use RefreshDatabase;

    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
        $customer = Customer::create(['name' => 'Klient', 'email' => 'klient@example.org']);
        $this->site = Site::create(['customer_id' => $customer->id, 'name' => 'Klient', 'domain' => 'klient.pl', 'hosting' => 'client']);
        $this->site->issueToken();
    }

    public function test_hand_over_blocks_admin_login_and_goes_to_cms(): void
    {
        $this->get(route('sites.show', $this->site))->assertSee('Oddaj do samodzielnej administracji')->assertSee('Zaloguj do panelu CMS');

        $this->post(route('sites.self-admin', $this->site))->assertRedirect(route('sites.show', $this->site));
        $site = $this->site->fresh();
        $this->assertTrue($site->isSelfAdmin());
        $this->assertTrue(SiteSnapshot::for($site)['self_admin']);

        $this->get(route('sites.show', $site))->assertDontSee('Zaloguj do panelu CMS')->assertSee('Witryna jest w samodzielnej administracji');
        $this->post(route('sites.admin-login', $site))->assertSessionHas('error');
        $this->post(route('sites.demo-generate', $site))->assertSessionHas('error');
    }

    public function test_cms_report_keeps_self_admin_after_panel_cancel(): void
    {
        $this->site->forceFill(['self_admin_at' => now(), 'last_report' => ['self_admin' => true]])->save();

        $this->post(route('sites.self-admin-cancel', $this->site))->assertSessionHas('status');
        $site = $this->site->fresh();
        $this->assertNull($site->self_admin_at);
        $this->assertTrue($site->isSelfAdmin());
        $this->assertFalse(SiteSnapshot::for($site)['self_admin']);
    }
}
