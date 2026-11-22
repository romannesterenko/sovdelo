import 'dart:convert';
import 'package:flutter/material.dart';
import 'workspace_api.dart';
class ColumnSettingsPage extends StatefulWidget {
 final WorkspaceApi api;final String token;const ColumnSettingsPage({super.key,required this.api,required this.token});
 @override State<ColumnSettingsPage> createState()=>_ColumnSettingsPageState();
}
class _ColumnSettingsPageState extends State<ColumnSettingsPage>{
 List<Map<String,dynamic>> rows=[];String baseline='[]',note='';bool busy=false;
 bool get dirty=>jsonEncode(rows)!=baseline;
 @override void initState(){super.initState();load();}
 Future<void> load()async{setState(()=>busy=true);try{final data=await widget.api.columns(widget.token);if(mounted)setState((){rows=[for(final c in data){'key':c['key'],'name':c['name'],'kind':c['kind']}];baseline=jsonEncode(rows);});}catch(e){if(mounted)setState(()=>note=e is ApiFailure?e.message:'Требуется соединение');}finally{if(mounted)setState(()=>busy=false);}}
 Future<void> save()async{setState(()=>busy=true);try{await widget.api.request(widget.token,'columns',method:'PUT',body:{'columns':rows});if(mounted){baseline=jsonEncode(rows);Navigator.pop(context);}}catch(e){if(mounted)setState(()=>note=e is ApiFailure?e.message:'Не удалось сохранить столбцы');}finally{if(mounted)setState(()=>busy=false);}}
 Future<void> close()async{if(busy)return;if(dirty){final yes=await showDialog<bool>(context:context,builder:(c)=>AlertDialog(title:const Text('Закрыть без сохранения?'),actions:[TextButton(onPressed:()=>Navigator.pop(c,false),child:const Text('Остаться')),FilledButton(onPressed:()=>Navigator.pop(c,true),child:const Text('Закрыть'))]));if(yes!=true)return;}if(mounted)Navigator.pop(context);}
 @override Widget build(BuildContext context)=>PopScope(canPop:!busy&&!dirty,onPopInvokedWithResult:(didPop,result){if(!didPop)close();},child:Scaffold(appBar:AppBar(title:const Text('Столбцы доски'),actions:[TextButton(onPressed:busy||rows.isEmpty?null:save,child:const Text('Сохранить'))]),body:ListView(padding:const EdgeInsets.all(16),children:[
  if(busy)const LinearProgressIndicator(),if(note.isNotEmpty)Text(note),const Text('Настройки общие с сайтом. Удалить можно только пустой дополнительный столбец.'),
  for(var i=0;i<rows.length;i++)Card(key:ObjectKey(rows[i]),child:Padding(padding:const EdgeInsets.all(12),child:Column(children:[
   TextFormField(initialValue:rows[i]['name'] as String,enabled:!busy,maxLength:80,decoration:const InputDecoration(labelText:'Название'),onChanged:(value)=>setState(()=>rows[i]['name']=value)),
   DropdownButton<String>(value:rows[i]['kind'] as String,isExpanded:true,items:const [DropdownMenuItem(value:'todo',child:Text('К выполнению')),DropdownMenuItem(value:'doing',child:Text('В работе')),DropdownMenuItem(value:'done',child:Text('Завершено'))],onChanged:busy||rows[i]['key']!=null?null:(v)=>setState(()=>rows[i]['kind']=v)),
   Row(children:[IconButton(tooltip:'Левее',onPressed:busy||i==0?null:()=>setState((){final row=rows.removeAt(i);rows.insert(i-1,row);}),icon:const Icon(Icons.arrow_upward)),IconButton(tooltip:'Правее',onPressed:busy||i==rows.length-1?null:()=>setState((){final row=rows.removeAt(i);rows.insert(i+1,row);}),icon:const Icon(Icons.arrow_downward)),const Spacer(),if(!['todo','doing','done'].contains(rows[i]['key']))IconButton(tooltip:'Убрать столбец',onPressed:busy?null:()=>setState(()=>rows.removeAt(i)),icon:const Icon(Icons.delete_outline))]),
  ]))),
  OutlinedButton.icon(onPressed:busy||rows.length>=20?null:()=>setState(()=>rows.add({'key':null,'name':'Новый столбец','kind':'todo'})),icon:const Icon(Icons.add),label:const Text('Добавить столбец')),
 ])));
}
