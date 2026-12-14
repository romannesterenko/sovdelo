<?php
namespace Tests\Feature;
use App\Models\User;
use App\Services\Crm\DebtRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;
final class CrmDebtRegistryTest extends TestCase {
 use RefreshDatabase;
 public function test_client_balances_are_scoped_and_separated_by_currency():void {
  config(['crm.enabled'=>true]);
  $a=User::create(['name'=>'A','email'=>'debts-a@example.com','password'=>'example-password-123']);
  $b=User::create(['name'=>'B','email'=>'debts-b@example.com','password'=>'example-password-123']);
  $c=DB::table('crm_clients')->insertGetId(['user_id'=>$a->id,'name'=>'Debt client','type'=>'person']);
  foreach([['RUB',100],['RUB',50],['USD',20]] as [$currency,$amount]){
   $id=DB::table('crm_invoices')->insertGetId(['user_id'=>$a->id,'client_id'=>$c,'title'=>'Test debt','currency'=>$currency,'amount'=>$amount]);
   if($amount===100)DB::table('crm_invoice_payments')->insert(['invoice_id'=>$id,'amount'=>30,'paid_date'=>'2026-01-01','request_key'=>(string)Str::uuid()]);
  }
  DB::table('crm_invoices')->insert(['user_id'=>$a->id,'client_id'=>$c,'title'=>'Cancelled debt','currency'=>'RUB','amount'=>999,'cancelled_at'=>now()]);
  $rows=DebtRegistry::balances($a->id,$c)->keyBy('currency');
  $this->assertEquals(120,$rows['RUB']->balance);
  $this->assertEquals(2,$rows['RUB']->documents);
  $this->assertEquals(20,$rows['USD']->balance);
  $this->assertCount(0,DebtRegistry::balances($b->id,$c));
  $this->actingAs($a)->get('/crm/finance/debts?client='.$c)->assertOk()->assertSee('Debt client');
  $this->actingAs($b)->get('/crm/finance/debts?client='.$c)->assertNotFound();
 }
}
