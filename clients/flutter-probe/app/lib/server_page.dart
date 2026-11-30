import 'dart:convert';
import 'dart:async';
import 'dart:io';
import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:path/path.dart' as p;
import 'package:path_provider/path_provider.dart';
import 'package:sqflite/sqflite.dart' as native;
import 'package:sqflite_common_ffi/sqflite_ffi.dart' as ffi;
import 'workspace_api.dart';
import 'account_store.dart';
import 'workspace_worker.dart';
import 'task_draft.dart';
import 'task_editor.dart';
import 'checklists.dart';
import 'comments_dialog.dart';
import 'labels_dialog.dart';
import 'task_labels.dart';
import 'attachments_dialog.dart';
import 'attachment_files.dart';
import 'diagnostics_page.dart';
import 'task_tile.dart';
import 'task_board.dart';
import 'project_page.dart';
import 'lifecycle_page.dart';
import 'task_cover_page.dart';
import 'client_media.dart';
import 'brand_mark.dart';
import 'column_settings_page.dart';
import 'task_columns.dart';
import 'task_presentation.dart';
import 'task_detail_view.dart';

class SecureTokenVault implements TokenVault {
  final storage = const FlutterSecureStorage();
  static const key = 'sovdelo.production.read-session.v1';
  Future<Map<String, dynamic>?> record() async {
    final value = await storage.read(key: key);
    if (value == null) return null;
    if (!value.startsWith('{')) return {'token': value}; // Patch 21 sessions.
    return Map<String, dynamic>.from(jsonDecode(value) as Map);
  }
  @override
  Future<String?> read() async => (await record())?['token'] as String?;
  @override
  Future<void> write(String token) => storage.write(key: key, value: token);
  Future<void> remember(String token, Map<String, dynamic> profile) => storage.write(
      key: key, value: jsonEncode({'token': token, 'profile': profile}));
  Future<Map<String, dynamic>?> profile(String token) async {
    final saved = await record();
    if (saved?['token'] != token || saved?['profile'] is! Map) return null;
    return Map<String, dynamic>.from(saved!['profile'] as Map);
  }
  @override
  Future<void> delete() => storage.delete(key: key);
}

class ServerPage extends StatefulWidget {
  const ServerPage({super.key});
  @override
  State<ServerPage> createState() => _ServerPageState();
}

class _ServerPageState extends State<ServerPage> with WidgetsBindingObserver {
  final email = TextEditingController(), password = TextEditingController(), title = TextEditingController();
  final api = WorkspaceApi();
  final vault = SecureTokenVault();
  late final session = AccountSession(api, vault);
  String? token;
  Map<String, dynamic>? profile;
  AccountStore? store;
  WorkspaceWorker? worker;
  int _uiDepth=0;
  bool _expiring=false;
  List<Map<String, Object?>> items = [];
  String message = 'Открываем аккаунт…';
  bool busy = true;
  int pending = 0;
  List<Map<String, Object?>> labelCatalog = [];
  int navigation=0, projectFilter=-1;
  String searchQuery='', statusFilter='', labelFilter='';
  bool queuedOnly=false,highPriority=false;
  List<Map<String,Object?>> projectCatalog=[],columnCatalog=[];
  bool boardMode=true;
  bool filtersExpanded=false;
  bool showCovers=true;
  String selectedBoardColumn='todo';
  final search=TextEditingController();
  bool get canWrite => profile?['access'] == 'write'&&worker?.requiresLogin!=true&&worker?.closing!=true;

  @override
  void initState() { super.initState();WidgetsBinding.instance.addObserver(this);restore(); }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state){
    if(state==AppLifecycleState.resumed)worker?.setForeground(true);
    if(state==AppLifecycleState.paused||state==AppLifecycleState.hidden||state==AppLifecycleState.detached)worker?.setForeground(false);
  }

  Future<void> openStore() async {
    if (worker != null) return;
    final id = profile!['id'] as int;
    if (id <= 0) throw StateError('Некорректный аккаунт');
    final directory = await getApplicationSupportDirectory();
    if (Platform.isLinux || Platform.isWindows) ffi.sqfliteFfiInit();
    store ??= await AccountStore.open(Platform.isAndroid ? native.databaseFactory : ffi.databaseFactoryFfi,
        p.join(directory.path, 'production-account-$id-v1.sqlite3'));
    await AttachmentFiles(store!).cleanOrphans();
    boardMode=await store!.boardView();
    showCovers=await store!.coverView();
    await restoreFilters();
    final accountToken=token!;
    worker=WorkspaceWorker(store:store!,api:api,token:accountToken,profile:profile!,
      saveProfile:(value)=>vault.remember(accountToken,value));
    final lifecycle=WidgetsBinding.instance.lifecycleState;
    worker!.foreground=lifecycle!=AppLifecycleState.paused&&lifecycle!=AppLifecycleState.hidden&&lifecycle!=AppLifecycleState.detached;
    worker!.addListener(workerChanged);
    await reload();
  }

  void workerChanged(){
    final current=worker;if(!mounted||current==null)return;
    items=current.tasks;columnCatalog=current.columns;projectCatalog=current.projects;labelCatalog=current.labels;pending=current.pending;
    profile=current.profile;message=current.message;if(projectFilter>0&&!projectCatalog.any((p)=>p['id']==projectFilter))projectFilter=-1;
    setState((){});
    if(current.requiresLogin&&_uiDepth==0&&!busy&&!_expiring)unawaited(expireAccount());
  }
  Future<void> reload() async {
    if(worker==null)return;
    await worker!.refreshLocal();
  }
  Future<void> expireAccount() async {
    if(_expiring||worker?.requiresLogin!=true)return;
    _expiring=true;if(mounted)setState(()=>busy=true);
    final current=worker;current?.removeListener(workerChanged);
    try{
      try{await current?.close();}catch(_){}
      if(worker!=current)return;
      try{await vault.delete();}catch(_){}worker=null;store=null;token=null;profile=null;
      items=[];projectCatalog=[];labelCatalog=[];pending=0;navigation=0;projectFilter=-1;statusFilter=labelFilter=searchQuery='';queuedOnly=false;highPriority=false;search.clear();
      message='Сессия истекла. Войди снова — локальная очередь сохранена.';
    }finally{_expiring=false;if(mounted)setState(()=>busy=false);}
  }

  Future<void> restore() async {
    try {
      token = await vault.read();
      if (token == null) { message = 'Войди в аккаунт сайта совдело.рф.'; return; }
      profile = await vault.profile(token!);
      if (profile != null) {await openStore();if(mounted)setState((){});}
      await synchronize();
    } catch (e) { await handleError(e); }
    finally {
      if (mounted) { setState(() => busy = false);if(worker?.requiresLogin==true&&_uiDepth==0)unawaited(expireAccount()); }
      else { worker?.dispose(); }
    }
  }

  Future<void> handleError(Object error) async {
    if(error is ApiFailure&&error.status==401){
      if(worker!=null){worker!.requireLogin();return;}
      token=null;profile=null;try{await vault.delete();}catch(_){}
    }
    final errorMessage=error is ApiFailure?error.message:error is DraftConflict?error.message:
      error is ArgumentError?error.message.toString():'Не удалось выполнить действие. Очередь сохранена.';
    await reload();message=errorMessage;
  }

  Future<void> perform(Future<void> Function() operation) async {
    _uiDepth++;if(mounted)setState(()=>busy=true);
    try{await operation();}catch(error){await handleError(error);}
    finally{
      _uiDepth--;
      if(mounted){setState(()=>busy=_uiDepth>0);if(_uiDepth==0&&worker?.requiresLogin==true)await expireAccount();}
      else{worker?.dispose();}
    }
  }

  Future<void> synchronize({bool manual=false}) async {
    if(worker==null){
      final me=await api.me(token!);profile=me;await vault.remember(token!,me);await openStore();
    }
    worker!.request(manual:manual);
  }

  Future<void> signIn() async {
    if (email.text.trim().isEmpty || password.text.isEmpty) {
      setState(() => message = 'Введи email и пароль.'); return;
    }
    final entered = password.text; password.clear();
    await perform(() async {
      token = await session.login(email.text, entered);
      await synchronize();
    });
  }

  Future<void> signOut() => perform(() async {
    final current=worker;current?.removeListener(workerChanged);try{if(current!=null)await current.close();else await store?.db.close();}catch(_){}worker=null;store=null;
    final revoked = await session.logout(token!);
    token = null; profile = null; items = []; pending = 0; labelCatalog = []; projectCatalog=[]; navigation=0; projectFilter=-1; statusFilter=labelFilter=searchQuery=''; queuedOnly=false;highPriority=false;search.clear();
    message = revoked ? 'Выход выполнен. Очередь сохранена для этого аккаунта.'
        : 'Выход выполнен локально. Отзови устройство в профиле сайта. Очередь сохранена.';
  });

  Future<void> editStatus(Map<String, Object?> task, String status) => perform(() async {
    if(!canWrite)throw const ApiFailure(401,'Войди снова для изменения задачи');
    await store!.setStatus(task['local_id'] as String, status,baseline:task);
    await reload();
    message = 'Статус сохранён на устройстве.';
    if(mounted)setState((){});
    await synchronize();
  });

  Future<void> _saveColumn(Map<String,Object?> task,String key) async {
    if(!canWrite)throw const ApiFailure(401,'Войди снова для изменения задачи');
    await store!.moveColumn(task['local_id'] as String,key,baseline:task);
    await reload();await synchronize();
  }
  Future<void> moveToColumn(Map<String,Object?> task,String key)=>perform(()=>_saveColumn(task,key));
  Future<void> chooseColumn(Map<String,Object?> task)=>perform(() async {
    final columns=await store!.columns();if(!mounted)return;
    final key=await showModalBottomSheet<String>(context:context,isScrollControlled:true,showDragHandle:true,builder:(context)=>
      FractionallySizedBox(heightFactor:.7,child:SafeArea(child:ListView(padding:const EdgeInsets.fromLTRB(16,0,16,24),children:[
        Text('Переместить задачу',style:Theme.of(context).textTheme.titleLarge),const SizedBox(height:8),
        Text(task['title'] as String,maxLines:3,overflow:TextOverflow.ellipsis),const SizedBox(height:16),
        for(final c in columns)ListTile(key:ValueKey('choose-column-${c['key']}'),
          leading:Icon(TaskColumns.key(task)==c['key']?Icons.check_circle:Icons.arrow_forward),
          title:Text(c['name'] as String),enabled:TaskColumns.key(task)!=c['key'],
          onTap:()=>Navigator.pop(context,c['key'] as String)),
      ]))));
    if(key!=null)await _saveColumn(task,key);
  });
  Future<void> changeCovers() async {
    final next=!showCovers;
    setState(()=>showCovers=next);
    try{await store?.saveCoverView(next);}catch(error){await handleError(error);if(mounted)setState(()=>showCovers=!next);}
  }
  Future<void> changeView(bool board) async {
    setState(()=>boardMode=board);
    try{await store?.saveBoardView(board);}catch(error){await handleError(error);if(mounted)setState((){});}
  }

  Future<void> resolve(Map<String, Object?> local) => perform(() async {
    if (local['server_id'] == null) {
      message = 'Не удалось создать задачу. Локальная запись сохранена; проверь доступность сайта.';
      return;
    }
    Map<String, dynamic> remote;
    try {
      remote = await api.task(token!, local['server_id'] as int);
    } on ApiFailure catch (error) {
      if (error.status != 404) rethrow;
      if (!mounted) return;
      final discard = await showDialog<bool>(context: context, builder: (context) => AlertDialog(
        title: const Text('Задача больше недоступна'),
        content: const Text('Удалить ожидающие локальные изменения этой задачи? Остальные задачи останутся.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Сохранить изменения')),
          FilledButton(onPressed: () => Navigator.pop(context, true), child: const Text('Удалить локальные изменения')),
        ],
      ));
      if (discard == true) { await store!.discardMissing(local['local_id'] as String); await reload(); }
      return;
    }
    if (!mounted) return;
    final accept = await showDialog<bool>(context: context, builder: (context) => AlertDialog(
      title: const Text('Конфликт изменений'),
      content: SizedBox(width: 640, child: SingleChildScrollView(child: Text(
          'НА УСТРОЙСТВЕ\n${local['title']} · ${local['status']}\n'
          'Столбец: ${TaskColumns.name(columnCatalog,TaskColumns.key(local))}\n'
          'Проект: ${local['project_id'] ?? 'без проекта'} · срок: ${local['due_date'] ?? 'нет'}\n'
          'Метки на устройстве: ${TaskLabels.read(local['labels_json']).join(', ')}\n'
          'Приоритет: ${local['priority']}\n${local['description'] ?? ''}\n'
          'Чек-лист:\n${Checklists.read(local['checklist_json']).map((i) => '${i['done'] == true ? '✓' : '○'} ${i['text']}').join('\n')}\n\n'
          'НА САЙТЕ\n${remote['title']} · ${remote['status']}\n'
          'Столбец: ${TaskColumns.name(columnCatalog,(remote['column']??remote['status']) as String)}\n'
          'Проект: ${remote['project_id'] ?? 'без проекта'} · срок: ${remote['due_date'] ?? 'нет'}\n'
          'Метки на сайте: ${(remote['labels'] as List? ?? []).map((l) => l['name']).join(', ')}\n'
          'Приоритет: ${remote['priority']}\n${remote['description'] ?? ''}\n'
          'Чек-лист:\n${(remote['checklist'] as List? ?? []).map((i) => '${i['done'] == true ? '✓' : '○'} ${i['text']}').join('\n')}\n\n'
          'Принять все поля версии сайта и удалить ожидающие правки полей этой задачи? Комментарии и вложения сохранятся.'))),
      actions: [
        TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Оставить конфликт')),
        FilledButton(onPressed: () => Navigator.pop(context, true), child: const Text('Принять сайт')),
      ],
    ));
    if (accept == true) {
      await store!.acceptServer(local['local_id'] as String, remote);
      await reload(); message = 'Принята версия сайта.';
    }
  });

  Future<void> editTask(Map<String, Object?> task) => perform(() async {
    final projects = await store!.projects();
    final labels = await store!.labels();
    if (!mounted) return;
    final mobile=MediaQuery.sizeOf(context).width<720;
    final fields = mobile
      ? await Navigator.of(context).push<Map<String,Object?>>(MaterialPageRoute<Map<String,Object?>>(builder:(_)=>TaskEditor(task:task,projects:projects,labels:labels,fullScreen:true,onSave:(fields)=>store!.edit(task['local_id'] as String,fields,baseline:task))))
      : await showDialog<Map<String,Object?>>(context:context,builder:(_)=>TaskEditor(task:task,projects:projects,labels:labels,onSave:(fields)=>store!.edit(task['local_id'] as String,fields,baseline:task)));
    if (fields == null||fields.isEmpty) return;
    await reload();
    message = 'Правки сохранены на устройстве.';
    if(mounted)setState((){});
    await synchronize();
  });


  Future<void> openLabels() => perform(() async {
    await showDialog<void>(context: context, barrierDismissible: false, builder: (_) => LabelsDialog(
      store: store!, canWrite: canWrite,changes:worker,syncMessage:()=>worker?.message??message,
      synchronize: () async { await synchronize(); },
    ));
    await reload();
  });


  Future<void> openAttachments(Map<String,Object?> task) => perform(() async {
    final mobile=MediaQuery.sizeOf(context).width<720;
    Widget page()=>AttachmentsDialog(store:store!,api:api,token:token!,localId:task['local_id'] as String,
      taskTitle:task['title'] as String,canWrite:canWrite,fullScreen:mobile,changes:worker,syncMessage:()=>worker?.message??message,
      scheduleRefresh:()=>worker?.files(task['local_id'] as String),
      synchronize:() async {await synchronize();});
    if(mobile) {await Navigator.of(context).push(MaterialPageRoute<void>(builder:(_)=>page()));}
    else {await showDialog<void>(context:context,barrierDismissible:false,builder:(_)=>page());}
    await reload();
  });

  Future<void> openComments(Map<String,Object?> task) => perform(() async {
    final mobile=MediaQuery.sizeOf(context).width<720;
    Widget page()=>CommentsDialog(store:store!,api:api,token:token!,localId:task['local_id'] as String,
      taskTitle:task['title'] as String,author:(profile?['name']??profile?['email']??'Я').toString(),
      canWrite:canWrite,fullScreen:mobile,changes:worker,syncMessage:()=>worker?.message??message,
      scheduleRefresh:()=>worker?.comments(task['local_id'] as String),
      synchronize:() async {await synchronize();});
    if(mobile) {await Navigator.of(context).push(MaterialPageRoute<void>(builder:(_)=>page()));}
    else {await showDialog<void>(context:context,barrierDismissible:false,builder:(_)=>page());}
    await reload();
  });

  Future<void> openTask(Map<String,Object?> task) => perform(() async {
    final mobile=MediaQuery.sizeOf(context).width<720;
    Future<Map<String,Object?>?> action(String kind,Map<String,Object?> current,Object? value) async {
      switch(kind) {
        case 'cover': case 'archive': case 'trash': final hidden=await taskOnline(current,kind);if(hidden)return null;break;
        case 'edit': await editTask(current); break;
        case 'move': await chooseColumn(current); break;
        case 'status': await editStatus(current,value as String); break;
        case 'comments': await openComments(current); break;
        case 'files': await openAttachments(current); break;
        case 'resolve': await resolve(current); break;
        case 'checklist': await perform(() async {
          await store!.edit(current['local_id'] as String,{'checklist':value},baseline:current);await reload();await synchronize();
        }); break;
      }
      return store==null?null:await store!.task(current['local_id'] as String);
    }
    Widget page()=>TaskDetailView(initial:task,token:token,columnName:(value)=>TaskColumns.name(columnCatalog,TaskColumns.key(value)),projects:projectCatalog,labels:labelCatalog,fullScreen:mobile,
      canWrite:canWrite,action:action,message:()=>message,changes:worker,readTask:()=>store?.task(task['local_id'] as String)??Future<Map<String,Object?>?>.value(),readProjects:()=>store!.projects(),readLabels:()=>store!.labels());
    if(mobile) {await Navigator.of(context).push(MaterialPageRoute<void>(builder:(_)=>page()));}
    else {await showDialog<void>(context:context,barrierDismissible:false,builder:(_)=>page());}
    await reload();
  });

  void changeFilters(VoidCallback action){setState(action);rememberFilters();}
  void rememberFilters(){final db=store?.db;if(db==null)return;final value=jsonEncode({'query':searchQuery,'project':projectFilter,'status':statusFilter,'label':labelFilter,'queued':queuedOnly,'high_priority':highPriority});unawaited(db.insert('account_view_preferences',{'key':'filters','value':value},conflictAlgorithm:native.ConflictAlgorithm.replace).then<void>((_){}).catchError((Object _){}));}
  Future<void> restoreFilters() async {
    final rows=await store!.db.query('account_view_preferences',where:'key=?',whereArgs:['filters']);if(rows.isEmpty)return;
    try{final d=jsonDecode(rows.single['value'] as String) as Map;
      searchQuery=d['query'] is String?(d['query'] as String).substring(0,(d['query'] as String).length.clamp(0,240).toInt()):'';search.text=searchQuery;
      projectFilter=d['project'] is int?d['project'] as int:-1;statusFilter=['todo','doing','done'].contains(d['status'])?d['status'] as String:'';labelFilter=d['label'] is String?d['label'] as String:'';queuedOnly=d['queued']==true;highPriority=d['high_priority']==true;
    }catch(_){search.clear();searchQuery=statusFilter=labelFilter='';projectFilter=-1;queuedOnly=false;highPriority=false;}
  }
  Future<void> createProject()=>perform(()async{
    final name=TextEditingController();final key=operationUuid();bool saving=false;String error='';
    try{await showDialog<void>(context:context,barrierDismissible:false,builder:(c)=>StatefulBuilder(builder:(c,update)=>PopScope(canPop:!saving,child:AlertDialog(title:const Text('Новый проект'),content:Column(mainAxisSize:MainAxisSize.min,children:[if(error.isNotEmpty)Text(error),TextField(controller:name,maxLength:120,enabled:!saving,decoration:const InputDecoration(labelText:'Название'))]),actions:[TextButton(onPressed:saving?null:()=>Navigator.pop(c),child:const Text('Отмена')),FilledButton(onPressed:saving?null:()async{if(name.text.trim().isEmpty){update(()=>error='Укажи название проекта');return;}update(()=>saving=true);try{await api.request(token!,'projects',method:'POST',body:{'name':name.text.trim(),'request_key':key});if(c.mounted)Navigator.pop(c);await synchronize(manual:true);}catch(e){if(c.mounted)update(()=>error=e is ApiFailure?e.message:'Нет соединения. Проект создаётся только онлайн.');}finally{if(c.mounted)update(()=>saving=false);}},child:const Text('Создать'))]))));}finally{name.dispose();}
  });
  Future<bool> hasPending(int id) async {
    final rows=await store!.db.query('account_tasks',where:'server_id=?',whereArgs:[id]);if(rows.isEmpty)return false;
    final key=rows.single['local_id'];
    for(final table in ['account_queue','account_comments','account_attachments']){
      final where=table=='account_queue'?'local_id=?':"task_local_id=? AND state!='sent'";
      if((await store!.db.query(table,where:where,whereArgs:[key],limit:1)).isNotEmpty)return true;
    }return false;
  }
  Future<void> lifecycle()=>perform(()async{await Navigator.of(context).push(MaterialPageRoute<void>(builder:(_)=>LifecyclePage(api:api,token:token!,canWrite:canWrite,hasPending:hasPending)));await synchronize(manual:true);});
  Future<void> openProject(Map<String,Object?> project)=>perform(()async{await Navigator.of(context).push(MaterialPageRoute<void>(builder:(_)=>ProjectPage(initial:project,api:api,token:token!,canWrite:canWrite,canArchive:()async{for(final t in items.where((t)=>t['project_id']==project['id'])){if(t['server_id']==null||await hasPending(t['server_id'] as int))return false;}return true;})));await synchronize(manual:true);});
  Future<bool> taskOnline(Map<String,Object?> task,String action) async {
    final id=task['server_id'] as int;
    if(await hasPending(id))throw ArgumentError('Сначала синхронизируй правки, комментарии и файлы этой задачи.');
    if(!mounted)return false;
    if(action=='cover'){await Navigator.of(context).push(MaterialPageRoute<void>(builder:(_)=>TaskCoverPage(api:api,token:token!,taskId:id,canWrite:canWrite)));await synchronize(manual:true);return false;}
    final yes=await showDialog<bool>(context:context,builder:(c)=>AlertDialog(title:Text(action=='archive'?'В архив?':'В корзину?'),content:Text(task['title'] as String),actions:[TextButton(onPressed:()=>Navigator.pop(c,false),child:const Text('Отмена')),FilledButton(onPressed:()=>Navigator.pop(c,true),child:const Text('Подтвердить'))]));
    if(yes!=true)return false;
    final remote=await api.task(token!,id);
    if(remote['version']!=task['server_version'])throw const ApiFailure(409,'Задача изменилась на сайте. Синхронизируй и повтори.');
    await api.request(token!,action=='archive'?'tasks/$id/archive':'tasks/$id',method:action=='archive'?'POST':'DELETE',body:{'expected_version':remote['version']});
    await synchronize(manual:true);return true;
  }

  Future<void> addTask() => perform(() async {
    title.clear();
    final targetColumn=boardMode&&columnCatalog.any((c)=>c['key']==selectedBoardColumn)?selectedBoardColumn:'todo';
    int? selectedProject=projectFilter>0&&projectCatalog.any((p)=>p['id']==projectFilter)?projectFilter:null;
    final value=await showDialog<String>(context:context,builder:(dialogContext)=>StatefulBuilder(builder:(dialogContext,setDialog)=>AlertDialog(
      title:const Text('Новая задача'),content:SizedBox(width:480,child:SingleChildScrollView(child:Column(mainAxisSize:MainAxisSize.min,children:[
        if(boardMode)Padding(padding:const EdgeInsets.only(bottom:12),child:Text('Столбец: ${TaskColumns.name(columnCatalog,targetColumn)}')),
        TextField(controller:title,autofocus:true,maxLength:240,textInputAction:TextInputAction.done,
          decoration:const InputDecoration(hintText:'Что нужно сделать?'),
          onSubmitted:(value){if(value.trim().isNotEmpty)Navigator.pop(dialogContext,value.trim());}),
        DropdownButton<int>(value:selectedProject??0,isExpanded:true,items:[
          const DropdownMenuItem(value:0,child:Text('Без проекта')),
          for(final p in projectCatalog)DropdownMenuItem(value:p['id'] as int,child:Text(p['name'] as String,maxLines:1,overflow:TextOverflow.ellipsis)),
        ],onChanged:(id)=>setDialog(()=>selectedProject=id==0?null:id)),
      ]))),
      actions:[TextButton(onPressed:()=>Navigator.pop(dialogContext),child:const Text('Отмена')),
        FilledButton(onPressed:(){if(title.text.trim().isNotEmpty)Navigator.pop(dialogContext,title.text.trim());},child:const Text('Добавить'))],
    )));
    if(value==null)return;
    final id=await store!.add(value,projectId:selectedProject);
    if(targetColumn!='todo')await store!.moveColumn(id,targetColumn);
    search.clear();searchQuery=statusFilter=labelFilter='';queuedOnly=false;projectFilter=selectedProject??0;
    await reload();message='Задача сохранена на устройстве.';if(mounted)setState((){});await synchronize();
  });

  @override
  void dispose() {
    email.dispose(); password.dispose(); title.dispose(); search.dispose();
    WidgetsBinding.instance.removeObserver(this);worker?.removeListener(workerChanged);if(worker!=null){worker!.dispose();}else{final database=store?.db;if(database!=null)unawaited(database.close().catchError((Object _){}));}
    super.dispose();
  }

  Widget syncStatus()=>Padding(padding:const EdgeInsets.symmetric(horizontal:20,vertical:10),child:Row(children:[
    if(worker?.running==true)const SizedBox(width:16,height:16,child:CircularProgressIndicator(strokeWidth:2))
    else Icon(pending>0?Icons.cloud_upload_outlined:Icons.cloud_done_outlined,size:18),
    const SizedBox(width:10),Expanded(child:Tooltip(message:message,child:Text(worker?.running==true?'Синхронизация в фоне · можно продолжать работу':message,maxLines:2,overflow:TextOverflow.ellipsis,style:Theme.of(context).textTheme.bodySmall))),
    if(pending>0)Padding(padding:const EdgeInsets.only(left:8),child:Text('$pending в очереди',style:Theme.of(context).textTheme.labelSmall)),
  ]));

  Widget loginView()=>Center(child:SingleChildScrollView(padding:const EdgeInsets.all(24),child:ConstrainedBox(
    constraints:const BoxConstraints(maxWidth:420),child:Column(crossAxisAlignment:CrossAxisAlignment.stretch,children:[
      const Center(child:BrandMark(size:64)),const SizedBox(height:20),
      Text('Дела вместе',textAlign:TextAlign.center,style:Theme.of(context).textTheme.headlineMedium),
      const SizedBox(height:8),const Text('Войди в аккаунт СовДела',textAlign:TextAlign.center),const SizedBox(height:32),
      TextField(controller:email,enabled:!busy,keyboardType:TextInputType.emailAddress,autocorrect:false,
        textInputAction:TextInputAction.next,decoration:const InputDecoration(labelText:'Email')),
      const SizedBox(height:16),TextField(controller:password,enabled:!busy,obscureText:true,autocorrect:false,enableSuggestions:false,
        onSubmitted:busy?null:(_)=>signIn(),decoration:const InputDecoration(labelText:'Пароль')),
      const SizedBox(height:20),FilledButton(onPressed:busy?null:signIn,child:const Padding(padding:EdgeInsets.all(12),child:Text('Войти'))),
      const SizedBox(height:16),Text(message,textAlign:TextAlign.center),
      TextButton(onPressed:busy?null:()=>Navigator.of(context).push(MaterialPageRoute<void>(builder:(_)=>const DiagnosticsPage())),child:const Text('Диагностика устройства')),
    ]),
  )));

  Widget tasksView(){
    final visible=items.where((task)=>TaskPresentation.matches(task,query:searchQuery,status:statusFilter,
      project:projectFilter,label:labelFilter,queued:queuedOnly)&&(!highPriority||task['priority']=='high')).toList();
    final filters=<DropdownMenuItem<int>>[
      const DropdownMenuItem(value:-1,child:Text('Все проекты')),const DropdownMenuItem(value:0,child:Text('Без проекта')),
      for(final project in projectCatalog)DropdownMenuItem(value:project['id'] as int,child:Text(project['name'] as String,maxLines:1,overflow:TextOverflow.ellipsis)),
      if(projectFilter>0&&!projectCatalog.any((p)=>p['id']==projectFilter))DropdownMenuItem(value:projectFilter,child:const Text('Недоступный проект')),
    ];
    final header=Column(crossAxisAlignment:CrossAxisAlignment.stretch,children:[
      Padding(padding:const EdgeInsets.fromLTRB(20,12,20,8),child:TextField(controller:search,
        decoration:InputDecoration(hintText:'Найти задачу',prefixIcon:const Icon(Icons.search),
          suffixIcon:searchQuery.isEmpty?null:IconButton(tooltip:'Очистить поиск',onPressed:(){search.clear();changeFilters(()=>searchQuery='');},icon:const Icon(Icons.close))),
        onChanged:(value)=>changeFilters(()=>searchQuery=value))),
      SingleChildScrollView(scrollDirection:Axis.horizontal,padding:const EdgeInsets.symmetric(horizontal:20),child:Row(children:[
        ChoiceChip(label:const Text('Все'),selected:statusFilter.isEmpty,onSelected:(_)=>changeFilters(()=>statusFilter='')),
        for(final entry in TaskPresentation.statuses.entries)Padding(padding:const EdgeInsets.only(left:8),child:ChoiceChip(label:Text(entry.value),selected:statusFilter==entry.key,onSelected:(_)=>changeFilters(()=>statusFilter=entry.key))),
        const SizedBox(width:8),FilterChip(label:const Text('Высокий приоритет'),selected:highPriority,onSelected:(value)=>changeFilters(()=>highPriority=value)),
        const SizedBox(width:8),FilterChip(label:const Text('В очереди'),selected:queuedOnly,onSelected:(value)=>changeFilters(()=>queuedOnly=value)),
      ])),
      Padding(padding:const EdgeInsets.symmetric(horizontal:20,vertical:8),child:Wrap(spacing:16,runSpacing:6,children:[
        SizedBox(width:230,child:DropdownButton<int>(isExpanded:true,value:projectFilter,items:filters,onChanged:(value){if(value!=null)changeFilters(()=>projectFilter=value);})),
        SizedBox(width:230,child:DropdownButton<String>(isExpanded:true,value:labelFilter,
          items:[const DropdownMenuItem(value:'',child:Text('Все метки')),
            for(final label in labelCatalog)DropdownMenuItem(value:label['local_id'] as String,child:Text(label['name'] as String,maxLines:1,overflow:TextOverflow.ellipsis)),
            if(labelFilter.isNotEmpty&&!labelCatalog.any((l)=>l['local_id']==labelFilter))DropdownMenuItem(value:labelFilter,child:const Text('Недоступная метка'))],
          onChanged:(value){if(value!=null)changeFilters(()=>labelFilter=value);})),
      ])),
      ]);
    final filterPanel=Column(crossAxisAlignment:CrossAxisAlignment.stretch,children:[
      ListTile(dense:true,contentPadding:const EdgeInsets.symmetric(horizontal:16),
        title:const Text('Поиск и фильтры'),
        subtitle:Text('Найдено: ${visible.length} · фильтров: ${[searchQuery.trim().isNotEmpty,projectFilter!=-1,statusFilter.isNotEmpty,labelFilter.isNotEmpty,queuedOnly,highPriority].where((value)=>value).length}',maxLines:1,overflow:TextOverflow.ellipsis),
        trailing:Icon(filtersExpanded?Icons.expand_less:Icons.expand_more),
        onTap:(){if(filtersExpanded)FocusScope.of(context).unfocus();setState(()=>filtersExpanded=!filtersExpanded);}),
      if(filtersExpanded)header,
    ]);
    final list=CustomScrollView(slivers:[SliverToBoxAdapter(child:filterPanel),
      if(visible.isEmpty)SliverFillRemaining(hasScrollBody:false,child:Center(child:Padding(padding:const EdgeInsets.all(24),child:Column(mainAxisSize:MainAxisSize.min,children:[
        const Icon(Icons.task_alt,size:48),const SizedBox(height:12),const Text('Здесь пока пусто'),
        const SizedBox(height:8),const Text('Добавь задачу или измени фильтры',textAlign:TextAlign.center),
        TextButton(onPressed:(){search.clear();changeFilters((){searchQuery=statusFilter=labelFilter='';projectFilter=-1;queuedOnly=false;highPriority=false;});},child:const Text('Сбросить фильтры')),
      ]))))
      else SliverPadding(padding:const EdgeInsets.fromLTRB(16,4,16,100),sliver:SliverList(delegate:SliverChildBuilderDelegate((context,index){
        final task=visible[index];final project=projectCatalog.where((p)=>p['id']==task['project_id']);
        return TaskTile(key:ValueKey(task['local_id']),task:task,labels:labelCatalog,token:token,showCover:showCovers,projectName:projectFilter>0||project.isEmpty?null:project.first['name'] as String,columnName:TaskColumns.name(columnCatalog,TaskColumns.key(task)),
          onMove:null,
          onOpen:busy?null:()=>openTask(task),onToggle:null);
      },childCount:visible.length))),
    ]);
    return Column(children:[
      Padding(padding:const EdgeInsets.symmetric(horizontal:16),child:Row(children:[
        Expanded(child:Text('Задачи · ${visible.length}',style:Theme.of(context).textTheme.titleMedium)),
        if(canWrite)IconButton(tooltip:'Настроить столбцы',onPressed:busy?null:()=>perform(()async{await Navigator.of(context).push(MaterialPageRoute<void>(builder:(_)=>ColumnSettingsPage(api:api,token:token!)));await synchronize(manual:true);}),icon:const Icon(Icons.view_column_outlined)),
        IconButton(tooltip:showCovers?'Скрыть обложки':'Показать обложки',isSelected:showCovers,onPressed:busy?null:changeCovers,icon:Icon(showCovers?Icons.image_outlined:Icons.hide_image_outlined)),
        IconButton(tooltip:'Список',isSelected:!boardMode,onPressed:()=>changeView(false),icon:const Icon(Icons.view_list_outlined)),
        IconButton(tooltip:'Доска',isSelected:boardMode,onPressed:()=>changeView(true),icon:const Icon(Icons.view_kanban_outlined)),
      ])),
      Expanded(child:boardMode?LayoutBuilder(builder:(context,constraints)=>Column(children:[
        ConstrainedBox(constraints:BoxConstraints(maxHeight:constraints.maxHeight*.45),child:SingleChildScrollView(child:
          filterPanel)),
        Expanded(child:TaskBoard(initialColumn:selectedBoardColumn,onColumnChanged:(key)=>selectedBoardColumn=key,tasks:visible,columns:columnCatalog,projects:projectCatalog,labels:labelCatalog,
          token:token,showCover:showCovers,showProjects:projectFilter<=0,onAdd:(key){selectedBoardColumn=key;addTask();},canWrite:!busy&&canWrite,onOpen:(task){if(!busy)openTask(task);},onChooseMove:(task){if(!busy)chooseColumn(task);},
          onToggle:(task){if(!busy)editStatus(task,task['status']=='done'?'todo':'done');},
          onReorder:(task,key,before){if(!busy)perform(() async {await store!.moveColumn(task['local_id'] as String,key,baseline:task,reorder:true,beforeLocalId:before);await reload();await synchronize();});},
          onMove:(task,key){if(!busy)moveToColumn(task,key);})),
      ])):list),
    ]);
  }

  Widget projectsView()=>ListView(padding:const EdgeInsets.all(20),children:[
    Text('Проекты',style:Theme.of(context).textTheme.headlineSmall),const SizedBox(height:16),
    if(canWrite)OutlinedButton.icon(onPressed:busy?null:createProject,icon:const Icon(Icons.create_new_folder_outlined),label:const Text('Создать проект · онлайн')),
    if(projectCatalog.isEmpty)const Text('Проектов пока нет в локальной копии.'),
    for(final project in projectCatalog)Card(child:ListTile(leading:project['cover_url']==null?const Icon(Icons.folder_outlined):SizedBox(width:48,height:48,child:ClipRRect(borderRadius:BorderRadius.circular(8),child:PrivateImage(token:token!,path:project['cover_url'] as String,height:48))),
      title:Text(project['name'] as String),subtitle:Text('Задач: ${items.where((task)=>task['project_id']==project['id']).length}'),
      trailing:IconButton(tooltip:'О проекте',onPressed:busy?null:()=>openProject(project),icon:const Icon(Icons.info_outline)),onTap:()=>changeFilters((){navigation=0;projectFilter=project['id'] as int;statusFilter=labelFilter=searchQuery='';queuedOnly=false;highPriority=false;search.clear();}))),
  ]);

  Future<void> confirmSettingsSignOut() async {
    final confirmed = await showDialog<bool>(context: context, builder: (context) => AlertDialog(
      title: const Text('Выйти из аккаунта?'),
      content: const Text('Локальная очередь останется сохранённой для этого аккаунта.'),
      actions: [TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Отмена')),
        TextButton(onPressed: () => Navigator.pop(context, true), child: const Text('Выйти'))],
    ));
    if (mounted && confirmed == true && !busy) await signOut();
  }

  Widget settingsView() {
    final theme = Theme.of(context);
    final colors = theme.colorScheme;
    final running = worker?.running == true;
    final synced = !running && pending == 0 && message == 'Всё сохранено и синхронизировано.';
    Widget group(List<Widget> children) => Card(
      margin: EdgeInsets.zero, elevation: 0,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14), side: BorderSide(color: colors.outlineVariant)),
      clipBehavior: Clip.antiAlias,
      child: Column(children: children),
    );
    Widget heading(String text) => Padding(padding: const EdgeInsets.only(top: 18, bottom: 8, left: 4),
      child: Text(text, style: theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w600)));
    Widget separator() => const Divider(height: 1, indent: 52);
    return ListView(padding: const EdgeInsets.fromLTRB(16, 12, 16, 24), children: [
      Center(child: ConstrainedBox(constraints: const BoxConstraints(maxWidth: 640), child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          Text('Настройки', style: theme.textTheme.headlineSmall),
          const SizedBox(height: 12),
          ListTile(contentPadding: const EdgeInsets.symmetric(horizontal: 8),
            leading: CircleAvatar(backgroundColor: colors.secondaryContainer, child: Icon(Icons.person_outline, color: colors.onSecondaryContainer)),
            title: Text(profile?['name']?.toString() ?? 'Аккаунт', style: theme.textTheme.titleMedium),
            subtitle: Text(profile?['email']?.toString() ?? '')),
          const SizedBox(height: 8),
          group([Padding(padding: const EdgeInsets.fromLTRB(16, 16, 16, 8), child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            CircleAvatar(backgroundColor: synced ? colors.primary : colors.secondaryContainer,
              foregroundColor: synced ? colors.onPrimary : colors.onSecondaryContainer,
              child: running ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2)) : Icon(synced ? Icons.check : Icons.cloud_outlined)),
            const SizedBox(width: 12), Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(synced ? 'Всё синхронизировано' : running ? 'Синхронизация' : pending > 0 ? 'Есть ожидающие изменения' : 'Состояние синхронизации', style: theme.textTheme.titleMedium),
              Text('В очереди: $pending', style: theme.textTheme.bodySmall),
              if (!synced) Padding(padding: const EdgeInsets.only(top: 4), child: Text(message, style: theme.textTheme.bodySmall)),
            ])),
          ])),
          Align(alignment: Alignment.centerRight, child: TextButton.icon(onPressed: busy || running ? null : () => perform(() => synchronize(manual: true)),
            icon: const Icon(Icons.sync), label: const Text('Синхронизировать'))),
          ]),
          if (!canWrite) const Padding(padding: EdgeInsets.all(12), child: Text('Токен только на чтение. Для редактирования выйди и войди снова.')),
          heading('Управление'),
          group([
            ListTile(leading: const Icon(Icons.archive_outlined), title: const Text('Архив и корзина'), trailing: const Icon(Icons.chevron_right), onTap: busy ? null : lifecycle),
            separator(),
            ListTile(leading: const Icon(Icons.label_outline), title: const Text('Метки'), trailing: const Icon(Icons.chevron_right), onTap: busy ? null : openLabels),
          ]),
          heading('Приложение'),
          group([
            ListTile(leading: const Icon(Icons.build_outlined), title: const Text('Диагностика'), subtitle: const Text('Проверка хранилища и уведомлений'), trailing: const Icon(Icons.chevron_right),
              onTap: busy ? null : () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => const DiagnosticsPage()))),
            separator(),
            ListTile(leading: const Icon(Icons.info_outline), title: const Text('О приложении'), trailing: const Icon(Icons.chevron_right),
              onTap: () => showAboutDialog(context: context, applicationName: 'СовДело', applicationIcon: const BrandMark(size: 40))),
          ]),
          const SizedBox(height: 20),
          OutlinedButton.icon(style: OutlinedButton.styleFrom(foregroundColor: colors.error, side: BorderSide(color: colors.error), padding: const EdgeInsets.symmetric(vertical: 14)),
            onPressed: busy ? null : confirmSettingsSignOut, icon: const Icon(Icons.logout), label: const Text('Выйти из аккаунта')),
        ],
      ))),
    ]);
  }

  @override
  Widget build(BuildContext context)=>PopScope(canPop:!busy,child:LayoutBuilder(builder:(context,constraints){
    final wide=constraints.maxWidth>=1000;
    final authenticated=token!=null&&store!=null&&worker!=null;
    Widget content=authenticated?(navigation==0?tasksView():navigation==1?projectsView():settingsView()):token==null?loginView():Center(
      child:Padding(padding:const EdgeInsets.all(24),child:ConstrainedBox(constraints:const BoxConstraints(maxWidth:420),child:Column(
        mainAxisSize:MainAxisSize.min,crossAxisAlignment:CrossAxisAlignment.stretch,children:[
          if(busy)const LinearProgressIndicator(),Text(message,textAlign:TextAlign.center),const SizedBox(height:16),
          FilledButton(onPressed:busy?null:()=>perform(()=>synchronize(manual:true)),child:const Text('Повторить подключение')),
          TextButton(onPressed:busy?null:signOut,child:const Text('Выйти из аккаунта')),
        ],
      ))),
    );
    if(authenticated&&navigation!=2)content=Column(children:[syncStatus(),Expanded(child:content)]);
    return Scaffold(
      appBar:AppBar(title:const Row(mainAxisSize:MainAxisSize.min,children:[BrandMark(),SizedBox(width:8),Text('СовДело')]),actions:[
        if(token!=null&&projectFilter>0)IconButton(tooltip:'О проекте',onPressed:busy?null:(){final rows=projectCatalog.where((p)=>p['id']==projectFilter);if(rows.isNotEmpty)openProject(rows.first);},icon:const Icon(Icons.info_outline)),
        if(token!=null)IconButton(tooltip:'Синхронизировать',onPressed:busy?null:()=>perform(()=>synchronize(manual:true)),icon:const Icon(Icons.sync)),
      ]),
      body:Row(children:[
        if(authenticated&&wide)NavigationRail(extended:true,selectedIndex:navigation,onDestinationSelected:(value)=>setState(()=>navigation=value),
          destinations:const [NavigationRailDestination(icon:Icon(Icons.task_alt),label:Text('Задачи')),
            NavigationRailDestination(icon:Icon(Icons.folder_outlined),label:Text('Проекты')),
            NavigationRailDestination(icon:Icon(Icons.settings_outlined),label:Text('Настройки'))]),
        Expanded(child:content),
      ]),
      bottomNavigationBar:authenticated&&!wide?NavigationBar(selectedIndex:navigation,onDestinationSelected:(value)=>setState(()=>navigation=value),
        destinations:const [NavigationDestination(icon:Icon(Icons.task_alt),label:'Задачи'),NavigationDestination(icon:Icon(Icons.folder_outlined),label:'Проекты'),NavigationDestination(icon:Icon(Icons.settings_outlined),label:'Настройки')]):null,
      floatingActionButton:authenticated&&navigation==0&&canWrite&&!boardMode?FloatingActionButton(tooltip:'Новая задача',onPressed:busy?null:addTask,child:const Icon(Icons.add)):null,
    );
  }));
}
