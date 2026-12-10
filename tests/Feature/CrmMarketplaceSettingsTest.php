<?php
namespace Tests\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class CrmMarketplaceSettingsTest extends TestCase {
 use RefreshDatabase;
 public function test_marketplace_is_optional_independent_and_private(): void {
  config(['crm.enabled'=>true]);
  $a=User::create(['name'=>'MP A','email'=>'mp-a@example.com','password'=>'example-password-123']); $b=User::create(['name'=>'MP B','email'=>'mp-b@example.com','password'=>'example-password-123']);
  $this->actingAs($a)->get('/crm/marketplaces')->assertNotFound();
  $this->putJson('/crm/settings',['enabled'=>true,'marketplace_enabled'=>true,'marketplace_commission'=>12.5,'marketplace_round_step'=>50])->assertOk()->assertJson(['marketplace_enabled'=>true,'shop_enabled'=>false,'marketplace_commission'=>12.5]);
  $this->get('/crm/marketplaces')->assertOk()->assertSee('В пути');
  $this->actingAs($b)->get('/crm/marketplaces')->assertNotFound();
  $this->actingAs($a)->putJson('/crm/settings',['enabled'=>true,'marketplace_round_step'=>7])->assertUnprocessable();
  $this->putJson('/crm/settings',['enabled'=>false])->assertOk();
  $this->get('/crm/marketplaces')->assertNotFound();
 }
}
