<?php
namespace Tests\Feature;
use App\Models\{User,Project};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
class ManagerAccessTest extends TestCase {
 use RefreshDatabase;
 public function test_owner_can_list_and_revoke_only_own_manager_and_keep_history():void {
  $u=User::create(['name'=>'Owner','email'=>'owner-manager@example.com','password'=>'example-password-123'])->fresh();
  $other=User::create(['name'=>'Other','email'=>'other-manager@example.com','password'=>'example-password-123'])->fresh();
  $p=Project::create(['user_id'=>$u->id,'name'=>'Allowed']);$foreign=Project::create(['user_id'=>$other->id,'name'=>'Foreign']);
  $make=function($owner,$abilities){$issued=$owner->createToken('Manager',$abilities,now()->addDays(7));$issued->accessToken->auth_version=$owner->auth_version;$issued->accessToken->save();return $issued;};
  $a=$make($u,['manager:tasks','manager:project:'.$p->id,'manager:project:'.$foreign->id]);$b=$make($other,['manager:tasks']);$device=$make($u,['workspace:read']);$id=$a->accessToken->id;
  $secret=str_repeat('a',64);DB::table('manager_oauth_refresh')->insert(['digest'=>hash('sha256',$secret),'token_id'=>$id,'expires_at'=>now()->addDays(90)]);
  foreach([[$u,$id],[$other,$b->accessToken->id]] as [$owner,$tid])DB::table('manager_project_changes')->insert(['user_id'=>$owner->id,'token_id'=>$tid,'project_id'=>$p->id,'request_key'=>(string)\Illuminate\Support\Str::uuid(),'fingerprint'=>str_repeat('a',64),'reason'=>'Test','before'=>'{}','result'=>'{}','created_at'=>now()]);
  $this->getJson('/account/managers')->assertUnauthorized();
  $this->actingAs($u)->getJson('/account/managers')->assertOk()->assertJsonCount(1,'items')->assertJsonPath('items.0.id',$id)->assertJsonCount(1,'items.0.projects')->assertJsonPath('items.0.refresh_valid',true)->assertJsonMissingPath('items.0.token')->assertJsonMissingPath('items.0.digest');
  $this->getJson('/account/managers/history')->assertOk()->assertJsonCount(1,'items')->assertJsonPath('items.0.token_id',$id);
  $url='/account/managers/';$password=['current_password'=>'example-password-123'];
  $this->postJson($url.$b->accessToken->id.'/revoke',$password)->assertNotFound();
  $this->postJson($url.$device->accessToken->id.'/revoke',$password)->assertNotFound();
  $this->postJson($url.$id.'/revoke',['current_password'=>'wrong'])->assertUnprocessable();
  $this->postJson($url.$id.'/revoke',$password)->assertOk();
  $this->assertDatabaseMissing('personal_access_tokens',['id'=>$id]);$this->assertDatabaseMissing('manager_oauth_refresh',['token_id'=>$id]);
  $this->assertDatabaseHas('personal_access_tokens',['id'=>$b->accessToken->id]);
  $this->getJson('/account/managers/history')->assertOk()->assertJsonCount(1,'items');
  $this->postJson('/api/v1/manager/oauth/token',['grant_type'=>'refresh_token','client_id'=>'sovdelo-chatgpt','refresh_token'=>$secret])->assertStatus(400);
  $this->postJson('/api/v1/manager/mcp',['jsonrpc'=>'2.0','id'=>1,'method'=>'ping'],['Authorization'=>'Bearer '.$a->plainTextToken])->assertUnauthorized();
 }
}
