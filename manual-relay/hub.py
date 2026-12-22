"""Digital Lab Hub | Local, transactional instrument inbox for three independent receivers."""
import base64
import contextlib
import hashlib
import ipaddress
import json
import os
import re
import socket
import sqlite3
import struct
import sys
import threading
import time
import urllib.request
import urllib.parse
import urllib.error
import uuid
from datetime import datetime
from pathlib import Path

import chem, dh3x, fa, images, np21h, protection

BC,FA,DH='bioline_bc230','genrui_fa50','madina_dh3x'
NAMES={BC:'Bioline BC 230 Plus',FA:'Genrui FA50',DH:'Dymind DH3x'}
DEFAULTS={
    BC:dict(port='COM4',idle=20,session=300,limit=16),
    FA:dict(bind='0.0.0.0',peer='192.168.3.175',port=8080,idle=120),
    DH:dict(bind='0.0.0.0',peer='192.168.3.170',port=5600,idle=120)}
def ensure(ok,why):
    if not ok: raise ValueError(why)

def compact(value):
    return json.dumps(value,ensure_ascii=False,separators=(',',':')).encode()

def now():
    return datetime.now().strftime('%Y-%m-%d %H:%M:%S')

def stamp(s):
    if re.fullmatch(r'\d{14}',s):
        return f'{s[:4]}-{s[4:6]}-{s[6:8]} {s[8:10]}:{s[10:12]}:{s[12:14]}'
    return s or '—'

def unit(kind,u):
    return chem.key('',u)[1] if kind==BC else u.strip()

def pair(kind,r):
    return fa.norm(r['name']),unit(kind,r['unit'])

def protect(data,demo):
    if demo: return data
    out=bytearray()
    for i in range(0,len(data),48000):
        block=protection.protect(data[i:i+48000])
        out+=struct.pack('<I',len(block))+block
    return bytes(out)

def unprotect(data,demo):
    if demo:return data
    out=bytearray()
    while data:
        n,=struct.unpack_from('<I',data)
        ensure(0<n<=65536 and len(data)>=n+4,'ملف محلي غير مكتمل')
        out+=protection.unprotect(data[4:4+n])
        data=data[4+n:]
    return bytes(out)

def normalize(kind,raw):
    ensure(len(raw)<=65535,'HL7 exceeds 65,535 bytes')
    ensure(raw.endswith(b'\r') and raw.count(b'MSH|')==1 and not re.search(rb'[\x00-\x0c\x0e-\x1f]',raw),'Invalid or incomplete HL7')
    text=raw.decode('utf-8')
    if kind==DH:
        obs,pics=images.inspect_result(raw)
        header=dh3x.header(raw)
        analysis=next(line.split('|')[7] for line in text.split('\r') if line.startswith('OBR|'))
        msg=[]
        note=dh3x.review_note(text)
        if note:msg.append(note)
        if len(obs)!=21:msg.append(f'عدد قيم CBC هو {len(obs)} من 21')
        if any(not re.fullmatch(r'[+-]?(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)',o['value']) for o in obs):
            msg.append('قيمة CBC غير رقمية')
        if len(pics)!=3:msg.append('هستوغرام ناقص أو تالف: '+', '.join(sorted({'WBC','RBC','PLT'}-pics.keys())))
        if header[10]!='P' or any(o['status']!='F' for o in obs):msg.append('وضع تجريبي أو نتيجة غير نهائية')
        return [dict(client_id=np21h.identity(raw),raw=text,sample=obs[0]['accession'],name='CBC',
            value=str(len(obs)),unit='panel',flags='',date=stamp(analysis),images=len(pics),hold=' · '.join(msg))]
    head,parsed=fa.parse(raw)
    ensure(head[1]=='^~\\&' and head[9].strip(),'Invalid FA50 control ID')
    rows=[]
    for r in parsed:
        fields=[r[x] for x in ('sample_id','sample_number','test_name','test_time','value','unit','sample_type',
                               'device_flag','device_reference','measurement_range')]
        rows.append(dict(client_id=chem.digest(compact([FA,*fields])),raw=text,sample=r['sample_id'].strip(),
            name=r['test_name'],value=r['value'],unit=r['unit'],flags=r['device_flag'],date=stamp(r['test_time']),
            note='Sample No: '+str(r['sample_number']) if r['sample_number'] else '',
            reference_range='' if r['device_reference']=='0-0' else r['device_reference'],
            hold='' if head[10]=='P' and r['unit'].strip() else 'وضع تجريبي أو وحدة ناقصة'))
    return rows

class Inbox:
    def __init__(self,root,demo=False):
        self.root=Path(root)
        self.root.mkdir(parents=True,exist_ok=True)
        self.demo=demo
        self.mutex=threading.RLock()
        with self.db() as db:
            db.executescript("""
                CREATE TABLE IF NOT EXISTS captures(hash TEXT PRIMARY KEY,kind TEXT,stamp TEXT,data BLOB);
                CREATE TABLE IF NOT EXISTS readings(fid TEXT PRIMARY KEY,kind TEXT,stamp TEXT,data BLOB,state TEXT,job TEXT,receipt INTEGER);
                CREATE TABLE IF NOT EXISTS jobs(uid TEXT PRIMARY KEY,stamp TEXT,body BLOB,status TEXT,n INTEGER);
                CREATE TABLE IF NOT EXISTS events(kind TEXT,stamp TEXT,level TEXT,detail TEXT);
                CREATE TABLE IF NOT EXISTS config(key TEXT PRIMARY KEY,data BLOB);
            """)
            self.rows={}
            for fid,k,t,blob,state,job,rid in db.execute('SELECT fid,kind,stamp,NULL,state,job,receipt FROM readings ORDER BY rowid DESC'):
                self.rows[fid]=dict(adapter=k)
    @contextlib.contextmanager
    def db(self):
        with self.mutex:
            db=sqlite3.connect(self.root/'station.sqlite',timeout=12)
            try:
                db.execute('PRAGMA synchronous=FULL')
                db.execute('BEGIN IMMEDIATE')
                yield db
                db.commit()
            finally:db.close()
    def encode(self,x):return protect(compact(x),self.demo)
    def decode(self,x):return json.loads(unprotect(x,self.demo))
    def get(self,k,default=None):
        with self.db() as db:
            val=db.execute('SELECT data FROM config WHERE key=?',(k,)).fetchone()
            return self.decode(val[0]) if val else default
    def put(self,k,v):
        with self.db() as db:db.execute('INSERT OR REPLACE INTO config VALUES (?,?)',(k,self.encode(v)))
    def log(self,k,msg,level='info'):
        with self.db() as db:
            db.execute('INSERT INTO events VALUES (?,?,?,?)',(k,now(),level,msg))
    def events(self,k):
        with self.db() as db:
            return db.execute("SELECT * FROM events WHERE ?='' OR kind=? ORDER BY rowid DESC LIMIT 180",(k,k)).fetchall()
    def archive(self,name,data,kind=BC):
        with self.db() as db:
            db.execute('INSERT OR IGNORE INTO captures VALUES (?,?,?,?)',(name,kind,now(),protect(data,self.demo)))
    def capture(self,data):
        return self.accept(BC,data)
    def accept(self,k,data):
        with self.mutex:
            return self._accept(k,data)
    def _accept(self,k,data):
        digest=chem.digest(data)
        with self.db() as db:
            if db.execute('SELECT 1 FROM captures WHERE hash=? AND kind=?',(digest,k)).fetchone():
                return None
        issues=[]
        try:
            if k==BC:
                rows,issues=chem.parse(data)
                for r in rows:
                    r.update(sample=r.pop('pid'),flags=r.pop('flag'),batch_hash=digest,checksum_verified=True,hold='')
                ensure(len(rows)<=100000,'Too many rows')
            else:rows=normalize(k,data)
            ensure(rows,'لا توجد قراءات قابلة للحفظ. راجع محتوى الملف ونوع الجهاز.')
        except Exception:
            self.archive('held-'+k+'-'+digest,data,k)
            raise
        with self.mutex:
            t=now()
            added={}
            prior={f for f,r in self.rows.items() if r['adapter']==k}
            ids={r['client_id'] for r in rows}
            changed=bool(prior-ids)
            with self.db() as db:
                db.execute('INSERT OR IGNORE INTO captures VALUES (?,?,?,?)',(digest,k,t,protect(data,self.demo)))
                for r in rows:
                    fid=r['client_id']
                    if fid in prior or fid in added:continue
                    if k==BC:
                        r['note']='Baseline' if not prior else ('History changed' if changed else 'New')
                        if r['occurrence']>1:r['note']='Duplicate?'
                    db.execute("INSERT INTO readings VALUES (?,?,?,?,'Local',NULL,NULL)",(fid,k,t,self.encode(r)))
                    added[fid]=dict(r,adapter=k,received=t,state='Local',receipt=None)
                for line,reason in issues[:200]:
                    db.execute('INSERT INTO events VALUES (?,?,?,?)',(k,t,'warn',f'Line {line}: {reason}'))
            self.rows.update({fid:{'adapter':k} for fid in added})
        reasons=list(dict.fromkeys(r['hold'] for r in added.values() if r.get('hold')))
        held=sum(bool(r.get('hold')) for r in added.values())
        if issues:reasons.append('سطور غير مقبولة في ملف الكيمياء؛ راجع السجل')
        return len(added)-held,len(rows)-len(added),len(issues)+held,'، '.join(reasons[:2])
def clean_config(k,opt):
    if k==BC:
        p=opt['port'].strip().upper()
        ensure(re.fullmatch(r'COM[1-9]\d{0,3}',p),'اختر منفذ COM الصحيح')
        i,s,limit=(int(opt[x]) for x in ('idle','session','limit'))
        ensure(5<=i<=90 and 60<=s<=600 and 1<=limit<=16,'تحقق من حدود مهلة USB وحجم الملف')
        return dict(port=p,idle=i,session=s,limit=limit)
    try:host,peer=(ipaddress.IPv4Address(opt[x].strip()) for x in ('bind','peer'))
    except ValueError:raise ValueError('أدخل IPv4 للحاسبة والجهاز') from None
    port,idle=int(opt['port']),int(opt['idle'])
    ensure(1<=port<=65535 and 5<=idle<=600 and not peer.is_unspecified and not peer.is_multicast and host!=peer,
           'تحقق من عنوان الجهاز والمنفذ والمهلة')
    return dict(bind=str(host),peer=str(peer),port=port,idle=idle)

def error_text(e):
    n=getattr(e,'winerror',None) or getattr(e,'errno',None)
    if n in (10054,104):return 'قطع الجهاز اتصال الشبكة. تأكد من إعدادات LIS ثم أعد إرسال النتيجة.'
    if n in (10053,103):return 'توقّف اتصال الشبكة محلياً. تحقق من كارت الشبكة.'
    if n in (10060,110):return 'انتهت مهلة الاتصال. افحص الكابل وإعدادات الشبكة.'
    if n in (10048,98):return 'المنفذ مستخدم. أوقف المستقبل القديم أو غيّر المنفذ بالطرفين.'
    if n in (10049,99):return 'عنوان الاستماع غير موجود بالحاسبة. تحقق من IP كارت الشبكة.'
    if n in (5,13,10013) or 'PermissionError' in str(e):return 'الدخول للمنفذ مرفوض أو المنفذ محجوز لبرنامج آخر.'
    if n in (2,3) or 'FileNotFoundError' in str(e):return 'لم يظهر منفذ USB. افحص الكيبل واسم COM.'
    if isinstance(e,UnicodeError):return 'ترميز النص غير مدعوم في رسالة الجهاز'
    if 'Windows could not protect' in str(e):return 'تعذرت حماية الملف محلياً. تحقق من حساب Windows ومساحة التخزين.'
    if 'Incomplete handshake' in str(e):return 'لم يكتمل رد 5B FA. تحقق من منفذ USB.'
    if 'Write timeout' in str(e):return 'انتهت مهلة الرد على الجهاز عبر USB.'
    if isinstance(e,(ValueError,TimeoutError)):
        hints={'Checksum mismatch; restart listener':'فشل فحص سلامة البيانات. افحص كابل USB ثم أعد التشغيل والإرسال.',
               'Invalid length; restart listener':'طول ملف USB غير صالح. أعد التشغيل وتأكد من اختيار SEND RESULTS.',
               'Incomplete transfer; restart listener':'انقطع نقل USB قبل اكتمال الملف. أعد التشغيل والإرسال.',
               'Incomplete MLLP: timeout':'لم تصل نهاية الرسالة خلال المهلة. أعد الإرسال.',
               'HL7 exceeds 65,535 bytes':'تجاوزت الرسالة حد 65,535 بايت. حُفظت للمراجعة دون اعتماد.',
               'Not a supported Genrui FA50 ORU message':'نوع الرسالة أو الجهاز غير مطابق لـ FA50 • مطلوب ORU^R01 / 2.3.1',
               'Expected a Dymind DH3x HL7 2.3.1 header':'رأس الرسالة لا يطابق DH3x / Dymind / 2.3.1',
               'Invalid or incomplete HL7':'رسالة HL7 غير مكتملة أو تحتوي رموز تحكم غير مدعومة',
               'Incomplete OBR or OBX':'حقول طلب الفحص أو النتيجة ناقصة في رسالة FA50',
               'Missing OBR, test name or result':'لم يصل طلب الفحص أو اسمه أو قيمته',
               'OBR and OBX test names differ; manual review required':'اسم الفحص في الطلب مختلف عن النتيجة. راجع الرسالة.',
               'Invalid sample ID in OBR-3':'باركود العينة مفقود أو غير صالح في OBR-3',
               'No OBX results':'رسالة FA50 لا تتضمن نتائج OBX',
               'Expected a single automated count':'مطلوب طلب CBC واحد برمز 01001',
               'Expected a complete ORU^R01 result':'اختر إرسال نتيجة كاملة ORU^R01 من جهاز CBC',
               'No DH3x results':'لم تصل قياسات CBC المعروفة',
               'Truncated OBX':'سطر نتيجة CBC ناقص',
               'Inconsistent or repeated CBC measurement':'قياس CBC متكرر أو غير مطابق للكود',
               'Unrecognized BC230 header':'تنسيق ملف الكيمياء غير معروف. استخدم SEND RESULTS'}
        return hints.get(str(e),str(e)[:320])
    if isinstance(e,sqlite3.Error):return 'تعذّر الحفظ المحلي • افحص مساحة القرص وصلاحيات المجلد • '+type(e).__name__
    return f'{type(e).__name__} ({n or "-"}) — Check connection and settings'

class Listener:
    def __init__(self,k,db,publish):
        self.k,self.db,self.publish=k,db,publish
        self.stop=threading.Event()
        self.status='Stopped'
        self.last='—'
        self.failure=''
        self.worker=None
        self.guard=threading.RLock()
        self.clients=set()
        self.reset_stats()
    def reset_stats(self):
        self.last='—'
        self.check=None
        self.stats=dict(mismatch=0,blocked='—',progress='',lastNew='—',rx=0,tx=0,sessions=0,frames=0,new=0,replays=0,rejected=0,held=0,
                        sender='—',lastRx='—',ack='—',outcome='—',started=now(),lastEvent='—')
    def snapshot(self):
        with self.guard:
            return dict(self.stats,active=len(self.clients),check=self.check_state())
    def begin_check(self):
        with self.guard:
            self.check=dict(base=self.stats.copy(),start=time.monotonic(),when=now(),end=None)
    def check_state(self):
        q=self.check
        if not q:return None
        if q['end']:return q['end']
        d={x:self.stats[x]-q['base'][x] for x in ('rx','tx','frames','sessions','mismatch','rejected')}
        left=max(0,120-int(time.monotonic()-q['start']))
        state=dict(**d,left=left,when=q['when'],result='waiting',text='')
        if self.status in ('Error','Stopped','Stopping'):
            state.update(result='error',text=self.failure or 'توقف الاستقبال أثناء الفحص')
        elif d['mismatch'] and not d['rx']:
            state.update(text='رُفض اتصال من '+self.stats['blocked']+' • المسموح '+self.cfg['peer'])
        elif d['rejected']:
            state.update(text=self.failure or 'تعذر قبول الرسالة. راجع السجل.')
        elif d['frames']:
            note=self.stats['outcome']
            state.update(text=note if note.startswith(('وصل ACK','طلب ORM')) else 'وصل إطار. ننتظر نتيجة جديدة مكتملة ونجاح الحفظ والرد.')
        elif d['rx']:
            state.update(text=('بانتظار اكتمال ملف USB وفحص سلامته' if d['sessions'] else 'وصلت بيانات دون مصافحة B5 AF') if self.k==BC else 'بانتظار اكتمال إطار HL7 / MLLP')
        elif self.k==BC:state.update(text='أرسل SEND RESULTS الآن. إن بقي RX صفراً طابق منفذ COM وأغلق BiolineUtils.')
        elif self.clients or d['sessions']:state.update(text='حصل اتصال دون بيانات جديدة. أرسل نتيجة ORU من الجهاز الآن.')
        else:state.update(text='أرسل نتيجة الآن. إن لم يتصل الجهاز طابق IP الحاسبة ومنفذ LIS وافحص الجدار الناري.')
        if not left and state['result']=='waiting':
            state.update(result='timeout',text='انتهت المهلة دون تأكيد نتيجة جديدة. '+state['text'])
        if state['result']!='waiting':q['end']=state
        return state
    def finish_check(self,started,summary):
        with self.guard:
            if not self.check or started<self.check['start']:return
            state=self.check_state()
            if state['result']!='waiting':return
            state.update(result=summary[0],text=summary[1])
            self.check['end']=state
    def add(self,**fields):
        with self.guard:
            for k,v in fields.items():self.stats[k]+=v
    def mark(self,**fields):
        with self.guard:self.stats.update(fields)
    def wire(self,n):
        self.add(rx=n)
        self.mark(lastRx=now())
    def saved(self,result):
        self.last=now()
        new,repeat,held,reason=result if result is not None else (0,1,0,'')
        self.add(new=new,replays=repeat,held=held)
        if new:self.mark(lastNew=self.last)
        msg=f'حفظ محلي: {new} جديد • {repeat} مكرر • {held} للمراجعة'
        if not new and not held:msg='وصلت نسخة مكررة • لم تُضف مرة ثانية'
        if reason:msg+=' • '+reason
        self.mark(outcome=msg,progress='')
        outcome='held' if held else 'saved' if new else 'duplicate'
        self.failure=''
        self.tell(msg,'verified' if outcome=='saved' else 'warn')
        return outcome,msg
    def respond(self,conn,data,code):
        conn.sendall(data)
        self.add(tx=len(data))
        self.mark(ack=code+' • '+now())
        self.tell('تم إرسال الرد '+code+(' • تم الحفظ محلياً' if code=='AA' else ' • لم تُعتمد كقراءة'),'info')
    @property
    def live(self):return self.worker is not None and self.worker.is_alive()
    def tell(self,msg,level='info',state=None):
        if state:self.status=state
        if level!='progress':self.mark(lastEvent=msg)
        if level=='error':self.add(rejected=1)
        if level=='error':self.failure=msg
        elif level=='verified':self.failure=''
        if level=='progress':self.mark(progress=msg)
        else:
            try:self.db.log(self.k,msg,level)
            except sqlite3.Error:
                self.failure='تعذر تسجيل الحدث محلياً. تحقق من القرص وقاعدة البيانات.'
                self.add(rejected=1)
        self.publish(self.k,msg,level)
    def start(self,cfg):
        ensure(not self.live,'المستقبل يعمل مسبقاً')
        self.cfg=clean_config(self.k,cfg)
        self.stop.clear()
        self.reset_stats()
        self.failure=''
        self.status='Starting'
        self.worker=threading.Thread(target=self.run,daemon=True)
        self.worker.start()
    def close(self):
        self.stop.set()
        if self.live:self.status='Stopping'
    def run(self):
        try:
            if self.k==BC:
                first=firstbyte=0
                def usb(kind,msg):
                    nonlocal first,firstbyte
                    if kind=='rx':
                        firstbyte=time.monotonic()
                        return self.wire(msg)
                    if kind=='tx':return self.add(tx=msg)
                    if kind=='verified':
                        self.status='Listening'
                        self.add(frames=1)
                        return self.finish_check(first,self.saved(msg))
                    if msg.startswith('RX B5'):
                        first=firstbyte
                        self.mark(ack='5B FA • '+now())
                        self.add(sessions=1)
                    status='Receiving' if kind=='progress' or msg.startswith('RX B5') else 'Listening'
                    self.tell(msg,kind,status)
                chem.receive(self.cfg['port'],[self.cfg[x] for x in ('idle','session','limit')],self.stop,self.db,usb)
            else:self.network()
        except Exception as e:
            self.tell(error_text(e),'error','Error')
        finally:
            if self.status!='Error':self.tell('توقف الاستقبال','info','Stopped')
    def network(self):
        opt=self.cfg
        with socket.socket() as srv:
            if os.name=='nt':srv.setsockopt(socket.SOL_SOCKET,socket.SO_EXCLUSIVEADDRUSE,1)
            else:srv.setsockopt(socket.SOL_SOCKET,socket.SO_REUSEADDR,1)
            srv.settimeout(.35)
            srv.bind((opt['bind'],opt['port']))
            srv.listen(8)
            self.tell(f"منفذ الاستقبال مفتوح {opt['bind']}:{opt['port']} • بانتظار {opt['peer']}",state='Listening')
            workers=[]
            try:
                while not self.stop.is_set():
                    try:conn,addr=srv.accept()
                    except socket.timeout:continue
                    self.mark(sender=addr[0])
                    if addr[0]!=opt['peer']:
                        conn.close()
                        self.mark(blocked=addr[0])
                        self.add(mismatch=1)
                        self.tell(f"رفض IP {addr[0]} • المتوقع {opt['peer']} • راجع عنوان الجهاز في الإعدادات",'error')
                        continue
                    workers=[w for w in workers if w.is_alive()]
                    if len(workers)>=6:
                        conn.close()
                        self.tell('جلسات متزامنة كثيرة. راجع اتصال الجهاز.','error')
                        continue
                    worker=threading.Thread(target=self.session,args=(conn,addr),daemon=True)
                    worker.start()
                    workers.append(worker)
            finally:
                self.stop.set()
                for worker in workers:worker.join()
    def session(self,conn,addr):
        with conn:
            with self.guard:
                self.clients.add(conn)
                self.add(sessions=1)
                self.status='Connected'
            try:
                self.tell(f'اتصال من {addr[0]}:{addr[1]} إلى {conn.getsockname()[0]} • بانتظار الرسالة')
                self.read(conn)
            except Exception as e:self.tell(error_text(e),'error')
            finally:
                with self.guard:
                    self.clients.discard(conn)
                    self.status='Connected' if self.clients else 'Listening'
                self.tell(f'انتهت الجلسة {addr[1]} • المنفذ مستمر بالاستماع')
    def read(self,conn):
        conn.settimeout(.4)
        f=fa.Framer()
        last=time.monotonic()
        received=0
        frame_started=0
        try:
            while not self.stop.is_set():
                try:chunk=conn.recv(32768)
                except socket.timeout:
                    if f.buf and time.monotonic()-last>self.cfg['idle']:raise TimeoutError('Incomplete MLLP: timeout')
                    continue
                if not chunk:
                    if received==0:self.tell('اتصل الجهاز ثم أغلق الاتصال دون إرسال بيانات. تحقق من Send Results ووضع LIS.','warn')
                    return
                last=time.monotonic()
                if not received:self.tell(f'أول بيانات من الجهاز • {len(chunk)} بايت')
                received+=len(chunk)
                self.wire(len(chunk))
                if not f.buf and b'\x0b' not in chunk:
                    self.tell('وصلت بيانات بلا بداية MLLP • تأكد من HL7 MLLP على الجهاز','error')
                begun=frame_started if f.buf else last
                frames=f.feed(chunk)
                if frames:frame_started=last
                elif f.buf:frame_started=begun
                for index,raw in enumerate(frames):
                    started=last if index else begun
                    self.add(frames=1)
                    self.tell(f'اكتمل إطار MLLP • {len(raw)} بايت')
                    if self.k==DH:
                        try:typ=dh3x.header(raw)[8]
                        except ValueError as e:
                            self.db.archive('held-'+self.k+'-'+chem.digest(raw),raw,self.k)
                            self.tell(error_text(e),'error')
                            continue
                        if typ.startswith('ACK'):
                            self.mark(outcome='وصل ACK فقط • بانتظار نتيجة ORU')
                            self.tell('وصل ACK فقط • لا يحتوي نتيجة','warn')
                            continue
                        if typ=='ORM^O01':
                            self.respond(conn,dh3x.reply(raw,'AR','Results only'),'AR')
                            self.mark(outcome='طلب ORM فقط • اختر إرسال النتائج ORU')
                            self.tell('وصل طلب ORM فقط. اختر إرسال نتائج ORU.','warn')
                            continue
                    try:
                        result=self.db.accept(self.k,raw)
                    except ValueError as e:
                        self.tell(error_text(e),'error')
                        if self.k==DH:self.respond(conn,dh3x.reply(raw,'AR','Invalid result'),'AR')
                        continue
                    summary=self.saved(result)
                    reply=dh3x.reply(raw,'AA','Stored locally') if self.k==DH else fa.ack(raw.split(b'\r')[0].decode().split('|'))
                    try:self.respond(conn,reply,'AA')
                    except OSError:
                        self.tell('الرسالة محفوظة محلياً لكن تعذّر إرسال AA للجهاز؛ راجع السجل قبل إعادة الإرسال.','error')
                        return
                    self.finish_check(started,summary)
        finally:
            if f.buf:
                self.db.archive('partial-'+chem.digest(f.buf),f.buf,self.k)
                self.tell('عُزل إطار ناقص. أعد إرسال النتيجة من الجهاز.','error')

class Redirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*args,**kwargs):return None


def origin(url):
    u=urllib.parse.urlsplit(url.strip())
    ensure(u.scheme=='https' and u.hostname and re.fullmatch(r'[a-zA-Z0-9.-]+(:\d+)?',u.netloc) and u.port!=0
           and u.path.rstrip('/') in ('','/api') and not u.query and not u.fragment,'أدخل رابط المختبر الأساسي مع https://')
    return 'https://'+u.netloc.lower()
