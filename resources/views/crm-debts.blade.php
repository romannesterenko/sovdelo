<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Должники CRM</title><link rel="stylesheet" href="{{ asset('crm-shell.css') }}"><link rel="stylesheet" href="{{ asset('crm-catalog.css') }}"><link rel="stylesheet" href="{{ asset('crm-finance.css') }}"></head><body>@include('crm-navigation')
<main class="catalog finance"><div class="heading"><div><h1>Должники</h1><p>Все счета и остатки оплаты заказов, независимо от отчётного месяца</p></div><a class="client-action" href="/crm/finance">Финансы</a></div>
@if($overlap)<section class="registry"><strong>Требуется сверка: {{ $overlap }} счетов связаны со сделками маркетплейсов.</strong><p>Суммы могут пересекаться. Автоматическое исключение не применяется без подтверждения назначения счёта.</p></section>@endif
<section class="registry finance-summary"><h2>Остатки к оплате</h2>
@forelse($totals as $t)
<div class="finance-currency">{{ $t->currency }}</div><div class="finance-kpis"><div class="finance-kpi"><small>Всего к оплате</small><strong>{{ number_format($t->balance,2,',',' ') }}</strong></div><div class="finance-kpi expense"><small>Просроченные счета</small><strong>{{ number_format($t->overdue,2,',',' ') }}</strong></div><div class="finance-kpi"><small>Из них заказы не выданы полностью</small><strong>{{ number_format($t->pending,2,',',' ') }}</strong></div></div>
@empty
<p>Нет открытых задолженностей.</p>
@endforelse
<p>Остаток частично выданного заказа показан целиком, без условного распределения оплаты по товарам.</p></section>
<section class="registry"><form class="finance-period" method="get">@if(request('client'))<input type="hidden" name="client" value="{{ request('client') }}">@endif<label>Поиск<input name="q" value="{{ $q }}" placeholder="Клиент, телефон, документ"></label><label>Направление<select name="source"><option value="">Все</option>@foreach(['shop'=>'Магазин и услуги','invoice'=>'Счета CRM','marketplace'=>'Маркетплейсы'] as $k=>$v)<option value="{{ $k }}" @selected(request('source')===$k)>{{ $v }}</option>@endforeach</select></label><label>Статус<select name="state">@foreach(['open'=>'Открытые','closed'=>'Погашенные','all'=>'Все'] as $k=>$v)<option value="{{ $k }}" @selected($state===$k)>{{ $v }}</option>@endforeach</select></label><button class="client-action">Показать</button><a href="/crm/finance/debts">Сбросить</a></form>
<h2>Открытые остатки по клиентам (по выбранным фильтрам)</h2><div class="catalog-table"><table><thead><tr><th>Клиент</th><th>Документов</th><th>Остаток</th></tr></thead><tbody>
@forelse($groups as $g)
<tr><td>@if($g->client_id)<a href="/crm/finance/debts?client={{ $g->client_id }}">{{ $g->client_name }}</a>@else Без клиента @endif <small>{{ $g->phone }}</small></td><td>{{ $g->documents }}</td><td>{{ number_format($g->balance,2,',',' ') }} {{ $g->currency }}</td></tr>
@empty
<tr><td colspan="3">Нет открытых остатков.</td></tr>
@endforelse
</tbody></table></div>{{ $groups->links() }}<h2>Документы</h2><div class="catalog-table"><table><thead><tr><th>Клиент</th><th>Документ</th><th>Сумма</th><th>Оплачено</th><th>Остаток</th><th>Состояние</th><th>Действие</th></tr></thead><tbody>
@forelse($rows as $row)
<tr><td>@if($row->client_id)<a href="/crm/clients/{{ $row->client_id }}">{{ $row->client_name }}</a>@else Без клиента @endif<small>{{ $row->phone }}</small></td><td>{{ $row->title }}<small>{{ ['shop'=>'Магазин / услуги','invoice'=>'Счёт CRM','marketplace'=>'Маркетплейс'][$row->source] }}</small></td><td>{{ number_format($row->amount,2,',',' ') }} {{ $row->currency }}</td><td>{{ number_format($row->paid,2,',',' ') }}</td><td>{{ number_format(max(0,$row->amount-$row->paid),2,',',' ') }}</td><td>@if($row->paid >= $row->amount) Оплачено @elseif($row->due_date && $row->due_date < $today) Просрочено @else {{ ['invoice'=>'Ожидает оплаты','pending'=>'Не выдан','partial'=>'Частично выдан','issued'=>'Выдан'][$row->stage] }} @endif<small>{{ $row->due_date }}</small></td><td>@if($row->source==='marketplace') @if($settings['marketplace_enabled'])<a href="/crm/marketplaces?order={{ $row->id }}#order-{{ $row->id }}">Оплата / история</a>@else Модуль выключен @endif @else <a href="/crm/finance?invoice={{ $row->id }}#invoice-form">Оплата / история</a> @endif</td></tr>
@empty
<tr><td colspan="7">Нет операций по выбранным условиям.</td></tr>
@endforelse
</tbody></table></div>{{ $rows->links() }}</section></main></div></body></html>
