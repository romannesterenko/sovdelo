<?php
namespace Tests\Feature;
use App\Models\{User,Project,Task};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;
class ManagerApiTest extends TestCase {
 use RefreshDatabase;
 private function headers($token){$this->app['auth']->forgetGuards();return ['Authorization'=>'Bearer '.$token];}
 public function test_manager_scope_versions_receipts_and_revocation():void {
  $u=User::create(['name'=>'Owner','email'=>'manager@example.com','password'=>'example-password-123'])->fresh();
  $p=Project::create(['user_id'=>$u->id,'name'=>'Allowed']);$other=Project::create(['user_id'=>$u->id,'name'=>'Denied']);
  $p2=Project::create(['user_id'=>$u->id,'name'=>'Also allowed']);
  $hidden=Task::create(['user_id'=>$u->id,'project_id'=>$other->id,'title'=>'Hidden']);
  $issued=$u->createToken('Manager',['manager:tasks','manager:project:'.$p->id,'manager:project:'.$p2->id],now()->addDay());$issued->accessToken->auth_version=$u->auth_version;$issued->accessToken->save();$token=$issued->plainTextToken;
  $base='/api/v1/manager';
  $this->getJson($base.'/projects',$this->headers($token))->assertOk()->assertJsonCount(2,'data');
  $this->getJson($base.'/tasks/'.$hidden->id,$this->headers($token))->assertNotFound();
  $this->getJson('/api/v1/projects',$this->headers($token))->assertForbidden();
  $body=['project_id'=>$p->id,'title'=>'Task','reason'=>'Plan','request_key'=>(string)Str::uuid()];
  $this->postJson($base.'/tasks',array_replace($body,['project_id'=>$other->id]),$this->headers($token))->assertNotFound();
  $t=$this->postJson($base.'/tasks',$body,$this->headers($token))->assertCreated()->json('data');
  $this->postJson($base.'/tasks',$body,$this->headers($token))->assertCreated()->assertJsonPath('data.id',$t['id']);
  $update=['expected_version'=>$t['version'],'status'=>'done','checklist'=>[['text'=>'Verified','done'=>true]],'reason'=>'Tested','request_key'=>(string)Str::uuid()];
  $path=$base.'/tasks/'.$t['id'];
  $this->patchJson($path,$update,$this->headers($token))->assertOk()->assertJsonPath('data.status','done');
  $this->patchJson($path,$update,$this->headers($token))->assertOk();
  $this->patchJson($path,array_replace($update,['request_key'=>(string)Str::uuid()]),$this->headers($token))->assertConflict();
  $this->assertDatabaseCount('manager_changes',2);
  $this->patchJson($path,$update+['project_id'=>$other->id],$this->headers($token))->assertUnprocessable();
  $issued->accessToken->delete();$this->getJson($base.'/projects',$this->headers($token))->assertUnauthorized();
 }
}
