"""Real HTTP smoke tests: Laravel sessions, CSRF, roles and every retained page.
Run only against the local demo after `php artisan hadir:demo`.
"""
import urllib.request, urllib.parse, urllib.error, http.cookiejar, re, sys
import struct, zlib
BASE=sys.argv[1] if len(sys.argv)>1 else 'http://127.0.0.1:8091'
assert BASE.startswith('http://127.0.0.1:'), 'Local demo only'
class Browser:
    def __init__(self): self.client=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
    def get(self,path,data=None):
        req=urllib.request.Request(BASE+'/'+path, data=urllib.parse.urlencode(data).encode() if data is not None else None)
        try: r=self.client.open(req,timeout=20)
        except urllib.error.HTTPError as e: r=e
        return r.status,r.read().decode('utf-8',errors='replace'),r.geturl()
    def token(self,path):
        status,html,_=self.get(path); assert status==200,(path,status)
        m=re.search(r'name="_token" value="([^"]+)"',html);assert m,(path,'CSRF token missing');return m[1]
    def login(self,name):
        return self.get('process/login_process',{'_token':self.token('login'),'username':name,'password':'DemoHadirTest_2026'})
    def upload(self,content):
        boundary='HadirLaravelUploadBoundary'
        token=self.token('profile')
        body=(f'--{boundary}\r\nContent-Disposition: form-data; name="_token"\r\n\r\n{token}\r\n'
            f'--{boundary}\r\nContent-Disposition: form-data; name="foto"; filename="fixture.png"\r\nContent-Type: image/png\r\n\r\n').encode()+content+f'\r\n--{boundary}--\r\n'.encode()
        req=urllib.request.Request(BASE+'/process/profil_update',data=body,headers={'Content-Type':'multipart/form-data; boundary='+boundary})
        with self.client.open(req,timeout=20) as r:return r.status,r.read().decode('utf-8')
def ok(condition,message):
    assert condition,message
    print('PASS',message)
b=Browser()
ok(b.get('process/login_process',{'username':'demo_admin','password':'wrong'})[0]==419,'Login rejects missing CSRF')
s,html,url=b.login('demo_admin');ok(s==200 and url.endswith('/dashboard'),'Admin Laravel login')
for page in ['dashboard','riwayat','absensi','rekap','devices','users','hari_libur','profile','statistik','pengaturan_absensi','admin_chat','user_add','user_edit?id=2','export_excel','export_pdf']:
    s,body,_=b.get(page);ok(s==200,(page,s))
    ok('Warning:' not in body and 'Fatal error' not in body,page+' has no PHP errors')
ok(b.get('kalkulator_gaji')[0]==403,'Super admin excluded from personal payroll')
ok(b.get('api/admin_chat.php',{'_token':b.token('admin_chat'),'question':'ringkasan kehadiran','from':'2026-10-01','to':'2026-10-24','employee_id':'2'})[0]==200,'Scoped admin report with separate read-only account')
c=Browser();s,_,url=c.login('demo_karyawan');ok(s==200 and url.endswith('/dashboard'),'Employee Laravel login')
for page in ['dashboard','riwayat','profile','kalkulator_gaji','asisten_saya','bukti_absensi']:
    s,body,_=c.get(page);ok(s==200 if page!='bukti_absensi' else s==404,(page,s))
for page in ['users','absensi','rekap','devices','admin_chat','pengaturan_absensi','export_pdf']:
    ok(c.get(page)[0]==403,'Employee denied '+page)
n=Browser();s,body,url=n.login('demo_nonaktif');ok(s==200 and url.endswith('/login') and 'tidak sesuai' in body,'Inactive account cannot login')
ok(b.get('api/fingerspot.php',{})[0]==503,'Unconfigured LAN ingestion closed')
ok(b.get('.env')[0]==404,'Environment file inaccessible')
ok(b.get('config/hadir.php')[0]==404,'Configuration inaccessible')
def chunk(kind,data):return struct.pack('!I',len(data))+kind+data+struct.pack('!I',zlib.crc32(kind+data)&0xffffffff)
png=b'\x89PNG\r\n\x1a\n'+chunk(b'IHDR',struct.pack('!2I5B',1,1,8,2,0,0,0))+chunk(b'IDAT',zlib.compress(b'\x00\x10\x80\x70'))+chunk(b'IEND',b'')
status,body=b.upload(png)
ok(status==200 and 'Foto profil diperbarui' in body,'Real multipart profile upload converted by GD')
photo=re.search(r'src="([^"]+/uploads/profile/[^"]+)"',body)
ok(photo is not None,'Profile uses authenticated image route')
with b.client.open(photo[1],timeout=10) as r:ok(r.status==200 and r.read().startswith(b'\xff\xd8'),'Profile serves JPEG')
status,body=b.upload(b'<?php echo "malicious";')
ok(status==200 and 'Foto profil diperbarui' not in body,'Disguised script rejected as image')
print('HTTP SMOKE PASSED')
