import 'dart:async';
import 'package:flutter/material.dart';
import 'task_columns.dart';
import 'task_tile.dart';

class BoardDrag {
  final Map<String,Object?> task;
  BoardDrag(Map<String,Object?> value):task=Map<String,Object?>.unmodifiable(value);
}

/// A phone-first board. Drag to another column/tab, or use the explicit move button.
class TaskBoard extends StatefulWidget {
  final List<Map<String,Object?>> tasks,columns,projects,labels;
  final bool canWrite;
  final bool showCover;
  final String? token;final bool showProjects;final ValueChanged<String>? onAdd;
  final String? initialColumn;
  final ValueChanged<String>? onColumnChanged;
  final void Function(Map<String,Object?>)? onToggle;
  final void Function(Map<String,Object?>) onOpen,onChooseMove;
  final void Function(Map<String,Object?>,String) onMove;
  final void Function(Map<String,Object?>,String,String?)? onReorder;
  const TaskBoard({super.key,required this.tasks,required this.columns,required this.projects,required this.labels,
    required this.canWrite,this.showCover=true,this.token,this.showProjects=true,this.onAdd,this.initialColumn,this.onColumnChanged,this.onToggle,required this.onOpen,required this.onChooseMove,required this.onMove,this.onReorder});
  @override
  State<TaskBoard> createState()=>_TaskBoardState();
}
class _TaskBoardState extends State<TaskBoard> {
  final pages=PageController(viewportFraction:.94);
  String? selected;
  Timer? edgeTimer;
  Offset? pointer;
  bool dragging=false;
  final lists=<String,ScrollController>{};
  final boardKey=GlobalKey();
  final listKeys=<String,GlobalKey>{};
  void stopDrag(){edgeTimer?.cancel();edgeTimer=null;pointer=null;if(mounted)setState(()=>dragging=false);}
  void startDrag(){setState(()=>dragging=true);edgeTimer=Timer.periodic(const Duration(milliseconds:350),(_){
    final p=pointer,box=boardKey.currentContext?.findRenderObject();
    if(p==null||box is! RenderBox||!box.hasSize)return;
    final local=box.globalToLocal(p),columns=TaskColumns.display(widget.columns,widget.tasks);
    if(local.dy<0||local.dy>box.size.height)return;
    if(local.dx<32&&index>0){jump(index-1,columns);return;}
    if(local.dx>box.size.width-32&&index<columns.length-1){jump(index+1,columns);return;}
    final key=columns[index]['key'] as String,c=lists[key],b=listKeys[key]?.currentContext?.findRenderObject();
    if(c==null||!c.hasClients||b is! RenderBox||!b.hasSize)return;
    final y=b.globalToLocal(p).dy;
    if(y>=-20&&y<=b.size.height+20){final delta=y<44?-100.0:y>b.size.height-44?100.0:0.0;if(delta!=0)c.jumpTo((c.offset+delta).clamp(0.0,c.position.maxScrollExtent).toDouble());}
  });}
  bool insertAllowed(BoardDrag d,Map<String,Object?> c,String? before)=>widget.onReorder!=null&&widget.canWrite&&c['unavailable']!=true&&d.task['blocked']!=1&&d.task['active']!=0&&d.task['local_id']!=before;
  Widget insertion(Map<String,Object?> c,String? before,Widget child)=>DragTarget<BoardDrag>(
    onWillAcceptWithDetails:(d)=>insertAllowed(d.data,c,before),
    onAcceptWithDetails:(d)=>widget.onReorder?.call(d.data.task,c['key'] as String,before),
    builder:(context,candidates,rejected)=>Column(mainAxisSize:MainAxisSize.min,crossAxisAlignment:CrossAxisAlignment.stretch,children:[
      Container(height:8,color:candidates.isEmpty?Colors.transparent:Theme.of(context).colorScheme.primary),child]));
  int index=0;
  @override
  void initState(){super.initState();selected=widget.initialColumn;}
  @override
  void dispose(){edgeTimer?.cancel();for(final c in lists.values){c.dispose();}pages.dispose();super.dispose();}
  bool allowed(BoardDrag drag,Map<String,Object?> column)=>widget.canWrite&&column['unavailable']!=true&&drag.task['blocked']!=1&&drag.task['active']!=0&&TaskColumns.key(drag.task)!=column['key'];
  void jump(int value,List<Map<String,Object?>> columns){
    if(!mounted||value<0||value>=columns.length)return;
    setState((){index=value;selected=columns[value]['key'] as String;});
    widget.onColumnChanged?.call(selected!);
    if(pages.hasClients)pages.animateToPage(value,duration:const Duration(milliseconds:220),curve:Curves.easeOut);
  }
  @override
  Widget build(BuildContext context){
    final columns=TaskColumns.display(widget.columns,widget.tasks);
    // Keep the selected key across a background rename/reorder. Avoid setState in build.
    final current=columns.indexWhere((c)=>c['key']==selected);
    final desired=current<0?index.clamp(0,columns.length-1).toInt():current;
    if(desired!=index){index=desired;WidgetsBinding.instance.addPostFrameCallback((_){if(mounted&&pages.hasClients)pages.jumpToPage(desired);});}
    selected=columns[index]['key'] as String;
    return Column(crossAxisAlignment:CrossAxisAlignment.stretch,children:[
      SizedBox(height:52,child:ListView.separated(scrollDirection:Axis.horizontal,padding:const EdgeInsets.symmetric(horizontal:16,vertical:4),
        itemCount:columns.length,separatorBuilder:(_,index)=>const SizedBox(width:8),itemBuilder:(context,i){
          final column=columns[i],key=column['key'] as String,count=widget.tasks.where((t)=>TaskColumns.key(t)==key).length;
          return DragTarget<BoardDrag>(// Keep the source page alive until release. Switching on hover can dispose
            // the active draggable or move its target while the pointer is stationary.
            onWillAcceptWithDetails:(details)=>allowed(details.data,column),
            onAcceptWithDetails:(details){if(allowed(details.data,column)){widget.onMove(details.data.task,key);jump(i,columns);}},
            builder:(context,candidates,rejected)=>ChoiceChip(key:ValueKey('board-tab-$key'),label:Text('${column['name']} · $count'),
              selected:i==index,onSelected:(_)=>jump(i,columns),backgroundColor:candidates.isEmpty?null:Theme.of(context).colorScheme.primaryContainer));
        })),
      Expanded(child:KeyedSubtree(key:boardKey,child:PageView(controller:pages,physics:dragging?const NeverScrollableScrollPhysics():null,
        onPageChanged:(i){if(i<columns.length){setState((){index=i;selected=columns[i]['key'] as String;});widget.onColumnChanged?.call(selected!);}},
        children:List.generate(columns.length,(i){
          final column=columns[i],key=column['key'] as String,rows=TaskColumns.items(widget.tasks,key);
          return _KeptPage(key:ValueKey(key),child:Padding(padding:const EdgeInsets.fromLTRB(4,4,8,8),child:DragTarget<BoardDrag>(
            key:ValueKey('board-drop-$key'),onWillAcceptWithDetails:(details)=>allowed(details.data,column),
            onAcceptWithDetails:(details){if(allowed(details.data,column))widget.onMove(details.data.task,key);},
            builder:(context,candidates,rejected)=>AnimatedContainer(duration:const Duration(milliseconds:120),
              decoration:BoxDecoration(color:candidates.isEmpty?Theme.of(context).colorScheme.surfaceContainerLow:Theme.of(context).colorScheme.primaryContainer,
                borderRadius:BorderRadius.circular(18),border:Border.all(color:candidates.isEmpty?Theme.of(context).dividerColor:Theme.of(context).colorScheme.primary)),
              child:Column(crossAxisAlignment:CrossAxisAlignment.stretch,children:[
                Padding(padding:const EdgeInsets.all(10),child:Row(children:[Expanded(child:Text(column['name'] as String,maxLines:2,overflow:TextOverflow.ellipsis,style:Theme.of(context).textTheme.titleMedium)),
                  const SizedBox(width:8),Text('${rows.length}') ])),
                if(column['unavailable']==true)const Padding(padding:EdgeInsets.fromLTRB(12,0,12,8),child:Text('Столбец отсутствует в сохранённом каталоге. Задачи можно перенести в доступный.')),
                Expanded(child:rows.isEmpty?const Center(child:Padding(padding:EdgeInsets.all(20),child:Text('Пока нет задач',textAlign:TextAlign.center))):
                  KeyedSubtree(key:listKeys.putIfAbsent(key,()=>GlobalKey()),child:ListView.builder(controller:lists.putIfAbsent(key,()=>ScrollController()),key:PageStorageKey('board-list-$key'),padding:const EdgeInsets.fromLTRB(8,0,8,12),itemCount:rows.length+(widget.onReorder==null?0:1),itemBuilder:(context,j){
                    if(j==rows.length)return insertion(column,null,const SizedBox(height:36));
                    final task=rows[j],project=widget.projects.where((p)=>p['id']==task['project_id']);
                    final writable=widget.canWrite&&task['blocked']!=1&&task['active']!=0;
                    final tile=TaskTile(key:ValueKey('board-card-${task['local_id']}'),task:task,labels:widget.labels,
                      token:widget.token,showCover:widget.showCover,showStatus:false,projectName:!widget.showProjects||project.isEmpty?null:project.first['name'] as String,columnName:column['name'] as String,
                      onOpen:()=>widget.onOpen(task),onToggle:null,onMove:null);
                    if(!writable)return widget.onReorder==null?tile:insertion(column,task['local_id'] as String,tile);
                    final draggable=LongPressDraggable<BoardDrag>(data:BoardDrag(task),maxSimultaneousDrags:1,
                      onDragStarted:(){if(widget.onReorder!=null)startDrag();},onDragUpdate:(d)=>pointer=d.globalPosition,onDragEnd:(_)=>stopDrag(),
                      feedback:IgnorePointer(child:Material(elevation:12,borderRadius:BorderRadius.circular(12),child:SizedBox(width:260,
                        child:Padding(padding:const EdgeInsets.all(16),child:Text(task['title'] as String,maxLines:3,overflow:TextOverflow.ellipsis))))),
                      childWhenDragging:Opacity(opacity:.3,child:tile),child:tile);
                    return _KeptPage(key:ValueKey(task['local_id']),child:widget.onReorder==null?draggable:insertion(column,task['local_id'] as String,draggable));
                  }))),
                if(widget.onAdd!=null)Padding(padding:const EdgeInsets.all(8),child:TextButton.icon(onPressed:widget.canWrite&&column['unavailable']!=true?()=>widget.onAdd!(key):null,icon:const Icon(Icons.add),label:const Text('Добавить карточку'))),
              ])),
          )));
        })))),
    ]);
  }
}

class _KeptPage extends StatefulWidget {
 final Widget child; const _KeptPage({super.key,required this.child});
 @override State<_KeptPage> createState()=>_KeptPageState();
}
class _KeptPageState extends State<_KeptPage> with AutomaticKeepAliveClientMixin {
 @override bool get wantKeepAlive=>true;
 @override Widget build(BuildContext context){super.build(context);return widget.child;}
}
