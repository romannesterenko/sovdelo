import 'dart:async';
import 'dart:convert';
import 'package:flutter/material.dart';
import 'checklists.dart';
import 'task_labels.dart';
import 'client_media.dart';
import 'workspace_api.dart';
import 'task_presentation.dart';

typedef TaskAction=Future<Map<String,Object?>?> Function(String action,Map<String,Object?> task,Object? value);
class TaskDetailView extends StatefulWidget {
  final Map<String,Object?> initial;
  final List<Map<String,Object?>> projects,labels;
  final bool fullScreen,canWrite;final String? token;
  final TaskAction action;
  final Listenable? changes;
  final Future<Map<String,Object?>?> Function()? readTask;
  final String Function() message;
  final String Function(Map<String,Object?>)? columnName;
  final Future<List<Map<String,Object?>>> Function()? readProjects,readLabels;
  const TaskDetailView({super.key,required this.initial,required this.projects,required this.labels,
    required this.fullScreen,required this.canWrite,required this.action,required this.message,this.readProjects,this.readLabels,this.changes,this.readTask,this.columnName,this.token});
  @override
  State<TaskDetailView> createState()=>_TaskDetailViewState();
}
class _TaskDetailViewState extends State<TaskDetailView> {
  late Map<String,Object?> task={...widget.initial};
  bool busy=false;bool descriptionExpanded=false;String note='';
  late List<Map<String,Object?>> projectRows=[...widget.projects],labelRows=[...widget.labels];
  int cacheVersion=0;
  @override
  void initState(){super.initState();widget.changes?.addListener(cacheChanged);}
  @override
  void dispose(){widget.changes?.removeListener(cacheChanged);super.dispose();}
  void cacheChanged(){if(!busy)unawaited(readCache());}
  Future<void> readCache() async {
    final version=++cacheVersion;
    try{
      final updated=await widget.readTask?.call();
      final projects=await widget.readProjects?.call()??projectRows;
      final labels=await widget.readLabels?.call()??labelRows;
      if(mounted&&!busy&&version==cacheVersion&&updated!=null)setState((){task=updated;projectRows=projects;labelRows=labels;note=widget.message();});
    }catch(_){/* Keep the displayed cache if the account is closing. */}
  }
  Future<void> perform(String action,[Object? value,Map<String,Object?>? baseline]) async {
    setState(()=>busy=true);
    try {
      final updated=await widget.action(action,baseline??task,value);
      if(!mounted)return;
      if(updated==null){Navigator.pop(context);return;}
      final projects=await widget.readProjects?.call()??projectRows;
      final labels=await widget.readLabels?.call()??labelRows;
      if(mounted)setState((){task=updated;projectRows=projects;labelRows=labels;note=widget.message();});
    }catch(error){if(mounted)setState(()=>note=error is ApiFailure?error.message:error is ArgumentError?error.message.toString():'Не удалось выполнить действие. Повтори после обновления.');}
    finally{if(mounted)setState(()=>busy=false);}
  }
  Widget panel(Widget child) {
    final dark=Theme.of(context).brightness==Brightness.dark;
    return Padding(padding:const EdgeInsets.only(bottom:8),child:Material(
      color:dark?const Color(0xff17242a):Theme.of(context).colorScheme.surfaceContainerLow,
      shape:RoundedRectangleBorder(borderRadius:BorderRadius.circular(14),side:BorderSide(color:dark?const Color(0xff34454d):Theme.of(context).colorScheme.outlineVariant)),
      clipBehavior:Clip.antiAlias,child:Padding(padding:const EdgeInsets.all(10),child:child)));
  }
  Widget heading(IconData icon,String title,[Widget? trailing])=>Row(children:[Icon(icon,size:20),const SizedBox(width:8),Expanded(child:Text(title,style:Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight:FontWeight.w700))),if(trailing!=null)trailing]);
  Widget dateField(String label,Object? value)=>Row(children:[const Icon(Icons.calendar_today_outlined,size:20),const SizedBox(width:8),Expanded(child:Column(crossAxisAlignment:CrossAxisAlignment.start,children:[Text(label,style:Theme.of(context).textTheme.bodySmall),Text(value==null?'Не задано':TaskPresentation.due(value))]))]);
  @override
  Widget build(BuildContext context){
    final theme=Theme.of(context),dark=theme.brightness==Brightness.dark;
    final projects=projectRows.where((p)=>p['id']==task['project_id']);
    final project=projects.isEmpty?(task['project_id']==null?'Без проекта':'Проект #${task['project_id']} · недоступен'):projects.first['name'] as String;
    final checklist=Checklists.read(task['checklist_json']);
    final done=checklist.where((item)=>item['done']==true).length;
    final locked=busy||!widget.canWrite||task['blocked']==1||task['active']==0;
    final high=task['priority']=='high',complete=task['status']=='done';
    final cover=TaskPresentation.cover(task);
    final count=TaskPresentation.count(task,'attachments_count');
    final sync=note.isNotEmpty?note:widget.message();
    final statusName=TaskPresentation.statuses[task['status']]??'';
    final column=widget.columnName?.call(task)??statusName;
    final description=(task['description'] as String?)?.isNotEmpty==true?task['description'] as String:'Пока без описания';
    final descriptionStyle=theme.textTheme.bodyMedium??const TextStyle(fontSize:14);
    final page=Scaffold(
      backgroundColor:dark?const Color(0xff10191c):theme.colorScheme.surface,
      appBar:AppBar(backgroundColor:Colors.transparent,titleSpacing:0,title:Text('${task['server_id']==null?'Локальная':'#${task['server_id']}'} · $project',style:theme.textTheme.titleMedium,maxLines:1,overflow:TextOverflow.ellipsis),
        leading:IconButton(onPressed:busy?null:()=>Navigator.pop(context),icon:Icon(widget.fullScreen?Icons.arrow_back:Icons.close)),
        actions:[IconButton(tooltip:'Редактировать',onPressed:locked?null:()=>perform('edit'),icon:const Icon(Icons.edit_outlined)),
          PopupMenuButton<String>(enabled:!busy,onSelected:(value)=>perform(value),itemBuilder:(_)=>[
            PopupMenuItem(value:'move',enabled:!locked,child:const Text('Переместить')),
            const PopupMenuItem(value:'comments',child:Text('Комментарии')),
            if(task['server_id']!=null)...[
              const PopupMenuItem(value:'cover',child:Text('Обложка')),
              PopupMenuItem(value:'archive',enabled:!locked,child:const Text('В архив')),
              PopupMenuItem(value:'trash',enabled:!locked,child:const Text('В корзину')),
            ],
          ])]),
      body:Column(children:[if(busy)const LinearProgressIndicator(),Expanded(child:ListView(padding:const EdgeInsets.fromLTRB(16,8,16,12),children:[
        Text(task['title'] as String,style:theme.textTheme.titleLarge?.copyWith(fontWeight:FontWeight.w700,height:1.2)),const SizedBox(height:8),
        if(task['blocked']==1)panel(Column(crossAxisAlignment:CrossAxisAlignment.stretch,children:[Text('Нужно разобрать конфликт: ${task['error']}'),TextButton(onPressed:busy?null:()=>perform('resolve'),child:const Text('Сравнить версии'))])),
        Wrap(spacing:10,runSpacing:8,crossAxisAlignment:WrapCrossAlignment.center,children:[
          Container(padding:const EdgeInsets.symmetric(horizontal:10),decoration:BoxDecoration(border:Border.all(color:theme.colorScheme.primary),borderRadius:BorderRadius.circular(10)),child:DropdownButtonHideUnderline(child:DropdownButton<String>(value:task['status'] as String,items:[for(final entry in TaskPresentation.statuses.entries)DropdownMenuItem(value:entry.key,child:Text(entry.value))],onChanged:locked?null:(value){if(value!=null){final baseline={...task};setState(()=>task={...task,'status':value});perform('status',value,baseline);}}))),
          SizedBox(height:48,child:OutlinedButton.icon(style:OutlinedButton.styleFrom(shape:RoundedRectangleBorder(borderRadius:BorderRadius.circular(10)),foregroundColor:high?const Color(0xffef5350):theme.colorScheme.onSurfaceVariant),icon:const Icon(Icons.flag,size:18),label:Text(high?'Высокий':'Обычный'),onPressed:locked?null:()=>perform('edit'))),
        ]),const SizedBox(height:8),
        if(column!=statusName)...[Text('Столбец: $column',style:theme.textTheme.bodySmall),const SizedBox(height:6)],
        panel(LayoutBuilder(builder:(_,constraints)=>constraints.maxWidth<280?Column(children:[dateField('Запланировано',task['planned_date']),const Divider(),dateField('Срок',task['due_date'])]):Row(children:[Expanded(child:dateField('Запланировано',task['planned_date'])),Container(width:1,height:36,margin:const EdgeInsets.symmetric(horizontal:10),color:theme.colorScheme.outlineVariant),Expanded(child:dateField('Срок',task['due_date']))]))),
        if(TaskLabels.read(task['labels_json']).isNotEmpty)panel(Wrap(spacing:6,runSpacing:4,children:[for(final key in TaskLabels.read(task['labels_json']))Builder(builder:(_){final found=labelRows.where((l)=>l['local_id']==key);final label=found.isEmpty?null:found.first;return Chip(label:Text(label?['name'] as String? ?? 'Недоступная метка'),avatar:Icon(Icons.label,size:16,color:Color(TaskLabels.colors[label?['color']]??0xff929a9e)));})])),
        panel(Column(crossAxisAlignment:CrossAxisAlignment.stretch,children:[heading(Icons.description_outlined,'Описание',IconButton(tooltip:'Редактировать описание',onPressed:locked?null:()=>perform('edit'),icon:const Icon(Icons.edit_outlined,size:20))),const SizedBox(height:6),LayoutBuilder(builder:(context,constraints){
          final painter=TextPainter(text:TextSpan(text:description,style:descriptionStyle),textDirection:Directionality.of(context),textScaler:MediaQuery.textScalerOf(context),maxLines:5)..layout(maxWidth:constraints.maxWidth);
          final long=painter.didExceedMaxLines;painter.dispose();
          return Column(crossAxisAlignment:CrossAxisAlignment.stretch,children:[
            if(descriptionExpanded||!long)SelectableText(description,style:descriptionStyle)else Text(description,style:descriptionStyle,maxLines:5,overflow:TextOverflow.ellipsis),
            if(long)Align(alignment:Alignment.centerLeft,child:TextButton.icon(onPressed:()=>setState(()=>descriptionExpanded=!descriptionExpanded),icon:Icon(descriptionExpanded?Icons.expand_less:Icons.expand_more),label:Text(descriptionExpanded?'Свернуть':'Развернуть'))),
          ]);
        })])),
        panel(Column(crossAxisAlignment:CrossAxisAlignment.stretch,children:[heading(Icons.check_box_outlined,'Чек-лист',Text('$done/${checklist.length}')),const SizedBox(height:10),ClipRRect(borderRadius:BorderRadius.circular(8),child:LinearProgressIndicator(value:checklist.isEmpty?0:done/checklist.length,minHeight:7)),const SizedBox(height:6),
          if(checklist.isEmpty)const Padding(padding:EdgeInsets.all(8),child:Text('Пунктов пока нет.')),
          for(var index=0;index<checklist.length;index++)CheckboxListTile(contentPadding:EdgeInsets.zero,dense:true,visualDensity:const VisualDensity(vertical:-1),value:checklist[index]['done'] as bool,title:Text(checklist[index]['text'] as String,style:TextStyle(decoration:checklist[index]['done']==true?TextDecoration.lineThrough:null)),controlAffinity:ListTileControlAffinity.leading,onChanged:locked?null:(value){final updated=checklist.map((item)=>Map<String,dynamic>.from(item)).toList();updated[index]['done']=value??false;final baseline={...task};setState(()=>task={...task,'checklist_json':jsonEncode(updated)});perform('checklist',updated,baseline);}),
          Align(alignment:Alignment.centerLeft,child:TextButton.icon(onPressed:locked?null:()=>perform('edit'),icon:const Icon(Icons.add),label:const Text('Добавить / изменить'))),
        ])),
        panel(Column(crossAxisAlignment:CrossAxisAlignment.stretch,children:[heading(Icons.attach_file,'Вложения ($count)',IconButton(tooltip:'Открыть файлы',onPressed:busy?null:()=>perform('files'),icon:const Icon(Icons.chevron_right))),
          if(widget.token!=null&&cover!=null)ClipRRect(borderRadius:BorderRadius.circular(8),child:PrivateImage(token:widget.token!,path:cover,height:110)),
          ListTile(dense:true,contentPadding:EdgeInsets.zero,leading:const Icon(Icons.folder_open),title:const Text('Открыть файлы'),subtitle:Text('На сайте: $count · в очереди: ${task['pending_attachments']??0}'),trailing:const Icon(Icons.download_outlined),onTap:busy?null:()=>perform('files')),
        ])),
        panel(ListTile(dense:true,contentPadding:EdgeInsets.zero,leading:const Icon(Icons.chat_bubble_outline),title:const Text('Комментарии'),subtitle:Text('На сайте: ${TaskPresentation.count(task,'comments_count')} · в очереди: ${task['pending_comments']??0}'),trailing:const Icon(Icons.chevron_right),onTap:busy?null:()=>perform('comments'))),
        Padding(padding:const EdgeInsets.symmetric(horizontal:4,vertical:6),child:Row(children:[Icon(TaskPresentation.pending(task)>0?Icons.cloud_upload_outlined:Icons.cloud_outlined,color:theme.colorScheme.primary),const SizedBox(width:8),Expanded(child:Text(TaskPresentation.pending(task)>0?'Есть изменения, ожидающие отправки. $sync':sync.isEmpty?'Состояние синхронизации неизвестно':sync,style:theme.textTheme.bodySmall))])),
      ]))]),
      bottomNavigationBar:SafeArea(top:false,child:Padding(padding:const EdgeInsets.fromLTRB(16,8,16,10),child:Row(children:[Expanded(child:OutlinedButton.icon(onPressed:locked?null:()=>perform('move'),icon:const Icon(Icons.swap_horiz),label:const Text('Переместить'))),const SizedBox(width:10),Expanded(child:FilledButton.icon(onPressed:locked||complete?null:()=>perform('status','done'),icon:const Icon(Icons.check),label:Text(complete?'Готово':'Завершить')))]))),
    );
    return PopScope(canPop:!busy,child:widget.fullScreen?page:Dialog(clipBehavior:Clip.antiAlias,child:SizedBox(width:1000,height:MediaQuery.sizeOf(context).height*.9,child:page)));
  }
}
