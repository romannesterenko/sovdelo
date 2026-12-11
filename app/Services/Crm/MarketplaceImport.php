<?php
namespace App\Services\Crm;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class MarketplaceImport
{
    private function cents($value): int
    {
        return (int) round((float) $value * 100);
    }

    public function create(User $owner, array $payload): int
    {
        $money = ['required','numeric','min:0','max:10000000','decimal:0,2'];
        $data = Validator::make($payload, [
            'request_key'=>'required|uuid', 'client_id'=>'required|integer',
            'agreed_total'=>$money, 'paid_total'=>$money,
            'payment_method'=>'nullable|in:cash,card,transfer',
            'items'=>'required|array|min:1|max:100',
            'items.*'=>'required|array:platform,article,name,variant,product_url,quantity,regular_unit_price,actual_unit_price,image_url',
            'items.*.platform'=>'required|in:wb,ozon',
            'items.*.article'=>'required_if:items.*.platform,wb|nullable|string|max:100', 'items.*.name'=>'required|string|max:500',
            'items.*.variant'=>'nullable|string|max:240', 'items.*.product_url'=>'nullable|url:http,https|max:2000',
            'items.*.quantity'=>'required|integer|min:1|max:1000',
            'items.*.image_url'=>'nullable|url:https|max:2000',
            'items.*.regular_unit_price'=>['nullable','numeric','min:0','max:10000000','decimal:0,2'], 'items.*.actual_unit_price'=>$money,
        ])->validate();
        if ($this->cents($data['paid_total']) > 0 && empty($data['payment_method'])) {
            throw ValidationException::withMessages(['payment_method'=>'Укажите способ оплаты.']);
        }
        $hash = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
        return DB::transaction(function () use ($owner,$data,$hash) {
            User::query()->whereKey($owner->id)->lockForUpdate()->firstOrFail();
            $access = app(Access::class);
            $settings = $access->settings($owner);
            abort_unless($access->enabled($owner) && $settings['marketplace_enabled'], 404);
            $orders = DB::table('crm_marketplace_orders');
            $existing = (clone $orders)->where('user_id',$owner->id)->where('request_key',$data['request_key'])->first();
            if ($existing) {
                abort_unless(hash_equals($existing->request_hash ?? '',$hash),409);
                return (int) $existing->id;
            }
            abort_unless(DB::table('crm_clients')->where('user_id',$owner->id)->where('id',$data['client_id'])->whereNull('archived_at')->exists(),404);
            $now = now();
            $id = $orders->insertGetId([
                'user_id'=>$owner->id,'client_id'=>$data['client_id'],
                'number'=>'MP-'.strtolower($data['request_key']), 'currency'=>'RUB',
                'agreed_total'=>$data['agreed_total'],'commission_rate'=>$settings['marketplace_commission'],
                'request_key'=>$data['request_key'],'request_hash'=>$hash,'created_at'=>$now,'updated_at'=>$now,
            ]);
            foreach ($data['items'] as $item) {
                $item['article'] = $item['article'] ?? '';
                $itemId = DB::table('crm_marketplace_order_items')->insertGetId(array_merge($item,[
                    'order_id'=>$id,'status'=>'in_transit','created_at'=>$now,'updated_at'=>$now,
                ]));
                DB::table('crm_marketplace_item_events')->insert([
                    'item_id'=>$itemId,'actor_id'=>$owner->id,'kind'=>'imported','source'=>'extension',
                    'quantity'=>$item['quantity'],'request_key'=>$data['request_key'],'occurred_at'=>$now,'created_at'=>$now,'updated_at'=>$now,
                ]);
            }
            if ($this->cents($data['paid_total']) > 0) {
                DB::table('crm_marketplace_order_payments')->insert([
                    'order_id'=>$id,'kind'=>'customer_payment','amount'=>$data['paid_total'],'method'=>$data['payment_method'],
                    'paid_at'=>$now,'request_key'=>$data['request_key'],'created_at'=>$now,'updated_at'=>$now,
                ]);
            }
            return (int) $id;
        });
    }
}
