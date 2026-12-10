<?php
namespace Tests\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
class CrmCatalogNavigationTest extends TestCase {
 use RefreshDatabase;
 public function test_category_navigation_and_pagination():void {
  config(['crm.enabled'=>true]);
  $a=User::create(['name'=>'A','email'=>'catalog-nav@example.com','password'=>'example-password-123']);
  $this->actingAs($a)->post('/crm/catalog/categories',['name'=>'Parent'])->assertRedirect();
  $parent=DB::table('crm_catalog_categories')->where('name','Parent')->value('id');
  $this->post('/crm/catalog/categories',['name'=>'Child','parent_id'=>$parent])->assertRedirect();
  $child=DB::table('crm_catalog_categories')->where('name','Child')->value('id');
  $d=['name'=>'Nested item','kind'=>'product','unit'=>'шт.','price'=>'12.50','currency'=>'RUB'];
  $this->post('/crm/catalog',$d+['category_id'=>$child])->assertRedirect();
  $this->post('/crm/catalog',array_replace($d,['name'=>'Unassigned item']))->assertRedirect();
  $this->get('/crm/catalog?folder='.$parent.'&per_page=50&sort=price_asc')->assertOk()->assertSee('Nested item')->assertDontSee('Unassigned item')->assertViewHas('items',fn($items)=>$items->perPage()===50&&$items->total()===1);
  $this->get('/crm/catalog?folder='.$child)->assertOk()->assertSee('Nested item');
  $this->get('/crm/catalog?folder=none')->assertOk()->assertSee('Unassigned item')->assertDontSee('Nested item');
  $this->get('/crm/catalog?folder=invalid')->assertRedirect();
  $this->get('/crm/catalog?per_page=999')->assertRedirect();
  $b=User::create(['name'=>'B','email'=>'catalog-nav-b@example.com','password'=>'example-password-123']);
  $this->actingAs($b)->get('/crm/catalog?folder='.$parent)->assertNotFound();
 }
}
