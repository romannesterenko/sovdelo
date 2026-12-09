
@if($errors->any())
<ul role="alert">
@foreach($errors->all() as $error)
<li>{{ $error }}</li>
@endforeach
</ul>
@endif
<form class="shop-form supplier-form" method="post" action="{{ $supplier ? '/crm/shop/suppliers/'.$supplier->id : '/crm/shop/suppliers' }}">
@csrf
@if($supplier)
@method('PUT')
<input type="hidden" name="version" value="{{ $supplier->version }}">
@endif
@foreach(['name'=>'Название','contact'=>'Контактное лицо','phone'=>'Телефон','email'=>'Email','website'=>'Сайт','address'=>'Адрес','requisites'=>'Реквизиты','payment_terms'=>'Условия оплаты','delivery_terms'=>'Условия доставки'] as $field=>$label)
<label>{{ $label }}<input name="{{ $field }}" value="{{ old($field,$supplier?->$field) }}" maxlength="{{ $field==='name'?160:255 }}" @required($field==='name')></label>
@endforeach
<label>Статус<select name="active"><option value="1" @selected((string)old('active',$supplier?->active??true)==='1')>Активен</option><option value="0" @selected((string)old('active',$supplier?->active??true)!=='1')>Архив</option></select></label>
<label class="supplier-notes">Примечания<textarea name="notes" maxlength="5000" rows="4">{{ old('notes',$supplier?->notes) }}</textarea></label><button class="client-action">Сохранить</button></form>
