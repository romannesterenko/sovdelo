import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';
import 'package:crypto/crypto.dart';
import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:path_provider/path_provider.dart';
import 'workspace_api.dart';

class ClientMedia {
 static Uri uri(String path){final value=WorkspaceApi.origin.resolve(path);if(value.origin!=WorkspaceApi.origin.origin||!value.path.startsWith('/api/v1/')||value.hasFragment||value.userInfo.isNotEmpty)throw const ApiFailure(0,'Недопустимый адрес файла');return value;}
 static Future<Uint8List> bytes(String token,String path) async {
  final client=HttpClient()..connectionTimeout=const Duration(seconds:15);
  try{return await (()async{final request=await client.getUrl(uri(path));request.followRedirects=false;request.headers.set('Authorization','Bearer $token');final response=await request.close();if(response.statusCode!=200)throw ApiFailure(response.statusCode,'Не удалось получить файл (${response.statusCode})');final chunks=BytesBuilder();await for(final part in response){if(chunks.length+part.length>10*1024*1024)throw const ApiFailure(0,'Файл больше 10 МБ');chunks.add(part);}return chunks.takeBytes();})().timeout(const Duration(seconds:40));}
  on SocketException{throw const ApiFailure(0,'Нет соединения с сервером');}on TimeoutException{throw const ApiFailure(0,'Сервер не ответил вовремя');}finally{client.close(force:true);}
 }
 static Future<Uint8List> image(String token,String path) async {
  uri(path);final dir=Directory('${(await getApplicationSupportDirectory()).path}/private-covers');await dir.create(recursive:true);
  final file=File('${dir.path}/${sha256.convert(utf8.encode('$token\n$path'))}.image');
  if(await file.exists())return file.readAsBytes();
  final value=await bytes(token,path);final temp=File('${file.path}.${DateTime.now().microsecondsSinceEpoch}.part');try{await temp.writeAsBytes(value,flush:true);await temp.rename(file.path);}finally{if(await temp.exists())await temp.delete();}
  // Bounded, private account/token-separated cache. No secrets or public links.
  final entries=await dir.list().where((e)=>e is File&&e.path.endsWith('.image')).cast<File>().toList();
  entries.sort((a,b)=>a.lastModifiedSync().compareTo(b.lastModifiedSync()));int total=0;for(final entry in entries){total+=await entry.length();}int count=entries.length;for(final old in entries){if(count<=40&&total<=32*1024*1024)break;if(old.path!=file.path){total-=await old.length();await old.delete();count--;}}
  return value;
 }
 static Future<void> save(String token,String path,String name) async {
  final data=await bytes(token,path);await FilePicker.saveFile(fileName:name,bytes:data);
 }
 static Future<Uint8List> readUpload(Stream<List<int>> stream,int? length) async {
  if(length!=null&&(length>10*1024*1024||length<1))throw const ApiFailure(422,'Размер файла: от 1 байта до 10 МБ');
  final buffer=BytesBuilder();
  await for(final chunk in stream.timeout(const Duration(seconds:30))){
   if(buffer.length+chunk.length>10*1024*1024)throw const ApiFailure(422,'Файл больше 10 МБ');
   buffer.add(chunk);
  }
  final data=buffer.takeBytes();
  if(data.isEmpty)throw const ApiFailure(422,'Файл пуст');
  if(length!=null&&data.length!=length)throw const ApiFailure(422,'Файл изменился во время чтения. Выбери его заново.');
  return data;
 }
 static Future<void> upload(String token,String path,int version,String filename,Stream<List<int>> stream,int? length) async {
  final data=await readUpload(stream,length);
  final boundary='sovdelo-${DateTime.now().microsecondsSinceEpoch}';final ext=filename.split('.').last.toLowerCase();
  if(!RegExp(r'^[a-z0-9]{1,8}$').hasMatch(ext))throw const ApiFailure(422,'Неподдерживаемое расширение');
  final name=filename.replaceAll('"','_').replaceAll('\r','_').replaceAll('\n','_').replaceAll('\\','_');final encodedName=Uri.encodeComponent(name);
  final head=utf8.encode('--$boundary\r\nContent-Disposition: form-data; name="expected_version"\r\n\r\n$version\r\n--$boundary\r\nContent-Disposition: form-data; name="file"; filename="$name"; filename*=UTF-8\'\'$encodedName\r\nContent-Type: application/octet-stream\r\n\r\n');
  final tail=utf8.encode('\r\n--$boundary--\r\n');final client=HttpClient()..connectionTimeout=const Duration(seconds:20);
  try{await (()async{final request=await client.postUrl(uri(path));request.followRedirects=false;request.headers.set('Authorization','Bearer $token');request.headers.set('Accept','application/json');request.headers.contentType=ContentType('multipart','form-data',parameters:{'boundary':boundary});request.contentLength=head.length+data.length+tail.length;request.add(head);request.add(data);request.add(tail);final response=await request.close();await response.drain<void>();if(response.statusCode<200||response.statusCode>=300)throw ApiFailure(response.statusCode,'Файл не принят (${response.statusCode}). Обнови проект перед повтором.');})().timeout(const Duration(seconds:120));}finally{client.close(force:true);}
 }
}
class PrivateImage extends StatefulWidget {
 final String token,path;final double height;const PrivateImage({super.key,required this.token,required this.path,this.height=150});
 @override State<PrivateImage> createState()=>_PrivateImageState();
}
class _PrivateImageState extends State<PrivateImage>{
 late Future<Uint8List> image=ClientMedia.image(widget.token,widget.path);
 @override void didUpdateWidget(PrivateImage old){super.didUpdateWidget(old);if(old.path!=widget.path||old.token!=widget.token)image=ClientMedia.image(widget.token,widget.path);}
 @override Widget build(BuildContext context)=>FutureBuilder<Uint8List>(future:image,builder:(context,snapshot){
  if(snapshot.connectionState!=ConnectionState.done||!snapshot.hasData)return SizedBox(height:widget.height,child:const Center(child:Icon(Icons.image_outlined)));
  return Image.memory(snapshot.data!,height:widget.height,width:double.infinity,fit:BoxFit.cover,cacheWidth:720,errorBuilder:(_,error,stack)=>SizedBox(height:widget.height,child:const Icon(Icons.broken_image_outlined)));
 });
}
