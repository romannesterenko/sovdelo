import 'package:flutter/material.dart';
import 'task_columns.dart';
import 'checklists.dart';
import 'task_labels.dart';

class ConflictPage extends StatefulWidget {
  final Map<String,Object?> local;
  final Map<String,dynamic> remote;
  final List<Map<String,Object?>> columns;
  final List<Map<String,Object?>> projects;
  final bool canKeep;
  const ConflictPage({super.key,required this.local,required this.remote,required this.columns,required this.projects,required this.canKeep});
  @override
  State<ConflictPage> createState()=>_ConflictPageState();
}

class _ConflictPageState extends State<ConflictPage> {
  bool showAll=false;
  @override
  Widget build(BuildContext context){
    final local=widget.local, remote=widget.remote, columns=widget.columns;
    final colors=Theme.of(context).colorScheme;
    String value(Object? v)=>v==null||v.toString().isEmpty?'—':v.toString();
    String project(Object? id){
      if(id==null)return '—';
      for(final p in widget.projects){if(p['id'].toString()==id.toString())return value(p['name']);}
      return 'Проект №$id';
    }
    String priority(Object? v)=>v=='high'?'Высокий':'Обычный';
    String checks(List items)=>items.map((i)=>"${i['done']==true?'✓':'○'} ${i['text']}").join('\n');
    final left=<String,String>{'Название':value(local['title']),'Столбец':TaskColumns.name(columns,TaskColumns.key(local)),
      'Приоритет':priority(local['priority']),'Проект':project(local['project_id']),'Срок':value(local['due_date']),
      'Плановая дата':value(local['planned_date']),'Описание':value(local['description']),
      'Чек-лист':value(checks(Checklists.read(local['checklist_json']))),'Метки':value(TaskLabels.read(local['labels_json']).join(', '))};
    final right=<String,String>{'Название':value(remote['title']),'Столбец':TaskColumns.name(columns,(remote['column']??remote['status']) as String),
      'Приоритет':priority(remote['priority']),'Проект':project(remote['project_id']),'Срок':value(remote['due_date']),
      'Плановая дата':value(remote['planned_date']),'Описание':value(remote['description']),
      'Чек-лист':value(checks(remote['checklist'] as List? ?? [])),'Метки':value(TaskLabels.fromRemote(remote['labels']??[]).join(', '))};
    Widget version(String title,IconData icon,Map<String,String> fields,Color border)=>Card(shape:RoundedRectangleBorder(borderRadius:BorderRadius.circular(16),side:BorderSide(color:border)),child:Padding(padding:const EdgeInsets.all(16),child:Column(crossAxisAlignment:CrossAxisAlignment.start,children:[
      Row(children:[Icon(icon),const SizedBox(width:8),Expanded(child:Text(title,style:Theme.of(context).textTheme.titleMedium))]),
      for(final e in fields.entries) if(showAll||left[e.key]!=right[e.key]) Padding(padding:const EdgeInsets.only(top:10),child:Column(crossAxisAlignment:CrossAxisAlignment.start,children:[Text(e.key,style:TextStyle(color:left[e.key]!=right[e.key]?colors.primary:colors.onSurfaceVariant)),Text(e.value)])),
    ])));
    Future<void> choose(String choice) async {
      final ok=await showDialog<bool>(context:context,builder:(ctx)=>AlertDialog(title:const Text('Подтвердить выбор'),content:Text(choice=='server'?'Все ожидающие правки полей этой задачи будут отброшены. Комментарии и вложения сохранятся.':'Ожидающие правки полей будут повторно отправлены поверх показанной серверной версии. Изменённые локально поля заменят соответствующие серверные поля.'),actions:[TextButton(onPressed:()=>Navigator.pop(ctx,false),child:const Text('Отмена')),FilledButton(onPressed:()=>Navigator.pop(ctx,true),child:const Text('Подтвердить'))]));
      if(ok==true&&context.mounted)Navigator.pop(context,choice);
    }
    return Scaffold(appBar:AppBar(title:const Text('Разрешение конфликта')),body:ListView(padding:const EdgeInsets.all(16),children:[
      Text('#${local['server_id']}  ${local['title']}',style:Theme.of(context).textTheme.titleLarge),
      Card(child:ListTile(leading:Icon(Icons.warning_amber,color:colors.error),title:const Text('Задача изменена на сервере'),subtitle:const Text('Сравните версии. Отличающиеся поля выделены.'))),
      if(!left.keys.any((key)=>left[key]!=right[key])) const Padding(padding:EdgeInsets.all(8),child:Text('В отображаемых полях различий нет. Проверьте ожидающие операции перед выбором.')),
      version('На устройстве · версия ${local['server_version']}',Icons.phone_android,left,colors.outline),
      version('На сервере · версия ${remote['version']}',Icons.cloud_outlined,right,colors.primary),
      TextButton.icon(onPressed:()=>setState(()=>showAll=!showAll),icon:Icon(showAll?Icons.expand_less:Icons.expand_more),label:Text(showAll?'Скрыть одинаковые поля':'Показать все поля')),
    ]),bottomNavigationBar:SafeArea(child:Padding(padding:const EdgeInsets.fromLTRB(16,8,16,8),child:Column(mainAxisSize:MainAxisSize.min,crossAxisAlignment:CrossAxisAlignment.stretch,children:[
      FilledButton(onPressed:()=>choose('server'),child:const Text('Принять серверную версию')),
      OutlinedButton(onPressed:widget.canKeep?()=>choose('local'):null,child:const Text('Сохранить мои изменения')),
      TextButton(onPressed:()=>Navigator.pop(context),child:const Text('Оставить конфликт')),
    ]))));
  }
}
