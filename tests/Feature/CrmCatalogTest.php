<?php
namespace Tests\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
class CrmCatalogTest extends TestCase {
 use RefreshDatabase;
 public function test_price_history_records_only_price_or_currency_changes():void {
  config(['crm.enabled'=>true]);
  $a=User::create(['name'=>'A','email'=>'price-a@example.com','password'=>'example-password-123']);
  $d=['name'=>'Item','kind'=>'product','unit'=>'шт.','price'=>'12.50','currency'=>'RUB'];
  $this->actingAs($a)->post('/crm/catalog',$d)->assertRedirect();
  $id=DB::table('crm_catalog_items')->value('id');
  $this->put('/crm/catalog/'.$id,$d+['version'=>1])->assertRedirect();
  $this->assertDatabaseCount('crm_catalog_price_history',1);
  $d['price']='15.00';
  $this->put('/crm/catalog/'.$id,$d+['version'=>2])->assertRedirect();
  $this->assertDatabaseCount('crm_catalog_price_history',2);
  $this->assertDatabaseHas('crm_catalog_price_history',['item_id'=>$id,'old_price'=>'12.50','new_price'=>'15.00']);
  $this->get('/crm/catalog?edit='.$id)->assertOk()->assertSee('История цен');
 }

 public function test_catalog_is_private_versioned_and_archivable():void {
  config(['crm.enabled'=>true]);
  $a=User::create(['name'=>'A','email'=>'catalog-a@example.com','password'=>'example-password-123']);
  $b=User::create(['name'=>'B','email'=>'catalog-b@example.com','password'=>'example-password-123']);
  $d=['name'=>'Private catalog item','kind'=>'product','unit'=>'шт.','price'=>'12.50','currency'=>'RUB'];
  $this->actingAs($a)->post('/crm/catalog',$d)->assertRedirect();$id=DB::table('crm_catalog_items')->value('id');
  $this->get('/crm/catalog')->assertOk()->assertSee($d['name']);
  $this->put('/crm/catalog/'.$id,$d+['version'=>1])->assertRedirect();
  $this->put('/crm/catalog/'.$id,$d+['version'=>1])->assertStatus(409);
  $this->put('/crm/catalog/'.$id.'/archive',['version'=>2,'archive'=>1])->assertRedirect();
  $this->get('/crm/catalog')->assertOk()->assertDontSee($d['name']);
  $this->get('/crm/catalog?archive=1')->assertOk()->assertSee($d['name']);
  $this->put('/crm/catalog/'.$id.'/archive',['version'=>3,'archive'=>0])->assertRedirect();
  $this->actingAs($b)->get('/crm/catalog?edit='.$id)->assertNotFound();
  $this->put('/crm/catalog/'.$id,$d+['version'=>4])->assertNotFound();
  config(['crm.enabled'=>false]);$this->get('/crm/catalog')->assertNotFound();
 }
}
