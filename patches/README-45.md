# 45 — новые возможности сайта в Android

Подготовлено на двух присланных архивах сайта и Android-клиента. Патч обновляет API и Flutter; разметку сайта не заменяет. Linux/Windows не развиваются.

Описание функций и приёмка: docs/android-website-port-45.md.

Установка: распаковать ZIP → python3 clients/flutter-probe/updates/45/apply.py → python3 scripts/test-android-port-installer.py → bash test.sh → npm run test:frontend → npm run build → в clients/flutter-probe/app: flutter pub get, flutter analyze --no-fatal-infos, flutter test, flutter build apk --debug.

Затем из корня: git add --pathspec-from-file=patches/android-port-45-files.txt && git diff --cached --check && git commit -m "СовДело: перенос возможностей сайта в Android" && git push.

После зелёного Actions запустить flutter run -d <id телефона>. Приложение не удалять: сохранится авторизация и локальная очередь.

Новых миграций Laravel нет. Миграция SQLite выполняется автоматически без удаления данных. Установщик проверяет исходники на совпадение с присланным архивом до перезаписи; изменённые вручную файлы он не затирает.

Подготовка: прошли веб-сборка, 22 frontend-теста и 4 теста установщика. Flutter/PHP проверки здесь не запускались — соответствующих сред нет. Не пропускать их локально до коммита.
