<?php
namespace Tests\Feature;
use App\Models\User;
use App\Services\Crm\Access;
use App\Services\Crm\MarketplaceImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;
class CrmDeletionTest extends TestCase {
 use RefreshDatabase;
 public function test_delete_only_selected_order_and_unlinked_client(): void {
  config(['crm.enabled'=>true]);
  $u=User::create(['name'=>'Delete A','email'=>'delete-a@example.com','password'=>'example-password-123']); $other=User::create(['name'=>'Delete B','email'=>'delete-b@example.com','password'=>'example-password-123']);
  app(Access::class)->save($u,['marketplace_enabled'=>true]);
  app(Access::class)->save($other,['marketplace_enabled'=>true]);
  $this->actingAs($u)->post('/crm/clients',['name'=>'Test','type'=>'person'])->assertRedirect();
  $id=DB::table('crm_clients')->where('user_id',$u->id)->value('id');
  $payload=['request_key'=>(string)Str::uuid(),'client_id'=>$id,'agreed_total'=>600,'paid_total'=>100,'payment_method'=>'cash','items'=>[['platform'=>'ozon','name'=>'Item','quantity'=>1,'actual_unit_price'=>500]]];
  $order=app(MarketplaceImport::class)->create($u,$payload);
  $second=app(MarketplaceImport::class)->create($u,array_replace($payload,['request_key'=>(string)Str::uuid()]));
  $this->delete('/crm/clients/'.$id,['confirm'=>1,'version'=>1])->assertSessionHas('client_error');
  $this->actingAs($other)->delete('/crm/marketplaces/'.$order,['confirm'=>1])->assertNotFound();
  $this->delete('/crm/clients/'.$id,['confirm'=>1,'version'=>1])->assertNotFound();
  $this->actingAs($u)->delete('/crm/marketplaces/'.$order)->assertSessionHasErrors('confirm');
  $this->delete('/crm/marketplaces/'.$order,['confirm'=>1])->assertSessionHas('mp_success');
  $this->assertDatabaseMissing('crm_marketplace_orders',['id'=>$order]);
  $this->assertDatabaseMissing('crm_marketplace_order_payments',['order_id'=>$order]);
  $this->assertDatabaseMissing('crm_marketplace_order_items',['order_id'=>$order]);
  $this->assertDatabaseHas('crm_marketplace_orders',['id'=>$second]);
  DB::table('crm_marketplace_order_items')->where('order_id',$second)->update(['arrived_quantity'=>1]);
  $this->delete('/crm/marketplaces/'.$second,['confirm'=>1])->assertSessionHas('mp_error');
  DB::table('crm_marketplace_order_items')->where('order_id',$second)->update(['arrived_quantity'=>0]);
  $this->delete('/crm/marketplaces/'.$second,['confirm'=>1])->assertSessionHas('mp_success');
  $this->delete('/crm/clients/'.$id,['confirm'=>1,'version'=>1])->assertRedirect('/crm/clients');
  $this->assertDatabaseMissing('crm_clients',['id'=>$id]);
 }
}
