import 'package:flutter/material.dart';
import 'task_labels.dart';
import 'client_media.dart';
import 'task_presentation.dart';

class TaskTile extends StatelessWidget {
  final Map<String,Object?> task;
  final List<Map<String,Object?>> labels;
  final String? projectName,columnName,token;
  final VoidCallback? onOpen,onToggle,onMove;
  final bool showCover,showStatus;
  const TaskTile({super.key,required this.task,required this.labels,this.projectName,this.onOpen,this.onToggle,this.onMove,this.columnName,this.token,this.showCover=true,this.showStatus=true});
  @override
  Widget build(BuildContext context) {
    final done=task['status']=='done', pending=TaskPresentation.pending(task), keys=TaskLabels.read(task['labels_json']);
    final scheme=Theme.of(context).colorScheme;
    final cover=showCover&&token!=null?TaskPresentation.cover(task):null;
    final progress=TaskPresentation.checklist(task);
    final parts=progress.split('/');
    final total=parts.length==2?int.tryParse(parts[1])??0:0;
    final completed=parts.length==2?int.tryParse(parts[0])??0:0;
    final accent=done?scheme.outline:task['priority']=='high'?const Color(0xffef5350):task['status']=='doing'?scheme.primary:scheme.outlineVariant;
    final status=columnName??TaskPresentation.statuses[task['status']]??'';
    Widget info(IconData icon,String text,{Color? color})=>Row(mainAxisSize:MainAxisSize.min,children:[
      Icon(icon,size:14,color:color??Theme.of(context).colorScheme.onSurfaceVariant),const SizedBox(width:4),
      Flexible(child:Text(text,maxLines:1,overflow:TextOverflow.ellipsis,style:Theme.of(context).textTheme.labelSmall?.copyWith(color:color))),
    ]);
    return Card(margin:const EdgeInsets.only(bottom:8),shape:RoundedRectangleBorder(borderRadius:BorderRadius.circular(12),side:BorderSide(color:scheme.outlineVariant)),clipBehavior:Clip.antiAlias,child:InkWell(onTap:onOpen,
      child:DecoratedBox(decoration:BoxDecoration(border:Border(left:BorderSide(color:accent,width:5))),child:Padding(padding:const EdgeInsets.fromLTRB(10,8,10,8),child:Row(crossAxisAlignment:CrossAxisAlignment.start,children:[
        if(cover!=null)Padding(padding:const EdgeInsets.only(right:10),child:SizedBox(width:64,height:64,child:ClipRRect(borderRadius:BorderRadius.circular(8),child:PrivateImage(token:token!,path:cover,height:64)))),
        if(onToggle!=null)IconButton(tooltip:done?'Вернуть в работу':'Отметить выполненной',onPressed:onToggle,
          icon:Icon(done?Icons.check_circle:Icons.radio_button_unchecked,color:done?const Color(0xff56c89b):null)),
        const SizedBox(width:4),Expanded(child:Column(crossAxisAlignment:CrossAxisAlignment.stretch,children:[
          Row(crossAxisAlignment:CrossAxisAlignment.start,children:[
            Expanded(child:Text.rich(TextSpan(children:[
              if(task['server_id']!=null)TextSpan(text:'#${task['server_id']}  ',style:TextStyle(color:scheme.primary,fontWeight:FontWeight.bold,decoration:TextDecoration.none)),
              TextSpan(text:task['title'] as String,style:TextStyle(decoration:done?TextDecoration.lineThrough:null)),
            ]),maxLines:2,overflow:TextOverflow.ellipsis,style:Theme.of(context).textTheme.titleSmall)),
            if(onMove!=null)IconButton(tooltip:'Переместить в столбец',onPressed:onMove,icon:const Icon(Icons.swap_horiz,size:20)),
            if(done)Icon(Icons.check_circle,size:18,color:scheme.primary)
            else if(total>0)Padding(padding:const EdgeInsets.only(left:6),child:Column(mainAxisSize:MainAxisSize.min,children:[SizedBox(width:20,height:20,child:CircularProgressIndicator(value:(completed/total).clamp(0.0,1.0).toDouble(),strokeWidth:2.5,backgroundColor:scheme.outlineVariant)),const SizedBox(height:2),Text(progress,style:Theme.of(context).textTheme.labelSmall)])),
            if(task['blocked']==1)const Padding(padding:EdgeInsets.only(left:8),child:Icon(Icons.warning_amber_rounded,size:18,color:Color(0xffe3a057)))
            else if(pending>0)const Padding(padding:EdgeInsets.only(left:8),child:Icon(Icons.cloud_upload_outlined,size:17)),
          ]),
          const SizedBox(height:6),
          Wrap(spacing:8,runSpacing:4,children:[
            if(showStatus)info(Icons.circle_outlined,status),
            info(Icons.flag,task['priority']=='high'?'Высокий':'Обычный',color:task['priority']=='high'?const Color(0xffef5350):null),
            if(task['planned_date']!=null)info(Icons.calendar_today_outlined,TaskPresentation.due(task['planned_date'])),
            if(projectName!=null)ConstrainedBox(constraints:const BoxConstraints(maxWidth:180),child:Text(projectName!,maxLines:1,overflow:TextOverflow.ellipsis,style:Theme.of(context).textTheme.labelSmall)),
            if(task['due_date']!=null)info(Icons.event_outlined,TaskPresentation.due(task['due_date']),color:TaskPresentation.overdue(task,DateTime.now())?const Color(0xffeb8d8d):null),
            if(done&&total>0)info(Icons.checklist,progress),
            if(TaskPresentation.count(task,'comments_count')>0)info(Icons.chat_bubble_outline,'${TaskPresentation.count(task,'comments_count')}'),
            if(TaskPresentation.count(task,'attachments_count')>0)info(Icons.attach_file,'${TaskPresentation.count(task,'attachments_count')}'),
          ]),
          if(keys.isNotEmpty)Padding(padding:const EdgeInsets.only(top:8),child:Wrap(spacing:6,runSpacing:4,children:[
            for(final key in keys.take(3))Builder(builder:(_){
              final found=labels.where((label)=>label['local_id']==key);final label=found.isEmpty?null:found.first;
              return Container(padding:const EdgeInsets.symmetric(horizontal:7,vertical:3),decoration:BoxDecoration(
                color:Color(TaskLabels.colors[label?['color']]??0xff929a9e).withAlpha(45),borderRadius:BorderRadius.circular(6)),
                child:ConstrainedBox(constraints:const BoxConstraints(maxWidth:150),child:Text(label?['name'] as String? ?? 'Метка',maxLines:1,overflow:TextOverflow.ellipsis,style:Theme.of(context).textTheme.labelSmall)));
            }),
            if(keys.length>3)Text('+${keys.length-3}',style:Theme.of(context).textTheme.labelSmall),
          ])),
        ])),
      ])))));
  }
}
