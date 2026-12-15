<?php
namespace Tests\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;
class CrmSupplierOrdersTest extends TestCase {
 use RefreshDatabase;
 public function test_orders_group_existing_needs_without_duplicates_or_cross_owner_access():void {
  config(['crm.enabled'=>true]);
  $a=User::create(['name'=>'Supplier Orders A','email'=>'supplier-orders-a@example.com','password'=>'example-password-123']);
  $b=User::create(['name'=>'Supplier Orders B','email'=>'supplier-orders-b@example.com','password'=>'example-password-123']);
  $this->actingAs($a)->putJson('/crm/settings',['enabled'=>true,'shop_enabled'=>true])->assertOk();
  foreach(['Oil','Plug'] as $name)$this->post('/crm/shop/needs',['request_key'=>(string)Str::uuid(),'name'=>$name,'quantity'=>2,'price'=>100,'supplier_name'=>'Ozon','status'=>'ordered'])->assertRedirect('/crm/shop/needs');
  $ids=DB::table('crm_shop_needs')->where('user_id',$a->id)->pluck('id')->all();
  $payload=['request_key'=>(string)Str::uuid(),'supplier_name'=>'Ozon','ordered_date'=>'2026-12-14','items'=>$ids,'delivery_cost'=>50];
  $base='/crm/shop/supplier-orders';
  $this->get($base)->assertOk()->assertSee('Oil');
  $this->post($base,$payload)->assertRedirect($base);
  $this->post($base,$payload)->assertRedirect($base);
  $this->assertDatabaseCount('crm_shop_supplier_orders',1);
  $id=DB::table('crm_shop_supplier_orders')->value('id');
  foreach($ids as $line)$this->assertDatabaseHas('crm_shop_needs',['id'=>$line,'supplier_order_id'=>$id,'version'=>2,'status'=>'ordered']);
  $this->postJson($base,array_replace($payload,['request_key'=>(string)Str::uuid()]))->assertUnprocessable();
  $this->putJson('/crm/shop/needs/'.$ids[0],['version'=>2,'name'=>'Changed','quantity'=>1,'status'=>'needed'])->assertUnprocessable();
  $this->get($base)->assertOk()->assertSee('450,00');
  $payment=['request_key'=>(string)Str::uuid(),'kind'=>'expense','amount'=>450,'entry_date'=>now()->subDay()->toDateString()];
  $this->post($base.'/'.$id.'/payment',$payment)->assertRedirect($base.'#order-'.$id);
  $this->post($base.'/'.$id.'/payment',$payment)->assertRedirect($base.'#order-'.$id);
  $this->assertDatabaseCount('crm_cash_entries',1);
  $this->assertDatabaseHas('crm_cash_entries',['supplier_order_id'=>$id,'amount'=>450,'expense_category'=>'stock']);
  $this->assertDatabaseCount('crm_shop_receipts',0);
  $refund=array_replace($payment,['request_key'=>(string)Str::uuid(),'kind'=>'income','amount'=>50]);
  $this->post($base.'/'.$id.'/payment',$refund)->assertRedirect($base.'#order-'.$id);
  $this->postJson($base.'/'.$id.'/payment',array_replace($refund,['request_key'=>(string)Str::uuid(),'amount'=>401]))->assertUnprocessable();
  $this->assertDatabaseCount('crm_cash_entries',2);
  $this->actingAs($b)->putJson('/crm/settings',['enabled'=>true,'shop_enabled'=>true])->assertOk();
  $this->get($base)->assertOk()->assertDontSee('Oil');
  $this->postJson($base.'/'.$id.'/payment',array_replace($payment,['request_key'=>(string)Str::uuid()]))->assertNotFound();
  $this->postJson($base,array_replace($payload,['request_key'=>(string)Str::uuid()]))->assertUnprocessable();
  $this->assertDatabaseCount('crm_shop_supplier_orders',1);
 }
}
