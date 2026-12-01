import 'package:flutter/material.dart';

import '../api.dart';
import '../main.dart';
import '../outbox.dart';
import '../session.dart';
import '../strings.dart';
import 'common.dart';
import 'flocks.dart';
import 'login.dart';
import 'record.dart';

class HomeScreen extends StatefulWidget {
  const HomeScreen({super.key});

  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> {
  int _tab = 0;

  @override
  Widget build(BuildContext context) {
    final pages = [const TodayPage(), const RecordPage(), const FlocksPage(), const AlertsPage(), const MorePage()];
    final titles = [S.t('nav.today'), S.t('nav.record'), S.t('nav.flocks'), S.t('nav.alerts'), S.t('nav.more')];
    return Scaffold(
      appBar: AppBar(title: Text(titles[_tab]), actions: [
        ListenableBuilder(
          listenable: Outbox.instance,
          builder: (context, _) => Outbox.instance.items.isEmpty
              ? const SizedBox()
              : TextButton.icon(
                  onPressed: () => setState(() => _tab = 4),
                  icon: const Icon(Icons.cloud_upload_outlined),
                  label: Text('${Outbox.instance.items.length}'),
                ),
        ),
      ]),
      body: Column(children: [
        if (!S.checked)
          Container(
            width: double.infinity,
            color: Colors.amber.shade100,
            padding: const EdgeInsets.all(6),
            child: const Text('This language is a first draft and has not been checked yet.', textAlign: TextAlign.center, style: TextStyle(fontSize: 12)),
          ),
        Expanded(child: pages[_tab]),
      ]),
      bottomNavigationBar: NavigationBar(
        selectedIndex: _tab,
        onDestinationSelected: (i) => setState(() => _tab = i),
        destinations: [
          NavigationDestination(icon: const Icon(Icons.today_outlined), label: titles[0]),
          NavigationDestination(icon: const Icon(Icons.edit_note), label: titles[1]),
          NavigationDestination(icon: const Icon(Icons.egg_outlined), label: titles[2]),
          NavigationDestination(icon: const Icon(Icons.notifications_outlined), label: titles[3]),
          NavigationDestination(icon: const Icon(Icons.more_horiz), label: titles[4]),
        ],
      ),
    );
  }
}

class TodayPage extends StatelessWidget {
  const TodayPage({super.key});

  @override
  Widget build(BuildContext context) {
    return Loader(
      path: 'my-day',
      builder: (context, d, reload) {
        final work = (d['work'] as List?) ?? [];
        final vacc = (d['vaccinations'] as List?) ?? [];
        final services = (d['services'] as List?) ?? [];
        final advice = (d['advice'] as List?) ?? [];
        final alerts = (d['alerts'] as List?) ?? [];
        final w = d['weather'];
        return ListView(children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 0),
            child: Text('${S.t('today.hello')}, ${d['greeting_name'] ?? ''}', style: Theme.of(context).textTheme.titleLarge),
          ),
          Padding(padding: const EdgeInsets.symmetric(horizontal: 16), child: Text(nice(d['date'] ?? today()))),
          if (w != null)
            Card(
              margin: const EdgeInsets.all(16),
              child: ListTile(
                leading: const Icon(Icons.wb_sunny_outlined),
                title: Text('${w['t_min'] ?? '–'}° – ${w['t_max'] ?? '–'}°C'),
                subtitle: Text('Rain ${w['rain_mm'] ?? 0} mm (${w['rain_chance'] ?? 0}%) · wind ${w['wind_kmh'] ?? 0} km/h'),
              ),
            ),
          for (final a in advice)
            ListTile(leading: Icon(Icons.info_outline, color: levelColor(context, a['level'])), title: Text(a['title'] ?? ''), subtitle: Text(a['message'] ?? '')),
          if (alerts.isNotEmpty) SectionTitle(S.t('nav.alerts')),
          for (final a in alerts.take(5))
            ListTile(dense: true, leading: Icon(Icons.warning_amber, color: levelColor(context, a['level'])), title: Text(a['title'] ?? ''), subtitle: Text(a['message'] ?? '')),
          SectionTitle(S.t('today.work')),
          if (work.isEmpty) ListTile(title: Text(S.t('today.nothing'))),
          for (final it in work)
            ListTile(
              leading: Icon(it['required'] == true ? Icons.priority_high : Icons.check_box_outline_blank),
              title: Text(it['activity'] ?? ''),
              subtitle: Text(it['season'] ?? ''),
              trailing: const Icon(Icons.chevron_right),
              onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => WorkForm(planned: Map<String, dynamic>.from(it)))).then((_) => reload()),
            ),
          if (vacc.isNotEmpty) SectionTitle(S.t('today.vaccines')),
          for (final v in vacc)
            ListTile(leading: const Icon(Icons.vaccines_outlined), title: Text('${v['flock']}: ${v['vaccine']}'), subtitle: Text('${nice(v['due'])} · ${v['status']}')),
          if (services.isNotEmpty) SectionTitle(S.t('today.services')),
          for (final s in services) ListTile(leading: const Icon(Icons.build_outlined), title: Text(s['equipment'] ?? ''), subtitle: Text('${s['task']} · ${s['status']}')),
          const SizedBox(height: 24),
        ]);
      },
    );
  }
}

class AlertsPage extends StatelessWidget {
  const AlertsPage({super.key});

  @override
  Widget build(BuildContext context) {
    return Loader(
      path: 'alerts',
      builder: (context, d, reload) {
        final list = (d as List?) ?? [];
        if (list.isEmpty) return ListView(children: [Padding(padding: const EdgeInsets.all(32), child: Text(S.t('alerts.none'), textAlign: TextAlign.center))]);
        return ListView.separated(
          itemCount: list.length,
          separatorBuilder: (_, __) => const Divider(height: 1),
          itemBuilder: (context, i) {
            final a = list[i];
            Future<void> act(int? days) async {
              try {
                await Api.instance.post('alerts/dismiss', {'key': a['key'], if (days != null) 'days': days});
                await reload();
              } on OfflineException {
                if (context.mounted) toast(context, S.t('common.error'), error: true);
              }
            }

            return ListTile(
              leading: Icon(Icons.warning_amber, color: levelColor(context, a['level'])),
              title: Text(a['title'] ?? ''),
              subtitle: Text('${a['message'] ?? ''}\n${a['module'] ?? ''}'),
              isThreeLine: true,
              trailing: PopupMenuButton<int>(
                onSelected: (v) => act(v == 0 ? null : v),
                itemBuilder: (_) => [PopupMenuItem(value: 0, child: Text(S.t('alerts.dismiss'))), PopupMenuItem(value: 1, child: Text(S.t('alerts.snooze')))],
              ),
            );
          },
        );
      },
    );
  }
}

class MorePage extends StatefulWidget {
  const MorePage({super.key});

  @override
  State<MorePage> createState() => _MorePageState();
}

class _MorePageState extends State<MorePage> {
  @override
  Widget build(BuildContext context) {
    final u = Session.instance.user ?? {};
    return ListenableBuilder(
      listenable: Outbox.instance,
      builder: (context, _) => ListView(children: [
        ListTile(leading: const Icon(Icons.person_outline), title: Text('${u['name'] ?? ''}'), subtitle: Text(Session.instance.server)),
        SectionTitle('${S.t('common.waiting')} (${Outbox.instance.items.length})'),
        for (final it in Outbox.instance.items)
          ListTile(
            leading: Icon(it.error == null ? Icons.schedule : Icons.error_outline, color: it.error == null ? null : Colors.red),
            title: Text(it.label),
            subtitle: Text(it.error ?? 'Saved ${it.savedAt.toLocal().toString().substring(0, 16)}'),
            trailing: IconButton(
              icon: const Icon(Icons.delete_outline),
              onPressed: () async {
                final ok = await showDialog<bool>(
                  context: context,
                  builder: (c) => AlertDialog(
                    content: Text('Delete "${it.label}" from this phone? It has not reached the farm.'),
                    actions: [TextButton(onPressed: () => Navigator.pop(c, false), child: Text(S.t('common.cancel'))), TextButton(onPressed: () => Navigator.pop(c, true), child: const Text('Delete'))],
                  ),
                );
                if (ok == true) await Outbox.instance.remove(it);
              },
            ),
          ),
        if (Outbox.instance.items.isNotEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16),
            child: OutlinedButton.icon(
              onPressed: () async {
                final n = await Outbox.instance.flush();
                if (context.mounted) toast(context, '$n ${S.t('common.sent')}');
              },
              icon: const Icon(Icons.cloud_upload_outlined),
              label: Text(S.t('common.sync')),
            ),
          ),
        SectionTitle(S.t('common.language')),
        const Padding(padding: EdgeInsets.symmetric(horizontal: 16), child: LanguagePicker()),
        SwitchListTile(
          title: Text(S.t('login.biometric')),
          value: Session.instance.biometric,
          onChanged: (v) async {
            Session.instance.biometric = v;
            await Session.instance.save();
            setState(() {});
          },
        ),
        ListTile(
          leading: const Icon(Icons.logout),
          title: Text(S.t('common.signout')),
          onTap: () async {
            try {
              await Api.instance.post('auth/logout', {});
            } catch (_) {}
            await Session.instance.signOut();
            if (context.mounted) PoultrilicApp.restart(context);
          },
        ),
      ]),
    );
  }
}
