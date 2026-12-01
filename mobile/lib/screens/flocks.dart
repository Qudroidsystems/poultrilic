import 'package:flutter/material.dart';

import '../session.dart';
import '../strings.dart';
import 'common.dart';
import 'record.dart';

class FlocksPage extends StatelessWidget {
  const FlocksPage({super.key});

  @override
  Widget build(BuildContext context) {
    if (!Session.instance.can('View flock')) return const Center(child: Text('Your login cannot view flocks.'));
    return Loader(
      path: 'flocks',
      builder: (context, d, reload) {
        final list = (d as List?) ?? [];
        return ListView.separated(
          itemCount: list.length,
          separatorBuilder: (_, __) => const Divider(height: 1),
          itemBuilder: (context, i) {
            final f = list[i];
            return ListTile(
              title: Text(f['name'] ?? ''),
              subtitle: Text('${f['type_label'] ?? ''} · ${f['age_weeks'] ?? '–'} wks · ${S.t('flock.birds')} ${f['birds_now']}${f['last_record'] != null ? '\nLast record ${nice(f['last_record'])}' : ''}'),
              isThreeLine: f['last_record'] != null,
              trailing: f['last_record'] == today() ? const Icon(Icons.check_circle, color: Colors.green) : const Icon(Icons.edit_note),
              onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => FlockScreen(id: f['id'], name: f['name']))).then((_) => reload()),
            );
          },
        );
      },
    );
  }
}

class FlockScreen extends StatelessWidget {
  const FlockScreen({super.key, required this.id, required this.name});
  final int id;
  final String name;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(name)),
      floatingActionButton: Session.instance.can('Create daily-entry')
          ? FloatingActionButton.extended(
              onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => DailyForm(flockId: id, flockName: name))),
              icon: const Icon(Icons.add),
              label: Text(S.t('record.daily')),
            )
          : null,
      body: Loader(
        path: 'flocks/$id',
        query: const {'period': 'last_7'},
        builder: (context, d, reload) {
          final s = (d['summary'] as Map?) ?? {};
          final f = d as Map;
          final issues = (d['issues'] as List?) ?? [];
          Widget stat(String label, dynamic v) => ListTile(dense: true, title: Text(label), trailing: Text(v == null ? '–' : '$v', style: Theme.of(context).textTheme.titleMedium));
          return ListView(children: [
            SectionTitle(S.t('flock.last7')),
            stat(S.t('flock.birds'), f['birds_now'] ?? s['birds_end']),
            stat(S.t('flock.laying'), s['hen_day_pct'] == null ? null : '${s['hen_day_pct']}%'),
            stat(S.t('daily.eggs'), s['eggs_laid']),
            stat(S.t('daily.deaths'), s['deaths']),
            stat(S.t('daily.feed'), s['feed_bags']),
            stat('Feed per bird (g/day)', s['feed_g_bird_day']),
            stat(S.t('daily.broken'), s['broken_eggs']),
            if (issues.isNotEmpty) const SectionTitle('Needs checking'),
            for (final i in issues) ListTile(dense: true, leading: const Icon(Icons.error_outline, color: Colors.orange), title: Text(i is Map ? '${i['message'] ?? i}' : '$i'), subtitle: i is Map && i['date'] != null ? Text(nice('${i['date']}')) : null),
            const SizedBox(height: 80),
          ]);
        },
      ),
    );
  }
}
