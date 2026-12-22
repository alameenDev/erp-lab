import re, unicodedata, hashlib, uuid
from datetime import datetime
START, END = b'\x0b', b'\x1c\r'
def now(): return datetime.now().astimezone().isoformat(timespec='seconds')
def norm(s): return unicodedata.normalize('NFC',s).strip().casefold()
def code_for(name):
    return '50'+str(int(hashlib.sha256(('genrui-fa50:v1:'+norm(name)).encode()).hexdigest(),16)%10**13).zfill(13)
class Framer:
    def __init__(self): self.buf=b''
    def feed(self,data):
        self.buf+=data; frames=[]
        while True:
            pos=self.buf.find(START)
            if pos<0: self.buf=b''; break
            self.buf=self.buf[pos:]; end=self.buf.find(END,1)
            if end<0:
                if len(self.buf)>1024*1024: self.buf=b''; raise ValueError('MLLP frame exceeds limit')
                break
            if end>1024*1024: raise ValueError('Oversize frame')
            frames.append(self.buf[1:end]); self.buf=self.buf[end+2:]
        return frames

def parse(raw):
    lines=raw.decode('utf-8',errors='strict').split('\r'); m=lines[0].split('|')
    if len(m)<12 or m[0]!='MSH' or norm(m[2])!='genius' or norm(m[3])!='fa50' or m[8]!='ORU^R01' or m[11]!='2.3.1': raise ValueError('Not a supported Genrui FA50 ORU message')
    results=[]; obr=None
    for line in lines[1:]:
        p=line.split('|')
        if (p[0]=='OBR' and len(p)<16) or (p[0]=='OBX' and len(p)<9): raise ValueError('Incomplete OBR or OBX')
        p+=['']*max(0,24-len(p))
        if p[0]=='OBR': obr=p
        if p[0]=='OBX':
            if obr is None or not p[4].strip() or not p[5].strip(): raise ValueError('Missing OBR, test name or result')
            if obr[6].strip() and norm(obr[6])!=norm(p[4]): raise ValueError('OBR and OBX test names differ; manual review required')
            results.append(dict(sample_id=obr[3],sample_number=obr[5],test_name=p[4].strip(),linking_code=code_for(p[4]),value=p[5],unit=p[6],device_reference=p[7],device_flag=p[8],test_time=obr[7],sample_type=obr[15],measurement_range=p[14]))
    if not results: raise ValueError('No OBX results')
    return m,results

def ack(m):
    fields=['MSH',m[1],m[4] or 'DigitalLab',m[5] or 'FA50Bridge',m[2],m[3],datetime.now().strftime('%Y%m%d%H%M%S'),'','ACK^R01',uuid.uuid4().hex[:20],m[10],m[11]]
    return START+('|'.join(fields)+'\rMSA|AA|'+m[9]+'\r').encode()+END
