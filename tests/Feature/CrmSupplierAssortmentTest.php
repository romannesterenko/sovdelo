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
}
