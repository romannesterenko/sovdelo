<?php
namespace Tests\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class CrmShopTest extends TestCase {
 use RefreshDatabase;
 public function test_shop_is_optional_and_private(): void {
  config(['crm.enabled'=>true]);
  $a=User::create(['name'=>'Shop A','email'=>'shop-a@example.com','password'=>'example-password-123']);
  $b=User::create(['name'=>'Shop B','email'=>'shop-b@example.com','password'=>'example-password-123']);
  $this->actingAs($a)->get('/crm/shop')->assertNotFound();
  $this->putJson('/crm/settings',['enabled'=>true,'shop_enabled'=>true])->assertOk()->assertJson(['shop_enabled'=>true]);
  $this->get('/crm/shop')->assertOk()->assertSee('Онлайн-продажи');
  $this->actingAs($b)->get('/crm/shop')->assertNotFound();
  $this->actingAs($a)->putJson('/crm/settings',['enabled'=>true])->assertOk()->assertJson(['shop_enabled'=>true]);
  $this->putJson('/crm/settings',['enabled'=>true,'shop_enabled'=>false])->assertOk();
  $this->get('/crm/shop')->assertNotFound();
  $this->putJson('/crm/settings',['enabled'=>false,'shop_enabled'=>true])->assertOk();
  $this->get('/crm/shop')->assertNotFound();
 }
}
