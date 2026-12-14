<section class="registry finance-summary" id="profit">
<div class="finance-heading"><h2>Результаты бизнеса</h2></div>
@php($currencies = $shopFinance->pluck('currency')->merge($deliveryFinance->pluck('currency'))->merge($marketplaceFinance->pluck('currency'))->merge($marketplaceRealized->pluck('currency'))->merge($cashTotals->pluck('currency'))->merge($stockLosses->pluck('currency')->filter())->push($currency)->unique()->sort())
@foreach($currencies as $cur)
@php($fmt = fn($n) => number_format((float)$n,2,',',' ').' '.($cur==='RUB'?'₽':$cur))
@php($expenses = $expenseTotals->where('currency',$cur))
@php($operating = $expenses->whereNotNull('expense_category')->whereNotIn('expense_category',$nonOperatingCategories)->sum('total'))
@php($interest = $expenses->where('expense_category','interest')->sum('total'))
@php($unclassified = $expenses->whereNull('expense_category')->sum('total'))
@php($goods = $shopFinance->where('currency',$cur)->where('kind','product')->sum('revenue'))
@php($product = $shopFinance->where('currency',$cur)->firstWhere('kind','product'))
@php($knownRevenue = $product->known_revenue ?? 0)
@php($knownCost = $product->known_cost ?? 0)
@php($unknownLines = $product->unknown_lines ?? 0)
@php($loss = $stockLosses->where('currency',$cur)->sum('cost'))
@php($serviceRow = $shopFinance->where('currency',$cur)->where('kind','service')->first())
@php($services = $shopFinance->where('currency',$cur)->where('kind','service')->sum('revenue'))
@php($delivery = $deliveryFinance->where('currency',$cur)->sum('revenue'))
@php($realized = $marketplaceRealized->firstWhere('currency',$cur))
@php($serviceMargin = ($serviceRow->known_revenue ?? 0) - ($serviceRow->known_cost ?? 0))
@php($marketMargin = ($realized->revenue ?? 0) - ($realized->cost ?? 0))
@php($grossResult = $knownRevenue - $knownCost + $serviceMargin + $marketMargin + $delivery)
@php($partialResult = $grossResult - $loss - $operating - $interest)
@php($market = $marketplaceFinance->firstWhere('currency',$cur))
<div class="finance-currency">{{ $cur }}</div>
<div class="finance-kpis"><div class="finance-kpi"><small>Предварительный результат бизнеса</small><strong>{{ $fmt($partialResult) }}</strong><small>Не окончательная чистая прибыль</small></div><div class="finance-kpi income"><small>Прогноз маржи заказов месяца (включая частично выданные)</small><strong>{{ $fmt($market->expected ?? 0) }}</strong></div><div class="finance-kpi expense"><small>Зарегистрированные денежные расходы</small><strong>{{ $fmt($cashTotals->firstWhere('currency',$cur)->expense ?? 0) }}</strong></div></div>
<div class="catalog-table"><table><thead><tr><th>Направление</th><th>Выручка / заказы</th><th>Результат до общих расходов</th></tr></thead><tbody>
<tr><td>Магазин</td><td>{{ $fmt($goods) }}</td><td>{{ $fmt($knownRevenue - $knownCost) }} <small>По строкам с известной себестоимостью</small></td></tr>
<tr><td>Услуги</td><td>{{ $fmt($services) }}</td><td>{{ $fmt(($serviceRow->known_revenue ?? 0) - ($serviceRow->known_cost ?? 0)) }} <small>По известным затратам; без оценки: {{ $fmt($services - ($serviceRow->known_revenue ?? 0)) }} ({{ $serviceRow->unknown_lines ?? 0 }} строк)</small></td></tr>
<tr><td>Маркетплейсы</td><td>{{ $fmt($market->revenue ?? 0) }} <small>Сумма заказов</small></td><td>{{ $fmt(($realized->revenue ?? 0) - ($realized->cost ?? 0)) }} <small>Маржа по выдачам периода (расчётная)</small></td></tr>
<tr><td>Доставки</td><td>{{ $fmt($delivery) }}</td><td>{{ $fmt($delivery) }} <small>До общих расходов</small></td></tr>
<tr><td>Суммарный результат направлений</td><td>—</td><td>{{ $fmt($grossResult) }}</td></tr>
<tr><td>Известные складские потери</td><td>—</td><td>{{ $fmt(-$loss) }}</td></tr>
<tr><td>Оплаченные операционные расходы</td><td>—</td><td>{{ $fmt(-$operating) }}</td></tr>
<tr><td>Оплаченные проценты</td><td>—</td><td>{{ $fmt(-$interest) }}</td></tr>
<tr><td><strong>Предварительный результат</strong></td><td>—</td><td><strong>{{ $fmt($partialResult) }}</strong></td></tr>
</tbody></table></div>
<p>Полнота данных: товары без оценки — {{ $unknownLines }} строк; услуги — {{ $serviceRow->unknown_lines ?? 0 }} строк; выдачи маркетплейсов без оценки — {{ $realized->unknown_quantity ?? 0 }} шт.; расходы без категории — {{ $fmt($unclassified) }}. Неизвестные позиции исключены из результата, а не оценены в ноль.</p>
<div class="finance-kpis">
<div class="finance-kpi expense"><small>Общие операционные расходы (оплаченные)</small><strong>{{ $fmt($operating) }}</strong></div>
<div class="finance-kpi expense"><small>Проценты по кредитам (оплаченные)</small><strong>{{ $fmt($interest) }}</strong></div>
<div class="finance-kpi"><small>Расходы без категории</small><strong>{{ $fmt($unclassified) }}</strong></div>
<div class="finance-kpi"><small>Прямые затраты, отмеченные как уже учтённые</small><strong>{{ $fmt($expenses->whereIn('expense_category',['service_direct','marketplace_direct'])->sum('total')) }}</strong></div>
<div class="finance-kpi"><small>Маркетплейсы: выручка по выдачам</small><strong>{{ $fmt($realized->revenue ?? 0) }}</strong></div>
<div class="finance-kpi"><small>Маркетплейсы: расчётная стоимость выдач</small><strong>{{ $fmt($realized->cost ?? 0) }}</strong><small>Без оценки: {{ $realized->unknown_quantity ?? 0 }} шт.</small></div>
<div class="finance-kpi"><small>Себестоимость известных продаж</small><strong>{{ $fmt($knownCost) }}</strong></div>
<div class="finance-kpi"><small>Выручка без себестоимости</small><strong>{{ $fmt($goods - $knownRevenue) }}</strong><small>Строк: {{ $unknownLines }}</small></div>
<div class="finance-kpi"><small>Покрытие выручки себестоимостью</small><strong>{{ $goods > 0 ? number_format(100 * $knownRevenue / $goods,1,',',' ') . '%' : '—' }}</strong></div>
<div class="finance-kpi expense"><small>Известные списания и недостачи</small><strong>{{ $fmt($loss) }}</strong></div>
</div>
@endforeach
<p>Складские потери без известной стоимости или валюты: {{ $stockLosses->sum('unknown_lines') }} операций за период (все валюты). Не включены в денежную оценку.</p>
<p>Закупка запасов не уменьшает прибыль до продажи. Платежи клиентов маркетплейсов не являются заработком. Расходы на поездки общие для всех направлений. Результат сочетает маржу по продажам и выдачам с оплаченными расходами. Не учитывает все начисленные обязательства, возвраты и неподтверждённые закупочные затраты. Ручная классификация прямых затрат требует сверки.</p>
</section>
