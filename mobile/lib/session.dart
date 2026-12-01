import 'dart:convert';

import 'package:shared_preferences/shared_preferences.dart';

/// What the phone remembers between launches: the farm address, the sign-in token, the user and the language.
class Session {
  Session._();
  static final Session instance = Session._();

  String server = '';
  String? token;
  Map<String, dynamic>? user;
  String lang = 'en';
  bool biometric = false;

  bool get signedIn => token != null && token!.isNotEmpty;

  List<String> get permissions => ((user?['permissions'] as List?) ?? const []).map((e) => e.toString()).toList();

  bool can(String permission) => permissions.contains('*') || permissions.contains(permission);

  Future<void> load() async {
    final p = await SharedPreferences.getInstance();
    server = p.getString('server') ?? '';
    token = p.getString('token');
    lang = p.getString('lang') ?? 'en';
    biometric = p.getBool('biometric') ?? false;
    final u = p.getString('user');
    user = u == null ? null : jsonDecode(u) as Map<String, dynamic>;
  }

  Future<void> save() async {
    final p = await SharedPreferences.getInstance();
    await p.setString('server', server);
    await p.setString('lang', lang);
    await p.setBool('biometric', biometric);
    if (token == null) {
      await p.remove('token');
      await p.remove('user');
    } else {
      await p.setString('token', token!);
      await p.setString('user', jsonEncode(user));
    }
  }

  Future<void> signOut() async {
    token = null;
    user = null;
    await save();
  }
}
