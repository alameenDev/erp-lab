"""Digital Lab Hybrid pilot: single Windows user, durable local outbox."""
import contextlib, datetime, json, os, re, secrets, sqlite3, threading, time, uuid
import urllib.request, urllib.error, urllib.parse, webbrowser
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
import protection

def check(ok, text='تحقق من البيانات المدخلة'):
    if not ok: raise ValueError(text)

def encode(obj):
    return json.dumps(obj,ensure_ascii=False,separators=(',',':')).encode()

def seal(obj):
    data=encode(obj)
    return b''.join(len(chunk).to_bytes(4,'little')+chunk for chunk in
        (protection.protect(data[i:i+48000]) for i in range(0,len(data),48000)))

def unseal(data):
    pos=0
    result=bytearray()
    while pos<len(data):
        n=int.from_bytes(data[pos:pos+4],'little')
        pos+=4
        check(0<n<=65536 and pos+n<=len(data))
        result.extend(protection.unprotect(data[pos:pos+n]))
        pos+=n
    return json.loads(result)

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*args):return None

def remote(url,path,data,token=None):
    headers={'Content-Type':'application/json','Accept':'application/json'}
    if token:headers['Authorization']='Bearer '+token
    req=urllib.request.Request(url+'/api/'+path,encode(data),headers)
    with urllib.request.build_opener(NoRedirect()).open(req,timeout=22) as res:
        return json.loads(res.read(32000000))

class Station:
    def __init__(self,root):
        self.path=root/'station.sqlite'
        self.sync_lock=threading.Lock()
        self.auth=threading.RLock()
        self.wake=threading.Event()
        self.message='بانتظار التفعيل'
        self.active=False
        self.token=None
        self.profile=None
        self.url=''
        with self.db() as db:
            db.execute('CREATE TABLE IF NOT EXISTS profile(id INTEGER PRIMARY KEY, data BLOB NOT NULL)')
            db.execute('CREATE TABLE IF NOT EXISTS queue(id TEXT PRIMARY KEY, data BLOB NOT NULL, status TEXT, receipt BLOB, note TEXT)')
            row=db.execute('SELECT data FROM profile WHERE id=1').fetchone()
            if row:
                item=unseal(row[0])
                self.profile=item['profile']
                self.url=item['url']
                self.token=item['token']
                self.message='توجد نسخة محلية • جارٍ التحقق'

    @contextlib.contextmanager
    def db(self):
        con=sqlite3.connect(self.path,timeout=10)
        try:
            con.execute('PRAGMA synchronous=FULL')
            with con:yield con
        finally:con.close()

    def valid(self):
        return bool(self.profile and self.profile['expires']>time.time() and self.token)

    def login(self,p):
        with self.sync_lock,self.auth:
            url=p['url'].strip().rstrip('/')
            check(re.fullmatch(r'https://[a-zA-Z0-9.-]+(:\d+)?',url) and (not self.url or self.url==url),'استخدم عنوان HTTPS الأصلي فقط')
            result=remote(url,'user/login',dict(email=p['email'].strip(),password=p['password']))
            token=result['token']
            profile=remote(url,'hybrid/bootstrap',{},token)
            if self.profile:
                check(all(profile[k]==self.profile[k] for k in ('lab_id','operator_id')),'هذه المحطة مرتبطة بحساب آخر')
            check(profile['expires']>time.time(),'راجع الاشتراك وساعة الجهاز')
            with self.db() as db:
                db.execute('REPLACE INTO profile VALUES(1,?)',(seal(dict(profile=profile,url=url,token=token)),))
            self.profile,self.token,self.url=profile,token,url
            self.message='تم تحديث البيانات'
            self.wake.set()

    def enqueue(self,p):
        with self.auth:
            check(self.valid(),'سجّل الدخول بالإنترنت لتجديد صلاحية المحطة')
            c=self.profile
            key=str(uuid.UUID(p['operation']))
            catalog={t['id']:t for t in c['tests']}
            lines=[]
            seen=set()
            for source in p['lines']:
                t=catalog[source['id']]
                check(t['id'] not in seen)
                seen.add(t['id'])
                v=source['result'].strip()
                check(not v or (len(v)<=30 and re.fullmatch(r'-?[0-9]+(\.[0-9]+)?',v)),'قيمة غير رقمية')
                lines.append(dict(t,result=v or None))
            paid=int(p['paid'])
            check(0<len(lines)<=100 and 0<=paid<=sum(t['price'] for t in lines),'راجع التحاليل والمبلغ المدفوع')
            check(not paid or p['method'] in [m['id'] for m in c['methods']],'اختر طريقة الدفع')
            if p.get('patient_id'):
                patient=next(x for x in c['patients'] if x['id']==p['patient_id'])
                info=dict(patient_id=patient['id'],code=str(patient['code'] or ''),name=patient['name'])
            else:
                name=p['name'].strip()
                check(2<=len(name)<=120 and 0<=int(p['age'])<=50000)
                check(not any(x['name']==name for x in c['patients']),'اسم موجود. راجع قائمة المرضى أولاً')
                info=dict(name=name,age=int(p['age']))
                for field,table in [('gender','genders'),('title','titles'),('age_unit','ages')]:
                    check(p[field] in [v['id'] for v in c[table]])
                    info[field]=p[field]
            body=dict(info,lines=lines,paid=paid,method=p['method'],currency=c['currency'],operation=key,
                      operator_id=c['operator_id'],lab_id=c['lab_id'])
            with self.db() as db:
                db.execute('BEGIN IMMEDIATE')
                old=db.execute('SELECT data FROM queue WHERE id=?',(key,)).fetchone()
                if old:
                    previous=unseal(old[0])
                    previous.pop('recorded')
                    check(body==previous,'المعرّف مستعمل. راجع سجل العمليات')
                    return key
                body['recorded']=time.strftime('%Y-%m-%dT%H:%M:%SZ',time.gmtime())
                db.execute("INSERT INTO queue VALUES(?,?,'pending',NULL,'')",(key,seal(body)))
            self.wake.set()
            return key

    def sync(self):
        with self.sync_lock:
            if not self.valid():return
            with self.db() as db:
                rows=db.execute("SELECT id,data FROM queue WHERE status='pending' ORDER BY rowid LIMIT 10").fetchall()
            for key,payload in rows:
                body=unseal(payload)
                self.message='المزامنة جارية'
                try:
                    receipt=remote(self.url,'hybrid/push',body,self.token)
                    check(all(str(receipt[x])==str(body[x]) for x in ('lab_id','operator_id','operation'))
                          and receipt['invoice_id'] and receipt['patient_id'] and receipt['barcode'])
                    check(not body.get('patient_id') or str(body['patient_id'])==str(receipt['patient_id']))
                except urllib.error.HTTPError as e:
                    if e.code in (409,422):
                        with self.db() as db:
                            db.execute("UPDATE queue SET status='review',note=? WHERE id=?",('تعارض أو بيانات مرفوضة • '+str(e.code),key))
                        continue
                    if e.code in (401,403):
                        with self.auth:
                            with self.db() as db:
                                db.execute('REPLACE INTO profile VALUES(1,?)',(seal(dict(profile=self.profile,url=self.url,token=None)),))
                            self.token=None
                        self.message='راجع التفعيل وسجّل الدخول'
                        return
                    raise
                with self.db() as db:
                    db.execute("UPDATE queue SET status='saved',receipt=?,note='' WHERE id=?",(seal(receipt),key))
                self.message='آخر تأكيد من السيرفر '+time.strftime('%H:%M:%S')
            if rows:self.message='انتهت المحاولة • راجع حالة كل فاتورة'

    def loop(self):
        while True:
            self.wake.wait(20)
            self.wake.clear()
            try:self.sync()
            except Exception:self.message='لم يتأكد الرفع • إعادة محاولة تلقائية خلال 20 ثانية'

    def action(self,path,p):
        if path=='login':self.login(p)
        if path=='save':return {'id':self.enqueue(p)}
        if path=='retry' and self.valid():
            with self.db() as db:db.execute("UPDATE queue SET status='pending' WHERE id=? AND status='review'",(p['id'],))
            self.wake.set()
        if path=='sync':self.wake.set()
        with self.auth:
            state=dict(url=self.url,valid=self.valid(),message=self.message)
            if not self.valid():return state
            if path in ('login','profile'):state['profile']=self.profile
            with self.db() as db:
                state['counts']=dict(db.execute('SELECT status,count(*) FROM queue GROUP BY status'))
                state['rows']=[]
                for data,status,receipt,note in db.execute("SELECT data,status,receipt,note FROM queue ORDER BY status='saved',rowid DESC LIMIT 100"):
                    state['rows'].append(dict(body=unseal(data),status=status,receipt=unseal(receipt) if receipt else None,note=note))
            return state

class Handler(BaseHTTPRequestHandler):
    def log_message(self,*args):pass
    def reply(self,body,mime='application/json',status=200):
        self.send_response(status)
        self.send_header('Content-Type',mime+'; charset=utf-8')
        self.send_header('Content-Length',str(len(body)))
        self.send_header('Cache-Control','no-store')
        self.send_header('Content-Security-Policy',"default-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'")
        self.send_header('X-Content-Type-Options','nosniff')
        self.end_headers()
        self.wfile.write(body)
    def do_GET(self):
        files={'/':('index.html','text/html'),'/station.js':('station.js','text/javascript'),'/style.css':('style.css','text/css')}
        if self.headers.get('Host')!=self.server.host or self.path not in files:return self.reply(b'',status=404)
        n,mime=files[self.path]
        self.reply(Path(__file__).with_name(n).read_bytes(),mime)
    def do_POST(self):
        if (self.headers.get('Host')!=self.server.host or self.headers.get('Origin')!='http://'+self.server.host
          or not secrets.compare_digest(self.headers.get('X-Session',''),self.server.secret)):
            return self.reply(b'',status=403)
        try:
            n=int(self.headers['Content-Length'])
            check(0<n<=100000)
            payload=json.loads(self.rfile.read(n))
            result=self.server.station.action(self.path[1:],payload)
        except urllib.error.HTTPError as e:result={'error':'راجع بيانات الدخول وصلاحيات Hybrid ونشر التحديث • HTTP '+str(e.code)}
        except ValueError as e:result={'error':str(e)[:160]}
        except Exception:result={'error':'تعذّر تنفيذ الطلب. تحقق من الاتصال وسجل العمليات.'}
        self.reply(encode(result))

if __name__=='__main__':
    import msvcrt,sys,tempfile
    root=Path(os.environ['LOCALAPPDATA'])/'DigitalLab'/'HybridPilot'
    demo='--demo' in sys.argv
    if demo:
        sandbox=tempfile.TemporaryDirectory()
        root=Path(sandbox.name)
    root.mkdir(parents=True,exist_ok=True)
    with (root/'station.lock').open('a+b') as lock:
        lock.seek(0)
        msvcrt.locking(lock.fileno(),msvcrt.LK_NBLCK,1)
        with ThreadingHTTPServer(('127.0.0.1',0),Handler) as server:
            server.host='127.0.0.1:'+str(server.server_port)
            server.secret=secrets.token_urlsafe(32)
            server.station=Station(root)
            if demo:
                st=server.station
                st.token='demo'
                st.url='demo'
                st.message='محاكاة محلية • لا رفع للسيرفر • لا تدخل بيانات حقيقية'
                st.profile=dict(lab='مختبر تجريبي',operator='عرض فقط',operator_id=1,lab_id=1,currency='IQD',
                    expires=time.time()+3600,patients=[dict(id=1,name='مريض تجريبي',code='TEST-01')],
                    tests=[dict(id=1,name='TSH',price=10000,unit='mIU/L'),dict(id=2,name='Calcium',price=5000,unit='mg/dL')],
                    titles=[dict(id=1,name='السيد'),dict(id=2,name='السيدة')],genders=[dict(id=1,name='ذكر'),dict(id=2,name='أنثى')],
                    ages=[dict(id=1,name='سنة')],methods=[dict(id=1,name='نقداً')])
            else:
                threading.Thread(target=server.station.loop,daemon=True).start()
            def open_ui():
                while True:
                    webbrowser.open('http://'+server.host+'/#'+server.secret)
                    input('Digital Lab Hybrid | Keep open. Enter: reopen | Ctrl+C: stop\n')
            threading.Thread(target=open_ui,daemon=True).start()
            try:server.serve_forever()
            except KeyboardInterrupt:pass