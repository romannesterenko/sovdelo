import 'dart:convert';
import 'dart:math';
import 'checklists.dart';
import 'task_labels.dart';
import 'task_draft.dart';
import 'task_columns.dart';
import 'package:sqflite_common/sqlite_api.dart';

String operationUuid() {
  final random = Random.secure();
  final b = List.generate(16, (_) => random.nextInt(256));
  b[6] = (b[6] & 15) | 64; b[8] = (b[8] & 63) | 128;
  final h = b.map((v) => v.toRadixString(16).padLeft(2, '0')).join();
  return '${h.substring(0, 8)}-${h.substring(8, 12)}-${h.substring(12, 16)}-${h.substring(16, 20)}-${h.substring(20)}';
}

class AccountStore {
  final Database db;
  AccountStore(this.db);
  static Future<AccountStore> open(DatabaseFactory factory, String path) async {
    final db = await factory.openDatabase(path, options: OpenDatabaseOptions(version: 8, onCreate: (db, version) async {
      await db.execute('CREATE TABLE account_tasks ('
          'local_id TEXT PRIMARY KEY, server_id INTEGER UNIQUE, server_version INTEGER, '
          'title TEXT NOT NULL, status TEXT NOT NULL, active INTEGER NOT NULL DEFAULT 1, remote_json TEXT)');
      await db.execute('CREATE TABLE account_queue ('
          'sequence INTEGER PRIMARY KEY AUTOINCREMENT, operation_uuid TEXT UNIQUE NOT NULL, '
          'local_id TEXT NOT NULL, kind TEXT NOT NULL, title TEXT, status TEXT, '
          'body TEXT, blocked INTEGER NOT NULL DEFAULT 0, error TEXT)');
      await db.execute('CREATE INDEX queue_task ON account_queue(local_id, sequence)');
      await _addDetails(db);
      await _addChecklist(db);
      await _addComments(db);
      await _addLabels(db);
      await _addAttachments(db);
      await _addBoard(db);
      await _addClientDetails(db);
    }, onUpgrade: (db, old, version) async {
      if (old < 2) await _addDetails(db);
      if (old < 3) await _addChecklist(db);
      if (old < 4) await _addComments(db);
      if (old < 5) await _addLabels(db);
      if (old < 6) await _addAttachments(db);
      if (old < 7) await _addBoard(db);
      if (old < 8) await _addClientDetails(db);
    }));
    return AccountStore(db);
  }

  static Map<String, Object?> _details(Map<String, dynamic> task) => {
    ...TaskColumns.remote(task),
    'description': task['description'], 'due_date': task['due_date'],'planned_date':task['planned_date'],
    'priority': task['priority'] ?? 'normal', 'project_id': task['project_id'],
    'checklist_json': jsonEncode(Checklists.fromRemote(task['checklist'] ?? [])),
    'labels_json': jsonEncode(TaskLabels.fromRemote(task['labels'] ?? [])),
  };

  static Future<void> _addDetails(DatabaseExecutor db) async {
    await db.execute('ALTER TABLE account_tasks ADD COLUMN description TEXT');
    await db.execute('ALTER TABLE account_tasks ADD COLUMN due_date TEXT');
    await db.execute("ALTER TABLE account_tasks ADD COLUMN priority TEXT NOT NULL DEFAULT 'normal'");
    await db.execute('ALTER TABLE account_tasks ADD COLUMN project_id INTEGER');
    await db.execute('ALTER TABLE account_queue ADD COLUMN fields TEXT');
    await db.execute('CREATE TABLE account_projects (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
    for (final row in await db.query('account_tasks', where: 'remote_json IS NOT NULL')) {
      final remote = Map<String, dynamic>.from(jsonDecode(row['remote_json'] as String) as Map);
      await db.update('account_tasks', _details(remote)..remove('checklist_json')..remove('labels_json')..remove('board_column')..remove('board_order')..remove('planned_date'), where: 'local_id=?', whereArgs: [row['local_id']]);
    }
  }

  static Future<void> _addChecklist(DatabaseExecutor db) async {
    await db.execute("ALTER TABLE account_tasks ADD COLUMN checklist_json TEXT NOT NULL DEFAULT '[]'");
    for (final row in await db.query('account_tasks', where: 'remote_json IS NOT NULL')) {
      final remote = Map<String, dynamic>.from(jsonDecode(row['remote_json'] as String) as Map);
      await db.update('account_tasks', {'checklist_json': jsonEncode(Checklists.fromRemote(remote['checklist'] ?? []))},
          where: 'local_id=?', whereArgs: [row['local_id']]);
    }
  }

  static Future<void> _addComments(DatabaseExecutor db) async {
    await db.execute('CREATE TABLE account_comments ('
        'local_id TEXT PRIMARY KEY, server_id INTEGER UNIQUE, task_local_id TEXT NOT NULL, '
        'body TEXT NOT NULL, author TEXT NOT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL, '
        'state TEXT NOT NULL, request_json TEXT, error TEXT)');
    await db.execute('CREATE INDEX comments_task ON account_comments(task_local_id, state)');
  }

  static Future<void> _addLabels(DatabaseExecutor db) async {
    await db.execute("ALTER TABLE account_tasks ADD COLUMN labels_json TEXT NOT NULL DEFAULT '[]'");
    await db.execute('CREATE TABLE account_labels ('
      'local_id TEXT PRIMARY KEY, server_id INTEGER UNIQUE, name TEXT UNIQUE NOT NULL, color TEXT NOT NULL, '
      'state TEXT NOT NULL, request_json TEXT, error TEXT)');
    for (final row in await db.query('account_tasks', where: 'remote_json IS NOT NULL')) {
      final remote = Map<String, dynamic>.from(jsonDecode(row['remote_json'] as String) as Map);
      final labels = remote['labels'] as List? ?? [];
      await db.update('account_tasks', {'labels_json': jsonEncode(TaskLabels.fromRemote(labels))},
        where: 'local_id=?', whereArgs: [row['local_id']]);
      for (final label in labels) {
        await db.insert('account_labels', {'local_id': 'server-label-${label['id']}', 'server_id': label['id'],
          'name': label['name'], 'color': label['color'], 'state': 'sent'}, conflictAlgorithm: ConflictAlgorithm.ignore);
      }
    }
  }

  static Future<void> _addClientDetails(DatabaseExecutor db) async {
    await db.execute('ALTER TABLE account_tasks ADD COLUMN planned_date TEXT');
    await db.execute('ALTER TABLE account_projects ADD COLUMN data_json TEXT');
    for(final row in await db.query('account_tasks',where:'remote_json IS NOT NULL')){
      final remote=jsonDecode(row['remote_json'] as String) as Map;
      await db.update('account_tasks',{'planned_date':remote['planned_date']},where:'local_id=?',whereArgs:[row['local_id']]);
    }
  }
  static Future<void> _addBoard(DatabaseExecutor db) async {
    await db.execute("ALTER TABLE account_tasks ADD COLUMN board_column TEXT NOT NULL DEFAULT 'todo'");
    await db.execute('ALTER TABLE account_tasks ADD COLUMN board_order INTEGER NOT NULL DEFAULT 0');
    await db.execute('CREATE TABLE account_columns (key TEXT PRIMARY KEY, name TEXT NOT NULL, kind TEXT NOT NULL, sort_order INTEGER NOT NULL)');
    await db.execute('CREATE TABLE account_view_preferences (key TEXT PRIMARY KEY, value TEXT NOT NULL)');
    for(final column in TaskColumns.defaults){await db.insert('account_columns',column);}
    for(final row in await db.query('account_tasks')){
      final statusOps=await db.query('account_queue',where:"local_id=? AND kind='status'",whereArgs:[row['local_id']],limit:1);
      final key=statusOps.isNotEmpty?row['status']:TaskColumns.remoteKey(row['remote_json'])??row['status'];
      var order=0;
      try{final remote=jsonDecode(row['remote_json'] as String);if(remote is Map&&remote['sort_order'] is int)order=remote['sort_order'] as int;}catch(_){}
      await db.update('account_tasks',{'board_column':key,'board_order':order},where:'local_id=?',whereArgs:[row['local_id']]);
    }
  }
  Future<List<Map<String,Object?>>> columns()=>db.query('account_columns',orderBy:'sort_order,key');
  Future<bool> coverView() async {final rows=await db.query('account_view_preferences',where:'key=?',whereArgs:['covers']);return rows.isEmpty||rows.single['value']=='1';}
  Future<void> saveCoverView(bool value) async {await db.insert('account_view_preferences',{'key':'covers','value':value?'1':'0'},conflictAlgorithm:ConflictAlgorithm.replace);}
  Future<bool> boardView() async {final rows=await db.query('account_view_preferences',where:'key=?',whereArgs:['board']);return rows.isEmpty||rows.single['value']=='1';}
  Future<void> saveBoardView(bool value) async {await db.insert('account_view_preferences',{'key':'board','value':value?'1':'0'},conflictAlgorithm:ConflictAlgorithm.replace);}
  Future<void> moveColumn(String id,String column,{Map<String,Object?>? baseline,bool reorder=false,String? beforeLocalId}) async {
    await db.transaction((tx) async {
      final columns=await tx.query('account_columns',where:'key=?',whereArgs:[column]);
      if(columns.isEmpty)throw ArgumentError('Столбец больше недоступен. Обнови доску.');
      final row=(await tx.query('account_tasks',where:'local_id=?',whereArgs:[id])).single;
      if(row['active']!=1)throw ArgumentError('Задача находится в архиве или недоступна.');
      if((await tx.query('account_queue',where:'local_id=? AND blocked=1',whereArgs:[id],limit:1)).isNotEmpty)throw ArgumentError('Сначала разреши конфликт задачи.');
      if(TaskColumns.key(row)==column&&!reorder)return;
      if(baseline!=null&&(TaskColumns.key(row)!=TaskColumns.key(baseline)||row['status']!=baseline['status']))throw const DraftConflict('Столбец задачи уже изменился. Обнови доску и повтори перенос.');
      final tail=(await tx.rawQuery('SELECT COALESCE(MAX(board_order),0)+1024 AS n FROM account_tasks WHERE board_column=?',[column])).single['n'] as int;
      var order=tail;
      if(reorder&&beforeLocalId!=null){
        final rows=await tx.query('account_tasks',where:'board_column=? AND active=1 AND local_id!=?',whereArgs:[column,id],orderBy:'board_order,local_id');
        final position=rows.indexWhere((r)=>r['local_id']==beforeLocalId);
        if(position<0)throw ArgumentError('Место вставки недоступно.');
        final upper=rows[position]['board_order'] as int;
        final lower=position==0?upper-2048:rows[position-1]['board_order'] as int;
        if(upper-lower>1){order=lower+(upper-lower)~/2;}else{
          for(var i=0;i<rows.length;i++){await tx.update('account_tasks',{'board_order':(i+1)*1024},where:'local_id=?',whereArgs:[rows[i]['local_id']]);}
          order=position*1024+512;
        }
      }
      await tx.update('account_tasks',{'board_column':column,'status':columns.single['kind'],'board_order':order},where:'local_id=?',whereArgs:[id]);
      await tx.insert('account_queue',{'operation_uuid':operationUuid(),'local_id':id,'kind':'column','fields':jsonEncode({'column':column,if(reorder)'before_local_id':beforeLocalId})});
    });
  }

  Future<List<Map<String, Object?>>> labels() => db.query('account_labels', orderBy: 'name, local_id');
  Future<String> addLabel(String name, String color) async {
    final text = name.trim();
    if (text.isEmpty || text.length > 40 || !TaskLabels.colors.containsKey(color)) throw ArgumentError('Название метки: 1–40 символов, выбери цвет');
    return db.transaction((tx) async {
      final existing = await tx.query('account_labels', where: 'name=?', whereArgs: [text]);
      if (existing.isNotEmpty) return existing.single['local_id'] as String;
      final key = operationUuid();
      await tx.insert('account_labels', {'local_id': key, 'name': text, 'color': color, 'state': 'pending'});
      return key;
    });
  }

  Future<Map<String, Object?>?> prepareLabel() => db.transaction((tx) async {
    final rows = await tx.query('account_labels', where: "state='pending'", orderBy: 'local_id', limit: 1);
    if (rows.isEmpty) return null;
    final row = rows.single;
    if (row['request_json'] != null) return row;
    final body = jsonEncode({'operation_uuid': row['local_id'], 'kind': 'label', 'label_name': row['name'], 'label_color': row['color']});
    await tx.update('account_labels', {'request_json': body}, where: 'local_id=?', whereArgs: [row['local_id']]);
    return {...row, 'request_json': body};
  });

  static Future<void> _resolveLabel(DatabaseExecutor tx, String oldKey, Map<String, dynamic> label) async {
    final key = 'server-label-${label['id']}';
    if (oldKey != key) {
    for (final row in await tx.query('account_tasks')) {
      final selected = TaskLabels.read(row['labels_json']);
      if (!selected.contains(oldKey)) continue;
      final updated = selected.map((value) => value == oldKey ? key : value).toSet().toList()..sort();
      await tx.update('account_tasks', {'labels_json': jsonEncode(updated)}, where: 'local_id=?', whereArgs: [row['local_id']]);
    }
    for (final op in await tx.query('account_queue', where: "kind='edit' AND fields IS NOT NULL")) {
      final fields = Map<String, dynamic>.from(jsonDecode(op['fields'] as String) as Map);
      if (fields['label_keys'] is! List || !(fields['label_keys'] as List).contains(oldKey)) continue;
      fields['label_keys'] = (fields['label_keys'] as List).map((v) => v == oldKey ? key : v).toSet().toList()..sort();
      // Only local references change. An already frozen HTTP body must never change.
      final values = <String, Object?>{'fields': jsonEncode(fields)};
      if (op['blocked'] == 1 && op['body'] == null && op['error'] == 'Метка ещё не отправлена. Проверь каталог меток.' &&
          (fields['label_keys'] as List).every((key) => RegExp(r'^server-label-[1-9][0-9]*$').hasMatch(key as String))) {
        values.addAll({'blocked': 0, 'error': null});
      }
      await tx.update('account_queue', values, where: 'sequence=?', whereArgs: [op['sequence']]);
    }
    }
    await tx.delete('account_labels', where: 'local_id=?', whereArgs: [oldKey]);
    await tx.insert('account_labels', {'local_id': key, 'server_id': label['id'], 'name': label['name'],
      'color': label['color'], 'state': 'sent'}, conflictAlgorithm: ConflictAlgorithm.replace);
  }

  Future<void> acknowledgeLabel(Map<String, Object?> op, Map<String, dynamic> receipt) async {
    if (receipt['operation_uuid'] != op['local_id'] || receipt['label'] is! Map) throw StateError('Некорректное подтверждение метки');
    final label = Map<String, dynamic>.from(receipt['label'] as Map);
    if (label['id'] is! int || label['name'] != op['name']) throw StateError('Подтверждена другая метка');
    await db.transaction((tx) async { await _resolveLabel(tx, op['local_id'] as String, label); });
  }
  Future<void> blockLabel(String key) async {
    await db.update('account_labels', {'state': 'blocked', 'error': 'Метка не принята сервером. Повтори после проверки аккаунта.'}, where: 'local_id=?', whereArgs: [key]);
  }
  Future<void> retryLabel(String key) async {
    await db.update('account_labels', {'state': 'pending', 'error': null}, where: "local_id=? AND state='blocked'", whereArgs: [key]);
  }

  static Future<void> _addAttachments(DatabaseExecutor db) async {
    await db.execute('CREATE TABLE account_attachments ('
      'local_id TEXT PRIMARY KEY, server_id INTEGER UNIQUE, task_local_id TEXT NOT NULL, '
      'name TEXT NOT NULL, bytes INTEGER NOT NULL, sha256 TEXT, local_path TEXT, '
      'state TEXT NOT NULL, request_json TEXT, error TEXT, created_at TEXT NOT NULL)');
    await db.execute('CREATE INDEX attachments_task ON account_attachments(task_local_id,state)');
  }

  Future<List<Map<String, Object?>>> attachments(String id) => db.query('account_attachments',
    where: 'task_local_id=?', whereArgs: [id], orderBy: 'server_id IS NULL, server_id, created_at');

  Future<void> addAttachment(String taskId, String key, String name, String path, int bytes, String sha) async {
    await db.transaction((tx) async {
      if ((await tx.query('account_tasks', where: 'local_id=?', whereArgs: [taskId])).isEmpty) throw StateError('Нет задачи');
      if ((await tx.query('account_attachments', where: 'task_local_id=?', whereArgs: [taskId])).length >= 50) throw ArgumentError('До 50 файлов на задачу');
      await tx.insert('account_attachments', {'local_id': key, 'task_local_id': taskId, 'name': name,
        'bytes': bytes, 'sha256': sha, 'local_path': path, 'state': 'pending', 'created_at': DateTime.now().toUtc().toIso8601String()});
    });
  }

  Future<Map<String, Object?>?> prepareAttachment() => db.transaction((tx) async {
    final rows = await tx.rawQuery("SELECT a.*,t.server_id AS task_server_id FROM account_attachments a JOIN account_tasks t ON t.local_id=a.task_local_id "
      "WHERE a.state='pending' AND t.server_id IS NOT NULL ORDER BY a.created_at,a.local_id LIMIT 1");
    if (rows.isEmpty) return null;
    final row = rows.single;
    if (row['request_json'] != null) return row;
    final body = jsonEncode({'task_id': row['task_server_id'], 'operation_uuid': row['local_id'], 'name': row['name'], 'sha256': row['sha256']});
    await tx.update('account_attachments', {'request_json': body}, where: 'local_id=?', whereArgs: [row['local_id']]);
    return {...row, 'request_json': body};
  });
  Future<void> acknowledgeAttachment(Map<String, Object?> op, Map<String, dynamic> receipt) async {
    if (receipt['operation_uuid'] != op['local_id'] || receipt['attachment'] is! Map) throw StateError('Нет подтверждения файла');
    final file = Map<String, dynamic>.from(receipt['attachment'] as Map);
    if (file['uuid'] != op['local_id'] || file['sha256'] != op['sha256'] || file['bytes'] != op['bytes']) throw StateError('Подтверждён другой файл');
    await db.update('account_attachments', {'server_id': file['id'], 'state': 'sent', 'error': null, 'created_at': file['created_at']},
      where: 'local_id=?', whereArgs: [op['local_id']]);
  }
  Future<void> blockAttachment(String key, String message) async {
    await db.update('account_attachments', {'state': 'blocked', 'error': message}, where: "local_id=? AND state='pending'", whereArgs: [key]);
  }
  Future<void> retryAttachment(String key) async {
    await db.update('account_attachments', {'state': 'pending', 'error': null}, where: "local_id=? AND state='blocked'", whereArgs: [key]);
  }
  Future<String?> discardAttachment(String key) => db.transaction((tx) async {
    final rows=await tx.query('account_attachments',where:"local_id=? AND state='blocked'",whereArgs:[key]);
    if(rows.isEmpty)return null;
    await tx.delete('account_attachments',where:'local_id=?',whereArgs:[key]);
    return rows.single['local_path'] as String?;
  });
  Future<void> cacheAttachment(String key, String path, String sha) async {
    await db.update('account_attachments', {'local_path': path, 'sha256': sha}, where: 'local_id=?', whereArgs: [key]);
  }
  Future<String?> uncacheAttachment(String key) => db.transaction((tx) async {
    final rows=await tx.query('account_attachments',where:"local_id=? AND state='sent'",whereArgs:[key]);
    if(rows.isEmpty)return null;
    await tx.update('account_attachments',{'local_path':null},where:'local_id=?',whereArgs:[key]);
    return rows.single['local_path'] as String?;
  });
  Future<void> mergeAttachments(String id, List<Map<String, dynamic>> snapshot) => db.transaction((tx) async {
    final seen = <int>{};
    for (final file in snapshot) {
      seen.add(file['id'] as int);
      final key = file['uuid'] as String? ?? 'server-file-${file['id']}';
      final existing = await tx.query('account_attachments', where: 'task_local_id=? AND (local_id=? OR server_id=?)', whereArgs: [id,key,file['id']]);
      final values = <String,Object?>{'server_id': file['id'],'task_local_id': id,'name': file['name'],'bytes': file['bytes'],
        'state': 'sent','error': null,'created_at': file['created_at']};
      if (file['sha256'] != null) values['sha256']=file['sha256'];
      if (existing.isEmpty) await tx.insert('account_attachments', {...values,'local_id':key});
      else await tx.update('account_attachments',values,where:'local_id=?',whereArgs:[existing.single['local_id']]);
    }
    for (final file in await tx.query('account_attachments', where: "task_local_id=? AND state='sent'", whereArgs: [id])) {
      if (!seen.contains(file['server_id'])) await tx.delete('account_attachments',where:'local_id=?',whereArgs:[file['local_id']]);
    }
    final task = (await tx.query('account_tasks',where:'local_id=?',whereArgs:[id])).single;
    if (task['remote_json'] != null) {
      final remote=Map<String,dynamic>.from(jsonDecode(task['remote_json'] as String) as Map);remote['attachments_count']=snapshot.length;
      await tx.update('account_tasks',{'remote_json':jsonEncode(remote)},where:'local_id=?',whereArgs:[id]);
    }
  });

  Future<Map<String, Object?>> task(String localId) async =>
      (await db.query('account_tasks', where: 'local_id=?', whereArgs: [localId])).single;

  Future<List<Map<String, Object?>>> comments(String localId) => db.query('account_comments',
      where: 'task_local_id=?', whereArgs: [localId], orderBy: 'server_id IS NULL, server_id, created_at, local_id');

  Future<void> addComment(String localId, String body, String author) async {
    final text = body.trim();
    if (text.isEmpty || text.length > 10000) throw ArgumentError('Комментарий: от 1 до 10000 символов');
    await db.transaction((tx) async {
      if ((await tx.query('account_tasks', where: 'local_id=?', whereArgs: [localId])).isEmpty) throw StateError('Нет задачи');
      final now = DateTime.now().toUtc().toIso8601String();
      await tx.insert('account_comments', {'local_id': operationUuid(), 'task_local_id': localId,
        'body': text, 'author': author, 'created_at': now, 'updated_at': now, 'state': 'pending'});
    });
  }

  Future<Map<String, Object?>?> prepareComment() => db.transaction((tx) async {
    final rows = await tx.rawQuery("SELECT c.*, t.server_id AS task_server_id FROM account_comments c "
        "JOIN account_tasks t ON t.local_id=c.task_local_id "
        "WHERE c.state='pending' AND t.server_id IS NOT NULL ORDER BY c.created_at,c.local_id LIMIT 1");
    if (rows.isEmpty) return null;
    final row = rows.single;
    if (row['request_json'] != null) return row;
    final body = jsonEncode({'operation_uuid': row['local_id'], 'kind': 'comment',
      'task_id': row['task_server_id'], 'comment_body': row['body']});
    await tx.update('account_comments', {'request_json': body}, where: 'local_id=?', whereArgs: [row['local_id']]);
    return {...row, 'request_json': body};
  });

  Future<void> acknowledgeComment(Map<String, Object?> op, Map<String, dynamic> receipt) async {
    if (receipt['operation_uuid'] != op['local_id'] || receipt['comment'] is! Map) throw StateError('Некорректное подтверждение комментария');
    final comment = Map<String, dynamic>.from(receipt['comment'] as Map);
    if (comment['uuid'] != op['local_id'] || comment['task_id'] != op['task_server_id']) throw StateError('Подтверждена другая задача');
    await db.transaction((tx) async {
      final rows = await tx.query('account_comments', where: 'local_id=?', whereArgs: [op['local_id']]);
      if (rows.isEmpty) return;
      await tx.update('account_comments', {'server_id': comment['id'], 'body': comment['body'],
        'author': comment['author'], 'created_at': comment['created_at'], 'updated_at': comment['updated_at'],
        'state': 'sent', 'error': null}, where: 'local_id=?', whereArgs: [op['local_id']]);
    });
  }

  Future<void> blockComment(String id, String error) async {
    await db.update('account_comments', {'state': 'blocked', 'error': error}, where: "local_id=? AND state='pending'", whereArgs: [id]);
  }
  Future<void> retryComment(String id) async {
    await db.update('account_comments', {'state': 'pending', 'error': null}, where: "local_id=? AND state='blocked'", whereArgs: [id]);
  }
  Future<void> discardComment(String id) async {
    await db.delete('account_comments', where: "local_id=? AND state='blocked'", whereArgs: [id]);
  }

  Future<void> mergeComments(String localId, List<Map<String, dynamic>> snapshot) => db.transaction((tx) async {
    final owner = (await tx.query('account_tasks', where: 'local_id=?', whereArgs: [localId])).single;
    if (snapshot.any((c) => c['task_id'] != owner['server_id'])) throw StateError('Комментарии другой задачи');
    await tx.delete('account_comments', where: "task_local_id=? AND state='sent'", whereArgs: [localId]);
    for (final comment in snapshot) {
      final key = comment['uuid'] as String? ?? 'server-comment-${comment['id']}';
      final existing = await tx.query('account_comments', where: 'task_local_id=? AND (local_id=? OR server_id=?)',
        whereArgs: [localId, key, comment['id']]);
      final values = <String, Object?>{'server_id': comment['id'], 'task_local_id': localId, 'body': comment['body'],
        'author': comment['author'], 'created_at': comment['created_at'], 'updated_at': comment['updated_at'], 'state': 'sent', 'error': null};
      if (existing.isEmpty) {
        await tx.insert('account_comments', {...values, 'local_id': key});
      } else {
        await tx.update('account_comments', values, where: 'local_id=?', whereArgs: [existing.single['local_id']]);
      }
    }
    if (owner['remote_json'] != null) {
      final remote = Map<String, dynamic>.from(jsonDecode(owner['remote_json'] as String) as Map);
      remote['comments_count'] = snapshot.length;
      await tx.update('account_tasks', {'remote_json': jsonEncode(remote)}, where: 'local_id=?', whereArgs: [localId]);
    }
  });

  Future<List<Map<String, Object?>>> projects() async => [for(final p in await db.query('account_projects',orderBy:'name,id')) {...p,if(p['data_json'] is String)...Map<String,Object?>.from(jsonDecode(p['data_json'] as String) as Map)}];

  Future<void> edit(String id, Map<String, Object?> fields, {Map<String,Object?>? baseline}) async {
    const allowed = {'title', 'description', 'due_date', 'planned_date', 'priority', 'project_id', 'checklist', 'label_keys'};
    if (fields.keys.any((key) => !allowed.contains(key))) throw ArgumentError('Неизвестное поле');
    if (fields.containsKey('title') &&
        (fields['title'] is! String || (fields['title'] as String).trim().isEmpty || (fields['title'] as String).length > 240)) {
      throw ArgumentError('Название: от 1 до 240 символов');
    }
    if (fields['description'] != null &&
        (fields['description'] is! String || (fields['description'] as String).length > 20000)) {
      throw ArgumentError('Описание: не более 20000 символов');
    }
    if (fields.containsKey('priority') && !['normal', 'high'].contains(fields['priority'])) throw ArgumentError('Неизвестный приоритет');
    if (fields['project_id'] != null && (fields['project_id'] is! int || (fields['project_id'] as int) <= 0)) throw ArgumentError('Некорректный проект');
    for(final key in ['due_date','planned_date']) {
      if(fields[key]==null)continue;
      final value = fields[key];
      final date = value is String ? DateTime.tryParse(value) : null;
      if (date == null || date.year < 1 || date.year > 9999 || date.toIso8601String().substring(0, 10) != value) throw ArgumentError('Некорректная дата');
    }
    final labelKeys = fields.containsKey('label_keys') ? TaskLabels.keys(fields['label_keys']) : null;
    final checklist = fields.containsKey('checklist') ? Checklists.normalize(fields['checklist']) : null;
    await db.transaction((tx) async {
      final row = (await tx.query('account_tasks', where: 'local_id=?', whereArgs: [id])).single;
      final changed = <String, Object?>{};
      for (final field in fields.entries) {
        if (field.key == 'label_keys') {
          if (row['labels_json'] != jsonEncode(labelKeys)) changed['label_keys'] = labelKeys;
          continue;
        }
        if (field.key == 'checklist') {
          if (row['checklist_json'] != jsonEncode(checklist)) changed['checklist'] = checklist;
          continue;
        }
        final value = field.key == 'title' ? (field.value as String).trim() : field.value;
        if (row[field.key] != value) changed[field.key] = value;
      }
      if (changed.isEmpty) return;
      if(baseline!=null&&changed.keys.any((key)=>TaskDraft.rowValue(row,key)!=TaskDraft.rowValue(baseline,key)))throw const DraftConflict();
      if (utf8.encode(jsonEncode(changed)).length > 120 * 1024) {
        throw ArgumentError('Правка слишком большая для API. Сократи текст или сохрани описание и чек-лист отдельно.');
      }
      final values = <String, Object?>{...changed};
      if (values.containsKey('label_keys')) values['labels_json'] = jsonEncode(values.remove('label_keys'));
      if (values.containsKey('checklist')) values['checklist_json'] = jsonEncode(values.remove('checklist'));
      await tx.update('account_tasks', values, where: 'local_id=?', whereArgs: [id]);
      await tx.insert('account_queue', {'operation_uuid': operationUuid(), 'local_id': id,
        'kind': 'edit', 'fields': jsonEncode(changed)});
    });
  }

  Future<List<Map<String, Object?>>> tasks() => db.rawQuery('''
    SELECT t.*, (SELECT COUNT(*) FROM account_queue q WHERE q.local_id=t.local_id) AS pending,
      (SELECT MAX(blocked) FROM account_queue q WHERE q.local_id=t.local_id) AS blocked,
      (SELECT error FROM account_queue q WHERE q.local_id=t.local_id AND blocked=1 LIMIT 1) AS error,
      (SELECT COUNT(*) FROM account_comments c WHERE c.task_local_id=t.local_id AND c.state!='sent') AS pending_comments,
      (SELECT COUNT(*) FROM account_attachments a WHERE a.task_local_id=t.local_id AND a.state!='sent') AS pending_attachments
    FROM account_tasks t WHERE t.active=1 OR EXISTS
      (SELECT 1 FROM account_queue q WHERE q.local_id=t.local_id) OR EXISTS
      (SELECT 1 FROM account_comments c WHERE c.task_local_id=t.local_id AND c.state!='sent') OR EXISTS
      (SELECT 1 FROM account_attachments a WHERE a.task_local_id=t.local_id AND a.state!='sent')
    ORDER BY t.server_id IS NULL DESC, t.server_id DESC
  ''');
  Future<List<Map<String, Object?>>> queueOverview() => db.rawQuery("""
    SELECT 'task' AS source, q.local_id AS task_local_id, q.operation_uuid AS operation_id,
      q.kind, q.blocked, q.error, q.fields, q.status, t.server_id, t.title AS title,
      t.server_version, q.sequence AS ordering,
      EXISTS(SELECT 1 FROM account_queue b WHERE b.local_id=q.local_id AND b.blocked=1) AS dependent
    FROM account_queue q LEFT JOIN account_tasks t ON t.local_id=q.local_id
    UNION ALL
    SELECT 'comment', c.task_local_id, c.local_id, 'comment', c.state='blocked', c.error,
      NULL, NULL, t.server_id, t.title, t.server_version, 0, 0
    FROM account_comments c LEFT JOIN account_tasks t ON t.local_id=c.task_local_id WHERE c.state!='sent'
    UNION ALL
    SELECT 'attachment', a.task_local_id, a.local_id, 'attachment', a.state='blocked', a.error,
      NULL, NULL, t.server_id, t.title, t.server_version, 0, 0
    FROM account_attachments a LEFT JOIN account_tasks t ON t.local_id=a.task_local_id WHERE a.state!='sent'
    UNION ALL
    SELECT 'label', NULL, l.local_id, 'label', l.state='blocked', l.error,
      NULL, NULL, NULL, l.name, NULL, 0, 0 FROM account_labels l WHERE l.state!='sent'
    ORDER BY blocked DESC, ordering ASC
  """);

  Future<int> pendingCount() async => (await db.rawQuery("SELECT (SELECT COUNT(*) FROM account_queue) + (SELECT COUNT(*) FROM account_comments WHERE state!='sent') + (SELECT COUNT(*) FROM account_labels WHERE state!='sent') + (SELECT COUNT(*) FROM account_attachments WHERE state!='sent') AS n")).single['n'] as int;

  Future<String> add(String title, {int? projectId}) async {
    final text = title.trim();
    if (text.isEmpty || text.length > 240) throw ArgumentError('Название: от 1 до 240 символов');
    if(projectId!=null&&projectId<1)throw ArgumentError('Некорректный проект');
    return db.transaction((tx) async {
      final id = operationUuid();
      final order=(await tx.rawQuery("SELECT COALESCE(MAX(board_order),0)+1024 AS n FROM account_tasks WHERE board_column='todo'")).single['n'];
      await tx.insert('account_tasks', {'local_id': id, 'title': text, 'status': 'todo', 'project_id': projectId,'board_order':order});
      await tx.insert('account_queue', {'operation_uuid': id, 'local_id': id, 'kind': 'create', 'title': text});
      if(projectId!=null)await tx.insert('account_queue', {'operation_uuid':operationUuid(),'local_id':id,'kind':'edit','fields':jsonEncode({'project_id':projectId})});
      return id;
    });
  }

  Future<void> setStatus(String id, String status, {Map<String,Object?>? baseline}) async {
    if (!['todo', 'doing', 'done'].contains(status)) throw ArgumentError('Неизвестный статус');
    await db.transaction((tx) async {
      final row = (await tx.query('account_tasks', where: 'local_id=?', whereArgs: [id])).single;
      if (row['status'] == status) return;
      if(baseline!=null&&row['status']!=baseline['status'])throw const DraftConflict('Статус уже изменился. Показана актуальная версия, повтори действие при необходимости.');
      await tx.update('account_tasks', {'status': status,'board_column':status,'board_order':(await tx.rawQuery('SELECT COALESCE(MAX(board_order),0)+1024 AS n FROM account_tasks WHERE board_column=?',[status])).single['n']}, where: 'local_id=?', whereArgs: [id]);
      await tx.insert('account_queue', {'operation_uuid': operationUuid(), 'local_id': id, 'kind': 'status', 'status': status});
    });
  }

  /// Prepare once, persist BEFORE sending. Retry always uses these same bytes/UUID.
  Future<Map<String, Object?>?> prepare() => db.transaction((tx) async {
    final rows = await tx.rawQuery('''SELECT q.* FROM account_queue q
      WHERE q.blocked=0 AND NOT EXISTS
        (SELECT 1 FROM account_queue b WHERE b.local_id=q.local_id AND b.blocked=1)
      ORDER BY q.sequence LIMIT 1''');
    if (rows.isEmpty) return null;
    final row = rows.single;
    if (row['body'] != null) return row;
    final task = (await tx.query('account_tasks', where: 'local_id=?', whereArgs: [row['local_id']])).single;
    final body = <String, dynamic>{'operation_uuid': row['operation_uuid'], 'kind': row['kind']};
    if (row['kind'] == 'create') {
      body['title'] = row['title'];
    } else {
      if (task['server_id'] == null || task['server_version'] == null) throw StateError('Нет серверной версии');
      body.addAll({'task_id': task['server_id'], 'expected_version': task['server_version']});
      if (row['kind'] == 'edit') {
        final fields = Map<String, dynamic>.from(jsonDecode(row['fields'] as String) as Map);
        if (fields.containsKey('label_keys')) {
          try {
            fields['label_ids'] = TaskLabels.keys(fields.remove('label_keys')).map(TaskLabels.id).toList();
          } on ArgumentError {
            await tx.update('account_queue', {'blocked': 1, 'error': 'Метка ещё не отправлена. Проверь каталог меток.'}, where: 'sequence=?', whereArgs: [row['sequence']]);
            return {...row, 'blocked': 1};
          }
        }
        body['fields'] = fields;
      } else if(row['kind']=='column'){
        final fields=jsonDecode(row['fields'] as String) as Map;
        body['column']=fields['column'];
        if(fields.containsKey('before_local_id')){
          final anchor=fields['before_local_id'];
          if(anchor==null){body['before_id']=null;}else{
            final target=await tx.query('account_tasks',where:'local_id=?',whereArgs:[anchor]);
            if(target.isEmpty||target.single['server_id']==null){
              await tx.update('account_queue',{'blocked':1,'error':'Место вставки ещё не доступно на сервере.'},where:'sequence=?',whereArgs:[row['sequence']]);
              return {...row,'blocked':1};
            }
            body['before_id']=target.single['server_id'];
          }
        }
      } else {
        body['status'] = row['status'];
      }
    }
    final encoded = jsonEncode(body);
    await tx.update('account_queue', {'body': encoded}, where: 'sequence=?', whereArgs: [row['sequence']]);
    return {...row, 'body': encoded};
  });

  Future<void> acknowledge(Map<String, Object?> op, Map<String, dynamic> receipt) async {
    if (receipt['operation_uuid'] != op['operation_uuid'] || receipt['task'] is! Map) {
      throw StateError('Некорректное подтверждение операции');
    }
    final task = Map<String, dynamic>.from(receipt['task'] as Map);
    if (task['id'] is! int || task['version'] is! int) throw StateError('Нет версии задачи');
    await db.transaction((tx) async {
      final queue = await tx.query('account_queue', where: 'operation_uuid=?', whereArgs: [op['operation_uuid']]);
      if (queue.isEmpty) return;
      await tx.delete('account_queue', where: 'operation_uuid=?', whereArgs: [op['operation_uuid']]);
      final more = await tx.query('account_queue', where: 'local_id=?', whereArgs: [op['local_id']], limit: 1);
      final values = <String, Object?>{'server_id': task['id'], 'server_version': task['version'], 'remote_json': jsonEncode(task)};
      if (more.isEmpty) values.addAll({..._details(task), 'title': task['title'], 'status': task['status'], 'active': task['active'] == true ? 1 : 0});
      await tx.update('account_tasks', values, where: 'local_id=?', whereArgs: [op['local_id']]);
    });
  }

  Future<void> block(Map<String, Object?> op, String message) => db.transaction((tx) async {
    await tx.update('account_queue', {'blocked': 1, 'error': message},
        where: 'operation_uuid=?', whereArgs: [op['operation_uuid']]);
  });

  /// Commit the complete scan at once. Never overwrite pending local changes.
  Future<void> merge(List<Map<String, dynamic>> snapshot, {List<Map<String, dynamic>>? projects, List<Map<String, dynamic>>? labels, List<Map<String,Object?>>? columns}) => db.transaction((tx) async {
    if(columns!=null){
      final valid=TaskColumns.validate(columns);await tx.delete('account_columns');for(final column in valid){await tx.insert('account_columns',column);}
    }
    if (labels != null) {
      await tx.delete('account_labels', where: "state='sent'");
      for (final label in labels) {
        final pending = await tx.query('account_labels', where: 'name=?', whereArgs: [label['name']]);
        await _resolveLabel(tx, pending.isEmpty ? 'server-label-${label['id']}' : pending.single['local_id'] as String, label);
      }
    }
    if (projects != null) {
      await tx.delete('account_projects');
      for (final project in projects) {
        await tx.insert('account_projects', {'id': project['id'], 'name': project['name'],'data_json':jsonEncode({for(final key in ['id','name','version','description','cover_url','archived_at'])if(project.containsKey(key))key:project[key]})});
      }
    }
    final seen = <int>{};
    for (final task in snapshot) {
      final id = task['id'] as int;
      seen.add(id);
      final existing = await tx.query('account_tasks', where: 'server_id=? OR local_id=?', whereArgs: [id, task['uuid']]);
      final values = <String, Object?>{'remote_json': jsonEncode(task)};
      if (existing.isEmpty) {
        values.addAll({..._details(task), 'local_id': task['uuid'], 'server_id': id, 'server_version': task['version'],
          'title': task['title'], 'status': task['status'], 'active': task['active'] == true ? 1 : 0});
        await tx.insert('account_tasks', values);
      } else {
        final localId = existing.single['local_id'];
        final pending = await tx.query('account_queue', where: 'local_id=?', whereArgs: [localId], limit: 1);
        if (pending.isEmpty) values.addAll({..._details(task), 'server_version': task['version'], 'title': task['title'],
          'status': task['status'], 'active': task['active'] == true ? 1 : 0});
        await tx.update('account_tasks', values, where: 'local_id=?', whereArgs: [localId]);
      }
    }
    // Missing hard-deleted records become hidden only when they have no local changes.
    for (final row in await tx.query('account_tasks', where: 'server_id IS NOT NULL')) {
      if (seen.contains(row['server_id'])) continue;
      final pending = await tx.query('account_queue', where: 'local_id=?', whereArgs: [row['local_id']], limit: 1);
      if (pending.isEmpty) await tx.update('account_tasks', {'active': 0}, where: 'local_id=?', whereArgs: [row['local_id']]);
    }
  });

  Future<void> discardMissing(String localId) => db.transaction((tx) async {
    await tx.delete('account_attachments', where: "task_local_id=? AND state!='sent'", whereArgs: [localId]);
    await tx.delete('account_comments', where: "task_local_id=? AND state!='sent'", whereArgs: [localId]);
    await tx.delete('account_queue', where: 'local_id=?', whereArgs: [localId]);
    await tx.update('account_tasks', {'active': 0}, where: 'local_id=?', whereArgs: [localId]);
  });

  /// Rebase only queued intent, never the entire stale local snapshot.
  Future<void> keepLocal(String id, Map<String,dynamic> task) => db.transaction((tx) async {
    final row=(await tx.query('account_tasks',where:'local_id=?',whereArgs:[id])).single;
    final ops=await tx.query('account_queue',where:'local_id=?',whereArgs:[id],orderBy:'sequence');
    if(row['server_id']!=task['id'] || task['version'] is! int || task['active']!=true ||
        ops.isEmpty || ops.first['blocked']!=1 || ops.first['error']!='Задача изменилась на сайте. Нужно выбрать версию.' ||
        ops.any((op)=>!['edit','status','column'].contains(op['kind']))) {
      throw StateError('Повторное применение недоступно. Очередь сохранена.');
    }
    final values=<String,Object?>{..._details(task),'title':task['title'],'status':task['status'],
      'server_version':task['version'],'remote_json':jsonEncode(task),'active':1};
    for(final op in ops){
      if(op['kind']=='edit'){
        final fields=Map<String,Object?>.from(jsonDecode(op['fields'] as String) as Map);
        if(fields.containsKey('label_keys'))fields['labels_json']=jsonEncode(fields.remove('label_keys'));
        if(fields.containsKey('checklist'))fields['checklist_json']=jsonEncode(fields.remove('checklist'));
        values.addAll(fields);
      }else{
        final column=op['kind']=='status'?op['status']: (jsonDecode(op['fields'] as String) as Map)['column'];
        final columns=await tx.query('account_columns',where:'key=?',whereArgs:[column]);
        if(columns.isEmpty)throw StateError('Столбец недоступен. Очередь сохранена.');
        values.addAll({'board_column':column,'status':columns.single['kind'],'board_order':row['board_order']});
      }
      await tx.update('account_queue',{'operation_uuid':operationUuid(),'body':null,'blocked':0,'error':null},where:'sequence=?',whereArgs:[op['sequence']]);
    }
    await tx.update('account_tasks',values,where:'local_id=?',whereArgs:[id]);
  });

  /// Explicit user choice: discard THIS task's queued edits, take the fresh server record.
  Future<void> acceptServer(String localId, Map<String, dynamic> task) => db.transaction((tx) async {
    final row = (await tx.query('account_tasks', where: 'local_id=?', whereArgs: [localId])).single;
    if (row['server_id'] != task['id']) throw StateError('Другая задача');
    await tx.delete('account_queue', where: 'local_id=?', whereArgs: [localId]);
    await tx.update('account_tasks', {..._details(task), 'server_version': task['version'], 'title': task['title'],
      'status': task['status'], 'active': task['active'] == true ? 1 : 0, 'remote_json': jsonEncode(task)},
      where: 'local_id=?', whereArgs: [localId]);
  });
}
