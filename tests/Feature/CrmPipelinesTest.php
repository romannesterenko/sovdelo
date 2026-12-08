<?php
namespace Tests\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
class CrmPipelinesTest extends TestCase {
 use RefreshDatabase;
 public function test_pipeline_creation_and_versioned_stage_names_are_private():void {
  config(['crm.enabled'=>true]);
  $a=User::create(['name'=>'A','email'=>'pipeline-a@example.com','password'=>'example-password-123']);
  $b=User::create(['name'=>'B','email'=>'pipeline-b@example.com','password'=>'example-password-123']);
  $this->actingAs($a)->post('/crm/pipelines',['name'=>'Продажи'])->assertRedirect('/crm/deals');
  $p=DB::table('crm_pipelines')->first();
  $this->assertDatabaseCount('crm_stages',6);
  $names=DB::table('crm_stages')->where('pipeline_id',$p->id)->pluck('name','id')->all();
  $names[array_key_first($names)]='Входящие';
  $data=['name'=>'Продажи','version'=>1,'stages'=>$names];
  $this->put('/crm/pipelines/'.$p->id,$data)->assertRedirect('/crm/deals');
  $this->put('/crm/pipelines/'.$p->id,$data)->assertStatus(409);
  $this->get('/crm/deals')->assertOk()->assertSee('Входящие');
  $this->actingAs($b)->get('/crm/deals')->assertOk()->assertDontSee('Входящие');
  $this->put('/crm/pipelines/'.$p->id,$data)->assertNotFound();
  config(['crm.enabled'=>false]);$this->get('/crm/deals')->assertNotFound();
 }
}
