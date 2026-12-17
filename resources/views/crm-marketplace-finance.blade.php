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
<p>Платежи клиентов включены в денежные поступления по дате оплаты. Фактические суммы выкупа и возвраты учитываются только после регистрации платежа в заказе. Расчётная закупочная стоимость не является расходом денег. Прибыль до выдачи — прогноз, не фактический денежный результат.</p>
<a href="/crm/marketplaces">Открыть заказы</a>
</section>
