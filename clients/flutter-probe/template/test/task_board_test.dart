import 'dart:convert';
import 'dart:io';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sqflite_common_ffi/sqflite_ffi.dart';
import 'package:sovdelo_probe/account_store.dart';
import 'package:sovdelo_probe/account_sync.dart';
import 'package:sovdelo_probe/workspace_api.dart';
import 'package:sovdelo_probe/task_columns.dart';
import 'package:sovdelo_probe/task_board.dart';
import 'package:sovdelo_probe/task_draft.dart';

const review={'key':'review','name':'На проверке','kind':'doing','sort_order':1536};
List<Map<String,Object?>> get columns=>[...TaskColumns.defaults,review];
Map<String,dynamic> remote(String key,{int id=1,int version=4,String column='doing',String status='doing'})=>{
 'id':id,'uuid':key,'version':version,'title':'Задача $key','status':status,'column':column,'sort_order':4096,'active':true,
};
void main(){
 sqfliteFfiInit();
 test('Столбцы сохраняют ключи, имена, типы и порядок сайта',(){
  final rows=TaskColumns.validate(columns);expect(rows.map((c)=>c['key']),['todo','doing','review','done']);
  expect(TaskColumns.name(rows,'review'),'На проверке');
  expect(TaskColumns.items([{'local_id':'a','board_column':'review','status':'doing','board_order':2},
   {'local_id':'b','board_column':'doing','status':'doing','board_order':1}],'review').single['local_id'],'a');
  expect(()=>TaskColumns.validate([review,review]),throwsFormatException);
 });
 test('Неизвестный столбец не теряет задачу и не становится местом приёма',(){
  final rows=TaskColumns.display(TaskColumns.defaults,[{'local_id':'a','status':'doing','board_column':'removed'}]);
  expect(rows.last['key'],'removed');expect(rows.last['unavailable'],true);
 });
 test('Офлайн-перенос, замороженное тело и вид доски переживают перезапуск',()async{
  final dir=await Directory.systemTemp.createTemp('board-');var store=await AccountStore.open(databaseFactoryFfi,'${dir.path}/account.db');
  try{
   await store.merge([remote('task')],columns:columns);final baseline=await store.task('task');
   await store.moveColumn('task','review',baseline:baseline);await store.saveBoardView(false);
   final op=(await store.prepare())!,body=jsonDecode(op['body'] as String);
   expect(body['kind'],'column');expect(body['column'],'review');expect(body['expected_version'],4);
   expect((await store.task('task'))['status'],'doing');expect((await store.task('task'))['board_column'],'review');
   await store.db.close();store=await AccountStore.open(databaseFactoryFfi,'${dir.path}/account.db');
   expect((await store.prepare())!['body'],op['body']);expect(await store.boardView(),false);
   await store.merge([remote('task',version:8,column:'done',status:'done')],columns:[...TaskColumns.defaults,{...review,'name':'Проверить'}]);
   expect((await store.task('task'))['board_column'],'review');expect((await store.prepare())!['body'],op['body']);
   await store.acknowledge(op,{'operation_uuid':op['operation_uuid'],'task':remote('task',version:5,column:'review')});
   expect(await store.pendingCount(),0);expect((await store.task('task'))['board_column'],'review');
   expect(TaskColumns.name(await store.columns(),'review'),'Проверить');
  }finally{await store.db.close();await dir.delete(recursive:true);}
 });
 test('Перестановка внутри столбца сохраняет позицию и серверный якорь',()async{
  final dir=await Directory.systemTemp.createTemp('board-reorder-');final store=await AccountStore.open(databaseFactoryFfi,'${dir.path}/account.db');
  try{
   await store.merge([remote('a'),{...remote('b',id:2),'sort_order':8192}],columns:columns);
   await store.moveColumn('b','doing',reorder:true,beforeLocalId:'a');
   expect(TaskColumns.items(await store.tasks(),'doing').map((t)=>t['local_id']),['b','a']);
   final body=jsonDecode((await store.prepare())!['body'] as String);
   expect(body['before_id'],1);expect(body['column'],'doing');
  }finally{await store.db.close();await dir.delete(recursive:true);}
 });
 test('Перенос новой локальной задачи ждёт подтверждения создания',()async{
  final dir=await Directory.systemTemp.createTemp('board-new-');final store=await AccountStore.open(databaseFactoryFfi,'${dir.path}/account.db');
  try{
   await store.merge([],columns:columns);final id=await store.add('Новая');await store.moveColumn(id,'review');
   final create=(await store.prepare())!;expect(create['kind'],'create');
   await store.acknowledge(create,{'operation_uuid':create['operation_uuid'],'task':remote(id,version:2,column:'todo',status:'todo')});
   expect((await store.task(id))['board_column'],'review');
   final move=jsonDecode((await store.prepare())!['body'] as String);expect(move['kind'],'column');expect(move['task_id'],1);expect(move['expected_version'],2);
  }finally{await store.db.close();await dir.delete(recursive:true);}
 });
 test('Устаревший перенос и исчезнувший столбец не затирают данные',()async{
  final dir=await Directory.systemTemp.createTemp('board-stale-');final store=await AccountStore.open(databaseFactoryFfi,'${dir.path}/account.db');
  try{
   await store.merge([remote('task')],columns:columns);final old=await store.task('task');
   await store.merge([remote('task',version:5,column:'todo',status:'todo')]);
   await expectLater(store.moveColumn('task','review',baseline:old),throwsA(isA<DraftConflict>()));
   await store.merge([remote('task',version:5,column:'todo',status:'todo')],columns:TaskColumns.defaults);
   await expectLater(store.moveColumn('task','review'),throwsArgumentError);expect(await store.pendingCount(),0);
  }finally{await store.db.close();await dir.delete(recursive:true);}
 });
 test('Потерянный ответ переноса не дублирует действие и не теряет следующий перенос',()async{
  final dir=await Directory.systemTemp.createTemp('board-retry-');final store=await AccountStore.open(databaseFactoryFfi,'${dir.path}/account.db');
  try{
   var server=remote('task');final receipts=<String,Map<String,dynamic>>{};var lose=true,saved=0;
   final api=WorkspaceApi(transport:(method,path,token,body)async{
    if(path=='columns')return {'data':columns};
    if(path.startsWith('projects?'))return {'data':[],'meta':{'last_page':1}};
    if(path.startsWith('labels?'))return {'data':[],'meta':{'through_id':0,'after_id':0,'has_more':false}};
    if(method=='GET')return {'data':[server],'meta':{'through_id':1,'after_id':1,'has_more':false}};
    final request=body!,key=request['operation_uuid'] as String;
    if(receipts.containsKey(key))return {'data':receipts[key]};
    expect(request['expected_version'],server['version']);
    saved++;server={...server,'column':request['column'],'status':request['column']=='done'?'done':'doing','version':(server['version'] as int)+1};
    receipts[key]={'operation_uuid':key,'task':server};
    if(lose){lose=false;throw const ApiFailure(0,'Offline');}
    return {'data':receipts[key]};
   });
   await store.merge([server],columns:columns);await store.moveColumn('task','review');
   final frozen=(await store.prepare())!['body'];await store.moveColumn('task','done');
   await expectLater(AccountSync(api,store).synchronize('token',write:true),throwsA(isA<ApiFailure>()));
   expect((await store.prepare())!['body'],frozen);expect((await store.task('task'))['board_column'],'done');
   await AccountSync(api,store).synchronize('token',write:true);
   expect(saved,2);expect(await store.pendingCount(),0);expect((await store.task('task'))['board_column'],'done');expect(server['version'],6);
  }finally{await store.db.close();await dir.delete(recursive:true);}
 });
 test('Миграция v6 сохраняет тело очереди и локальное изменение статуса',()async{
  final dir=await Directory.systemTemp.createTemp('board-upgrade-');final path='${dir.path}/account.db';
  final old=await databaseFactoryFfi.openDatabase(path,options:OpenDatabaseOptions(version:6,onCreate:(db,version)async{
   await db.execute('CREATE TABLE account_tasks(local_id TEXT PRIMARY KEY,status TEXT,remote_json TEXT)');
   await db.execute('CREATE TABLE account_queue(local_id TEXT,kind TEXT,body TEXT)');
   await db.execute('CREATE TABLE account_comments(body TEXT)');
   await db.execute('CREATE TABLE account_projects(id INTEGER PRIMARY KEY,name TEXT)');
   await db.insert('account_tasks',{'local_id':'one','status':'done','remote_json':jsonEncode(remote('one',column:'review'))});
   await db.insert('account_queue',{'local_id':'one','kind':'status','body':'frozen-exact-body'});
   await db.insert('account_comments',{'body':'Не терять'});
  }));
  await old.close();final store=await AccountStore.open(databaseFactoryFfi,path);
  try{
   expect((await store.task('one'))['board_column'],'done');expect((await store.db.query('account_queue')).single['body'],'frozen-exact-body');
   expect((await store.db.query('account_comments')).single['body'],'Не терять');expect(await store.columns(),hasLength(3));
  }finally{await store.db.close();await dir.delete(recursive:true);}
 });

 final tasks=<Map<String,Object?>>[
  {'local_id':'a','title':'Первая задача','status':'todo','board_column':'todo','active':1,'board_order':1,'project_id':1},
  {'local_id':'b','title':'Уже в работе','status':'doing','board_column':'doing','active':1,'board_order':1},
 ];
 Future<void> show(WidgetTester tester,{bool write=true,void Function(Map<String,Object?>,String)? move,void Function(Map<String,Object?>)? choose,void Function(Map<String,Object?>)? open})async{
  tester.view.physicalSize=const Size(360,720);tester.view.devicePixelRatio=1;
  addTearDown(tester.view.resetPhysicalSize);addTearDown(tester.view.resetDevicePixelRatio);
  await tester.pumpWidget(MaterialApp(home:Scaffold(body:TaskBoard(tasks:tasks,columns:columns,
   projects:[{'id':1,'name':'Очень длинное название проекта для проверки узкого телефона'}],labels:const [],canWrite:write,
   onOpen:open??(_){},onChooseMove:choose??(_){},onMove:move??(_,column){}))));await tester.pumpAndSettle();
 }
 testWidgets('Телефон: карточка открывает деталку без кнопок статуса и не переполняет экран',(tester)async{
  String? picked;await show(tester,open:(task)=>picked=task['local_id'] as String);
  await tester.tap(find.text('Первая задача').first);expect(picked,'a');expect(find.byTooltip('Переместить в столбец'),findsNothing);expect(tester.takeException(),isNull);
 });
 testWidgets('Долгий перенос принимается заполненным столбцом через вкладку',(tester)async{
  final moved=<String>[];await show(tester,move:(task,column)=>moved.add(column));
  final target=find.byKey(const ValueKey('board-tab-doing'));
  debugPrint('BOARD DIAG: tab before scrolling = ${tester.getRect(target)}');
  await tester.ensureVisible(target);await tester.pumpAndSettle();
  expect(target.hitTestable(),findsOneWidget,reason:'Шаг 1: центр вкладки должен быть доступен касанию, а не обрезан горизонтальным списком.');
  final source=find.byKey(const ValueKey('board-card-a'));
  final start=tester.getCenter(source),destination=tester.getCenter(target);
  debugPrint('BOARD DIAG: source=$start destination=$destination tab=${tester.getRect(target)}');
  final targets=find.ancestor(of:target,matching:find.byType(DragTarget<BoardDrag>));
  expect(targets,findsOneWidget);
  final receiver=tester.widget<DragTarget<BoardDrag>>(targets);
  expect(receiver.onWillAcceptWithDetails!(DragTargetDetails<BoardDrag>(data:BoardDrag(tasks.first),offset:destination)),isTrue,
    reason:'Шаг 2: целевой столбец должен разрешать перенос этой задачи.');
  final gesture=await tester.startGesture(start);bool released=false;
  try{
   await tester.pump(const Duration(milliseconds:650));await gesture.moveBy(const Offset(0,-24));await tester.pump();
   debugPrint('BOARD DIAG: title copies after long press = ${find.text('Первая задача').evaluate().length}');
   expect(find.text('Первая задача'),findsNWidgets(2),reason:'Шаг 3: долгий жест должен создать переносимую копию карточки.');
   await gesture.moveTo(destination);await tester.pump(const Duration(milliseconds:300));
   final chip=tester.widget<ChoiceChip>(target);
   debugPrint('BOARD DIAG: hover color=${chip.backgroundColor}; hits=${tester.hitTestOnBinding(destination).path.map((entry)=>entry.target.runtimeType).join(', ')}');
   expect(chip.backgroundColor,isNotNull,reason:'Шаг 4: вкладка должна принять наведённую карточку и подсветиться.');
   expect(moved,isEmpty);
   final boardPages=tester.widget<PageView>(find.byType(PageView));
   expect(boardPages.controller!.page,closeTo(0,.01));
   await gesture.up();released=true;await tester.pumpAndSettle();
   expect(moved,['doing'],reason:'Шаг 5: отпускание должно выполнить ровно один перенос в заполненный столбец.');
   expect(boardPages.controller!.page,closeTo(1,.01));expect(tester.takeException(),isNull);
  }finally{if(!released){await gesture.cancel();await tester.pumpAndSettle();}}
 });
 testWidgets('Токен чтения не предлагает перенос и не создаёт draggable',(tester)async{
  await show(tester,write:false);expect(find.byTooltip('Переместить в столбец'),findsNothing);
  expect(find.byType(LongPressDraggable<BoardDrag>),findsNothing);
 });
}
