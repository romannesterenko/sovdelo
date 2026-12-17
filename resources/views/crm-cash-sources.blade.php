@if($cashSources->isNotEmpty())
<details class="crm-cash-sources" style="margin:12px 0">
<summary style="cursor:pointer;font-weight:600">Из чего складывается движение денег</summary>
@foreach($cashSources->groupBy('currency') as $cur=>$rows)
<div style="overflow:auto;margin-top:8px"><table style="width:100%;border-collapse:collapse;text-align:left;font-size:13px"><thead><tr><th style="padding:8px">Источник · {{ $cur }}</th><th style="padding:8px;text-align:right">Поступления</th><th style="padding:8px;text-align:right">Расходы</th></tr></thead><tbody>
@foreach($rows as $source)
<tr style="border-top:1px solid #477461"><td style="padding:8px">{{ \App\Services\Crm\CashLedger::LABELS[$source->source] }}</td><td style="padding:8px;text-align:right;white-space:nowrap">{{ number_format($source->income,2,',',' ') }}</td><td style="padding:8px;text-align:right;white-space:nowrap">{{ number_format($source->expense,2,',',' ') }}</td></tr>
@endforeach
</tbody></table></div>
@endforeach
</details>
@endif
@if($unverifiedCancellations)
<p style="padding:10px;border:1px solid #b98c4e;border-radius:8px">Требуют сверки: {{ $unverifiedCancellations }} отменённых прямых продаж выбранного месяца без подтверждённого возврата денег. Их денежные движения не восстановлены автоматически.</p>
@endif
