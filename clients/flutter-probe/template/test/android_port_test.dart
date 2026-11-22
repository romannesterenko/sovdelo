import 'dart:convert';
import 'dart:io';
import 'package:flutter_test/flutter_test.dart';
import 'package:sqflite_common_ffi/sqflite_ffi.dart';
import 'package:sovdelo_probe/account_store.dart';
import 'package:sovdelo_probe/workspace_api.dart';
import 'package:sovdelo_probe/client_media.dart';
void main(){
 sqfliteFfiInit();
 test('file providers may omit size; actual stream remains bounded',()async{
  expect(await ClientMedia.readUpload(Stream<List<int>>.fromIterable([[1,2],[3]]),null),[1,2,3]);
  await expectLater(ClientMedia.readUpload(Stream<List<int>>.value([]),null),throwsA(isA<ApiFailure>()));
  await expectLater(ClientMedia.readUpload(Stream<List<int>>.value([1]),2),throwsA(isA<ApiFailure>()));
  await expectLater(ClientMedia.readUpload(Stream<List<int>>.value(List<int>.filled(10*1024*1024+1,0)),null),throwsA(isA<ApiFailure>()));
 });

 test('media never sends device tokens to another origin or a web endpoint',(){
  expect(ClientMedia.uri('/api/v1/tasks/2/attachments/3/preview').host,WorkspaceApi.origin.host);
  for(final path in ['https://example.com/api/v1/file','//example.com/api/v1/file','/projects/1/files/2','/api/v1/../../login']){expect(()=>ClientMedia.uri(path),throwsA(isA<ApiFailure>()));}
 });
 test('planned date and project description persist offline without caching credentials',()async{
  final dir=await Directory.systemTemp.createTemp('android-parity-');var store=await AccountStore.open(databaseFactoryFfi,'${dir.path}/account.db');
  try{
   await store.merge([{'id':1,'uuid':'one','version':2,'title':'Задача','status':'todo','column':'todo','planned_date':'2026-12-01','active':true}],projects:[{'id':2,'name':'Проект','description':'Описание','version':3,'secret':'MUST-NOT-CACHE','credentials':[{'secret':'MUST-NOT-CACHE'}],'cover_url':'/api/v1/projects/2/files/1/preview'}]);
   await store.edit('one',{'planned_date':'2026-12-02'});final op=(await store.prepare())!;
   expect((jsonDecode(op['body'] as String) as Map)['fields']['planned_date'],'2026-12-02');
   await store.db.close();store=await AccountStore.open(databaseFactoryFfi,'${dir.path}/account.db');
   expect((await store.task('one'))['planned_date'],'2026-12-02');expect((await store.projects()).single['description'],'Описание');expect((await store.prepare())!['body'],op['body']);expect((await store.db.query('account_projects')).single['data_json'].toString(),isNot(contains('MUST-NOT-CACHE')));
  }finally{await store.db.close();await dir.delete(recursive:true);}
 });
 test('project API adapter uses exact version and does not trim secret bytes',()async{
  final calls=<String>[];final api=WorkspaceApi(transport:(method,path,token,body)async{calls.add('$method $path');expect(token,'session');expect(body?['secret'],'  exact-secret  ');expect(body?['expected_version'],4);return {'data':{'saved':true}};});
  await api.request('session','projects/2/credentials',method:'POST',body:{'expected_version':4,'secret':'  exact-secret  '});expect(calls,['POST projects/2/credentials']);
 });
}
