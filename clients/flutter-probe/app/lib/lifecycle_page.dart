import 'package:flutter/material.dart';
import 'workspace_api.dart';
class LifecyclePage extends StatefulWidget {
 final WorkspaceApi api;final String token;final bool canWrite;final Future<bool> Function(int) hasPending;
 const LifecyclePage({super.key,required this.api,required this.token,required this.canWrite,required this.hasPending});
 @override State<LifecyclePage> createState()=>_LifecyclePageState();
}
class _LifecyclePageState extends State<LifecyclePage>{
 String state='archived',note='';List<Map<String,dynamic>> tasks=[],projects=[];bool busy=false;
 @override void initState(){super.initState();load();}
 Future<List<Map<String,dynamic>>> pages(String resource,String query)async{final result=<Map<String,dynamic>>[];int page=1;while(true){final d=await widget.api.pageState(widget.token,resource,query,page);result.addAll((d['data'] as List).map((v)=>Map<String,dynamic>.from(v as Map)));if(page>=(d['meta'] as Map)['last_page'])return result;page++;}}
 Future<void> load()async{if(busy)return;setState(()=>busy=true);try{final rows=await pages('tasks',state),ps=state=='archived'?await pages('projects','archived'):<Map<String,dynamic>>[];if(mounted)setState((){tasks=rows;projects=ps;note='';});}catch(e){if(mounted)setState(()=>note=e is ApiFailure?e.message:'Требуется соединение с сервером');}finally{if(mounted)setState(()=>busy=false);}}
 Future<void> restore(Map<String,dynamic> row,bool project) async{
  if(!project&&await widget.hasPending(row['id'] as int)){if(mounted)setState(()=>note='Сначала отправь или разбери локальные изменения этой задачи.');return;}
  if(!mounted)return;final yes=await showDialog<bool>(context:context,builder:(c)=>AlertDialog(title:const Text('Восстановить?'),content:Text((row[project?'name':'title']??'').toString()),actions:[TextButton(onPressed:()=>Navigator.pop(c,false),child:const Text('Отмена')),FilledButton(onPressed:()=>Navigator.pop(c,true),child:const Text('Восстановить'))]));if(yes!=true||!mounted)return;
  setState(()=>busy=true);try{await widget.api.request(widget.token,'${project?'projects':'tasks'}/${row['id']}/restore',method:'POST',body:{'expected_version':row['version']});if(mounted)setState(()=>busy=false);await load();}catch(e){if(mounted)setState(()=>note=e is ApiFailure?e.message:'Не удалось восстановить');}finally{if(mounted)setState(()=>busy=false);}
 }
 @override Widget build(BuildContext context)=>PopScope(canPop:!busy,child:Scaffold(appBar:AppBar(title:const Text('Архив и корзина'),actions:[IconButton(onPressed:busy?null:load,icon:const Icon(Icons.refresh))]),body:Column(children:[
  Padding(padding:const EdgeInsets.all(12),child:Wrap(spacing:8,children:[for(final s in {'archived':'Архив','trashed':'Корзина'}.entries)ChoiceChip(label:Text(s.value),selected:state==s.key,onSelected:busy?null:(_){setState((){state=s.key;tasks=[];projects=[];});load();})])),
  if(busy)const LinearProgressIndicator(),if(note.isNotEmpty)Padding(padding:const EdgeInsets.all(12),child:Text(note)),
  const Padding(padding:EdgeInsets.all(12),child:Text('Изменения в архиве и корзине требуют интернета. Восстановите архивный проект перед его задачами.')),
  Expanded(child:ListView(padding:const EdgeInsets.all(16),children:[
   for(final p in projects)Card(child:ListTile(leading:const Icon(Icons.folder_outlined),title:Text(p['name'] as String),trailing:IconButton(tooltip:'Восстановить проект',onPressed:busy||!widget.canWrite?null:()=>restore(p,true),icon:const Icon(Icons.restore)))),
   for(final t in tasks)Card(child:ListTile(title:Text(t['title'] as String),trailing:IconButton(tooltip:'Восстановить задачу',onPressed:busy||!widget.canWrite?null:()=>restore(t,false),icon:const Icon(Icons.restore)))),
   if(!busy&&tasks.isEmpty&&projects.isEmpty)const Center(child:Text('Здесь пока пусто')),
  ])),
 ])));
}
