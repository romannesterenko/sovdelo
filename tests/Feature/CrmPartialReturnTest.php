<?php
namespace Tests\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;
class CrmPartialReturnTest extends TestCase {
 use RefreshDatabase;
 public function test_paid_sale_partial_return_is_linked_and_cannot_repeat():void {
  config(['crm.enabled'=>true]);
  $u=User::create(['name'=>'Return','email'=>'return@example.com','password'=>'example-password-123']);
  $this->actingAs($u)->putJson('/crm/settings',['enabled'=>true,'shop_enabled'=>true])->assertOk();
  $point=$this->postJson('/crm/shop/settings/point',['name'=>'Shop','active'=>true])->assertCreated()->json('id');
  $id=$this->postJson('/crm/shop/sales',['sale_date'=>now()->toDateString(),'request_key'=>(string)Str::uuid(),'point_id'=>$point,'payment'=>'card','items'=>[['name'=>'Oil','kind'=>'product','remember'=>true,'quantity'=>2,'price'=>100],['name'=>'Cable','kind'=>'product','remember'=>true,'quantity'=>1,'price'=>50]]])->assertCreated()->json('id');
  $item=DB::table('crm_shop_sale_items')->where('sale_id',$id)->where('name','Oil')->first();
  $d=['request_key'=>(string)Str::uuid(),'reason'=>'Customer return','confirmed'=>true,'refund_amount'=>100,'quantities'=>[$item->id=>1]];
  $this->postJson("/crm/shop/sales/$id/return",$d)->assertRedirect();
  $this->postJson("/crm/shop/sales/$id/return",$d)->assertRedirect();
  $this->assertSame(1,DB::table('crm_shop_sales')->where('return_of_id',$id)->count());
  $this->assertDatabaseHas('crm_shop_sale_items',['return_of_item_id'=>$item->id,'quantity'=>-1,'total'=>-100]);
  $this->assertEquals(150,DB::table('crm_shop_sales')->where('user_id',$u->id)->sum('total'));
  $this->assertEquals(1,DB::table('crm_shop_sale_items')->where('catalog_id',$item->catalog_id)->sum('quantity'));
  $d['request_key']=(string)Str::uuid();$d['quantities'][$item->id]=2;
  $this->postJson("/crm/shop/sales/$id/return",$d)->assertUnprocessable();
  $this->postJson("/crm/shop/sales/$id/cancel",['reason'=>'Cancel'])->assertUnprocessable();
  $this->get("/crm/shop/sales/$id")->assertOk();
 }
}
