import 'dart:async';

import 'package:connectivity_plus/connectivity_plus.dart';
import 'package:flutter/material.dart';

import 'outbox.dart';
import 'screens/home.dart';
import 'screens/login.dart';
import 'session.dart';
import 'strings.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await Session.instance.load();
  await Outbox.instance.load();
  await S.load();
  runApp(const PoultrilicApp());
}

class PoultrilicApp extends StatefulWidget {
  const PoultrilicApp({super.key});

  static void restart(BuildContext context) => context.findAncestorStateOfType<_PoultrilicAppState>()?.restart();

  @override
  State<PoultrilicApp> createState() => _PoultrilicAppState();
}

class _PoultrilicAppState extends State<PoultrilicApp> {
  Key _key = UniqueKey();
  StreamSubscription? _net;

  @override
  void initState() {
    super.initState();
    // Send waiting records whenever the network comes back
    _net = Connectivity().onConnectivityChanged.listen((r) {
      if (!r.contains(ConnectivityResult.none) && Session.instance.signedIn) Outbox.instance.flush();
    });
    if (Session.instance.signedIn) Outbox.instance.flush();
  }

  @override
  void dispose() {
    _net?.cancel();
    super.dispose();
  }

  void restart() => setState(() => _key = UniqueKey());

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      key: _key,
      title: 'Poultrilic',
      debugShowCheckedModeBanner: false,
      theme: ThemeData(colorSchemeSeed: const Color(0xFF2E7D32), useMaterial3: true, inputDecorationTheme: const InputDecorationTheme(border: OutlineInputBorder(), isDense: true)),
      home: Session.instance.signedIn ? const LockGate(child: HomeScreen()) : const LoginScreen(),
    );
  }
}
