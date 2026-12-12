<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Склад — СовДело</title><link rel="stylesheet" href="{{ asset('crm-shell.css') }}"><link rel="stylesheet" href="{{ asset('crm-shop.css') }}"></head><body class="crm-page">
@include('crm-navigation')
<main class="crm-shop"><div class="heading"><div><h1>Склад</h1><p>Расчётные движения товаров по торговым точкам</p></div><a class="client-action" href="/crm/shop/stock/moves">Движения</a><a class="client-action" href="/crm/shop/stock/count">Инвентаризация</a><a class="client-action" href="/crm/shop">К магазину</a></div>
<section class="shop-note"><strong>Переходный учёт</strong><p>Остаток рассчитан из всех проведённых приёмок и неотменённых продаж. Учтены корректировки инвентаризации, списания и перемещения. Непересчитанные товары не имеют подтверждённого начального остатка. Отрицательные значения требуют инвентаризации.</p><p>Оценка себестоимости предварительная: только для пересчитанных товаров с известной стоимостью всех оставшихся запасов. Не используется для расчёта прибыли. Дополнительные расходы закупки не распределены.</p><p>Продаж без связи с каталогом: {{ $unmapped }}. Они не включены в остатки.</p></section>
@if(session('stock_saved'))<p role="status">{{ session('stock_saved') }}</p>@endif
@foreach($errors->all() as $error)
<p role="alert">{{ $error }}</p>
@endforeach
<form class="shop-form" method="get"><label>Торговая точка<select name="point"><option value="">Все точки</option>@foreach($points as $p)<option value="{{ $p->id }}" @selected($point===$p->id)>{{ $p->name }}</option>@endforeach</select></label><label>Товар<input name="q" value="{{ $q }}" placeholder="Название или артикул"></label><label><input type="checkbox" name="unknown" value="1" @checked($unknown)> Только неизвестная стоимость (на странице)</label><button class="client-action">Показать</button></form>
<form method="post" action="/crm/shop/stock/valuation">
@csrf
<section class="shop-note"><h2>Движения и расчётные остатки</h2><div class="purchase-register"><table><thead><tr><th>Товар</th><th>Точка</th><th>Принято</th><th>Продано</th><th>Коррекция</th><th>Расчётный остаток</th><th>Средняя себестоимость</th><th>Стоимость остатка</th><th>Новая цена за единицу</th></tr></thead><tbody>
@forelse($rows as $row)
@if(!$unknown || $row->average_cost === null)
<tr><td>{{ $row->name }}<br><small>{{ $row->sku }}</small></td><td>{{ $points->firstWhere('id',$row->point_id)?->name ?? 'Точка №'.$row->point_id }}</td><td>{{ rtrim(rtrim(number_format($row->incoming,3,'.',''),'0'),'.') }}</td><td>{{ rtrim(rtrim(number_format($row->outgoing,3,'.',''),'0'),'.') }}</td><td>{{ $row->adjustment }}</td><td><small>{{ $row->counted ? "Пересчитан ранее" : "Не пересчитан" }}</small><br><strong>{{ rtrim(rtrim(number_format($row->balance,3,'.',''),'0'),'.') }} {{ $row->unit }}</strong> @if($row->balance<0)<small style="color:#fca5a5">Требуется сверка</small>@endif</td><td>{{ $row->average_cost === null ? "Не определена" : number_format($row->average_cost,2,","," ")." ".$row->currency }}</td><td>{{ $row->average_cost === null ? "—" : number_format($row->average_cost*$row->balance,2,","," ")." ".$row->currency }}</td><td>
@if($row->counted && $row->balance>0 && $points->firstWhere('id',$row->point_id)?->active)
<input type="hidden" name="rows[{{ $loop->index }}][point]" value="{{ $row->point_id }}"><input type="hidden" name="rows[{{ $loop->index }}][catalog]" value="{{ $row->id }}"><input type="hidden" name="rows[{{ $loop->index }}][expected]" value="{{ number_format($row->balance,3,'.','') }}"><input type="hidden" name="rows[{{ $loop->index }}][request_key]" value="{{ (string) \Illuminate\Support\Str::uuid() }}"><input type="number" min="0" max="999999999" step="0.0001" name="rows[{{ $loop->index }}][cost]" aria-label="Новая себестоимость {{ $row->name }}" placeholder="{{ $row->currency }}">
@else
—
@endif
</td></tr>
@endif
@empty<tr><td colspan="9">Нет зарегистрированных движений.</td></tr>@endforelse
</tbody></table></div><label>Причина оценки <input name="reason" required maxlength="500" placeholder="Начальная стоимость по накладной"></label><button class="client-action">Сохранить заполненные цены</button><p>Пустые поля пропускаются. Ноль означает явно заданную нулевую стоимость. Оценка не меняет количество и кассу.</p></section></form>{{ $rows->links() }}
<section class="shop-note"><h2>Последние оценки запасов</h2><div class="purchase-register"><table><thead><tr><th>Дата</th><th>Товар</th><th>Точка</th><th>Количество</th><th>Цена</th><th>Причина</th></tr></thead><tbody>
@foreach($history as $h)
<tr><td>{{ $h->created_at }}</td><td>{{ $h->name }}</td><td>{{ $points->firstWhere('id',$h->point_id)?->name ?? $h->point_id }}</td><td>{{ $h->quantity }}</td><td>{{ $h->unit_cost }} {{ $h->currency }}</td><td>{{ $h->reason }}</td></tr>
@endforeach
</tbody></table></div></section></main></div></body></html>
