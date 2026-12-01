import 'dart:convert';
import 'dart:math';

import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'api.dart';

/// Records made without network wait here and are sent, oldest first, when the phone is back online.
/// Each item carries a client_id so the farm keeps it only once even if it arrives twice.
class OutboxItem {
  OutboxItem({required this.id, required this.kind, required this.path, required this.fields, this.files = const {}, required this.label, required this.savedAt, this.error});

  final String id;
  final String kind; // daily | diary | water
  final String path;
  final Map<String, dynamic> fields;
  final Map<String, List<String>> files;
  final String label;
  final DateTime savedAt;
  String? error;

  Map<String, dynamic> toJson() => {'id': id, 'kind': kind, 'path': path, 'fields': fields, 'files': files, 'label': label, 'savedAt': savedAt.toIso8601String(), 'error': error};

  static OutboxItem fromJson(Map<String, dynamic> j) => OutboxItem(
        id: j['id'],
        kind: j['kind'],
        path: j['path'],
        fields: (j['fields'] as Map).cast<String, dynamic>(),
        files: ((j['files'] as Map?) ?? {}).map((k, v) => MapEntry(k.toString(), (v as List).map((e) => e.toString()).toList())),
        label: j['label'] ?? '',
        savedAt: DateTime.parse(j['savedAt']),
        error: j['error'],
      );
}

class Outbox extends ChangeNotifier {
  Outbox._();
  static final Outbox instance = Outbox._();

  final List<OutboxItem> items = [];
  bool _sending = false;

  static String newId() {
    final r = Random.secure();
    return DateTime.now().millisecondsSinceEpoch.toRadixString(36) + List.generate(8, (_) => r.nextInt(36).toRadixString(36)).join();
  }

  Future<void> load() async {
    final p = await SharedPreferences.getInstance();
    items
      ..clear()
      ..addAll((p.getStringList('outbox') ?? []).map((s) => OutboxItem.fromJson(jsonDecode(s))));
    notifyListeners();
  }

  Future<void> _save() async {
    final p = await SharedPreferences.getInstance();
    await p.setStringList('outbox', items.map((i) => jsonEncode(i.toJson())).toList());
    notifyListeners();
  }

  /// Try to send now; if there is no network, keep it for later. Returns the server's answer, or null when queued.
  Future<ApiResult?> submit(OutboxItem item) async {
    try {
      final r = await _send(item);
      return r;
    } on OfflineException {
      item.fields['recorded_offline'] = true;
      items.add(item);
      await _save();
      return null;
    }
  }

  Future<ApiResult> _send(OutboxItem item) {
    if (item.files.values.any((f) => f.isNotEmpty)) {
      return Api.instance.multipart(item.path, item.fields, item.files);
    }
    return Api.instance.post(item.path, item.fields);
  }

  /// Send everything waiting. Items the farm refuses (e.g. a mistake in the figures) stay, with the reason, for the user to fix or delete.
  Future<int> flush() async {
    if (_sending || items.isEmpty) return 0;
    _sending = true;
    var sent = 0;
    try {
      for (final item in List<OutboxItem>.from(items)) {
        try {
          final r = await _send(item);
          if (r.ok) {
            items.remove(item);
            sent++;
          } else if (r.status == 401) {
            break;
          } else {
            item.error = r.error();
          }
          await _save();
        } on OfflineException {
          break;
        }
      }
    } finally {
      _sending = false;
    }
    return sent;
  }

  Future<void> remove(OutboxItem item) async {
    items.remove(item);
    await _save();
  }
}
