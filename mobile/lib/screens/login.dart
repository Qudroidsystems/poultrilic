import 'package:flutter/material.dart';
import 'package:local_auth/local_auth.dart';

import '../api.dart';
import '../main.dart';
import '../outbox.dart';
import '../session.dart';
import '../strings.dart';

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key});

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _server = TextEditingController(text: Session.instance.server);
  final _login = TextEditingController();
  final _password = TextEditingController();
  bool _busy = false;
  String? _error;

  Future<void> _submit() async {
    setState(() {
      _busy = true;
      _error = null;
    });
    var server = _server.text.trim();
    if (server.isNotEmpty && !server.startsWith('http')) server = 'https://$server';
    Session.instance.server = server;
    try {
      final r = await Api.instance.post('auth/login', {'login': _login.text.trim(), 'password': _password.text, 'device_name': 'Poultrilic phone app'});
      if (!r.ok) {
        setState(() => _error = r.error('login'));
      } else {
        Session.instance.token = r.data['token'];
        Session.instance.user = (r.data['user'] as Map).cast<String, dynamic>();
        await Session.instance.save();
        await S.load();
        await Outbox.instance.flush();
        if (mounted) PoultrilicApp.restart(context);
      }
    } on OfflineException {
      setState(() => _error = 'Cannot reach the farm. Check the web address and the network.');
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: SafeArea(
        child: ListView(padding: const EdgeInsets.all(24), children: [
          const SizedBox(height: 40),
          Icon(Icons.egg_alt_outlined, size: 64, color: Theme.of(context).colorScheme.primary),
          const SizedBox(height: 8),
          Text('Poultrilic', textAlign: TextAlign.center, style: Theme.of(context).textTheme.headlineMedium),
          const SizedBox(height: 32),
          TextField(controller: _server, keyboardType: TextInputType.url, decoration: InputDecoration(labelText: S.t('login.server'), hintText: 'farm.example.com')),
          const SizedBox(height: 12),
          TextField(controller: _login, decoration: InputDecoration(labelText: S.t('login.user'))),
          const SizedBox(height: 12),
          TextField(controller: _password, obscureText: true, decoration: InputDecoration(labelText: S.t('login.password')), onSubmitted: (_) => _submit()),
          if (_error != null) Padding(padding: const EdgeInsets.only(top: 12), child: Text(_error!, style: TextStyle(color: Theme.of(context).colorScheme.error))),
          const SizedBox(height: 20),
          FilledButton(onPressed: _busy ? null : _submit, child: _busy ? const SizedBox(height: 18, width: 18, child: CircularProgressIndicator(strokeWidth: 2)) : Text(S.t('login.button'))),
          const SizedBox(height: 16),
          const LanguagePicker(),
        ]),
      ),
    );
  }
}

/// Asks for a fingerprint or face before showing the app, when the user has turned that on.
class LockGate extends StatefulWidget {
  const LockGate({super.key, required this.child});
  final Widget child;

  @override
  State<LockGate> createState() => _LockGateState();
}

class _LockGateState extends State<LockGate> {
  bool _open = !Session.instance.biometric;

  @override
  void initState() {
    super.initState();
    if (!_open) _unlock();
  }

  Future<void> _unlock() async {
    try {
      final ok = await LocalAuthentication().authenticate(localizedReason: S.t('login.biometric'));
      if (ok && mounted) setState(() => _open = true);
    } catch (_) {
      // No fingerprint hardware: let them in; the token is still needed
      if (mounted) setState(() => _open = true);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_open) return widget.child;
    return Scaffold(body: Center(child: FilledButton.icon(onPressed: _unlock, icon: const Icon(Icons.fingerprint), label: Text(S.t('login.biometric')))));
  }
}

class LanguagePicker extends StatelessWidget {
  const LanguagePicker({super.key});

  @override
  Widget build(BuildContext context) {
    return SegmentedButton<String>(
      segments: const [ButtonSegment(value: 'en', label: Text('English')), ButtonSegment(value: 'yo', label: Text('Yorùbá')), ButtonSegment(value: 'pcm', label: Text('Pidgin'))],
      selected: {Session.instance.lang},
      onSelectionChanged: (s) async {
        Session.instance.lang = s.first;
        await Session.instance.save();
        await S.load();
        if (context.mounted) PoultrilicApp.restart(context);
      },
    );
  }
}
