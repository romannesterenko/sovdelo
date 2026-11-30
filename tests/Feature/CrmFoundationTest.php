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
}
