<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Накладные — СовДело</title><link rel="stylesheet" href="{{ asset('crm-shell.css') }}"><link rel="stylesheet" href="{{ asset('crm-shop.css') }}"></head><body class="crm-page">
@include('crm-navigation')
@php($ocrAllowed=\App\Services\Crm\InvoiceQueue::allowed(auth()->id()))
<main class="crm-shop"><div class="heading"><h1>Импорт накладных</h1><a class="client-action" href="/crm/shop/purchases">К закупкам</a></div>
@foreach($errors->all() as $error)
<p role="alert">{{ $error }}</p>
@endforeach
<section class="shop-note"><h2>Загрузить оригинал</h2><p>Один PDF или несколько JPG/PNG (до 10 файлов, 10 МБ каждый, 30 МБ суммарно). Распознавание фотографий: {{ $ocrAllowed?'доступно':'отключено' }}.</p><form method="post" action="/crm/shop/invoices" enctype="multipart/form-data" class="shop-form">@csrf
<label>Фотографии в порядке страниц<input type="file" name="documents[]" accept="image/jpeg,image/png" multiple></label><label>Или один PDF<input type="file" name="document" accept="application/pdf"></label><label>Поставщик<select name="supplier_id"><option value="">Не выбран</option>
@foreach($suppliers as $s)
<option value="{{ $s->id }}" @selected(old('supplier_id')==$s->id)>{{ $s->name }}</option>
@endforeach
</select></label><label>Закупка<select name="purchase_id"><option value="">Без привязки</option>
@foreach($purchases as $p)
<option value="{{ $p->id }}" @selected(old('purchase_id')==$p->id)>{{ $p->number }}</option>
@endforeach
</select></label><button class="client-action">Загрузить</button></form></section>
<section class="shop-note"><h2>Загруженные документы</h2>
@forelse($rows as $row)
<div class="shop-form invoice-card" data-invoice="{{ $row->id }}" data-status="{{ $row->status }}"><strong>{{ $row->name }}</strong><span>{{ $row->created_at }}</span><span>{{ ['recognized'=>'Распознано','processing'=>'Распознаётся','ocr_failed'=>'Есть ошибки распознавания','uploaded'=>'Загружено · ожидает OCR'][$row->status]??$row->status }}</span><a class="client-action" href="/crm/shop/invoices/{{ $row->id }}/file" target="_blank" rel="noopener">{{ $row->mime==='application/pdf'?'Скачать PDF':'Просмотреть фото' }}</a>
@php($docPages=$pages->get($row->id,collect()))
@if($docPages->count()>0)
<span>Страниц: {{ $docPages->count() }}</span>
@foreach($docPages as $page)
<a href="/crm/shop/invoices/{{ $row->id }}/pages/{{ $page->id }}" target="_blank" rel="noopener">Лист {{ $page->position }} — {{ $page->name }}</a> <span>{{ ['pending'=>'Ожидает','queued'=>'В очереди','running'=>'Обработка','recognized'=>'Готово','failed'=>'Ошибка'][$page->ocr_status]??'' }}</span>
@endforeach
@endif
@if(!$row->purchase_id && $row->mime!=='application/pdf')
@if($ocrAllowed && in_array($row->status,['uploaded','ocr_failed']))
<form method="post" action="/crm/shop/invoices/{{ $row->id }}/recognize">@csrf<button class="client-action">{{ $row->status==='ocr_failed'?'Повторить неудачные страницы':'Распознать' }}</button></form>
@endif
@if($row->status==='processing')
<div class="ocr-progress" aria-live="polite"><strong data-progress-text>Подключаемся к обработчику…</strong><progress max="{{ max(1,$docPages->count()) }}" value="{{ $docPages->where('ocr_status','recognized')->count() }}"></progress><div data-page-status></div><small data-progress-error></small><a class="client-action" data-review hidden href="/crm/shop/purchases/new?invoice={{ $row->id }}">Проверить позиции</a><form data-retry hidden method="post" action="/crm/shop/invoices/{{ $row->id }}/recognize">@csrf<button class="client-action">Повторить неудачные страницы</button></form></div>
@endif
@if($row->status==='recognized')
<a href="/crm/shop/purchases/new?invoice={{ $row->id }}">Проверить позиции</a>
@endif
@endif
@if($row->purchase_id)
<a href="/crm/shop/purchases/{{ $row->purchase_id }}">Закупка #{{ $row->purchase_id }}</a>
@endif
</div>
@empty
<p>Накладных пока нет.</p>
@endforelse
{{ $rows->links() }}</section></main></div><script src="{{ asset('crm-shop-ocr-progress.js') }}" defer></script></body></html>
