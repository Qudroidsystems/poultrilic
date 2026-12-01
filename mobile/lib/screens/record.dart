import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import 'package:mobile_scanner/mobile_scanner.dart';
import 'package:path_provider/path_provider.dart';
import 'package:record/record.dart';

import '../api.dart';
import '../outbox.dart';
import '../session.dart';
import '../strings.dart';
import 'common.dart';

class RecordPage extends StatelessWidget {
  const RecordPage({super.key});

  @override
  Widget build(BuildContext context) {
    final s = Session.instance;
    Widget tile(IconData icon, String label, Widget Function() page) =>
        Card(child: ListTile(leading: Icon(icon, size: 32), title: Text(label), trailing: const Icon(Icons.chevron_right), onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => page()))));
    return ListView(padding: const EdgeInsets.all(12), children: [
      if (s.can('Create daily-entry')) tile(Icons.egg_outlined, S.t('record.daily'), () => const DailyForm()),
      if (s.can('Create diary entry')) tile(Icons.agriculture_outlined, S.t('record.work'), () => const WorkForm()),
      if (s.can('Record water')) tile(Icons.water_drop_outlined, S.t('record.water'), () => const WaterForm()),
      if (s.can('Record attendance')) tile(Icons.qr_code_scanner, S.t('record.scan'), () => const ScanScreen()),
    ]);
  }
}

// ---------------------------------------------------------------- daily flock record

class DailyForm extends StatefulWidget {
  const DailyForm({super.key, this.flockId, this.flockName});
  final int? flockId;
  final String? flockName;

  @override
  State<DailyForm> createState() => _DailyFormState();
}

class _DailyFormState extends State<DailyForm> {
  final _form = GlobalKey<FormState>();
  final c = {for (final k in ['deaths', 'feed', 'eggs', 'sold', 'broken', 'bad', 'stolen', 'notes']) k: TextEditingController()};
  String _date = today();
  int? _flock;
  String? _flockName;
  List<Map<String, dynamic>> _flocks = [];
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    _flock = widget.flockId;
    _flockName = widget.flockName;
    if (_flock == null) _loadFlocks();
  }

  Future<void> _loadFlocks() async {
    try {
      final r = await Api.instance.get('flocks');
      if (r.ok) setState(() => _flocks = (r.data as List).map((e) => Map<String, dynamic>.from(e)).toList());
    } on OfflineException {
      // Offline: use the list kept from last time
    }
  }

  Future<void> _save() async {
    if (!_form.currentState!.validate() || _flock == null) return;
    setState(() => _busy = true);
    final fields = <String, dynamic>{
      'entry_date': _date,
      'daily_mortality': numOf(c['deaths']!) ?? 0,
      'daily_feeds': numOf(c['feed']!, decimal: true) ?? 0,
      'eggs_produced': numOf(c['eggs']!),
      'eggs_sold': numOf(c['sold']!),
      'broken_egg': numOf(c['broken']!),
      'bad_eggs': numOf(c['bad']!),
      'birds_stolen': numOf(c['stolen']!),
      'notes': c['notes']!.text.trim().isEmpty ? null : c['notes']!.text.trim(),
    }..removeWhere((k, v) => v == null);
    final ok = await submitRecord(
      context,
      OutboxItem(id: Outbox.newId(), kind: 'daily', path: 'flocks/$_flock/entries', fields: fields, label: '${_flockName ?? 'Flock'} · ${nice(_date)}', savedAt: DateTime.now()),
    );
    if (mounted) setState(() => _busy = false);
    if (ok && mounted) Navigator.pop(context);
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(S.t('record.daily'))),
      body: Form(
        key: _form,
        child: ListView(padding: const EdgeInsets.all(16), children: [
          if (widget.flockId == null)
            DropdownButtonFormField<int>(
              value: _flock,
              decoration: InputDecoration(labelText: S.t('common.flock')),
              items: [for (final f in _flocks) DropdownMenuItem(value: f['id'] as int, child: Text(f['name'] ?? ''))],
              onChanged: (v) => setState(() {
                _flock = v;
                _flockName = _flocks.firstWhere((f) => f['id'] == v)['name'];
              }),
              validator: (v) => v == null ? S.t('common.required') : null,
            )
          else
            Text(widget.flockName ?? '', style: Theme.of(context).textTheme.titleMedium),
          const SizedBox(height: 12),
          DateField(value: _date, onChanged: (v) => setState(() => _date = v)),
          const SizedBox(height: 12),
          NumberField(controller: c['deaths']!, label: S.t('daily.deaths'), required: true),
          const SizedBox(height: 12),
          NumberField(controller: c['feed']!, label: S.t('daily.feed'), decimal: true, required: true),
          const SizedBox(height: 12),
          NumberField(controller: c['eggs']!, label: S.t('daily.eggs')),
          const SizedBox(height: 12),
          Row(children: [
            Expanded(child: NumberField(controller: c['broken']!, label: S.t('daily.broken'))),
            const SizedBox(width: 8),
            Expanded(child: NumberField(controller: c['bad']!, label: 'Bad eggs')),
          ]),
          const SizedBox(height: 12),
          Row(children: [
            Expanded(child: NumberField(controller: c['sold']!, label: S.t('daily.sold'))),
            const SizedBox(width: 8),
            Expanded(child: NumberField(controller: c['stolen']!, label: S.t('daily.stolen'))),
          ]),
          const SizedBox(height: 12),
          TextField(controller: c['notes'], maxLines: 3, decoration: InputDecoration(labelText: S.t('daily.notes'))),
          const SizedBox(height: 20),
          FilledButton(onPressed: _busy ? null : _save, child: Text(S.t('common.save'))),
        ]),
      ),
    );
  }
}

class DateField extends StatelessWidget {
  const DateField({super.key, required this.value, required this.onChanged});
  final String value;
  final ValueChanged<String> onChanged;

  @override
  Widget build(BuildContext context) => InkWell(
        onTap: () async {
          final d = await showDatePicker(context: context, initialDate: DateTime.parse(value), firstDate: DateTime.now().subtract(const Duration(days: 60)), lastDate: DateTime.now());
          if (d != null) onChanged(d.toIso8601String().substring(0, 10));
        },
        child: InputDecorator(decoration: InputDecoration(labelText: S.t('common.date'), suffixIcon: const Icon(Icons.calendar_today, size: 18)), child: Text(nice(value))),
      );
}

// ---------------------------------------------------------------- work done (farm diary)

class WorkForm extends StatefulWidget {
  const WorkForm({super.key, this.planned});
  final Map<String, dynamic>? planned;

  @override
  State<WorkForm> createState() => _WorkFormState();
}

class _WorkFormState extends State<WorkForm> {
  final _form = GlobalKey<FormState>();
  final _title = TextEditingController();
  final _notes = TextEditingController();
  final _area = TextEditingController();
  final _water = TextEditingController();
  final _late = TextEditingController();
  final _recorder = AudioRecorder();
  Map<String, dynamic>? _opt;
  String _date = today();
  String? _type, _areaUnit = 'acre';
  int? _season, _flock, _land;
  final Set<int> _plots = {};
  final List<Map<String, dynamic>> _workers = [];
  final List<String> _photos = [];
  String? _voice;
  int _voiceSeconds = 0;
  DateTime? _recStart;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    _season = widget.planned?['season_id'];
    _title.text = widget.planned?['activity'] ?? '';
    _type = widget.planned?['activity_type'];
    _load();
  }

  @override
  void dispose() {
    _recorder.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final r = await Api.instance.get('diary/options');
      if (r.ok) setState(() => _opt = Map<String, dynamic>.from(r.data));
    } on OfflineException {
      setState(() => _opt = {});
    }
  }

  List get _types => (_opt?['activity_types'] as List?) ?? [];
  bool get _needsArea => _types.any((t) => t['key'] == _type && t['needs_area'] == true) || _season != null;

  Future<void> _photo() async {
    final x = await ImagePicker().pickImage(source: ImageSource.camera, imageQuality: 70, maxWidth: 1600);
    if (x != null) setState(() => _photos.add(x.path));
  }

  Future<void> _startVoice() async {
    if (!await _recorder.hasPermission()) return;
    final dir = await getApplicationDocumentsDirectory();
    final path = '${dir.path}/voice_${DateTime.now().millisecondsSinceEpoch}.m4a';
    await _recorder.start(const RecordConfig(encoder: AudioEncoder.aacLc), path: path);
    setState(() => _recStart = DateTime.now());
  }

  Future<void> _stopVoice() async {
    final path = await _recorder.stop();
    setState(() {
      _voice = path;
      _voiceSeconds = _recStart == null ? 0 : DateTime.now().difference(_recStart!).inSeconds;
      _recStart = null;
    });
  }

  Future<void> _save() async {
    if (!_form.currentState!.validate()) return;
    setState(() => _busy = true);
    final fields = <String, dynamic>{
      'client_id': Outbox.newId(),
      'entry_date': _date,
      'activity_type': _type,
      'title': _title.text.trim(),
      'crop_season_id': _season,
      'plot_ids': _plots.isEmpty ? null : _plots.toList(),
      'crop_activity_template_id': widget.planned?['template_id'],
      'flock_id': _flock,
      'land_unit_id': _land,
      'area_value': numOf(_area, decimal: true),
      'area_unit': _area.text.trim().isEmpty ? null : _areaUnit,
      'water_litres': numOf(_water, decimal: true),
      'notes': _notes.text.trim().isEmpty ? null : _notes.text.trim(),
      'workers': _workers.where((w) => (w['name'] ?? '').toString().isNotEmpty).toList(),
      'late_reason': _late.text.trim().isEmpty ? null : _late.text.trim(),
      'voice_seconds': _voice == null ? null : _voiceSeconds,
      'transcript_language': _voice == null ? null : Session.instance.lang,
    }..removeWhere((k, v) => v == null);
    final ok = await submitRecord(
      context,
      OutboxItem(
        id: fields['client_id'],
        kind: 'diary',
        path: 'diary',
        fields: fields,
        files: {'photos': _photos, if (_voice != null) 'voice_note': [_voice!]},
        label: '${_title.text.trim()} · ${nice(_date)}',
        savedAt: DateTime.now(),
      ),
    );
    if (mounted) setState(() => _busy = false);
    if (ok && mounted) Navigator.pop(context);
  }

  @override
  Widget build(BuildContext context) {
    if (_opt == null) return Scaffold(appBar: AppBar(title: Text(S.t('record.work'))), body: const Center(child: CircularProgressIndicator()));
    final seasons = (_opt!['seasons'] as List?) ?? [];
    final plots = (seasons.firstWhere((s) => s['id'] == _season, orElse: () => {'plots': []})['plots'] as List?) ?? [];
    final units = (_opt!['area_units'] as List?) ?? [{'key': 'acre', 'label': 'Acres'}, {'key': 'plot', 'label': 'Plots'}, {'key': 'hectare', 'label': 'Hectares'}, {'key': 'm2', 'label': 'Square metres'}];
    final names = ((_opt!['workers'] as List?) ?? []).map((e) => e.toString()).toList();
    final late = _date != today();
    return Scaffold(
      appBar: AppBar(title: Text(S.t('record.work'))),
      body: Form(
        key: _form,
        child: ListView(padding: const EdgeInsets.all(16), children: [
          if (_types.isEmpty) const Text('No network: the lists could not be loaded. Fill in what you can; it will be sent later.', style: TextStyle(color: Colors.orange)),
          DropdownButtonFormField<String>(
            value: _types.any((t) => t['key'] == _type) ? _type : null,
            decoration: InputDecoration(labelText: S.t('work.type')),
            items: [for (final t in _types) DropdownMenuItem(value: t['key'] as String, child: Text(t['label'] ?? ''))],
            onChanged: (v) => setState(() => _type = v),
            validator: (v) => v == null && _types.isNotEmpty ? S.t('common.required') : null,
          ),
          const SizedBox(height: 12),
          TextFormField(controller: _title, decoration: InputDecoration(labelText: S.t('work.title')), validator: (v) => (v ?? '').trim().isEmpty ? S.t('common.required') : null),
          const SizedBox(height: 12),
          DateField(value: _date, onChanged: (v) => setState(() => _date = v)),
          if (late) ...[
            const SizedBox(height: 12),
            TextFormField(controller: _late, decoration: const InputDecoration(labelText: 'Why is this recorded late?'), validator: (v) => (v ?? '').trim().isEmpty ? S.t('common.required') : null),
          ],
          SectionTitle(S.t('work.where')),
          if (seasons.isNotEmpty)
            DropdownButtonFormField<int?>(
              value: _season,
              decoration: const InputDecoration(labelText: 'Crop season'),
              items: [const DropdownMenuItem(value: null, child: Text('—')), for (final s in seasons) DropdownMenuItem(value: s['id'] as int, child: Text(s['name'] ?? ''))],
              onChanged: (v) => setState(() {
                _season = v;
                _plots.clear();
              }),
            ),
          if (plots.isNotEmpty)
            Wrap(spacing: 6, children: [
              for (final p in plots)
                FilterChip(
                  label: Text(p['label'] ?? ''),
                  selected: _plots.contains(p['id']),
                  onSelected: (on) => setState(() => on ? _plots.add(p['id']) : _plots.remove(p['id'])),
                ),
            ]),
          const SizedBox(height: 12),
          if (((_opt!['flocks'] as List?) ?? []).isNotEmpty)
            DropdownButtonFormField<int?>(
              value: _flock,
              decoration: InputDecoration(labelText: S.t('common.flock')),
              items: [const DropdownMenuItem(value: null, child: Text('—')), for (final f in _opt!['flocks']) DropdownMenuItem(value: f['id'] as int, child: Text(f['name'] ?? ''))],
              onChanged: (v) => setState(() => _flock = v),
            ),
          const SizedBox(height: 12),
          if (((_opt!['lands'] as List?) ?? []).isNotEmpty)
            DropdownButtonFormField<int?>(
              value: _land,
              decoration: const InputDecoration(labelText: 'Land'),
              items: [const DropdownMenuItem(value: null, child: Text('—')), for (final l in _opt!['lands']) DropdownMenuItem(value: l['id'] as int, child: Text(l['name'] ?? ''))],
              onChanged: (v) => setState(() => _land = v),
            ),
          const SizedBox(height: 12),
          // The size of land worked is always asked for field work
          Row(children: [
            Expanded(
              flex: 3,
              child: TextFormField(
                controller: _area,
                keyboardType: const TextInputType.numberWithOptions(decimal: true),
                decoration: InputDecoration(labelText: S.t('work.area')),
                validator: (v) => _needsArea && (v ?? '').trim().isEmpty ? S.t('common.required') : null,
              ),
            ),
            const SizedBox(width: 8),
            Expanded(
              flex: 2,
              child: DropdownButtonFormField<String>(
                value: _areaUnit,
                items: [for (final u in units) DropdownMenuItem(value: u['key'] as String, child: Text(u['label'] ?? ''))],
                onChanged: (v) => setState(() => _areaUnit = v),
              ),
            ),
          ]),
          const SizedBox(height: 12),
          NumberField(controller: _water, label: S.t('work.water'), decimal: true),
          SectionTitle(S.t('work.workers')),
          for (var i = 0; i < _workers.length; i++)
            Padding(
              padding: const EdgeInsets.only(bottom: 8),
              child: Row(children: [
                Expanded(
                  flex: 3,
                  child: Autocomplete<String>(
                    initialValue: TextEditingValue(text: _workers[i]['name'] ?? ''),
                    optionsBuilder: (v) => names.where((n) => n.toLowerCase().contains(v.text.toLowerCase())),
                    onSelected: (v) => _workers[i]['name'] = v,
                    fieldViewBuilder: (ctx, ctl, focus, submit) => TextField(controller: ctl, focusNode: focus, decoration: const InputDecoration(labelText: 'Name'), onChanged: (v) => _workers[i]['name'] = v),
                  ),
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: TextField(
                    keyboardType: const TextInputType.numberWithOptions(decimal: true),
                    decoration: InputDecoration(labelText: S.t('work.hours')),
                    onChanged: (v) => _workers[i]['hours'] = double.tryParse(v),
                  ),
                ),
                IconButton(onPressed: () => setState(() => _workers.removeAt(i)), icon: const Icon(Icons.close)),
              ]),
            ),
          TextButton.icon(onPressed: () => setState(() => _workers.add({'name': '', 'hours': null})), icon: const Icon(Icons.person_add_alt), label: const Text('Add worker')),
          const SizedBox(height: 12),
          TextField(controller: _notes, maxLines: 3, decoration: InputDecoration(labelText: S.t('daily.notes'))),
          const SizedBox(height: 12),
          Wrap(spacing: 8, runSpacing: 8, children: [
            for (final p in _photos) Chip(label: Text('Photo ${_photos.indexOf(p) + 1}'), onDeleted: () => setState(() => _photos.remove(p))),
            if (_photos.length < 6) ActionChip(avatar: const Icon(Icons.photo_camera_outlined), label: Text(S.t('work.photo')), onPressed: _photo),
          ]),
          const SizedBox(height: 12),
          GestureDetector(
            onLongPressStart: (_) => _startVoice(),
            onLongPressEnd: (_) => _stopVoice(),
            child: Container(
              padding: const EdgeInsets.all(14),
              decoration: BoxDecoration(border: Border.all(color: _recStart != null ? Colors.red : Colors.grey), borderRadius: BorderRadius.circular(8)),
              child: Row(children: [
                Icon(_recStart != null ? Icons.mic : Icons.mic_none, color: _recStart != null ? Colors.red : null),
                const SizedBox(width: 8),
                Expanded(child: Text(_voice != null && _recStart == null ? 'Voice note: ${_voiceSeconds}s (hold to record again)' : S.t('work.voice'))),
                if (_voice != null && _recStart == null) IconButton(onPressed: () => setState(() => _voice = null), icon: const Icon(Icons.delete_outline)),
              ]),
            ),
          ),
          const SizedBox(height: 20),
          FilledButton(onPressed: _busy ? null : _save, child: Text(S.t('common.save'))),
        ]),
      ),
    );
  }
}

// ---------------------------------------------------------------- water used

class WaterForm extends StatefulWidget {
  const WaterForm({super.key});

  @override
  State<WaterForm> createState() => _WaterFormState();
}

class _WaterFormState extends State<WaterForm> {
  final _form = GlobalKey<FormState>();
  final _litres = TextEditingController();
  final _minutes = TextEditingController();
  final _containers = TextEditingController();
  final _size = TextEditingController(text: '25');
  final _area = TextEditingController();
  Map<String, dynamic>? _opt;
  String _date = today();
  String? _purpose;
  String _method = 'estimate';
  String _areaUnit = 'acre';
  int? _source, _flock, _season, _land;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    Api.instance.get('water/options').then((r) => setState(() => _opt = r.ok ? Map<String, dynamic>.from(r.data) : {})).catchError((_) => setState(() => _opt = {}));
  }

  Map? get _p => ((_opt?['purposes'] as List?) ?? []).cast<Map>().where((p) => p['key'] == _purpose).firstOrNull;

  Future<void> _save() async {
    if (!_form.currentState!.validate()) return;
    setState(() => _busy = true);
    final fields = <String, dynamic>{
      'used_on': _date,
      'purpose': _purpose,
      'method': _method,
      'litres': ['meter', 'estimate', 'tank'].contains(_method) ? numOf(_litres, decimal: true) : null,
      'pump_minutes': _method == 'pump_minutes' ? numOf(_minutes, decimal: true) : null,
      'containers': _method == 'containers' ? numOf(_containers, decimal: true) : null,
      'container_litres': _method == 'containers' ? numOf(_size, decimal: true) : null,
      'water_source_id': _source,
      'flock_id': _flock,
      'crop_season_id': _season,
      'land_unit_id': _land,
      'area_value': numOf(_area, decimal: true),
      'area_unit': _area.text.trim().isEmpty ? null : _areaUnit,
    }..removeWhere((k, v) => v == null);
    final ok = await submitRecord(context, OutboxItem(id: Outbox.newId(), kind: 'water', path: 'water/uses', fields: fields, label: 'Water · ${_p?['label'] ?? _purpose} · ${nice(_date)}', savedAt: DateTime.now()));
    if (mounted) setState(() => _busy = false);
    if (ok && mounted) Navigator.pop(context);
  }

  @override
  Widget build(BuildContext context) {
    if (_opt == null) return Scaffold(appBar: AppBar(title: Text(S.t('record.water'))), body: const Center(child: CircularProgressIndicator()));
    if (_opt!.isEmpty) return Scaffold(appBar: AppBar(title: Text(S.t('record.water'))), body: const Center(child: Text('No network: open this again when you have network.')));
    Widget drop(String label, int? value, List? items, ValueChanged<int?> on) => Padding(
          padding: const EdgeInsets.only(bottom: 12),
          child: DropdownButtonFormField<int?>(
            value: value,
            decoration: InputDecoration(labelText: label),
            items: [const DropdownMenuItem(value: null, child: Text('—')), for (final x in items ?? []) DropdownMenuItem(value: x['id'] as int, child: Text('${x['name']}'))],
            onChanged: on,
          ),
        );
    return Scaffold(
      appBar: AppBar(title: Text(S.t('record.water'))),
      body: Form(
        key: _form,
        child: ListView(padding: const EdgeInsets.all(16), children: [
          DropdownButtonFormField<String>(
            value: _purpose,
            decoration: InputDecoration(labelText: S.t('water.purpose')),
            items: [for (final p in _opt!['purposes']) DropdownMenuItem(value: p['key'] as String, child: Text(p['label'] ?? ''))],
            onChanged: (v) => setState(() => _purpose = v),
            validator: (v) => v == null ? S.t('common.required') : null,
          ),
          const SizedBox(height: 12),
          DateField(value: _date, onChanged: (v) => setState(() => _date = v)),
          const SizedBox(height: 12),
          DropdownButtonFormField<String>(
            value: _method,
            decoration: const InputDecoration(labelText: 'How measured'),
            items: const [
              DropdownMenuItem(value: 'meter', child: Text('Water meter (litres)')),
              DropdownMenuItem(value: 'pump_minutes', child: Text('Minutes the pump ran')),
              DropdownMenuItem(value: 'containers', child: Text('Number of containers')),
              DropdownMenuItem(value: 'tank', child: Text('From tank (litres)')),
              DropdownMenuItem(value: 'estimate', child: Text('Estimate (litres)')),
            ],
            onChanged: (v) => setState(() => _method = v!),
          ),
          const SizedBox(height: 12),
          if (_method == 'pump_minutes') NumberField(controller: _minutes, label: 'Minutes', decimal: true, required: true),
          if (_method == 'containers')
            Row(children: [
              Expanded(child: NumberField(controller: _containers, label: 'Containers', decimal: true, required: true)),
              const SizedBox(width: 8),
              Expanded(child: NumberField(controller: _size, label: 'Litres each', decimal: true, required: true)),
            ]),
          if (['meter', 'estimate', 'tank'].contains(_method)) NumberField(controller: _litres, label: S.t('water.litres'), decimal: true, required: true),
          const SizedBox(height: 12),
          drop('Source', _source, _opt!['sources'], (v) => setState(() => _source = v)),
          if (_p?['needs_flock'] == true) drop(S.t('common.flock'), _flock, _opt!['flocks'], (v) => setState(() => _flock = v)),
          if (_p?['needs_area'] == true) ...[
            drop('Crop season', _season, _opt!['seasons'], (v) => setState(() => _season = v)),
            drop('Land', _land, _opt!['lands'], (v) => setState(() => _land = v)),
            Row(children: [
              Expanded(flex: 3, child: NumberField(controller: _area, label: S.t('work.area'), decimal: true, required: true)),
              const SizedBox(width: 8),
              Expanded(
                flex: 2,
                child: DropdownButtonFormField<String>(
                  value: _areaUnit,
                  items: const [
                    DropdownMenuItem(value: 'acre', child: Text('Acres')),
                    DropdownMenuItem(value: 'plot', child: Text('Plots')),
                    DropdownMenuItem(value: 'hectare', child: Text('Hectares')),
                    DropdownMenuItem(value: 'm2', child: Text('m²')),
                  ],
                  onChanged: (v) => setState(() => _areaUnit = v!),
                ),
              ),
            ]),
          ],
          const SizedBox(height: 20),
          FilledButton(onPressed: _busy ? null : _save, child: Text(S.t('common.save'))),
        ]),
      ),
    );
  }
}

// ---------------------------------------------------------------- staff card scan (attendance)

class ScanScreen extends StatefulWidget {
  const ScanScreen({super.key});

  @override
  State<ScanScreen> createState() => _ScanScreenState();
}

class _ScanScreenState extends State<ScanScreen> {
  bool _busy = false;
  String? _last;
  final List<String> _log = [];

  Future<void> _found(BarcodeCapture cap) async {
    final code = cap.barcodes.firstOrNull?.rawValue;
    if (code == null || _busy || code == _last) return;
    setState(() {
      _busy = true;
      _last = code;
    });
    try {
      final r = await Api.instance.post('attendance/scan', {'code': code});
      setState(() => _log.insert(0, r.ok ? '${r.data['worker']}: ${r.message}' : r.error()));
    } on OfflineException {
      setState(() => _log.insert(0, 'No network: card not recorded. Try again when you have network.'));
    } finally {
      await Future.delayed(const Duration(seconds: 2));
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(S.t('record.scan'))),
      body: Column(children: [
        Expanded(flex: 3, child: MobileScanner(onDetect: _found)),
        Padding(padding: const EdgeInsets.all(8), child: Text(S.t('scan.hint'))),
        Expanded(flex: 2, child: ListView(children: [for (final l in _log) ListTile(dense: true, title: Text(l))])),
      ]),
    );
  }
}
