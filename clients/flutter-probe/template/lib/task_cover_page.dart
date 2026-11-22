import 'package:flutter/material.dart';
import 'workspace_api.dart';
import 'client_media.dart';
class TaskCoverPage extends StatefulWidget {
 final WorkspaceApi api;final String token;final int taskId;final bool canWrite;
 const TaskCoverPage({super.key,required this.api,required this.token,required this.taskId,required this.canWrite});
 @override State<TaskCoverPage> createState()=>_TaskCoverPageState();
}
class _TaskCoverPageState extends State<TaskCoverPage>{
 Map<String,dynamic>? task;List<Map<String,dynamic>> files=[];String note='';bool busy=false;
 @override void initState(){super.initState();load();}
 Future<void> load() async{setState(()=>busy=true);try{final d=await widget.api.request(widget.token,'tasks/${widget.taskId}/files-details');if(mounted)setState((){task=Map<String,dynamic>.from(d['task'] as Map);files=(d['files'] as List).map((f)=>Map<String,dynamic>.from(f as Map)).toList();note='';});}catch(e){if(mounted)setState(()=>note=e is ApiFailure?e.message:'Нет соединения с сервером');}finally{if(mounted)setState(()=>busy=false);}}
 Future<void> choose(int? id)async{setState(()=>busy=true);try{await widget.api.request(widget.token,'tasks/${widget.taskId}/cover',method:'PUT',body:{'attachment_id':id,'expected_version':task!['version']});await load();}catch(e){if(mounted)setState(()=>note=e is ApiFailure?e.message:'Не удалось изменить обложку');}finally{if(mounted)setState(()=>busy=false);}}
 @override Widget build(BuildContext context)=>PopScope(canPop:!busy,child:Scaffold(appBar:AppBar(title:const Text('Обложка задачи'),actions:[IconButton(onPressed:busy?null:load,icon:const Icon(Icons.refresh))]),body:ListView(padding:const EdgeInsets.all(16),children:[
  if(busy)const LinearProgressIndicator(),if(note.isNotEmpty)Text(note),const Text('Изображения загружаются в разделе «Файлы». Снятие обложки сохраняет файл.'),
  if(task?['cover']!=null)OutlinedButton(onPressed:busy||!widget.canWrite?null:()=>choose(null),child:const Text('Убрать обложку')),
  for(final file in files.where((f)=>f['preview_url']!=null))Card(child:Column(crossAxisAlignment:CrossAxisAlignment.stretch,children:[
   PrivateImage(token:widget.token,path:file['preview_url'] as String),Padding(padding:const EdgeInsets.all(12),child:Text(file['name'] as String)),
   TextButton(onPressed:busy||!widget.canWrite||task?['cover']?['id']==file['id']?null:()=>choose(file['id'] as int),child:Text(task?['cover']?['id']==file['id']?'Текущая обложка':'На обложку')),
  ])),
  if(!busy&&files.every((f)=>f['preview_url']==null))const Padding(padding:EdgeInsets.all(24),child:Text('В задаче пока нет изображений')),
 ])));
}
