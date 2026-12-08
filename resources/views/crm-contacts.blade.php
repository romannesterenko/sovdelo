<style>
#client-contacts .crm-legacy-import {display:grid;gap:10px;margin:12px 0 16px;padding:12px;border:1px solid var(--crm-border,#315b4c);border-radius:10px;background:rgba(0,0,0,.08)}
#client-contacts .crm-legacy-import p {margin:0 0 4px;line-height:1.5}
#client-contacts .crm-legacy-import .crm-import-option {display:flex;align-items:center;gap:9px;cursor:pointer;min-height:26px}
#client-contacts .crm-legacy-import .crm-import-option input[type=checkbox] {appearance:auto;flex:0 0 16px;width:16px;height:16px;margin:0;padding:0;accent-color:#65e6ad}
#client-contacts .crm-import-option span {min-width:0;overflow-wrap:anywhere}
#client-contacts .crm-legacy-import .crm-import-confirm {border-top:1px solid var(--crm-border,#315b4c);padding-top:10px;margin-top:2px}
#client-contacts .crm-legacy-import button {justify-self:start;margin-top:2px}
</style>
<article id="client-contacts"><h2><svg aria-hidden="true"><use href="#i-users"/></svg>Контактные лица</h2>
@if($errors->contact->any())<div role="alert">@foreach($errors->contact->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
@if(session('crm_contact_import'))<p role="status">{{ session('crm_contact_import') }}</p>@endif
@if(!$client->archived_at && trim((string)$client->contact_name)!=='')
<details><summary>Скопировать прежнее контактное лицо</summary>
<form class="client-form crm-legacy-import" method="post" action="/crm/clients/{{ $client->id }}/contacts/import-legacy">@csrf
<input type="hidden" name="version" value="{{ $client->version }}">
<p>Имя: {{ $client->contact_name }}. Исходные поля клиента останутся без изменений. Выберите только личные контакты сотрудника:</p>
@foreach(['phone'=>'Телефон','extra_phone'=>'Дополнительный телефон','email'=>'Email'] as $field=>$label)
@if($client->$field)<label class="crm-import-option"><input type="checkbox" name="copy_{{ $field }}" value="1"><span>{{ $label }}: {{ $client->$field }}</span></label>@endif
@endforeach
<label class="crm-import-option crm-import-confirm"><input type="checkbox" name="confirm_import" value="1" required><span>Подтверждаю копирование</span></label>
<button class="client-action">Скопировать контакт</button></form></details>
@endif
@forelse($contacts as $contact)
<div class="crm-contact"><strong>{{ $contact->name }}</strong> @if($contact->is_primary)<span class="tag">Основной</span>@endif
<p>{{ $contact->position }}</p><p>{{ $contact->phone }} {{ $contact->extra_phone }}</p><p>{{ $contact->email }} {{ $contact->extra_email }}</p><p>{{ $contact->notes }}</p>
@if(!$client->archived_at)<details><summary>Редактировать</summary>@include('crm-contact-form',['entry'=>$contact])</details><details><summary>Удалить контакт</summary><form method="post" action="/crm/clients/{{ $client->id }}/contacts/{{ $contact->id }}">@csrf @method('DELETE')<input type="hidden" name="version" value="{{ $contact->version }}"><label><input type="checkbox" name="confirm_delete" value="1" required> Подтверждаю удаление контакта</label><button class="client-action secondary">Удалить</button></form></details>@endif</div>
@empty<p>Контактные лица пока не добавлены.</p>@endforelse
@if(!$client->archived_at)<details @if($errors->contact->any()) open @endif><summary>+ Добавить контакт</summary>@include('crm-contact-form',['entry'=>null])</details>@endif
</article>
