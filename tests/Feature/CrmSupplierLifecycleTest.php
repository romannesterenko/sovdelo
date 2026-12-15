<?php
namespace Tests\Feature;
use App\Models\User;
use App\Http\Controllers\Crm\StockController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;
class CrmSupplierLifecycleTest extends TestCase {
 use RefreshDatabase;
 public function test_partial_receipts_payment_cancellation_and_sale():void {
  config(['crm.enabled'=>true]);
  $u=User::create(['name'=>'Lifecycle','email'=>'supplier-lifecycle@example.com','password'=>'example-password-123']);
  $this->actingAs($u)->putJson('/crm/settings',['enabled'=>true,'shop_enabled'=>true])->assertOk();
  $point=$this->postJson('/crm/shop/settings/point',['name'=>'Main','active'=>true])->assertCreated()->json('id');
  $date=now('Europe/Moscow')->toDateString();
  $this->postJson('/crm/shop/needs',['request_key'=>(string)Str::uuid(),'name'=>'Lifecycle oil','quantity'=>10,'price'=>100,'supplier_name'=>'Ozon','status'=>'ordered'])->assertOk();
  $line=DB::table('crm_shop_needs')->where('user_id',$u->id)->first();
  $base='/crm/shop/supplier-orders';
  $this->post($base,['request_key'=>(string)Str::uuid(),'supplier_name'=>'Ozon','ordered_date'=>$date,'items'=>[$line->id]])->assertRedirect($base);
  $id=DB::table('crm_shop_supplier_orders')->value('id');$url="$base/$id";
  $this->post("$url/payment",['request_key'=>(string)Str::uuid(),'kind'=>'expense','amount'=>1000,'entry_date'=>$date])->assertRedirect();
  $this->assertDatabaseCount('crm_shop_receipts',0);
  $payload=['request_key'=>(string)Str::uuid(),'point_id'=>$point,'lines'=>[$line->id=>['version'=>2,'quantity'=>3,'price'=>100,'retail_price'=>200]]];
  $this->post("$url/receive",$payload)->assertRedirect();
  $this->post("$url/receive",$payload)->assertRedirect();
  $changed=$payload;$changed['lines'][$line->id]['quantity']=4;
  $this->postJson("$url/receive",$changed)->assertStatus(409);
  $this->assertDatabaseCount('crm_shop_receipts',1);
  $this->assertDatabaseHas('crm_shop_needs',['id'=>$line->id,'received_quantity'=>3,'status'=>'ordered']);
  $catalog=DB::table('crm_shop_needs')->where('id',$line->id)->value('catalog_id');
  $this->getJson('/crm/shop/sales/expected?q=Lifecycle&point_id='.$point)->assertOk()->assertJsonPath('expected.0.quantity',7)->assertJsonPath('balances.'.$catalog,3);
  $second=['request_key'=>(string)Str::uuid(),'point_id'=>$point,'lines'=>[$line->id=>['version'=>3,'quantity'=>2,'price'=>150]]];
  $this->post("$url/receive",$second)->assertRedirect();
  $cancel=['request_key'=>(string)Str::uuid(),'point_id'=>$point,'lines'=>[$line->id=>['version'=>4,'cancel'=>true]]];
  $this->post("$url/receive",$cancel)->assertRedirect();
  $this->post("$url/receive",$cancel)->assertRedirect();
  $this->assertDatabaseHas('crm_shop_needs',['id'=>$line->id,'received_quantity'=>5,'cancelled_quantity'=>5,'status'=>'received']);
  $this->assertDatabaseCount('crm_shop_receipts',2);
  $this->assertDatabaseCount('crm_cash_entries',1);
  $this->getJson('/crm/shop/sales/expected?q=Lifecycle')->assertOk()->assertJsonCount(0,'expected');
  $this->post("$url/payment",['request_key'=>(string)Str::uuid(),'kind'=>'income','amount'=>400,'entry_date'=>$date])->assertRedirect();
  $stock=(new StockController)->totals($u->id)->first();
  $this->assertEquals(5,$stock->balance);$this->assertEquals(600,$stock->receipt_cost);
  $this->travel(2)->seconds();
  $this->postJson('/crm/shop/sales',['request_key'=>(string)Str::uuid(),'sale_date'=>now('Europe/Moscow')->toDateString(),'point_id'=>$point,'payment'=>'card','items'=>[['catalog_id'=>$catalog,'quantity'=>2,'price'=>200]]])->assertSuccessful();
  $this->assertDatabaseHas('crm_shop_sale_items',['catalog_id'=>$catalog,'cost_snapshot'=>240,'total'=>400]);
  $this->assertEquals(3,(new StockController)->totals($u->id)->first()->balance);
  $this->get('/crm/finance?period='.substr($date,0,7))->assertOk()->assertViewHas('expenseTotals',fn($rows)=>$rows->contains(fn($r)=>$r->expense_category==='stock' && (float)$r->total===1000.0));
  $this->assertDatabaseCount('crm_cash_entries',2);
 }
}
