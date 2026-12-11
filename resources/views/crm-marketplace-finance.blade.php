<section class="registry finance-summary">
<h2>Маркетплейсы · заказы выбранного месяца</h2>
@forelse($marketplaceFinance as $mp)
<div class="crm-finance-summary-grid finance-kpis">
@foreach(['revenue'=>'Сумма заказов','paid'=>'Получено по заказам','debt'=>'Остаток к оплате','expected'=>'Ожидаемая валовая прибыль'] as $key=>$label)
<div class="finance-kpi"><small>{{ $label }}</small><strong>{{ number_format((float)$mp->$key,2,',',' ') }} {{ $mp->currency }}</strong></div>
@endforeach
</div>
@if($mp->excluded)<p>Заказы вне расчёта ожидаемой прибыли: {{ $mp->excluded }}.</p>@endif
@empty
<p>Нет заказов за период.</p>
@endforelse
<p>Платежи клиентов включены в денежные поступления по дате оплаты. Закупочная стоимость пока не подтверждает факт расхода денег. Прибыль до выдачи — прогноз, не фактический денежный результат.</p>
<a href="/crm/marketplaces">Открыть заказы</a>
</section>
