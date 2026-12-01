import 'package:shared_preferences/shared_preferences.dart';

import 'api.dart';
import 'session.dart';

/// App wording. English is built in; Yoruba and Pidgin come from the farm server (where the farm edits and checks them).
class S {
  static Map<String, String> _words = {};
  static bool checked = true;

  static const Map<String, String> english = {
    'nav.today': 'Today', 'nav.record': 'Record', 'nav.flocks': 'Flocks', 'nav.alerts': 'Alerts', 'nav.more': 'More',
    'login.title': 'Sign in', 'login.server': 'Farm web address', 'login.user': 'Email, username or phone', 'login.password': 'Password',
    'login.button': 'Sign in', 'login.biometric': 'Unlock with fingerprint',
    'today.hello': 'Good day', 'today.work': 'Work for this week', 'today.vaccines': 'Vaccinations due', 'today.services': 'Machines to service',
    'today.weather': 'Weather', 'today.nothing': 'Nothing due today',
    'record.daily': 'Daily flock record', 'record.work': 'Record work done', 'record.water': 'Water used', 'record.scan': 'Scan staff card',
    'daily.deaths': 'Birds that died', 'daily.feed': 'Feed given (bags)', 'daily.eggs': 'Eggs collected', 'daily.broken': 'Broken eggs',
    'daily.sold': 'Eggs sold', 'daily.stolen': 'Birds stolen or missing', 'daily.notes': 'Notes',
    'work.type': 'What work?', 'work.title': 'Short description', 'work.where': 'Where?', 'work.area': 'Size of land worked', 'work.workers': 'Who did it',
    'work.hours': 'Hours', 'work.photo': 'Add photo', 'work.voice': 'Hold to record a voice note', 'work.water': 'Water used (litres)',
    'water.purpose': 'Used for', 'water.litres': 'Litres',
    'common.save': 'Save', 'common.cancel': 'Cancel', 'common.date': 'Date', 'common.flock': 'Flock',
    'common.offline': 'No network: saved on this phone and will send later', 'common.waiting': 'waiting to send', 'common.sent': 'Sent',
    'common.sync': 'Send now', 'common.signout': 'Sign out', 'common.language': 'Language', 'common.error': 'Something went wrong. Try again.',
    'common.required': 'Please fill this in',
    'alerts.none': 'Nothing needs attention', 'alerts.dismiss': 'Done', 'alerts.snooze': 'Tomorrow',
    'scan.hint': "Point the camera at the worker's card", 'flock.birds': 'Birds', 'flock.laying': 'Laying rate', 'flock.last7': 'Last 7 days',
    'weather.spray': 'Good times to spray',
  };

  static String t(String key) => _words[key] ?? english[key] ?? key;

  static Future<void> load() async {
    final p = await SharedPreferences.getInstance();
    final lang = Session.instance.lang;
    // Cached copy first, so the app works offline
    final cached = p.getStringList('words_$lang');
    if (cached != null) {
      _words = {for (final kv in cached) kv.split('\u0001')[0]: kv.split('\u0001').length > 1 ? kv.split('\u0001')[1] : ''};
    } else {
      _words = {};
    }
    checked = p.getBool('words_checked_$lang') ?? (lang == 'en');
    if (Session.instance.server.isEmpty) return;
    try {
      final r = await Api.instance.get('app/strings', {'lang': lang});
      if (r.ok && r.data is Map) {
        _words = (r.data as Map).map((k, v) => MapEntry(k.toString(), v.toString()));
        checked = r.meta['checked'] == true;
        await p.setStringList('words_$lang', _words.entries.map((e) => '${e.key}\u0001${e.value}').toList());
        await p.setBool('words_checked_$lang', checked);
      }
    } catch (_) {
      // offline: keep the cached words
    }
  }
}
