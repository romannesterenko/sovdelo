<?php
namespace Tests\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;
class CrmSupplierAssortmentTest extends TestCase {
 use RefreshDatabase;
 public function test_manual_supplier_needs_are_visible_and_private():void {
  config(['crm.enabled'=>true]);
  $a=User::create(['name'=>'A','email'=>'assort-a@example.com','password'=>'example-password-123']);
  $b=User::create(['name'=>'B','email'=>'assort-b@example.com','password'=>'example-password-123']);
  $this->actingAs($a)->putJson('/crm/settings',['enabled'=>true,'shop_enabled'=>true])->assertOk();
  $this->post('/crm/shop/needs',['request_key'=>(string)Str::uuid(),'name'=>'Unique oil','quantity'=>2,'price'=>100,'supplier_name'=>'Ozon','status'=>'ordered'])->assertRedirect('/crm/shop/needs');
  $base='/crm/shop/supplier-assortment';
  $this->get($base.'?supplier=name:ozon&filter=ordered')->assertOk()->assertSee('Unique oil')->assertSee('Нет карточки');
  $this->get($base.'?supplier=name:ozon&filter=empty')->assertOk()->assertDontSee('Unique oil');
  $this->actingAs($b)->putJson('/crm/settings',['enabled'=>true,'shop_enabled'=>true])->assertOk();
  $this->get($base)->assertOk()->assertDontSee('Unique oil');
  $this->get($base.'?supplier=name:ozon')->assertNotFound();
 }
 public function test_recommendation_counts_sales_and_open_needs_across_suppliers():void {
  config(['crm.enabled'=>true]);
  $a=User::create(['name'=>'A','email'=>'recommend@example.com','password'=>'example-password-123']);
  $this->actingAs($a)->putJson('/crm/settings',['enabled'=>true,'shop_enabled'=>true])->assertOk();
  $db=\Illuminate\Support\Facades\DB::class;
  $id=$db::table('crm_catalog_items')->insertGetId(['user_id'=>$a->id,'name'=>'Test oil','kind'=>'product','unit'=>'шт.','price'=>100,'currency'=>'RUB','created_at'=>now(),'updated_at'=>now()]);
  foreach([['Ozon',2],['Other',3]] as [$supplier,$quantity])$this->post('/crm/shop/needs',['request_key'=>(string)Str::uuid(),'catalog_id'=>$id,'quantity'=>$quantity,'supplier_name'=>$supplier,'status'=>'ordered'])->assertRedirect();
  foreach([[0,10,false],[15,4,false],[45,6,false],[0,99,true]] as $i=>[$days,$qty,$cancelled]){
   $sale=$db::table('crm_shop_sales')->insertGetId(['user_id'=>$a->id,'point_id'=>1,'point_name'=>'Test','sequence'=>$i+1,'number'=>'TEST-'.$i,'request_key'=>(string)Str::uuid(),'request_hash'=>str_repeat('a',64),'currency'=>'RUB','payment'=>'cash','total'=>100,'sale_date'=>now()->subDays($days)->toDateString(),'cancelled_at'=>$cancelled?now():null,'created_at'=>now(),'updated_at'=>now()]);
   $db::table('crm_shop_sale_items')->insert(['sale_id'=>$sale,'catalog_id'=>$id,'kind'=>'product','name'=>'Test oil','unit'=>'шт.','quantity'=>$qty,'price'=>100,'total'=>$qty*100]);
  }
  $this->get('/crm/shop/supplier-assortment?supplier=name:ozon&filter=recommended')->assertOk()->assertViewHas('rows',function($rows){$r=$rows->first();return $r && $r['sold7']==10 && $r['sold30']==14 && $r['sold90']==20 && $r['coverage']==5 && $r['recommended']==9;});
 }
}
