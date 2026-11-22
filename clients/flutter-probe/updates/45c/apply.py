"""Update the supplied Android client sources without touching account data."""
import hashlib
import json
import os
from pathlib import Path
import shutil
import tempfile


def safe(root, name):
    relative = Path(name)
    if relative.is_absolute() or '..' in relative.parts:
        raise SystemExit('Недопустимый путь обновления')
    return root / relative


def apply(root):
    root = Path(root)
    app = root / 'app'
    if not app.is_dir():
        raise SystemExit('Не найден clients/flutter-probe/app. Нужна существующая установка приложения.')
    manifest = json.loads((root / 'updates/45c/files.json').read_text())
    changes = []
    for name, entry in manifest.items():
        source, target = safe(root, entry['source']), safe(app, name)
        content = source.read_bytes()
        if target.exists():
            if target.is_symlink():
                raise SystemExit(f'Символьная ссылка вместо исходника: {target}')
            current = target.read_bytes()
            if current == content:
                continue
            if hashlib.sha256(current).hexdigest() != entry['previous_sha256']:
                raise SystemExit(f'Исходник изменён после присланного архива: {target}. Обновление остановлено без перезаписи.')
        elif entry['previous_sha256'] is not None:
            raise SystemExit(f'Не найден ожидаемый исходник: {target}')
        changes.append((target, content))
    if not changes:
        print('Перенос сайта в Android (45c) уже установлен.')
        return
    backups = Path.home() / 'Backups/sovdelo-client-source'
    backups.mkdir(parents=True, exist_ok=True)
    backup = Path(tempfile.mkdtemp(prefix='before-45c-', dir=backups))
    for target, content in changes:
        if target.exists():
            saved = backup / target.relative_to(app)
            saved.parent.mkdir(parents=True, exist_ok=True)
            shutil.copy2(target, saved)
    for target, content in changes:
        target.parent.mkdir(parents=True, exist_ok=True)
        fd, temporary = tempfile.mkstemp(prefix='.update-', dir=target.parent)
        try:
            with os.fdopen(fd, 'wb') as stream:
                stream.write(content)
            os.chmod(temporary, 0o644)
            os.replace(temporary, target)
        finally:
            if os.path.exists(temporary):
                os.unlink(temporary)
    print(f'Android 45c установлен. Копия исходников: {backup}')
    print('SQLite, очередь правок, токен и идентификатор приложения сохранены.')


if __name__ == '__main__':
    apply(Path(__file__).resolve().parents[2])
