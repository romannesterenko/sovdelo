<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Инвентаризация — СовДело</title><link rel="stylesheet" href="{{ asset('crm-shell.css') }}"><link rel="stylesheet" href="{{ asset('crm-shop.css') }}"></head><body class="crm-page">
@include('crm-navigation')
<main class="crm-shop"><div class="heading"><div><h1>Инвентаризация</h1><p>Фиксация фактического количества по одному товару</p></div><a class="client-action" href="/crm/shop/stock">К складу</a></div>
<section class="shop-note"><p>Вводите фактическое количество на текущий момент, включая уже принятые товары. Ноль означает отсутствие товара. Не проводите продажи или приёмки пересчитываемого товара во время подсчёта. Поздние изменения старых продаж требуют повторной сверки. Себестоимость не изменяется.</p></section>
@if(session('stock_saved'))
<p role="status">{{ session('stock_saved') }}</p>
@endif
@foreach($errors->all() as $error)
<p role="alert">{{ $error }}</p>
@endforeach
<form class="shop-form" method="get"><label>Точка<select name="point" required><option value="">Выберите точку</option>
@foreach($points as $p)
<option value="{{ $p->id }}" @selected($point==(int)$p->id)>{{ $p->name }}</option>
@endforeach
</select></label><label>Поиск<input name="q" value="{{ $q }}"></label><button class="client-action">Показать</button></form>
@if($point)
<section class="shop-note"><div class="purchase-register"><table><thead><tr><th>Товар</th><th>Расчётный остаток</th><th>Фактическое количество</th></tr></thead><tbody>
@forelse($rows as $row)
<tr><td>{{ $row->name }}<br><small>{{ $row->sku }}</small></td><td>{{ $row->balance??0 }} {{ $row->unit }}<br><small>{{ $row->counted ? 'Пересчитан ранее' : 'Не пересчитан' }}</small></td><td><form method="post" action="/crm/shop/stock/count">
@csrf
<input type="hidden" name="point" value="{{ $point }}"><input type="hidden" name="catalog_id" value="{{ $row->id }}"><input type="hidden" name="expected" value="{{ $row->balance??0 }}"><input type="hidden" name="request_key" value="{{ \Illuminate\Support\Str::uuid() }}"><input aria-label="Фактическое количество {{ $row->name }}" name="quantity" type="number" min="0" max="999999999" step="0.001" required><button class="client-action">Зафиксировать</button></form></td></tr>
@empty
<tr><td colspan="3">Товары не найдены.</td></tr>
@endforelse
</tbody></table></div>{{ $rows->links() }}</section>
@endif
<section class="shop-note"><h2>Последние 30 сверок</h2><div class="purchase-register"><table><thead><tr><th>Дата</th><th>Товар</th><th>Точка</th><th>До</th><th>Факт</th><th>Коррекция</th></tr></thead><tbody>
@forelse($history as $h)
<tr><td>{{ $h->created_at }}</td><td>{{ $h->name }}</td><td>{{ $points->firstWhere('id',$h->point_id)?->name??'№'.$h->point_id }}</td><td>{{ $h->balance_before }}</td><td>{{ $h->quantity }}</td><td>{{ $h->delta }}</td></tr>
@empty
<tr><td colspan="6">Сверок пока нет.</td></tr>
@endforelse
</tbody></table></div></section></main></div></body></html>
