<?php
namespace Tests\Feature;
use App\Models\{User,Project};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class ManagerMcpTest extends TestCase {
 use RefreshDatabase;
 public function test_anonymous_mcp_discovery_requires_oauth():void {
 $url='/api/v1/manager/mcp';
 $challenge='Bearer resource_metadata="https://xn--b1aedylep.xn--p1ai/.well-known/oauth-protected-resource/api/v1/manager/mcp"';
 $this->getJson($url)->assertUnauthorized()->assertHeader('WWW-Authenticate',$challenge);
 $rpc=['jsonrpc'=>'2.0','id'=>1,'method'=>'initialize','params'=>['protocolVersion'=>'2025-03-26','capabilities'=>(object)[],'clientInfo'=>['name'=>'diagnostics','version'=>'1.0']]];
 $this->postJson($url,$rpc)->assertUnauthorized()->assertHeader('WWW-Authenticate',$challenge);
 $this->postJson($url,$rpc,['Authorization'=>'Bearer invalid-token'])->assertUnauthorized()->assertHeader('WWW-Authenticate',$challenge);
 }

 public function test_oauth_pkce_and_mcp_scope():void {
 $u=User::create(['name'=>'Owner','email'=>'oauth@example.com','password'=>'example-password-123'])->fresh();
 $p=Project::create(['user_id'=>$u->id,'name'=>'Allowed']);Project::create(['user_id'=>$u->id,'name'=>'Denied']);
 $verifier=str_repeat('a',43);$callback=\App\Http\Controllers\ManagerOAuthController::CALLBACK;
 $params=['client_id'=>'sovdelo-chatgpt','redirect_uri'=>$callback,'response_type'=>'code','code_challenge'=>rtrim(strtr(base64_encode(hash('sha256',$verifier,true)),'+/','-_'),'='),'code_challenge_method'=>'S256','state'=>'test-state'];
 $this->actingAs($u)->get('/manager/oauth/authorize?'.http_build_query($params))->assertOk();
 $response=$this->post('/manager/oauth/authorize',['projects'=>[$p->id]])->assertRedirect();parse_str(parse_url($response->headers->get('Location'),PHP_URL_QUERY),$query);$this->assertSame('test-state',$query['state']);
 $body=['grant_type'=>'authorization_code','client_id'=>'sovdelo-chatgpt','redirect_uri'=>$callback,'code'=>$query['code'],'code_verifier'=>$verifier];
 $this->postJson('/api/v1/manager/oauth/token',array_replace($body,['code_verifier'=>str_repeat('b',43)]))->assertStatus(400);
 $token=$this->postJson('/api/v1/manager/oauth/token',$body)->assertOk()->json('access_token');
 $this->postJson('/api/v1/manager/oauth/token',$body)->assertStatus(400);
 $rpc=['jsonrpc'=>'2.0','id'=>1,'method'=>'tools/call','params'=>['name'=>'sovdelo_projects','arguments'=>[]]];
 $this->postJson('/api/v1/manager/mcp',$rpc)->assertUnauthorized();
 $result=$this->postJson('/api/v1/manager/mcp',$rpc,['Authorization'=>'Bearer '.$token])->assertOk()->json('result.content.0.text');$this->assertCount(1,json_decode($result,true)['data']);
 $rpc['params']=['name'=>'sovdelo_create','arguments'=>['project_id'=>$p->id,'title'=>'MCP task','reason'=>'Test','request_key'=>(string)\Illuminate\Support\Str::uuid()]];
 $result=$this->postJson('/api/v1/manager/mcp',$rpc,['Authorization'=>'Bearer '.$token])->assertOk()->json('result.content.0.text');$this->assertSame('MCP task',json_decode($result,true)['data']['title']);
 }
}
