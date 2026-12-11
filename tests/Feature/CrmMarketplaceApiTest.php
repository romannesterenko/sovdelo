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
  \Illuminate\Support\Facades\Queue::fake();
  $payload=['request_key'=>(string)\Illuminate\Support\Str::uuid(),'client_id'=>$id,'agreed_total'=>600,'paid_total'=>100,'payment_method'=>'cash','items'=>[['platform'=>'wb','article'=>'123','name'=>'Photo item','quantity'=>1,'regular_unit_price'=>null,'actual_unit_price'=>500,'image_url'=>'https://basket-44.wbbasket.ru/vol1/part1/123/images/c246x328/1.webp']]];
  $order=$this->postJson('/api/marketplaces/orders',$payload)->assertOk()->json('id');
  $this->postJson('/api/marketplaces/orders',$payload)->assertOk()->assertJsonPath('id',$order);
  $this->assertDatabaseCount('crm_marketplace_orders',1);
  $this->assertDatabaseHas('crm_marketplace_order_items',['order_id'=>$order,'regular_unit_price'=>null,'image_url'=>$payload['items'][0]['image_url']]);
  \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\MarketplacePhoto::class);
  $ozon=$payload;
  $ozon['request_key']=(string)\Illuminate\Support\Str::uuid();
  $ozon['items'][0]['platform']='ozon';
  $ozon['items'][0]['article']=null;
  $ozon['items'][0]['image_url']='https://ir.ozone.ru/example.webp';
  $ozonId=$this->postJson('/api/marketplaces/orders',$ozon)->assertOk()->json('id');
  $this->postJson('/api/marketplaces/orders',$ozon)->assertOk()->assertJsonPath('id',$ozonId);
  $this->assertDatabaseHas('crm_marketplace_order_items',['order_id'=>$ozonId,'platform'=>'ozon','article'=>'','image_url'=>$ozon['items'][0]['image_url']]);
  $ozon['request_key']=(string)\Illuminate\Support\Str::uuid();
  unset($ozon['items'][0]['article']);
  $this->postJson('/api/marketplaces/orders',$ozon)->assertOk();
  $ozon['request_key']=(string)\Illuminate\Support\Str::uuid();
  $ozon['items'][0]['platform']='wb';
  $this->postJson('/api/marketplaces/orders',$ozon)->assertUnprocessable()->assertJsonValidationErrors('items.0.article');
  $this->assertDatabaseCount('crm_marketplace_orders',3);
  $this->deleteJson('/crm/marketplaces/token')->assertOk();
  $this->getJson('/api/marketplaces/me')->assertUnauthorized();
 }
}
