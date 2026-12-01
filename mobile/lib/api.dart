import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:http/http.dart' as http;

import 'session.dart';

/// An answer from the farm server: {success, message, data, meta, errors}.
class ApiResult {
  ApiResult(this.status, this.body);
  final int status;
  final Map<String, dynamic> body;

  bool get ok => status >= 200 && status < 300;
  dynamic get data => body['data'];
  Map<String, dynamic> get meta => (body['meta'] as Map?)?.cast<String, dynamic>() ?? {};
  String get message => (body['message'] ?? '').toString();

  /// First validation error for a field, or the general message.
  String error([String? field]) {
    final errors = body['errors'];
    if (errors is Map) {
      if (field != null && errors[field] is List && (errors[field] as List).isNotEmpty) return (errors[field] as List).first.toString();
      for (final v in errors.values) {
        if (v is List && v.isNotEmpty) return v.first.toString();
      }
    }
    return message.isNotEmpty ? message : 'Something went wrong (code $status).';
  }
}

class OfflineException implements Exception {
  @override
  String toString() => 'No network';
}

/// Talks to the Poultrilic web app's API (/api/v1).
class Api {
  Api._();
  static final Api instance = Api._();

  Uri _uri(String path, [Map<String, String>? query]) {
    final base = Session.instance.server.replaceAll(RegExp(r'/+$'), '');
    return Uri.parse('$base/api/v1/${path.replaceAll(RegExp(r'^/+'), '')}').replace(queryParameters: query);
  }

  Map<String, String> get _headers => {
        'Accept': 'application/json',
        if (Session.instance.token != null) 'Authorization': 'Bearer ${Session.instance.token}',
      };

  Future<ApiResult> _run(Future<http.Response> Function() call) async {
    try {
      final r = await call().timeout(const Duration(seconds: 25));
      Map<String, dynamic> body;
      try {
        final decoded = jsonDecode(utf8.decode(r.bodyBytes));
        body = decoded is Map<String, dynamic> ? decoded : {'data': decoded};
      } catch (_) {
        body = {'message': 'The server sent an unexpected answer (code ${r.statusCode}). Check the farm web address.'};
      }
      if (r.statusCode == 401) {
        await Session.instance.signOut();
      }
      return ApiResult(r.statusCode, body);
    } on SocketException {
      throw OfflineException();
    } on TimeoutException {
      throw OfflineException();
    } on http.ClientException {
      throw OfflineException();
    }
  }

  Future<ApiResult> get(String path, [Map<String, String>? query]) => _run(() => http.get(_uri(path, query), headers: _headers));

  Future<ApiResult> post(String path, Map<String, dynamic> body) =>
      _run(() => http.post(_uri(path), headers: {..._headers, 'Content-Type': 'application/json'}, body: jsonEncode(body)));

  /// Form post with files (photos, voice notes). Lists become field[0], field[0][name] …
  Future<ApiResult> multipart(String path, Map<String, dynamic> fields, Map<String, List<String>> files) {
    return _run(() async {
      final req = http.MultipartRequest('POST', _uri(path))..headers.addAll(_headers);
      void add(String key, dynamic v) {
        if (v == null) return;
        if (v is Map) {
          v.forEach((k, x) => add('$key[$k]', x));
        } else if (v is List) {
          for (var i = 0; i < v.length; i++) {
            add('$key[$i]', v[i]);
          }
        } else if (v is bool) {
          req.fields[key] = v ? '1' : '0';
        } else {
          req.fields[key] = v.toString();
        }
      }

      fields.forEach(add);
      for (final e in files.entries) {
        for (var i = 0; i < e.value.length; i++) {
          final f = File(e.value[i]);
          if (await f.exists()) {
            req.files.add(await http.MultipartFile.fromPath(e.value.length > 1 || e.key == 'photos' ? '${e.key}[$i]' : e.key, f.path));
          }
        }
      }
      return http.Response.fromStream(await req.send());
    });
  }
}
