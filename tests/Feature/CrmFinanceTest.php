<?php
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CrmFinanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_partial_payments_replay_overpayment_and_owner_isolation(): void
    {
        config(['crm.enabled' => true]);
        $a = User::create(['name'=>'A','email'=>'finance-a@example.com','password'=>'example-password-123']);
        $b = User::create(['name'=>'B','email'=>'finance-b@example.com','password'=>'example-password-123']);
        $this->actingAs($a)->post('/crm/finance', [
            'title' => 'Test invoice', 'amount' => '100.00', 'currency' => 'RUB',
        ])->assertRedirect();
        $id = DB::table('crm_invoices')->where('user_id', $a->id)->value('id');
        $url = '/crm/finance/'.$id.'/payments';
        $payment = ['amount' => '30.10', 'paid_date' => '2026-01-01', 'request_key' => (string) Str::uuid()];
        $this->post($url, $payment)->assertRedirect();
        $this->post($url, $payment)->assertRedirect();
        $this->assertDatabaseCount('crm_invoice_payments', 1);
        $payment['request_key'] = (string) Str::uuid();
        $payment['amount'] = '69.91';
        $this->postJson($url, $payment)->assertUnprocessable()->assertJsonValidationErrors('amount');
        $payment['amount'] = '69.90';
        $this->actingAs($b)->postJson($url, $payment)->assertNotFound();
        $this->actingAs($a)->post($url, $payment)->assertRedirect();
        $this->assertDatabaseCount('crm_invoice_payments', 2);
        $this->assertEquals('100.00', DB::table('crm_invoice_payments')->where('invoice_id', $id)->sum('amount'));
        $this->get('/crm/finance?invoice='.$id)->assertOk();
        $this->actingAs($b)->get('/crm/finance?invoice='.$id)->assertNotFound();
    }

    public function test_planned_operations_require_confirmation_and_cannot_be_replayed(): void
    {
        config(['crm.enabled' => true]);
        $a = User::create(['name'=>'A','email'=>'finance-a@example.com','password'=>'example-password-123']);
        $b = User::create(['name'=>'B','email'=>'finance-b@example.com','password'=>'example-password-123']);
        $this->actingAs($a);
        $data = ['title' => 'Planned expense', 'kind' => 'expense', 'amount' => '65.25', 'currency' => 'RUB', 'entry_date' => '2026-01-01', 'status' => 'planned', 'request_key' => (string) Str::uuid()];
        $this->post('/crm/finance/cash', $data)->assertRedirect();
        $this->post('/crm/finance/cash', $data)->assertRedirect();
        $this->assertDatabaseCount('crm_cash_entries', 1);
        $id = DB::table('crm_cash_entries')->value('id');
        $url = '/crm/finance/cash/'.$id.'/status';
        $this->assertDatabaseHas('crm_cash_entries', ['id' => $id, 'status' => 'planned']);
        $this->actingAs($b)->putJson($url, ['action' => 'cancel'])->assertNotFound();
        $this->actingAs($a)->put($url, ['action' => 'confirm', 'actual_date' => '2026-01-02'])->assertRedirect();
        $this->assertDatabaseHas('crm_cash_entries', ['id' => $id, 'status' => 'actual', 'entry_date' => '2026-01-02']);
        $this->putJson($url, ['action' => 'cancel'])->assertStatus(409);
        $data['request_key'] = (string) Str::uuid();
        $this->post('/crm/finance/cash', $data)->assertRedirect();
        $other = DB::table('crm_cash_entries')->where('request_key', $data['request_key'])->value('id');
        $this->put('/crm/finance/cash/'.$other.'/status', ['action' => 'cancel'])->assertRedirect();
        $this->assertDatabaseHas('crm_cash_entries', ['id' => $other, 'status' => 'cancelled']);
        $this->get('/crm/finance?period=2026-01')->assertOk();
        config(['crm.enabled' => false]);
        $this->get('/crm/finance')->assertNotFound();
    }
}
