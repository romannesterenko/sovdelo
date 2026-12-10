<?php
namespace Tests\Feature;
use App\Models\User;
use App\Services\Crm\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
class CrmMarketplaceApiTest extends TestCase {
 use RefreshDatabase;
 public function test_token_scope_client_dedup_and_revocation(): void {
  config(['crm.enabled'=>true]);
  $u=User::create(['name'=>'API','email'=>'market-api@example.com','password'=>'example-password-123']);
  app(Access::class)->save($u,['marketplace_enabled'=>true]);
  $token=$this->actingAs($u)->postJson('/crm/marketplaces/token')->assertOk()->json('token');
  $this->assertDatabaseHas('crm_marketplace_tokens',['token_hash'=>hash('sha256',$token)]);
  $this->withToken($token)->getJson('/api/marketplaces/me')->assertOk()->assertJsonPath('id',$u->id);
  $id=$this->postJson('/api/marketplaces/clients',['name'=>'Client','phone'=>'8 999 123 45 67'])->assertCreated()->json('id');
  $this->postJson('/api/marketplaces/clients',['name'=>'Client','phone'=>'+7 999 123 45 67'])->assertOk()->assertJsonPath('id',$id);
  $this->assertDatabaseCount('crm_clients',1);
  $this->postJson('/api/marketplaces/clients',['name'=>'No phone'])->assertCreated();
  $this->postJson('/api/marketplaces/clients',['name'=>'Another client'])->assertCreated();
  $this->assertDatabaseHas('crm_clients',['name'=>'No phone','phone'=>null]);
  $this->assertDatabaseCount('crm_clients',3);
  $this->deleteJson('/crm/marketplaces/token')->assertOk();
  $this->getJson('/api/marketplaces/me')->assertUnauthorized();
 }
}
