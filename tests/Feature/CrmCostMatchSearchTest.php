<?php
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CrmCostMatchSearchTest extends TestCase {
 use RefreshDatabase;
 public function test_candidates_are_filtered_limited_and_private():void {
  config(['crm.enabled'=>true]);
  $a=User::create(['name'=>'A','email'=>'cost-match-a@example.com','password'=>'example-password-123']);
  $b=User::create(['name'=>'B','email'=>'cost-match-b@example.com','password'=>'example-password-123']);
  $this->actingAs($a)->putJson('/crm/settings',['enabled'=>true,'shop_enabled'=>true])->assertOk();
  $point=$this->postJson('/crm/shop/settings/point',['name'=>'Shop','active'=>true])->assertCreated()->json('id');
  $sale=$this->postJson('/crm/shop/sales',['sale_date'=>now()->toDateString(),'request_key'=>(string)Str::uuid(),'point_id'=>$point,'payment'=>'card','items'=>[['name'=>'Battery old','kind'=>'product','remember'=>true,'quantity'=>2,'price'=>100]]])->assertCreated()->json('id');
  $line=DB::table('crm_shop_sale_items')->where('sale_id',$sale)->first();
  $currency=DB::table('crm_shop_sales')->where('id',$sale)->value('currency');
  $make=fn($owner,$name,$extra=[])=>DB::table('crm_catalog_items')->insertGetId($extra+['user_id'=>$owner,'name'=>$name,'kind'=>'product','unit'=>$line->unit,'currency'=>$currency,'price'=>100,'created_at'=>now(),'updated_at'=>now()]);
  $target=$make($a->id,'Battery GP Super',['sku'=>'GP-AAA','barcode'=>'123456789']);
  DB::table('crm_catalog_barcodes')->insert(['user_id'=>$a->id,'item_id'=>$target,'barcode'=>'987654321']);
  $make($b->id,'Battery GP Foreign');
  $make($a->id,'Battery GP Archived',['archived_at'=>now()]);
  $make($a->id,'Battery GP Service',['kind'=>'service']);
  $make($a->id,'Battery GP Wrong unit',['unit'=>'kg']);
  $make($a->id,'Battery GP Wrong currency',['currency'=>$currency==='EUR'?'USD':'EUR']);
  $url="/crm/shop/sales/missing-costs/{$line->id}/candidates";
  $this->getJson($url.'?q=GP%20battery')->assertOk()->assertJsonCount(1,'items')->assertJsonPath('items.0.id',$target)->assertJsonPath('items.0.available',false)->assertJsonPath('items.0.after',-2);
  $otherPoint=$this->postJson('/crm/shop/settings/point',['name'=>'Warehouse','active'=>true])->assertCreated()->json('id');
  DB::table('crm_shop_stock_moves')->insert(['user_id'=>$a->id,'catalog_id'=>$target,'from_point_id'=>$otherPoint,'to_point_id'=>$point,'kind'=>'transfer','quantity'=>96,'reason'=>'Fixture','request_key'=>(string)Str::uuid(),'created_at'=>now()]);
  $this->getJson($url.'?q=GP%20battery')->assertOk()->assertJsonPath('items.0.available',true)->assertJsonPath('items.0.balance',96)->assertJsonPath('items.0.after',94);
  foreach(['gp-aaa','123456789','987654321'] as $term){
   $this->getJson($url.'?q='.$term)->assertOk()->assertJsonCount(1,'items')->assertJsonPath('items.0.id',$target);
  }
  $this->getJson($url.'?q=old')->assertOk()->assertJsonCount(0,'items');
  $this->getJson($url.'?q=%25')->assertOk()->assertJsonCount(0,'items');
  for($i=0;$i<30;$i++)$make($a->id,'Battery bulk '.$i);
  $this->getJson($url.'?q=battery')->assertOk()->assertJsonCount(25,'items')->assertJsonPath('more',true);
  $this->get('/crm/shop/sales/missing-costs?period=all')->assertOk()->assertSee('data-cost-picker',false)->assertDontSee('Battery GP Super');
  $this->actingAs($b)->putJson('/crm/settings',['enabled'=>true,'shop_enabled'=>true])->assertOk();
  $this->getJson($url.'?q=battery')->assertNotFound();
 }
}
