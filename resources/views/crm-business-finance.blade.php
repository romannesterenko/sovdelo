<section class="registry finance-summary" id="profit">
<div class="finance-heading"><h2>Результаты бизнеса</h2><form method="get" action="/crm/finance"><label>Месяц <input type="month" name="period" value="{{ $period }}" required></label><button class="client-action">Показать</button></form></div>
@php($currencies = $shopFinance->pluck('currency')->merge($deliveryFinance->pluck('currency'))->merge($marketplaceFinance->pluck('currency'))->merge($cashTotals->pluck('currency'))->push($currency)->unique()->sort())
@foreach($currencies as $cur)
@php($fmt = fn($n) => number_format((float)$n,2,',',' ').' '.$cur)
@php($goods = $shopFinance->where('currency',$cur)->where('kind','product')->sum('revenue'))
@php($services = $shopFinance->where('currency',$cur)->where('kind','service')->sum('revenue'))
@php($delivery = $deliveryFinance->where('currency',$cur)->sum('revenue'))
@php($market = $marketplaceFinance->firstWhere('currency',$cur))
<div class="finance-currency">{{ $cur }}</div>
<div class="finance-kpis"><div class="finance-kpi"><small>Чистая прибыль бизнеса</small><strong>—</strong><small>Себестоимость и классификация затрат не завершены</small></div><div class="finance-kpi income"><small>Ожидаемая маржа маркетплейсов</small><strong>{{ $fmt($market->expected ?? 0) }}</strong></div><div class="finance-kpi expense"><small>Зарегистрированные денежные расходы</small><strong>{{ $fmt($cashTotals->firstWhere('currency',$cur)->expense ?? 0) }}</strong></div></div>
<div class="catalog-table"><table><thead><tr><th>Направление</th><th>Выручка / заказы</th><th>Результат до общих расходов</th></tr></thead><tbody>
<tr><td>Магазин</td><td>{{ $fmt($goods) }}</td><td>— Себестоимость не подключена</td></tr>
<tr><td>Услуги</td><td>{{ $fmt($services) }}</td><td>— Прямые затраты не подключены</td></tr>
<tr><td>Маркетплейсы</td><td>{{ $fmt($market->revenue ?? 0) }} <small>Сумма заказов</small></td><td>{{ $fmt($market->expected ?? 0) }} <small>Ожидаемая маржа</small></td></tr>
<tr><td>Доставки</td><td>{{ $fmt($delivery) }}</td><td>{{ $fmt($delivery) }} <small>До общих расходов</small></td></tr>
</tbody></table></div>
@endforeach
<p>Закупка запасов не уменьшает прибыль до продажи. Платежи клиентов маркетплейсов не являются заработком. Расходы на поездки общие для всех направлений. Полный расчёт прибыли пока недоступен.</p>
</section>
