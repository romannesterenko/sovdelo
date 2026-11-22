import 'dart:async';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:file_picker/file_picker.dart';
import 'workspace_api.dart';
import 'client_media.dart';

class ProjectPage extends StatefulWidget {
 final Future<bool> Function()? canArchive;final Map<String,Object?> initial;final WorkspaceApi api;final String token;final bool canWrite;
 const ProjectPage({super.key,required this.initial,required this.api,required this.token,required this.canWrite,this.canArchive});
 @override State<ProjectPage> createState()=>_ProjectPageState();
}
class _ProjectPageState extends State<ProjectPage> with WidgetsBindingObserver {
 late Map<String,dynamic> project=Map<String,dynamic>.from(widget.initial);
 List<Map<String,dynamic>> files=[],credentials=[];bool busy=false,loaded=false;String note='';int tab=0;
 final title=TextEditingController(),description=TextEditingController();String saved='';
 String? secret;int? secretId;Timer? secretTimer;
 int get id=>project['id'] as int;
 bool get writable=>widget.canWrite&&loaded&&project['archived_at']==null;
 bool get dirty=>'$id\n${title.text}\n${description.text}'!=saved;
 @override void initState(){super.initState();WidgetsBinding.instance.addObserver(this);fill();load();}
 void fill(){title.text=project['name'] as String? ?? '';description.text=project['description'] as String? ?? '';saved='$id\n${title.text}\n${description.text}';}
 void hide(){secret=null;secretId=null;secretTimer?.cancel();}
 @override void didChangeAppLifecycleState(AppLifecycleState state){if(state!=AppLifecycleState.resumed&&mounted)setState(hide);}
 @override void dispose(){WidgetsBinding.instance.removeObserver(this);hide();title.dispose();description.dispose();super.dispose();}
 Future<void> run(Future<void> Function() action) async {if(busy)return;setState(()=>busy=true);try{await action();}catch(e){if(mounted)setState(()=>note=e is ApiFailure?e.message:'Не удалось выполнить действие. Проверь соединение.');}finally{if(mounted)setState(()=>busy=false);}}
 Future<void> refresh() async {final d=Map<String,dynamic>.from(await widget.api.request(widget.token,'projects/$id/details') as Map);if(!mounted)return;setState((){project=Map<String,dynamic>.from(d['project'] as Map);files=(d['files'] as List).map((f)=>Map<String,dynamic>.from(f as Map)).toList();credentials=(d['credentials'] as List).map((f)=>Map<String,dynamic>.from(f as Map)).toList();loaded=true;fill();});}
 Future<void> load()=>run(()async{await refresh();if(mounted)setState(()=>note='');});
 Future<bool> ask(String text) async => await showDialog<bool>(context:context,builder:(c)=>AlertDialog(title:const Text('Подтверждение'),content:Text(text),actions:[TextButton(onPressed:()=>Navigator.pop(c,false),child:const Text('Отмена')),FilledButton(onPressed:()=>Navigator.pop(c,true),child:const Text('Продолжить'))]))??false;
 Future<bool> leave() async => !dirty||await ask('Закрыть без сохранения описания?');
 Future<void> mutation(String path,String method,Map<String,dynamic> fields) async {await widget.api.request(widget.token,'projects/$id/$path',method:method,body:{'expected_version':project['version'],...fields});await refresh();if(mounted)setState(()=>note='Сохранено');}
 Future<void> credential([Map<String,dynamic>? row]) async {
  hide();final name=TextEditingController(text:row?['name'] as String? ?? ''),address=TextEditingController(text:row?['address'] as String? ?? ''),username=TextEditingController(text:row?['username'] as String? ?? ''),password=TextEditingController(),notes=TextEditingController(text:row?['notes'] as String? ?? '');String kind=row?['kind'] as String? ?? 'site';String error='';bool saving=false;
  try{if(!mounted)return;await showDialog<void>(context:context,barrierDismissible:false,builder:(c)=>StatefulBuilder(builder:(c,update)=>PopScope(canPop:false,onPopInvokedWithResult:(didPop,result)async{if(!didPop&&!saving&&await ask('Отменить изменения доступа?')&&c.mounted)Navigator.pop(c);},child:AlertDialog(title:Text(row==null?'Новый доступ':'Изменить доступ'),content:SizedBox(width:500,child:SingleChildScrollView(child:Column(mainAxisSize:MainAxisSize.min,children:[
   if(error.isNotEmpty)Text(error),TextField(controller:name,maxLength:120,decoration:const InputDecoration(labelText:'Название')),
   DropdownButton<String>(value:kind,isExpanded:true,items:const [DropdownMenuItem(value:'site',child:Text('Сайт')),DropdownMenuItem(value:'server',child:Text('Сервер')),DropdownMenuItem(value:'other',child:Text('Другое'))],onChanged:saving?null:(v)=>update(()=>kind=v!)),
   TextField(controller:address,maxLength:500,decoration:const InputDecoration(labelText:'Адрес / IP:порт')),TextField(controller:username,maxLength:240,autocorrect:false,decoration:const InputDecoration(labelText:'Логин')),
   TextField(controller:password,obscureText:true,autocorrect:false,enableSuggestions:false,maxLength:20000,decoration:InputDecoration(labelText:row==null?'Пароль / ключ':'Новый пароль (пусто — прежний)')),
   TextField(controller:notes,maxLength:10000,maxLines:3,decoration:const InputDecoration(labelText:'Примечание')),
  ]))),actions:[TextButton(onPressed:saving?null:()async{final discard=await ask('Отменить изменения доступа?');if(discard&&c.mounted)Navigator.pop(c);},child:const Text('Отмена')),
   FilledButton(onPressed:saving?null:()async{if(name.text.trim().isEmpty){update(()=>error='Укажи название');return;}update(()=>saving=true);try{await mutation('credentials${row==null?'':'/${row['id']}'}',row==null?'POST':'PATCH',{'name':name.text.trim(),'kind':kind,'address':address.text,'username':username.text,'secret':password.text,'notes':notes.text});password.clear();if(c.mounted)Navigator.pop(c);}catch(e){update(()=>error=e is ApiFailure?e.message:'Не удалось сохранить. Проверь сеть.');}finally{if(c.mounted)update(()=>saving=false);}},child:const Text('Сохранить')),
  ]))));}finally{name.dispose();address.dispose();username.dispose();password.clear();password.dispose();notes.dispose();}
 }
 @override Widget build(BuildContext context){
  final cover=files.where((f)=>f['id']==project['cover_attachment_id']);final cachedCover=widget.initial['cover_url'] as String?;
  final String? path=cover.isNotEmpty ? cover.first['preview_url'] as String? : (!loaded ? cachedCover : null);
  Widget button(String text,VoidCallback action)=>OutlinedButton(onPressed:busy||!writable?null:action,child:Text(text));
  return PopScope(canPop:!busy&&!dirty,onPopInvokedWithResult:(didPop,result)async{if(!didPop&&!busy&&await leave()&&context.mounted)Navigator.pop(context);},child:Scaffold(
   appBar:AppBar(title:Text(project['name'] as String? ?? 'Проект'),actions:[IconButton(tooltip:'Обновить',onPressed:busy||dirty?null:load,icon:const Icon(Icons.refresh))]),
   body:Column(children:[if(busy)const LinearProgressIndicator(),if(note.isNotEmpty)Padding(padding:const EdgeInsets.all(12),child:Text(note)),
    if(!loaded&&!busy)const Padding(padding:EdgeInsets.all(12),child:Text('Сохранённое описание доступно офлайн. Файлы и доступы требуют соединения.')),
    Padding(padding:const EdgeInsets.symmetric(horizontal:12),child:Wrap(spacing:8,children:[for(final entry in {0:'О проекте',1:'Файлы',2:'Доступы'}.entries)ChoiceChip(label:Text(entry.value),selected:tab==entry.key,onSelected:busy?null:(_)async{if(dirty&&!(await ask('Перейти без сохранения описания?')))return;if(mounted)setState((){fill();hide();tab=entry.key;});})])),
    Expanded(child:ListView(padding:const EdgeInsets.all(16),children:[
     if(tab==0)...[
      if(path!=null)ClipRRect(borderRadius:BorderRadius.circular(12),child:PrivateImage(token:widget.token,path:path,height:180)),
      const SizedBox(height:16),TextField(controller:title,enabled:writable&&!busy,maxLength:120,decoration:const InputDecoration(labelText:'Название'),onChanged:(_)=>setState((){})),
      TextField(controller:description,enabled:writable&&!busy,maxLength:30000,minLines:6,maxLines:14,decoration:const InputDecoration(labelText:'Описание и информация'),onChanged:(_)=>setState((){})),
      FilledButton(onPressed:busy||!writable?null:()=>run(()=>mutation('details','PATCH',{'name':title.text,'description':description.text})),child:const Text('Сохранить')),
      OutlinedButton.icon(onPressed:busy||!writable||dirty?null:()=>run(()async{if(widget.canArchive!=null&&!(await widget.canArchive!()))throw const ApiFailure(409,'Сначала синхронизируй задачи проекта.');if(await ask('Архивировать проект вместе с его доской?')){await widget.api.request(widget.token,'projects/$id/archive',method:'POST',body:{'expected_version':project['version']});await refresh();}}),icon:const Icon(Icons.archive_outlined),label:const Text('В архив проект')),
     ],
     if(tab==1)...[
      const Text('До 50 файлов по 10 МБ. Первое изображение становится обложкой.'),
      button('Добавить файл',()=>run(()async{final picked=await FilePicker.pickFile(type:FileType.custom,allowedExtensions:['pdf','txt','csv','jpg','jpeg','png','webp','gif','zip','doc','docx','xls','xlsx']);if(picked==null)return;await ClientMedia.upload(widget.token,'projects/$id/files',project['version'] as int,picked.name,picked.readAsByteStream(),await picked.length());await refresh();})),
      if(files.isEmpty)const Text('Нет загруженных файлов'),
      for(final f in files)Card(child:Padding(padding:const EdgeInsets.all(12),child:Column(crossAxisAlignment:CrossAxisAlignment.stretch,children:[
       if(f['preview_url']!=null)PrivateImage(token:widget.token,path:f['preview_url'] as String,height:120),Text(f['name'] as String),
       Wrap(spacing:8,children:[TextButton(onPressed:busy?null:()=>run(()=>ClientMedia.save(widget.token,f['download_url'] as String,f['name'] as String)),child:const Text('Скачать')),
        if(f['preview_url']!=null)button(f['id']==project['cover_attachment_id']?'Убрать обложку':'На обложку',()=>run(()=>mutation('cover','PUT',{'attachment_id':f['id']==project['cover_attachment_id']?null:f['id']}))),
        button('Удалить',()=>run(()async{if(await ask('Удалить файл «${f['name']}»?'))await mutation('files/${f['id']}','DELETE',{});})),
       ]),
      ]))),
     ],
     if(tab==2)...[
      const Text('Доступы загружаются только онлайн. Пароли не записываются в локальную базу приложения.'),button('＋ Доступ',()=>run(()=>credential())),
      for(final c in credentials)Card(child:Padding(padding:const EdgeInsets.all(16),child:Column(crossAxisAlignment:CrossAxisAlignment.stretch,children:[
       Text(c['name'] as String,style:Theme.of(context).textTheme.titleMedium),SelectableText('${c['address']??''}\nЛогин: ${c['username']??''}\n${c['notes']??''}'),
       if(secretId==c['id'])SelectableText(secret?.isNotEmpty==true?secret!:'Пароль не задан'),
       Wrap(spacing:8,children:[TextButton(onPressed:busy?null:()=>run(()async{if(secretId==c['id']){setState(hide);return;}hide();final d=await widget.api.request(widget.token,'projects/$id/credentials/${c['id']}/reveal',method:'POST');if(mounted)setState((){secret=d['secret'] as String?;secretId=c['id'] as int;});secretTimer=Timer(const Duration(minutes:1),(){if(mounted)setState(hide);});}),child:Text(secretId==c['id']?'Скрыть':'Показать пароль')),
        if(secretId==c['id']&&secret!=null)TextButton(onPressed:()=>Clipboard.setData(ClipboardData(text:secret!)),child:const Text('Копировать')),
        button('Изменить',()=>run(()=>credential(c))),button('Удалить',()=>run(()async{if(await ask('Удалить доступ «${c['name']}»?')){hide();await mutation('credentials/${c['id']}','DELETE',{});}})),
       ]),
      ]))),
     ],
    ])),
   ]),
  ));
 }
}
