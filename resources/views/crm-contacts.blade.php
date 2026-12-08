<article id="client-contacts"><h2><svg aria-hidden="true"><use href="#i-users"/></svg>Контактные лица</h2>
@if($errors->contact->any())<div role="alert">@foreach($errors->contact->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
@if(session('crm_contact_import'))<p role="status">{{ session('crm_contact_import') }}</p>@endif
@if(!$client->archived_at && trim((string)$client->contact_name)!=='')
<details><summary>Скопировать прежнее контактное лицо</summary>
<form class="client-form" method="post" action="/crm/clients/{{ $client->id }}/contacts/import-legacy">@csrf
<input type="hidden" name="version" value="{{ $client->version }}">
<p>Имя: {{ $client->contact_name }}. Исходные поля клиента останутся без изменений. Выберите только личные контакты сотрудника:</p>
@foreach(['phone'=>'Телефон','extra_phone'=>'Дополнительный телефон','email'=>'Email'] as $field=>$label)
@if($client->$field)<label><input type="checkbox" name="copy_{{ $field }}" value="1"> {{ $label }}: {{ $client->$field }}</label>@endif
@endforeach
<label><input type="checkbox" name="confirm_import" value="1" required> Подтверждаю копирование</label>
<button class="client-action">Скопировать контакт</button></form></details>
@endif
@forelse($contacts as $contact)
<div class="crm-contact"><strong>{{ $contact->name }}</strong> @if($contact->is_primary)<span class="tag">Основной</span>@endif
<p>{{ $contact->position }}</p><p>{{ $contact->phone }} {{ $contact->extra_phone }}</p><p>{{ $contact->email }} {{ $contact->extra_email }}</p><p>{{ $contact->notes }}</p>
@if(!$client->archived_at)<details><summary>Редактировать</summary>@include('crm-contact-form',['entry'=>$contact])</details><details><summary>Удалить контакт</summary><form method="post" action="/crm/clients/{{ $client->id }}/contacts/{{ $contact->id }}">@csrf @method('DELETE')<input type="hidden" name="version" value="{{ $contact->version }}"><label><input type="checkbox" name="confirm_delete" value="1" required> Подтверждаю удаление контакта</label><button class="client-action secondary">Удалить</button></form></details>@endif</div>
@empty<p>Контактные лица пока не добавлены.</p>@endforelse
@if(!$client->archived_at)<details @if($errors->contact->any()) open @endif><summary>+ Добавить контакт</summary>@include('crm-contact-form',['entry'=>null])</details>@endif
</article>
