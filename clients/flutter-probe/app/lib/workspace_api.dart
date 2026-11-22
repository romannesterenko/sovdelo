import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'task_columns.dart';

typedef ApiTransport = Future<Map<String, dynamic>> Function(
    String method, String path, String? token, Map<String, dynamic>? body);

class ApiFailure implements Exception {
  final int status;
  final String message;
  final int? retryAfter;
  const ApiFailure(this.status, this.message,{this.retryAfter});
  @override
  String toString() => message;
}

class WorkspaceApi {
  final ApiTransport _transport;
  WorkspaceApi({ApiTransport? transport}) : _transport = transport ?? _http;
  static final origin = Uri.parse('https://xn--b1aedylep.xn--p1ai/api/v1/');

  static Future<Map<String, dynamic>> _http(String method, String path,
      String? token, Map<String, dynamic>? body) async {
    final client = HttpClient()..connectionTimeout = const Duration(seconds: 20);
    try {
      return await (() async {
        final request = await client.openUrl(method, origin.resolve(path));
        request.followRedirects = false;
        request.headers.set(HttpHeaders.acceptHeader, 'application/json');
        if (token != null) request.headers.set(HttpHeaders.authorizationHeader, 'Bearer $token');
        if(method=='POST'&&path=='projects'&&body?['request_key'] is String)request.headers.set('Idempotency-Key',body!['request_key'] as String);
        if (body != null) {
          request.headers.contentType = ContentType.json;
          request.write(jsonEncode(body));
        }
        final response = await request.close();
        if (response.statusCode >= 300 && response.statusCode < 400) {
          throw const ApiFailure(0, 'Сервер перенаправил запрос. Проверь адрес и HTTPS на сайте.');
        }
        final bytes = <int>[];
        await for (final chunk in response) {
          if (bytes.length + chunk.length > 8 * 1024 * 1024) {
            throw const ApiFailure(0, 'Ответ сервера слишком большой.');
          }
          bytes.addAll(chunk);
        }
        Map<String, dynamic>? document;
        try {
          final decoded = jsonDecode(utf8.decode(bytes));
          if (decoded is Map<String, dynamic>) document = decoded;
        } catch (_) {
          // Never display raw bodies: proxy responses can contain private data.
        }
        final status = response.statusCode;
        if (status == 401) throw const ApiFailure(401, 'Сессия истекла или токен отозван. Войди снова.');
        if (status == 429) throw ApiFailure(429, 'Слишком много запросов. Подожди и повтори.',retryAfter:int.tryParse(response.headers.value('retry-after')??''));
        if (status == 422 && path == 'auth/token') {
          throw const ApiFailure(422, 'Не удалось войти. Проверь email и пароль; также проверь лимит устройств в профиле сайта.');
        }
        if (status < 200 || status >= 300) {
          throw ApiFailure(status, 'Сервер вернул ошибку $status. Повтори позже.');
        }
        if (document == null || !document.containsKey('data')) {
          throw const ApiFailure(0, 'Неожиданный формат ответа API.');
        }
        return document;
      })().timeout(const Duration(seconds: 25));
    } on ApiFailure {
      rethrow;
    } on TimeoutException {
      throw const ApiFailure(0, 'Сервер не ответил вовремя. Проверь соединение.');
    } on HandshakeException {
      throw const ApiFailure(0, 'Не удалось проверить HTTPS-соединение с сервером.');
    } on SocketException {
      throw const ApiFailure(0, 'Нет соединения с сервером. Проверь сеть и повтори.');
    } on HttpException {
      throw const ApiFailure(0, 'Соединение прервалось. Повтори запрос.');
    } finally {
      client.close(force: true);
    }
  }

  Future<dynamic> request(String token,String path,{String method='GET',Map<String,dynamic>? body}) async => (await _transport(method,path,token,body))['data'];

  Future<String> login(String email, String password) async {
    final response = await _transport('POST', 'auth/token', null, {
      'email': email.trim(), 'password': password,
      'device_name': 'СовДело · ${Platform.isAndroid ? 'Android' : 'Desktop'}',
      'access': 'write',
    });
    final data = response['data'];
    if (data is! Map || data['token'] is! String || (data['token'] as String).isEmpty) {
      throw const ApiFailure(0, 'Сервер не выдал токен устройства.');
    }
    return data['token'] as String;
  }

  Future<Map<String, dynamic>> me(String token) async {
    final data = (await _transport('GET', 'me', token, null))['data'];
    if (data is! Map || data['id'] is! int || data['email'] is! String) {
      throw const ApiFailure(0, 'Некорректный профиль аккаунта.');
    }
    return Map<String, dynamic>.from(data);
  }

  Future<Map<String, dynamic>> page(String token, String resource, int number) async {
    if (!['tasks', 'projects'].contains(resource) || number < 1) {
      throw ArgumentError('Некорректная страница');
    }
    final response = await _transport('GET', '$resource?state=active&per_page=50&page=$number', token, null);
    if (response['data'] is! List || response['meta'] is! Map) {
      throw const ApiFailure(0, 'Некорректный список API.');
    }
    return response;
  }

  Future<List<Map<String,Object?>>> columns(String token) async {
    final response=await _transport('GET','columns',token,null);
    try{return TaskColumns.validate(response['data']);}on FormatException{throw const ApiFailure(0,'Не удалось прочитать столбцы доски. Локальная копия сохранена.');}
  }

  Future<Map<String,dynamic>> pageState(String token,String resource,String state,int page) async {
    if(!['projects','tasks'].contains(resource)||!['active','archived','trashed'].contains(state)||page<1)throw ArgumentError('Недопустимый список');
    return _transport('GET','$resource?state=$state&per_page=50&page=$page',token,null);
  }

  Future<Map<String, dynamic>> scan(String token, int after, int? through) async {
    final query = 'sync/tasks?after_id=$after${through == null ? '' : '&through_id=$through'}';
    final response = await _transport('GET', query, token, null);
    if (response['data'] is! List || response['meta'] is! Map) {
      throw const ApiFailure(0, 'Некорректный ответ синхронизации.');
    }
    return response;
  }

  Future<Map<String, dynamic>> operation(String token, Map<String, dynamic> body) async {
    final data = (await _transport('POST', 'sync/operations', token, body))['data'];
    if (data is! Map) throw const ApiFailure(0, 'Нет подтверждения операции.');
    return Map<String, dynamic>.from(data);
  }

  Future<Map<String, dynamic>> task(String token, int id) async {
    final data = (await _transport('GET', 'tasks/$id', token, null))['data'];
    if (data is! Map) throw const ApiFailure(0, 'Некорректная задача.');
    return Map<String, dynamic>.from(data);
  }

  Future<Map<String, dynamic>> comments(String token, int taskId, int after, int? through) async {
    final result = await _transport('GET', 'tasks/$taskId/comments?after_id=$after${through == null ? '' : '&through_id=$through'}', token, null);
    if (result['data'] is! List || result['meta'] is! Map) throw const ApiFailure(0, 'Некорректная история комментариев.');
    return result;
  }

  Future<Map<String, dynamic>> labels(String token, int after, int? through) async {
    final result = await _transport('GET', 'labels?after_id=$after${through == null ? '' : '&through_id=$through'}', token, null);
    if (result['data'] is! List || result['meta'] is! Map) throw const ApiFailure(0, 'Некорректный каталог меток.');
    return result;
  }

  Future<List<Map<String,dynamic>>> attachments(String token,int taskId) async {
    final data=(await _transport('GET','tasks/$taskId/attachments',token,null))['data'];
    if(data is! List) throw const ApiFailure(0,'Некорректный список файлов.');
    return data.map((file)=>Map<String,dynamic>.from(file as Map)).toList();
  }

  Future<void> revoke(String token) async {
    await _transport('DELETE', 'auth/token', token, null);
  }
}

abstract class TokenVault {
  Future<String?> read();
  Future<void> write(String token);
  Future<void> delete();
}

class AccountSession {
  final WorkspaceApi api;
  final TokenVault vault;
  AccountSession(this.api, this.vault);

  Future<String> login(String email, String password) async {
    final token = await api.login(email, password);
    try {
      await api.me(token);
      await vault.write(token);
      if (await vault.read() != token) throw StateError('Token verification failed');
      return token;
    } catch (_) {
      try { await api.revoke(token); } catch (_) { /* Can be revoked in the site's device list. */ }
      try { await vault.delete(); } catch (_) { /* No plaintext fallback. */ }
      rethrow;
    }
  }

  /// Local logout completes even when the server cannot be reached.
  Future<bool> logout(String token) async {
    var revoked = false;
    try {
      await api.revoke(token);
      revoked = true;
    } on ApiFailure catch (e) {
      revoked = e.status == 401;
    } catch (_) {
      // Inform the user that remote revocation was not confirmed.
    }
    await vault.delete();
    return revoked;
  }
}
