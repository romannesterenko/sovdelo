<?php
namespace Tests\Feature;
use App\Models\User;
use App\Services\Crm\Access;
use App\Services\Crm\MarketplaceImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;
class CrmMarketplaceImportTest extends TestCase {
 use RefreshDatabase;
 public function test_import_is_atomic_and_idempotent(): void {
  config(['crm.enabled'=>true]);
  $u=User::create(['name'=>'Import','email'=>'mp-import@example.com','password'=>'example-password-123']);
  app(Access::class)->save($u,['marketplace_enabled'=>true]);
  $client=DB::table('crm_clients')->insertGetId(['user_id'=>$u->id,'name'=>'Client','type'=>'person','created_at'=>now(),'updated_at'=>now()]);
  $payload=['request_key'=>(string)Str::uuid(),'client_id'=>$client,'agreed_total'=>'1250.00','paid_total'=>'1000.00','payment_method'=>'cash','items'=>[['platform'=>'ozon','article'=>'3431222825','name'=>'Cover','quantity'=>1,'regular_unit_price'=>'1136.00','actual_unit_price'=>'1023.00']]];
  $service=app(MarketplaceImport::class);
  $id=$service->create($u,$payload);
  $this->assertSame($id,$service->create($u,$payload));
  $this->assertDatabaseCount('crm_marketplace_orders',1);
  $this->assertDatabaseCount('crm_marketplace_order_items',1);
  $this->assertDatabaseCount('crm_marketplace_item_events',1);
  $this->assertDatabaseCount('crm_marketplace_order_payments',1);
  $this->assertDatabaseHas('crm_marketplace_order_items',['order_id'=>$id,'status'=>'in_transit']);
  $this->assertDatabaseHas('crm_marketplace_orders',['id'=>$id,'agreed_total'=>1250]);
 }
}
