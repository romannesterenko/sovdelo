<?php
namespace Tests\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
class CrmFoundationTest extends TestCase {
 use RefreshDatabase;
 private function account(string $name): User {
  return User::create(['name'=>$name,'email'=>$name.'@example.com','password'=>'example-password-123']);
 }
 public function test_settings_are_private_and_changes_are_audited_once(): void {
  config(['crm.enabled'=>true]);
  $a=$this->account('crm-a'); $b=$this->account('crm-b');
  $this->actingAs($a)->getJson('/crm/settings')->assertOk()->assertJson(['enabled'=>true]);
  $this->putJson('/crm/settings',['enabled'=>false,'user_id'=>$b->id])->assertOk()->assertJson(['enabled'=>false]);
  $this->putJson('/crm/settings',['enabled'=>false])->assertOk();
  $this->get('/crm')->assertNotFound();
  $this->assertDatabaseCount('crm_audit_events',1);
  $this->assertDatabaseHas('crm_audit_events',['user_id'=>$a->id,'event'=>'settings.enabled']);
  $this->actingAs($b)->getJson('/crm/settings')->assertOk()->assertJson(['enabled'=>true]);
  $this->get('/crm')->assertOk();
  $this->actingAs($a)->putJson('/crm/settings',['enabled'=>true])->assertOk()->assertJson(['enabled'=>true]);
  $this->get('/crm')->assertOk();
  $this->assertDatabaseCount('crm_audit_events',2);
 }
 public function test_global_switch_and_session_protect_settings(): void {
  config(['crm.enabled'=>true]);
  $this->getJson('/crm/settings')->assertUnauthorized();
  $this->putJson('/crm/settings',['enabled'=>true])->assertUnauthorized();
  $this->actingAs($this->account('crm-c'));
  $this->putJson('/crm/settings',['enabled'=>'invalid'])->assertUnprocessable();
  config(['crm.enabled'=>false]);
  $this->getJson('/crm/settings')->assertNotFound();
  $this->putJson('/crm/settings',['enabled'=>true])->assertNotFound();
  $this->assertDatabaseCount('crm_settings',0);
  $this->assertDatabaseCount('crm_audit_events',0);
 }
 public function test_preferences_page_and_profile_fields_are_private(): void {
  config(['crm.enabled'=>true]);
  $a=$this->account('crm-d'); $b=$this->account('crm-e');
  $this->actingAs($a)->get('/crm/preferences')->assertOk()->assertSee('Настройки CRM');
  $data=['enabled'=>false,'company_name'=>'Company A','currency'=>'EUR','timezone'=>'Europe/Paris'];
  $this->putJson('/crm/settings',$data)->assertOk()->assertJson($data);
  $this->putJson('/crm/settings',$data)->assertOk();
  $this->assertDatabaseCount('crm_audit_events',4);
  $this->get('/crm')->assertNotFound();
  $this->get('/crm/preferences')->assertOk();
  $this->actingAs($b)->getJson('/crm/settings')->assertOk()->assertJson(['enabled'=>true,'company_name'=>'','currency'=>'RUB']);
  $this->actingAs($a)->put('/crm/settings',['enabled'=>true])->assertRedirect('/crm/preferences');
  $this->get('/crm')->assertOk();
  $this->getJson('/crm/settings')->assertJson(['company_name'=>'Company A']);
 }
 public function test_invalid_preferences_do_not_write(): void {
  config(['crm.enabled'=>true]);
  $this->actingAs($this->account('crm-f'))->putJson('/crm/settings',['enabled'=>true,'currency'=>'BAD','timezone'=>'Invalid/Zone'])->assertUnprocessable();
  $this->assertDatabaseCount('crm_settings',0);
  config(['crm.enabled'=>false]);
  $this->get('/crm/preferences')->assertNotFound();
 }
}
