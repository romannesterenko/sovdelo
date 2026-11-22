import 'dart:convert';

/// Stable server keys, display names, and semantic kinds are separate concepts.
class TaskColumns {
  static const defaults=<Map<String,Object?>>[
    {'key':'todo','name':'К выполнению','kind':'todo','sort_order':0},
    {'key':'doing','name':'В работе','kind':'doing','sort_order':1024},
    {'key':'done','name':'Готово','kind':'done','sort_order':2048},
  ];
  static List<Map<String,Object?>> validate(Object? value) {
    if(value is! List||value.isEmpty||value.length>100)throw const FormatException('Некорректный каталог столбцов');
    final keys=<String>{},rows=<Map<String,Object?>>[];
    for(final item in value){
      if(item is! Map)throw const FormatException('Некорректный столбец');
      final key=item['key'],name=item['name'],kind=item['kind'],order=item['sort_order'];
      if(key is! String||key.isEmpty||key.length>40||name is! String||name.trim().isEmpty||name.length>80||
        !['todo','doing','done'].contains(kind)||order is! int||!keys.add(key))throw const FormatException('Некорректный столбец');
      rows.add({'key':key,'name':name,'kind':kind,'sort_order':order});
    }
    if(!keys.containsAll(['todo','doing','done']))throw const FormatException('Нет основных столбцов');
    rows.sort((a,b){final order=(a['sort_order'] as int).compareTo(b['sort_order'] as int);return order!=0?order:(a['key'] as String).compareTo(b['key'] as String);});
    return rows;
  }
  static String key(Map<String,Object?> task)=>task['board_column'] as String? ?? task['status'] as String? ?? 'todo';
  static Map<String,Object?> remote(Map<String,dynamic> task)=>{
    'board_column':task['column'] as String? ?? task['status'] as String? ?? 'todo',
    'board_order':task['sort_order'] is int?task['sort_order']:0,
  };
  static String name(List<Map<String,Object?>> columns,String key){
    final found=columns.where((c)=>c['key']==key);
    if(found.isNotEmpty)return found.first['name'] as String;
    final base=defaults.where((c)=>c['key']==key);return base.isEmpty?'Недоступный столбец':base.first['name'] as String;
  }
  static List<Map<String,Object?>> display(List<Map<String,Object?>> catalog,List<Map<String,Object?>> tasks){
    final columns=[for(final c in catalog.isEmpty?defaults:catalog) Map<String,Object?>.from(c)];
    for(final task in tasks){final id=key(task);if(!columns.any((c)=>c['key']==id))columns.add({'key':id,'name':'Недоступный столбец','kind':task['status']??'todo','unavailable':true,'sort_order':0});}
    return columns;
  }
  static List<Map<String,Object?>> items(List<Map<String,Object?>> tasks,String column){
    final result=tasks.where((t)=>key(t)==column).toList();
    result.sort((a,b){final order=((a['board_order'] as num?)??0).compareTo((b['board_order'] as num?)??0);return order!=0?order:(a['local_id'] as String).compareTo(b['local_id'] as String);});
    return result;
  }
  static String? remoteKey(Object? value){
    try{final row=value is String?jsonDecode(value):value;if(row is Map)return (row['column']??row['status']) as String?;}catch(_){}
    return null;
  }
}
