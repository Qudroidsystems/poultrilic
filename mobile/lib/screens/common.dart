import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../api.dart';
import '../outbox.dart';
import '../strings.dart';

String today() => DateFormat('yyyy-MM-dd').format(DateTime.now());

String nice(String isoDate) {
  try {
    return DateFormat('EEE d MMM').format(DateTime.parse(isoDate));
  } catch (_) {
    return isoDate;
  }
}

void toast(BuildContext context, String message, {bool error = false}) {
  ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message), backgroundColor: error ? Theme.of(context).colorScheme.error : null));
}

/// Send a record (or keep it on the phone if offline) and tell the user what happened. Returns true when the form can close.
Future<bool> submitRecord(BuildContext context, OutboxItem item) async {
  final r = await Outbox.instance.submit(item);
  if (!context.mounted) return false;
  if (r == null) {
    toast(context, S.t('common.offline'));
    return true;
  }
  if (r.ok) {
    toast(context, r.message.isNotEmpty ? r.message : S.t('common.sent'));
    return true;
  }
  toast(context, r.error(), error: true);
  return false;
}

/// Load JSON from the farm with a spinner, an error with retry, and pull-to-refresh.
class Loader extends StatefulWidget {
  const Loader({super.key, required this.path, this.query, required this.builder});
  final String path;
  final Map<String, String>? query;
  final Widget Function(BuildContext, dynamic data, Future<void> Function() reload) builder;

  @override
  State<Loader> createState() => _LoaderState();
}

class _LoaderState extends State<Loader> {
  dynamic _data;
  String? _error;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _loading = _data == null);
    try {
      final r = await Api.instance.get(widget.path, widget.query);
      setState(() {
        if (r.ok) {
          _data = r.data;
          _error = null;
        } else {
          _error = r.error();
        }
      });
    } on OfflineException {
      setState(() => _error = 'No network. Pull down to try again.');
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_loading) return const Center(child: CircularProgressIndicator());
    if (_data == null) {
      return RefreshIndicator(onRefresh: _load, child: ListView(children: [Padding(padding: const EdgeInsets.all(32), child: Text(_error ?? S.t('common.error'), textAlign: TextAlign.center))]));
    }
    return RefreshIndicator(onRefresh: _load, child: widget.builder(context, _data, _load));
  }
}

class SectionTitle extends StatelessWidget {
  const SectionTitle(this.text, {super.key});
  final String text;

  @override
  Widget build(BuildContext context) =>
      Padding(padding: const EdgeInsets.fromLTRB(16, 20, 16, 6), child: Text(text, style: Theme.of(context).textTheme.titleSmall?.copyWith(color: Theme.of(context).colorScheme.primary)));
}

Color levelColor(BuildContext context, String? level) => switch (level) {
      'danger' => Colors.red.shade700,
      'warning' => Colors.orange.shade800,
      'success' => Colors.green.shade700,
      _ => Theme.of(context).colorScheme.primary,
    };

class NumberField extends StatelessWidget {
  const NumberField({super.key, required this.controller, required this.label, this.decimal = false, this.required = false});
  final TextEditingController controller;
  final String label;
  final bool decimal;
  final bool required;

  @override
  Widget build(BuildContext context) => TextFormField(
        controller: controller,
        keyboardType: TextInputType.numberWithOptions(decimal: decimal),
        decoration: InputDecoration(labelText: label),
        validator: (v) {
          if ((v ?? '').trim().isEmpty) return required ? S.t('common.required') : null;
          return (decimal ? double.tryParse(v!.trim()) : int.tryParse(v!.trim())) == null ? 'Numbers only' : null;
        },
      );
}

num? numOf(TextEditingController c, {bool decimal = false}) {
  final t = c.text.trim();
  if (t.isEmpty) return null;
  return decimal ? double.tryParse(t) : int.tryParse(t);
}
