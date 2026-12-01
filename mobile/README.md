# Poultrilic phone app (Android / iPhone)

The farm staff app. It talks to the Poultrilic web app's API (`/api/v1`). It covers:

- **Today**: work due this week, vaccinations due, machines to service, weather and spray advice, alerts
- **Record**: daily flock figures, work done (with land size, workers, photos and a voice note), water used, staff card scanning
- **Flocks**: each flock's last 7 days and anything that needs checking
- **Alerts**: dismiss or snooze till tomorrow
- **More**: records waiting to send, language (English / Yorùbá / Pidgin), fingerprint lock, sign out

Records made without network are kept on the phone and sent when the network comes back. Each one carries an ID, so the farm keeps it only once.

## Build it on the Mac (first time)

1. Install Flutter: https://docs.flutter.dev/get-started/install/macos (Android Studio for Android; Xcode for iPhone).
2. In Terminal:
   ```
   cd /Applications/XAMPP/xamppfiles/htdocs/poultrilic/mobile
   flutter create --org ng.primefarm --project-name poultrilic --platforms android,ios .
   flutter pub get
   ```
   `flutter create .` only adds the missing android/ and ios/ folders. It leaves `lib/` alone.
3. Permissions:
   - **Android** `android/app/src/main/AndroidManifest.xml`, inside `<manifest>`:
     ```xml
     <uses-permission android:name="android.permission.INTERNET"/>
     <uses-permission android:name="android.permission.CAMERA"/>
     <uses-permission android:name="android.permission.RECORD_AUDIO"/>
     <uses-permission android:name="android.permission.USE_BIOMETRIC"/>
     ```
     Fingerprint lock needs `MainActivity` to extend `FlutterFragmentActivity`. In `android/app/src/main/kotlin/.../MainActivity.kt`:
     ```kotlin
     import io.flutter.embedding.android.FlutterFragmentActivity
     class MainActivity: FlutterFragmentActivity()
     ```
     Set `minSdkVersion 23` in `android/app/build.gradle`.
   - **iPhone** `ios/Runner/Info.plist`: add `NSCameraUsageDescription`, `NSMicrophoneUsageDescription` and `NSFaceIDUsageDescription` with short reasons ("Scan staff cards and take work photos", "Record voice notes", "Unlock the app").
4. Run on a phone plugged in by USB: `flutter run`. Build an installable Android file: `flutter build apk --release`; the file is `build/app/outputs/flutter-apk/app-release.apk`.

## Sign in

Farm web address: the address the web app is reached at, e.g. `https://farm.primefarm.ng`. Testing on the same Wi-Fi as the Mac: use the Mac's network address, e.g. `http://192.168.1.20/poultrilic/public`.
On Android, plain `http://` needs `android:usesCleartextTraffic="true"` on `<application>` (only for testing; use https on the real server).

Each person signs in with their own login (email, username or phone). They only see what their role allows.

## Wording

English is built in. Yorùbá and Pidgin come from the web app (**Settings → App wording**). They are first drafts. Have a native speaker correct them and enter their name there. Until then the app shows "first draft" above each page.
