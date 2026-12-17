<?php
namespace Tests\Feature;

use App\Models\User;
use App\Services\Crm\CashLedger;
use App\Services\Crm\MarketplaceImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CrmCashLedgerTest extends TestCase {
 use RefreshDatabase;
 public function test_dashboard_and_finances_count_the_same_registered_money_once():void {
  $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-17 12:00:00','UTC'));
  config(['crm.enabled'=>true]);
  $a=User::create(['name'=>'A','email'=>'cash-ledger-a@example.com','password'=>'example-password-123']);
  $b=User::create(['name'=>'B','email'=>'cash-ledger-b@example.com','password'=>'example-password-123']);
  $this->actingAs($a)->putJson('/crm/settings',['enabled'=>true,'shop_enabled'=>true,'marketplace_enabled'=>true,'delivery_enabled'=>true,'timezone'=>'Europe/Moscow','currency'=>'RUB'])->assertOk();
  $point=$this->postJson('/crm/shop/settings/point',['name'=>'Shop','active'=>true])->assertCreated()->json('id');
  $client=DB::table('crm_clients')->insertGetId(['user_id'=>$a->id,'name'=>'Client','type'=>'person','created_at'=>now(),'updated_at'=>now()]);
  $sale=fn($item,$extra=[])=>$this->postJson('/crm/shop/sales',$extra+['sale_date'=>'2026-12-17','request_key'=>(string)Str::uuid(),'point_id'=>$point,'payment'=>'card','items'=>[$item]])->assertCreated()->json('id');
  $id=$sale(['name'=>'Oil','kind'=>'product','remember'=>true,'quantity'=>2,'price'=>'50.01']);
  $line=DB::table('crm_shop_sale_items')->where('sale_id',$id)->first();
  $ret=['request_key'=>(string)Str::uuid(),'reason'=>'Return','confirmed'=>true,'refund_amount'=>'50.01','quantities'=>[$line->id=>1]];
  $this->postJson("/crm/shop/sales/$id/return",$ret)->assertRedirect();
  $this->postJson("/crm/shop/sales/$id/return",$ret)->assertRedirect();
  $cancel=$sale(['name'=>'Cancelled','kind'=>'product','quantity'=>1,'price'=>'30.25']);
  $this->postJson("/crm/shop/sales/$cancel/cancel",['reason'=>'Cancel'])->assertUnprocessable();
  $data=['reason'=>'Returned money','cash_resolution'=>'refund','refund_amount'=>'30.25'];
  $this->postJson("/crm/shop/sales/$cancel/cancel",$data)->assertRedirect();
  $this->postJson("/crm/shop/sales/$cancel/cancel",$data)->assertRedirect();
  $void=$sale(['name'=>'Mistake','kind'=>'product','quantity'=>1,'price'=>'42.00']);
  $this->postJson("/crm/shop/sales/$void/cancel",['reason'=>'No money','cash_resolution'=>'void'])->assertRedirect();
  $legacy=$sale(['name'=>'Legacy','kind'=>'product','quantity'=>1,'price'=>'90.00']);
  DB::table('crm_shop_sales')->where('id',$legacy)->update(['cancelled_at'=>now()]);
  $partial=$sale(['name'=>'Partial','kind'=>'product','quantity'=>1,'price'=>'80.00'],['payment'=>'partial','partial_method'=>'card','received'=>'20.10','client_id'=>$client]);
  $invoice=DB::table('crm_shop_sales')->where('id',$partial)->value('invoice_id');
  $this->post("/crm/finance/$invoice/payments",['amount'=>'10.11','paid_date'=>'2026-12-17','request_key'=>(string)Str::uuid()])->assertRedirect();
  $mp=app(MarketplaceImport::class)->create($a,['request_key'=>(string)Str::uuid(),'client_id'=>$client,'agreed_total'=>'150.00','paid_total'=>'125.25','payment_method'=>'card','items'=>[['platform'=>'ozon','article'=>'123','name'=>'Cover','quantity'=>1,'regular_unit_price'=>'140.00','actual_unit_price'=>'120.00']]]);
  $vendor=['kind'=>'supplier_payment','amount'=>'80.75','method'=>'card','paid_date'=>'2026-12-17','request_key'=>(string)Str::uuid(),'notes'=>'Payment receipt','confirmed'=>true];
  $this->postJson("/crm/marketplaces/$mp/supplier-payment",$vendor)->assertRedirect();
  $this->postJson("/crm/marketplaces/$mp/supplier-payment",$vendor)->assertRedirect();
  $refund=array_replace($vendor,['kind'=>'supplier_refund','amount'=>'5.25','request_key'=>(string)Str::uuid(),'notes'=>'Refund receipt']);
  $this->postJson("/crm/marketplaces/$mp/supplier-payment",$refund)->assertRedirect();
  $this->postJson("/crm/marketplaces/$mp/supplier-payment",array_replace($refund,['request_key'=>(string)Str::uuid(),'amount'=>'100.00']))->assertUnprocessable();
  $this->get("/crm/marketplaces?order=$mp")->assertOk()->assertSee('Фактическая оплата выкупа');
  $this->delete("/crm/marketplaces/$mp",['confirm'=>true])->assertRedirect()->assertSessionHas('mp_error');
  $this->assertDatabaseHas('crm_marketplace_orders',['id'=>$mp]);
  $this->post('/crm/deliveries',['client_id'=>$client,'amount'=>'12.34','request_key'=>(string)Str::uuid()])->assertRedirect();
  $cash=fn($kind,$amount,$status='actual')=>$this->post('/crm/finance/cash',['title'=>'Fixture','kind'=>$kind,'amount'=>$amount,'status'=>$status,'entry_date'=>'2026-12-17','currency'=>'RUB','request_key'=>(string)Str::uuid()])->assertRedirect();
  $cash('income','19.99');$cash('expense','10.30');$cash('expense','3.14','planned');
  $this->actingAs($b);$cash('income','999.99');
  $this->actingAs($a);
  $dashboard=$this->get('/crm')->assertOk()->assertViewHas('unverifiedCancellations',1);
  $finance=$this->get('/crm/finance?period=2026-12')->assertOk()->assertViewHas('unverifiedCancellations',1);
  $home=$dashboard->viewData('finance')->firstWhere('currency','RUB');
  $detail=$finance->viewData('cashTotals')->firstWhere('currency','RUB');
  foreach(['income'=>323.31,'expense'=>171.31,'net'=>152.00,'forecast'=>148.86] as $key=>$expected){
   $this->assertEquals($expected,(float)$home->$key);
   $this->assertEquals($expected,(float)$detail->$key);
  }
  $rows=CashLedger::query($a->id,'2026-12-01','2026-12-31','Europe/Moscow')->where('status','actual')->get();
  $this->assertEquals(30.21,(float)$rows->where('source','invoice')->sum('amount'));
  $this->assertEquals(30.25,(float)$rows->where('source','shop_cancel')->sum('amount'));
  $this->assertEquals(80.75,(float)$rows->where('source','marketplace_supplier')->where('kind','expense')->sum('amount'));
  $this->assertEquals(5.25,(float)$rows->where('source','marketplace_supplier')->where('kind','income')->sum('amount'));
  $this->assertEquals(12.34,(float)$rows->where('source','delivery')->sum('amount'));
  $this->assertCount(12,$rows);
  $this->travelBack();
 }
}
