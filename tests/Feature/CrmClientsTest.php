<?php
namespace Tests\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
class CrmClientsTest extends TestCase {
 use RefreshDatabase;
 private function account(string $name): User { return User::create(['name'=>$name,'email'=>$name.'@example.com','password'=>'example-password-123']); }
 public function test_client_fields_duplicates_and_account_isolation(): void {
  config(['crm.enabled'=>true]);
  $a=$this->account('client-a'); $b=$this->account('client-b');
  $data=['name'=>'Example company','type'=>'company','phone'=>'+7 (123) 456','email'=>'example@example.com','tax_id'=>'00123','registration_id'=>'00456','contact_name'=>'Contact','extra_phone'=>'12345','address'=>'Address','tags'=>'VIP, partner'];
  $this->actingAs($a)->post('/crm/clients',$data)->assertRedirect();
  $id=DB::table('crm_clients')->where('user_id',$a->id)->value('id');
  $this->assertDatabaseHas('crm_clients',$data+['user_id'=>$a->id]);
  $this->get('/crm/clients?q=VIP')->assertOk()->assertSee('Example company');
  $this->post('/crm/clients',['name'=>'Second','type'=>'person','phone'=>'7123456'])->assertRedirect('/crm/clients/create')->assertSessionHas('crm_duplicates');
  $this->assertDatabaseCount('crm_clients',1);
  $this->post('/crm/clients',['name'=>'Second','type'=>'person','phone'=>'7123456','confirm_duplicate'=>1])->assertRedirect();
  $this->assertDatabaseCount('crm_clients',2);
  $this->flushSession(); $this->actingAs($b)->get('/crm/clients/'.$id)->assertNotFound();
  $this->post('/crm/clients',$data)->assertRedirect()->assertSessionMissing('crm_duplicates');
  $this->assertDatabaseCount('crm_clients',3);
 }
 public function test_client_update_archive_and_version_protection(): void {
  config(['crm.enabled'=>true]); $a=$this->account('client-c');
  $data=['name'=>'First','type'=>'person','phone'=>'123456'];
  $this->actingAs($a)->post('/crm/clients',$data)->assertRedirect();
  $id=DB::table('crm_clients')->where('user_id',$a->id)->value('id');
  $url='/crm/clients/'.$id;
  $this->put($url,array_replace($data,['version'=>1,'address'=>'New address']))->assertRedirect($url);
  $this->put($url,$data+['version'=>1])->assertStatus(409);
  $this->put($url.'/archive',['version'=>2,'archived'=>1])->assertRedirect($url);
  $this->put($url,$data+['version'=>3])->assertStatus(409);
  $this->post('/crm/clients',$data)->assertRedirect('/crm/clients/create')->assertSessionHas('crm_duplicates');
  $this->put($url.'/archive',['version'=>3,'archived'=>0])->assertRedirect($url);
  $this->assertDatabaseHas('crm_clients',['id'=>$id,'version'=>4,'address'=>'New address','archived_at'=>null]);
  $this->assertDatabaseCount('crm_audit_events',4);
  config(['crm.enabled'=>false]); $this->get($url)->assertNotFound();
 }
}
