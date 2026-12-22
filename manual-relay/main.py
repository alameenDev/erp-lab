"""Windows receipt queue. No credentials, raw observations or patient identifiers are returned to the browser."""
import json, os, secrets, sys, threading, time, webbrowser, re
import urllib.request, urllib.error
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from hub import (BC, FA, DH, DEFAULTS, NAMES, Listener, Inbox, Redirect, compact,
                 ensure, origin, clean_config, error_text, now)

FIELDS = ('client_id','raw','sample','name','value','unit','flags','reference_range',
          'received','line','occurrence','batch_hash','checksum_verified')


def deliver(cfg, k, items):
    payload = compact(dict(lab_id=cfg['lab_id'], device_id=cfg['device_id'], adapter=k, items=items))
    req = urllib.request.Request(cfg['url']+'/api/device/manual-results', data=payload,
        headers={'Content-Type':'application/json','Accept':'application/json','X-Device-Token':cfg['token']})
    try:
        with urllib.request.build_opener(Redirect()).open(req, timeout=18) as reply:
            result = json.loads(reply.read(100000))
    except urllib.error.HTTPError as e:
        hint = {401:'تحقق من مفتاح الجهاز',403:'تحقق من المختبر ورقم الجهاز والاشتراك',404:'تحديث الويب غير منشور أو الرابط خطأ',
                409:'تأكد من تفعيل الاختيار اليدوي وموديل الجهاز',422:'راجع تنسيق الرسالة',429:'انتظر انتهاء حد الطلبات'}
        raise ValueError(f'HTTP {e.code} · '+hint.get(e.code,'تعذر تأكيد الاستلام')) from None
    except (OSError, ValueError):
        raise ValueError('تعذر التحقق من رد الموقع، افحص الشبكة والرابط وشهادة HTTPS') from None
    ensure(result.get('protocol')=='manual-v1' and result.get('device_id')==cfg['device_id']
           and result.get('lab_id')==cfg['lab_id'], 'لم يتطابق المختبر أو الجهاز مع الرد')
    receipts = result['receipts']
    ensure(len(receipts)==len(items) and all(r['client_id']==i['client_id'] and type(r['id']) is int
           and r['id']>0 and type(r['held']) is bool for r,i in zip(receipts,items)), 'لم يتم تأكيد جميع النتائج')
    return result


class Station:
    def __init__(self, path, demo=False):
        self.db = Inbox(path,demo)
        self.listeners = {k:Listener(k,self.db,lambda *args:None) for k in NAMES}
        self.cfg = {k:self.db.get(k,{}) for k in NAMES}
        self.messages = {k:'بانتظار أول إرسال' for k in NAMES}
        self.locks = {k:threading.Lock() for k in NAMES}
        self.terminate = False
        if not demo:
            for k in NAMES:
                if self.cfg[k].get('active'):
                    self.listeners[k].start(self.cfg[k]['transport'])
                threading.Thread(target=self.worker,args=(k,),daemon=True).start()

    def send(self,k):
        cfg = self.cfg[k]
        with self.db.db() as db:
            rows = db.execute("SELECT fid,stamp,data FROM readings WHERE kind=? AND state='Local' ORDER BY rowid LIMIT ?",
                              (k,40 if k==BC else 1)).fetchall()
        if not rows:return False
        items = []
        for fid,stamp,blob in rows:
            data = self.db.decode(blob)
            data['received'] = stamp
            items.append({key:data[key] for key in FIELDS if key in data})
        reply = deliver(cfg,k,items)
        with self.db.db() as db:
            for r in reply['receipts']:
                state = 'Review' if r['held'] else 'Stored'
                db.execute("UPDATE readings SET state=?,receipt=? WHERE fid=? AND kind=? AND state='Local'",
                           (state,r['id'],r['client_id'],k))
        held = sum(r['held'] for r in reply['receipts'])
        self.messages[k] = f"{now()} · حفظ الموقع {len(items)} · للمراجعة {held} · #{reply['receipts'][-1]['id']}"
        self.db.log(k,self.messages[k])
        return True

    def worker(self,k):
        while not self.terminate:
            delay = 1
            try:
                with self.locks[k]:
                    if self.cfg[k].get('active'):
                        self.send(k)
            except Exception as e:
                delay = 15
                message = error_text(e)+' · محفوظ محلياً، محاولة أخرى بعد 15 ثانية'
                if self.messages[k]!=message:
                    self.messages[k]=message
                    try:self.db.log(k,message,'error')
                    except Exception:pass
            time.sleep(delay)

    def action(self,name,p):
        if name=='exit':
            self.terminate=True
            return True
        if name=='status':
            out=[]
            for k,s in self.listeners.items():
                cfg=self.cfg[k]
                with self.db.db() as db:
                    counts=dict(db.execute('SELECT state,count(*) FROM readings WHERE kind=? GROUP BY state',(k,)))
                out.append(dict(k=k,name=NAMES[k],transport=cfg.get('transport',DEFAULTS[k]),
                    url=cfg.get('url',''),device_id=cfg.get('device_id',''),lab_id=cfg.get('lab_id',''),
                    active=cfg.get('active',False),site=cfg.get('site',''),live=s.live,status=s.status,
                    stats=s.snapshot(),failure=s.failure,counts=counts,upload=self.messages[k],logs=self.db.events(k)[:12]))
            return out
        k=p['k']
        ensure(k in NAMES,'Unknown device')
        s=self.listeners[k]
        with self.locks[k]:
            cfg=self.cfg[k]
            if name=='stop':
                s.close()
                self.cfg[k]=dict(cfg,active=False)
                self.db.put(k,self.cfg[k])
                return True
            if name=='test':
                ensure(s.live,'شغّل المستقبل أولاً')
                s.begin_check()
                return True
            ensure(name=='start' and not s.live,'أوقف المستقبل الحالي قبل تغيير الإعدادات')
            url=origin(p['url'])
            did,lab=int(p['device_id']),int(p['lab_id'])
            token=p['token'].strip()
            same=(cfg.get('url'),cfg.get('device_id'),cfg.get('lab_id'))==(url,did,lab)
            if not token and same:token=cfg['token']
            ensure(did>0 and lab>0 and re.fullmatch('[a-fA-F0-9]{64}',token),'تحقق من أرقام المختبر والجهاز ومفتاح API')
            if not same:
                with self.db.db() as db:
                    ensure(not db.execute('SELECT 1 FROM readings WHERE kind=? LIMIT 1',(k,)).fetchone(),
                           'لا يمكن تغيير وجهة سجل موجود. استخدم حساب Windows مستقلاً لجهاز آخر.')
            new=dict(transport=clean_config(k,p['transport']),device_id=did,lab_id=lab,token=token,url=url,active=True)
            profile=deliver(new,k,[])
            new['site']=profile['lab']+' • '+profile['device']
            self.db.put(k,new)
            self.cfg[k]=new
            self.messages[k]='تم التحقق من الخادم · '+new['site']
            s.start(new['transport'])
            return True

class Handler(BaseHTTPRequestHandler):
    def log_message(self,*a):pass
    def valid(self):return self.headers.get('Host')==self.server.local
    def reply(self,body,mime='application/json; charset=utf-8',status=200):
        self.send_response(status)
        self.send_header('Content-Type',mime)
        self.send_header('Content-Length',str(len(body)))
        self.send_header('Content-Security-Policy',"default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src data: 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'")
        self.send_header('Cache-Control','no-store')
        self.send_header('X-Content-Type-Options','nosniff')
        self.send_header('Referrer-Policy','no-referrer')
        self.end_headers()
        self.wfile.write(body)
    def do_GET(self):
        files={'/':('index.html','text/html'),'/app.js':('app.js','text/javascript'),'/ui.css':('ui.css','text/css')}
        if not self.valid() or self.path not in files:return self.reply(b'',status=404)
        file,mime=files[self.path]
        self.reply(Path(__file__).with_name(file).read_bytes(),mime+'; charset=utf-8')
    def do_POST(self):
        if (not self.valid() or self.headers.get('Origin')!='http://'+self.server.local or
            not secrets.compare_digest(self.headers.get('X-Station',''),self.server.key)):
            return self.reply(b'',status=403)
        try:
            n=int(self.headers['Content-Length'])
            ensure(0<n<=128000,'Request too large')
            obj=json.loads(self.rfile.read(n))
            result=self.server.station.action(self.path[1:],obj)
            body=compact({'data':result})
        except Exception as e:body=compact({'error':error_text(e)})
        self.reply(body)
        if self.server.station.terminate:threading.Thread(target=self.server.shutdown,daemon=True).start()

def open_station(station):
    with ThreadingHTTPServer(('127.0.0.1',0),Handler) as server:
        server.local='127.0.0.1:'+str(server.server_port)
        server.key=secrets.token_urlsafe(32)
        server.station=station
        url='http://'+server.local+'/#'+server.key
        print('Digital Lab  /  MANUAL RELAY  •  Use Exit in the app to stop all listeners.')
        print('Press Enter here to reopen the local dashboard. Keep this window open.',flush=True)
        def reopen():
            while not station.terminate:
                if not webbrowser.open(url):print('No default browser. Local link for this PC only:',url,flush=True)
                try:input()
                except EOFError:break
        threading.Thread(target=reopen,daemon=True).start()
        try:server.serve_forever(.25)
        except KeyboardInterrupt:pass
        finally:
            station.terminate=True
            for s in station.listeners.values():s.close()
            for s in station.listeners.values():
                if s.worker:s.worker.join(5)

if __name__=='__main__':
    folder=Path(os.environ['LOCALAPPDATA'])/'DigitalLab'/'ManualRelay'
    folder.mkdir(parents=True,exist_ok=True)
    import msvcrt
    with (folder/'station.lock').open('a+b') as f:
        f.seek(0)
        try:msvcrt.locking(f.fileno(),msvcrt.LK_NBLCK,1)
        except OSError:sys.exit('Manual Relay is running. Press Enter in the existing Manual Relay window.')
        open_station(Station(folder))
