<?php
namespace Tests\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;
class CrmPosExpectedTest extends TestCase {
 use RefreshDatabase;
 public function test_expected_needs_are_private_and_not_sale_results():void {
  config(['crm.enabled'=>true]);
  $a=User::create(['name'=>'A','email'=>'pos-a@example.com','password'=>'example-password-123']);
  $b=User::create(['name'=>'B','email'=>'pos-b@example.com','password'=>'example-password-123']);
  $this->actingAs($a)->putJson('/crm/settings',['enabled'=>true,'shop_enabled'=>true])->assertOk();
  $data=['request_key'=>(string)Str::uuid(),'name'=>'Unique oil','quantity'=>2,'supplier_name'=>'Ozon','status'=>'ordered'];
  $this->postJson('/crm/shop/needs',$data)->assertOk();
  $this->postJson('/crm/shop/needs',$data)->assertOk();
  $this->getJson('/crm/shop/sales/expected?q=Unique')->assertOk()->assertJsonCount(1,'expected')->assertJsonPath('expected.0.name','Unique oil');
  $this->getJson('/crm/shop/sales/search?q=Unique')->assertOk()->assertJsonCount(0);
  $this->actingAs($b)->putJson('/crm/settings',['enabled'=>true,'shop_enabled'=>true])->assertOk();
  $this->getJson('/crm/shop/sales/expected?q=Unique')->assertOk()->assertJsonCount(0,'expected');
 }
}
