"""Isolated preview: fabricated example data only. Never opens analyzer or site connections."""
from hub import BC,FA,DH,chem,np21h
from datetime import date
import base64,struct,zlib,json

def blank_image():
    # A blank placeholder checks the ED transport without inventing a clinical curve.
    def chunk(tag,b):
        return struct.pack('>I',len(b))+tag+b+struct.pack('>I',zlib.crc32(tag+b))
    return base64.b64encode(b'\x89PNG\r\n\x1a\n'+chunk(b'IHDR',struct.pack('>IIBBBBB',32,12,8,0,0,0,0))
        +chunk(b'IDAT',zlib.compress((b'\x00'+b'\xe4'*32)*12))+chunk(b'IEND',b'')).decode()

def frames():
    day=date.today().strftime('%d/%m/%y')
    dt=date.today().strftime('%Y%m%d')
    bc=(chem.HEADER+'\r\n'+day+';GLU;E;94.00;mg/dl;000047;NM;\r\n'+day+';UREA;E;23.00;mg/dl;000047;NM;\r\n'
        +day+';CALCIUM;E;9.4;mg/dl;;NM;\r\n'+day+';TG;E;120;mg/dl;;NM;\r\n').encode()
    def hormone(name,v,u,s,n):
        return (f'MSH|^~\\&|Genius|FA50|||{dt}103000||ORU^R01|F{n}|P|2.3.1\rOBR|1||{s}||0{n}|{name}|{dt}103000||||||||\r'
                f'OBX|1|NM||{name}|{v}|{u}|0-0|N|||F|||0-100\r').encode()
    cbc=f'MSH|^~\\&|DH3x|Dymind|||{dt}104000||ORU^R01|D1|P|2.3.1\rOBR|1||000047|01001^Automated Count||{dt}103900|{dt}104000\r'
    vals='6.1 35 58 7 2.1 3.6 0.4 4.8 14.0 42 88 29 33 13 44 255 9 11 0.23 24 61'.split()
    units='10*3/uL % % % 10*3/uL 10*3/uL 10*3/uL 10*6/uL g/dL % fL pg g/dL % fL 10*3/uL fL fL % % 10*9/L'.split()
    for i,(id_,name) in enumerate(np21h.CODES.items()):
        cbc+=f'OBX|{i+1}|NM|{id_}^{name}^LN||{vals[i]}|{units[i]}||N|||F\r'
    for i,(no,name) in enumerate([('12003','WBC'),('12053','RBC'),('12103','PLT')],22):
        cbc+=f'OBX|{i}|ED|{no}^{name} Histogram. PNG^99MRC||^Image^PNG^Base64^{blank_image()}||||||F\r'
    return [(BC,bc),(FA,hormone('TSH','2.40','mIU/L','000047',1)),(FA,hormone('PRL','13.0','ng/mL','000048',2)),(DH,cbc.encode())]


import socket, tempfile, unittest, main, hub, struct
from unittest.mock import patch
from pathlib import Path

class TestRelay(unittest.TestCase):
    def setUp(self):
        temp=tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        self.path=Path(temp.name)
        self.station=main.Station(self.path,True)

    def test_retry_after_restart_and_exact_ack(self):
        for k,raw in frames():
            self.station.db.accept(k,raw.replace(b'000047',b''))
        self.assertEqual(len(self.station.db.rows),7)
        with patch('main.deliver',side_effect=TimeoutError):
            with self.assertRaises(TimeoutError): self.station.send(BC)
        restarted=main.Station(self.path,True)
        delivered=[]
        def stub(cfg,k,items):
            delivered.extend(items)
            return dict(receipts=[dict(client_id=r['client_id'],id=n+1,held=False) for n,r in enumerate(items)])
        with patch('main.deliver',side_effect=stub):
            for k in (BC,FA,DH):
                while restarted.send(k):pass
        self.assertEqual([r['name'] for r in delivered],['GLU','UREA','CALCIUM','TG','TSH','PRL','CBC'])
        self.assertEqual(delivered[-1]['sample'],'')
        self.assertEqual(delivered[-1]['raw'].count('^Image^PNG^Base64^'),3)
        for k,raw in frames():
            self.assertIsNone(restarted.db.accept(k,raw.replace(b'000047',b'')))
        self.assertFalse(restarted.send(DH))
        self.assertNotIn('raw',str(restarted.action('status',{})))

    def test_partial_web_receipt_cannot_clear_queue(self):
        self.station.db.accept(*frames()[0])
        self.station.cfg[BC]=dict(url='https://example.test',device_id=1,lab_id=2,token='a'*64)
        with patch('urllib.request.build_opener') as api:
            api.return_value.open.return_value.__enter__.return_value.read.return_value=b'{"protocol":"manual-v1","lab_id":2,"device_id":1,"receipts":[]}'
            with self.assertRaises(ValueError):self.station.send(BC)
        self.assertEqual(self.station.action('status',{})[0]['counts']['Local'],4)

    def test_bc230_framing_and_invalid_checksum(self):
        received=[]
        def event(kind,data):
            if kind=='verified': received.append(self.station.db.capture(data))
        rx=chem.Receiver(lambda data:len(data) if data==chem.REPLY else 0,event,delay=0)
        data=frames()[0][1]
        prefix=chem.HEAD+struct.pack('<I',len(data))+data
        with self.assertRaises(ValueError):rx.feed(prefix+bytes(4))
        self.assertFalse(self.station.db.rows)
        for chunk in (prefix[:1],prefix[1:7],prefix[7:],struct.pack('<I',sum(data))):
            rx.feed(chunk)
        self.assertEqual(received[0][:3],(4,0,0))

    def test_fragmented_hl7(self):
        for k,raw in frames()[1:]:
            rx,tx=socket.socketpair()
            with rx,tx:
                listener=self.station.listeners[k]
                listener.cfg=dict(idle=60)
                tx.settimeout(3)
                tx.sendall(b'\x0b'+raw[:25])
                tx.sendall(raw[25:]+b'\x1c\r')
                tx.shutdown(socket.SHUT_WR)
                listener.read(rx)
                self.assertIn(b'MSA|AA|',tx.recv(1024))
        self.assertEqual(len(self.station.db.rows),3)

if __name__=='__main__':unittest.main(verbosity=2)
