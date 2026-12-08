<?php
namespace Tests\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
class CrmContactsTest extends TestCase {
 use RefreshDatabase;
 public function test_contacts_primary_version_and_isolation(): void {
  config(['crm.enabled'=>true]);
  $a=User::create(['name'=>'A','email'=>'contacts-a@example.com','password'=>'example-password-123']);
  $b=User::create(['name'=>'B','email'=>'contacts-b@example.com','password'=>'example-password-123']);
  $this->actingAs($a)->post('/crm/clients',['name'=>'Company','type'=>'company','contact_name'=>'Legacy'])->assertRedirect();
  $id=DB::table('crm_clients')->where('user_id',$a->id)->value('id');$url='/crm/clients/'.$id.'/contacts';
  $this->post($url,['name'=>'First','is_primary'=>1,'extra_phone'=>'12345','extra_email'=>'extra@example.com'])->assertRedirect();$first=DB::table('crm_contacts')->value('id');
  $this->post($url,['name'=>'Second','is_primary'=>1])->assertRedirect();
  $this->assertDatabaseHas('crm_contacts',['id'=>$first,'is_primary'=>false,'version'=>2,'extra_phone'=>'12345','extra_email'=>'extra@example.com']);
  $this->put($url.'/'.$first,['name'=>'Stale','version'=>1])->assertStatus(409);
  $this->put($url.'/'.$first,['name'=>'Updated','version'=>2])->assertRedirect();
  $this->get('/crm/clients/'.$id)->assertOk()->assertSee('Updated')->assertSee('Legacy');
  $this->actingAs($b)->post($url,['name'=>'Forbidden'])->assertNotFound();
  $this->put($url.'/'.$first,['name'=>'Forbidden','version'=>3])->assertNotFound();
   $this->delete($url.'/'.$first,['version'=>3,'confirm_delete'=>1])->assertNotFound();
  $this->actingAs($a)->delete($url.'/'.$first,['version'=>2,'confirm_delete'=>1])->assertStatus(409);
  $this->delete($url.'/'.$first,['version'=>3,'confirm_delete'=>1])->assertRedirect();
  $this->assertDatabaseMissing('crm_contacts',['id'=>$first]);
  $this->actingAs($a)->put('/crm/clients/'.$id.'/archive',['version'=>1,'archived'=>1])->assertRedirect();
  $this->post($url,['name'=>'Archived'])->assertStatus(409);
  $this->assertDatabaseCount('crm_contacts',1);
 }
}
