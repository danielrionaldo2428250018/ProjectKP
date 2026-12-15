"""Build a source-only release. Never include .env, vendor, databases or uploaded evidence."""
from pathlib import Path
import hashlib, zipfile, datetime

root=Path(__file__).resolve().parents[1]
files={}
for folder in ['app','config','routes','resources','public','database','tests','tools']:
    for file in (root/folder).rglob('*'):
        if file.is_file() and not file.is_symlink() and '__pycache__' not in file.parts:
            if file.suffix in ['.php','.sql','.css','.js','.svg','.py','.xml'] or file.name in ['.htaccess','robots.txt','favicon.ico']:
                files[file.relative_to(root).as_posix()]=file.read_bytes()
for file in (root/'bootstrap').glob('*.php'):
    files[file.relative_to(root).as_posix()]=file.read_bytes()
for name in ['artisan','composer.json','composer.lock','.env.example','.gitignore','.editorconfig','phpunit.xml','README.md','VALIDASI.md','KONEKSI_DATA_LAMA.md','start-preview.ps1']:
    files[name]=(root/name).read_bytes()
for folder in ['bootstrap/cache','storage/logs','storage/framework/cache/data','storage/framework/sessions','storage/framework/views','storage/app/private/profiles','storage/app/private/evidence']:
    files[folder+'/.gitignore']=b'*\n!.gitignore\n'
assert not any(n=='.env' or n.startswith('vendor/') or 'test-mysql/' in n for n in files)
files['MANIFEST.sha256']=''.join(hashlib.sha256(data).hexdigest()+'  '+name+'\n' for name,data in sorted(files.items())).encode()
out=root/'storage/releases'/('hadir-laravel-'+datetime.date.today().strftime('%Y%m%d')+'.zip')
out.parent.mkdir(parents=True,exist_ok=True)
with zipfile.ZipFile(out,'w',zipfile.ZIP_DEFLATED) as archive:
    for name,data in sorted(files.items()):archive.writestr(name,data)
with zipfile.ZipFile(out) as archive:
    assert archive.testzip() is None
    for line in archive.read('MANIFEST.sha256').decode().splitlines():
        digest,name=line.split('  ',1);assert hashlib.sha256(archive.read(name)).hexdigest()==digest,name
print(f'{out}\n{len(files)} files; SHA256 '+hashlib.sha256(out.read_bytes()).hexdigest())
