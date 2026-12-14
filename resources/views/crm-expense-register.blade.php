<section class="registry"><h2>Расходы за выбранный месяц</h2><p>Прямые затраты, уже включённые в себестоимость или маржу, отмечайте отдельно. Старые записи классифицируйте вручную.</p>
<div class="finance-kpis">
@foreach($expenseTotals->groupBy('currency') as $cur=>$items)
@foreach(['Операционные расходы'=>$items->whereNotNull('expense_category')->whereNotIn('expense_category',$nonOperatingCategories)->sum('total'),'Проценты по кредитам'=>$items->where('expense_category','interest')->sum('total'),'Закупки, основной долг и переводы'=>$items->whereIn('expense_category',['stock','principal','transfer'])->sum('total'),'Уже учтённые прямые затраты'=>$items->whereIn('expense_category',['service_direct','marketplace_direct'])->sum('total'),'Без категории'=>$items->whereNull('expense_category')->sum('total')] as $label=>$amount)
<div class="finance-kpi expense"><small>{{ $label }}</small><strong>{{ number_format((float)$amount,2,',',' ') }} {{ $cur==='RUB'?'₽':$cur }}</strong></div>
@endforeach
@endforeach
</div>
<div class="catalog-table"><table><thead><tr><th>Дата / расход</th><th>Сумма</th><th>Категория</th></tr></thead><tbody>
@forelse($expenseRows as $entry)
<tr><td>{{ $entry->entry_date }} · {{ $entry->title }}</td><td>{{ number_format((float)$entry->amount,2,',',' ') }} {{ $entry->currency==='RUB'?'₽':$entry->currency }}</td><td><form class="finance-classify" method="post" action="/crm/finance/cash/{{ $entry->id }}/category">
@csrf
@method('PUT')
<select name="expense_category" required><option value="">Без категории</option>@foreach($expenseCategories as $key=>$label)<option value="{{ $key }}" @selected($entry->expense_category===$key)>{{ $label }}</option>@endforeach</select><button class="client-action">Сохранить</button></form></td></tr>
@empty<tr><td colspan="3">Нет расходов</td></tr>@endforelse
</tbody></table></div>{{ $expenseRows->links() }}<a class="client-action" href="#cash">Добавить операцию</a></section>
