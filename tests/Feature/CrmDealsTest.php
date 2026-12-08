<?php
namespace Tests\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
class CrmDealsTest extends TestCase {
 use RefreshDatabase;
 public function test_deal_creation_and_versioned_moves_are_scoped():void {
  config(['crm.enabled'=>true]);
  $a=User::create(['name'=>'A','email'=>'deal-a@example.com','password'=>'example-password-123']);
  $b=User::create(['name'=>'B','email'=>'deal-b@example.com','password'=>'example-password-123']);
  $this->actingAs($a)->post('/crm/pipelines',['name'=>'Продажи'])->assertRedirect();
  $p=DB::table('crm_pipelines')->where('user_id',$a->id)->first();
  $stages=DB::table('crm_stages')->where('pipeline_id',$p->id)->orderBy('position')->get();
  $this->post('/crm/deals',['title'=>'Private deal','stage_id'=>$stages[0]->id,'amount'=>'123.45','currency'=>'RUB'])->assertRedirect('/crm/deals?pipeline='.$p->id);
  $deal=DB::table('crm_deals')->first();
  $this->get('/crm/deals')->assertOk()->assertSee('Private deal');
  $this->putJson('/crm/deals/'.$deal->id.'/stage',['stage_id'=>$stages[1]->id,'version'=>1])->assertOk();
  $this->assertDatabaseHas('crm_deals',['id'=>$deal->id,'stage_id'=>$stages[1]->id,'version'=>2]);
  $this->assertDatabaseHas('crm_audit_events',['user_id'=>$a->id,'event'=>'deal.stage_changed']);
  $this->putJson('/crm/deals/'.$deal->id.'/stage',['stage_id'=>$stages[0]->id,'version'=>1])->assertStatus(409);
  $this->post('/crm/pipelines',['name'=>'Другая'])->assertRedirect();
  $other=DB::table('crm_stages')->where('pipeline_id','!=',$p->id)->first();
  $this->putJson('/crm/deals/'.$deal->id.'/stage',['stage_id'=>$other->id,'version'=>2])->assertStatus(422);
  $this->actingAs($b)->get('/crm/deals')->assertOk()->assertDontSee('Private deal');
  $this->putJson('/crm/deals/'.$deal->id.'/stage',['stage_id'=>$stages[0]->id,'version'=>2])->assertNotFound();
  $this->postJson('/crm/deals',['title'=>'Foreign','stage_id'=>$stages[0]->id,'amount'=>0,'currency'=>'RUB'])->assertNotFound();
 }
}
