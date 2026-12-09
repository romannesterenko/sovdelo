<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Накладные — СовДело</title><link rel="stylesheet" href="{{ asset('crm-shell.css') }}"><link rel="stylesheet" href="{{ asset('crm-shop.css') }}"></head><body class="crm-page">
@include('crm-navigation')
<main class="crm-shop"><div class="heading"><h1>Импорт накладных</h1><a class="client-action" href="/crm/shop/purchases">К закупкам</a></div>
@foreach($errors->all() as $error)
<p role="alert">{{ $error }}</p>
@endforeach
<section class="shop-note"><h2>Загрузить оригинал</h2><p>Один PDF или несколько JPG/PNG (до 10 файлов, 10 МБ каждый, 30 МБ суммарно). Распознавание фотографий: {{ config('shop_ocr.driver') }}.</p><form method="post" action="/crm/shop/invoices" enctype="multipart/form-data" class="shop-form">@csrf
<label>PDF или фотографии в порядке страниц<input type="file" name="documents[]" accept="image/jpeg,image/png" multiple></label><label>Или один PDF<input type="file" name="document" accept="application/pdf"></label><label>Поставщик<select name="supplier_id"><option value="">Не выбран</option>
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
<div class="shop-form"><strong>{{ $row->name }}</strong><span>{{ $row->created_at }}</span><span>{{ $row->status==='recognized'?'Распознано':'Загружено · ожидает OCR' }}</span><a class="client-action" href="/crm/shop/invoices/{{ $row->id }}/file" target="_blank" rel="noopener">{{ $row->mime==='application/pdf'?'Скачать PDF':'Просмотреть фото' }}</a>
@php($docPages=$pages->get($row->id,collect()))
@if($docPages->count()>1)
<span>Страниц: {{ $docPages->count() }} · OCR в следующем обновлении</span>
@foreach($docPages as $page)
<a href="/crm/shop/invoices/{{ $row->id }}/pages/{{ $page->id }}" target="_blank" rel="noopener">Лист {{ $page->position }} — {{ $page->name }}</a>
@endforeach
@endif
@if($docPages->count()<=1 && !$row->purchase_id && $row->mime!=='application/pdf')
<form method="post" action="/crm/shop/invoices/{{ $row->id }}/recognize">@csrf<button class="client-action">{{ $row->status==='recognized'?'Распознать повторно':'Распознать' }}</button></form>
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
{{ $rows->links() }}</section></main></div></body></html>
