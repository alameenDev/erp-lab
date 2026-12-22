"""Bioline BC 230 Plus, USB result stream. No configuration commands."""
import collections
import hashlib
import json
import os
import re
import sqlite3
import struct
import time
import urllib.error
import urllib.parse
import urllib.request
import uuid
from contextlib import contextmanager
from datetime import datetime
from pathlib import Path

import protection

HEAD = b'\xb5\xaf'
REPLY = b'\x5b\xfa'
HEADER = 'Date;TestName;Mode;Result;Units;PID;Remark:-'
MAXIMUM = 16 * 1024 * 1024
ENDPOINT = '/api/device/bc230'
BARCODE = re.compile(r'[a-zA-Z0-9_-]{1,50}')
def now():
    return datetime.now().astimezone().isoformat(timespec='seconds')

def digest(data):
    return hashlib.sha256(data).hexdigest()

def key(name, unit):
    u = unit.strip()
    return (name.strip().casefold(), {'g/dl':'g/dL', 'mg/dl':'mg/dL'}.get(u, u))

def fingerprint(fields, occurrence):
    return digest('\x1f'.join([*fields, str(occurrence)]).encode('utf-8'))

def parse(payload):
    counts = collections.Counter()
    rows, issues = [], []
    header = False
    for n, data in enumerate(re.split(b'\r\n|\r|\n', payload), 1):
        if not data.strip(b' '):
            continue
        try:
            raw = data.decode('utf-8-sig' if not header else 'utf-8')
            if len(raw) > 1024 or re.search('[\x00-\x1f]', raw):
                raise ValueError('Unsupported bytes or line length')
            parts = [v.strip(' ') for v in raw.split(';')]
            if len(parts) == 8 and not parts[-1]:
                parts.pop()
            if not header:
                if ''.join(';'.join(parts).split()).lower() != HEADER.lower():
                    raise ValueError('Unexpected file header')
                header = True
                continue
            if len(parts) != 7:
                raise ValueError('Expected seven fields')
            date, name, mode, value, unit, pid, flag = parts
            if name.upper() == 'DELETED':
                issues.append((n, 'Deleted entry'))
                continue
            if not name or not mode or not unit or max(len(name), len(pid)) > 100 or max(len(unit), len(flag), len(value)) > 50:
                raise ValueError('Missing or oversized field')
            if not re.fullmatch(r'[+-]?(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)', value):
                raise ValueError('Non-numeric result')
            if not re.fullmatch(r'\d\d/\d\d/\d\d', date):
                raise ValueError('Unexpected date')
            try:
                stamp = datetime.strptime(date, '%d/%m/%y').date().isoformat()
            except ValueError:
                raise ValueError('Invalid date') from None
            counts[tuple(parts)] += 1
            j = counts[tuple(parts)]
            rows.append(dict(line=n, raw=raw, occurrence=j, client_id=fingerprint(parts,j),
                             date=stamp, name=name, mode=mode, value=value, unit=unit, pid=pid, flag=flag))
        except (ValueError, UnicodeError) as e:
            if not header:
                raise ValueError('Unrecognized BC230 header') from None
            issues.append((n,'Invalid UTF-8' if isinstance(e, UnicodeError) else str(e)))
    if not header:
        raise ValueError('Missing BC230 header')
    return rows, issues

class Receiver:
    def __init__(self, send, event, idle=20, limit=MAXIMUM, session=300, delay=.05):
        self.send, self.event, self.delay = send, event, delay
        self.idle = min(90,max(5,idle))
        self.limit = min(MAXIMUM,max(1024,limit))
        self.session = min(600,max(60,session))
        self.reset()

    def reset(self):
        self.state = 'Waiting'
        self.buf = bytearray()
        self.prev = None
        self.length = None
        self.started = self.last = None

    def quarantine(self, reason):
        wire = HEAD + bytes(self.buf)
        self.reset()
        self.event('quarantine', (reason, wire))

    def tick(self):
        if self.started is not None:
            t = time.monotonic()
            if t-self.last > self.idle or t-self.started > self.session:
                self.quarantine('Transfer timeout')
                raise TimeoutError('Incomplete transfer; restart listener')

    def feed(self, data):
        self.tick()
        pos = 0
        while pos < len(data):
            if self.started is None:
                b = data[pos]
                pos += 1
                if self.prev == 0xa5 and b == 0xcf:
                    self.event('info','وصل أمر A5 CF وليس ملف نتائج • اختر SEND RESULTS')
                    self.prev = None
                elif self.prev == 0xb5 and b == 0xaf:
                    self.started = self.last = time.monotonic()
                    self.state = 'Length'
                    time.sleep(self.delay)
                    if self.send(REPLY) != 2:
                        raise OSError('Incomplete handshake')
                    self.event('info','RX B5 AF  •  TX 5B FA')
                else:
                    self.prev = b
                continue
            needed = 4 if self.length is None else self.length + 8
            take = min(needed-len(self.buf),len(data)-pos)
            self.buf.extend(data[pos:pos+take])
            pos += take
            self.last = time.monotonic()
            if len(self.buf) < needed:
                break
            if self.length is None:
                self.length, = struct.unpack('<I',self.buf)
                if not 0 < self.length <= self.limit:
                    self.quarantine('Invalid length')
                    raise ValueError('Invalid length; restart listener')
                self.state = 'Receiving'
            else:
                payload = bytes(self.buf[4:-4])
                expected, = struct.unpack('<I',self.buf[-4:])
                if sum(payload) & 0xffffffff != expected:
                    self.quarantine('Checksum mismatch')
                    raise ValueError('Checksum mismatch; restart listener')
                self.reset()
                self.event('verified', payload)

def receive(port,options,stop,store,emit):
    import serial
    received=sent=0
    def write(data):
        nonlocal sent
        n=stream.write(data)
        sent+=n
        emit('tx',n)
        return n
    def event(kind,data):
        if kind=='verified':
            try:
                emit('verified',store.capture(data))
                emit('info',f'اكتمل الملف • RX {received:,} bytes  •  TX {sent:,} bytes this session')
            except ValueError:
                store.archive('held-'+digest(data),data)
                raise
        elif kind=='quarantine':
            why,wire=data
            store.archive('held-'+digest(wire),wire)
            emit('info','Held: '+why)
        else:
            emit(kind,data)
    stream=serial.Serial(port=None,baudrate=115200,timeout=.08,write_timeout=2,
        bytesize=8,stopbits=1,parity='N',xonxoff=False,rtscts=False,dsrdtr=False)
    stream.dtr=False
    stream.rts=False
    stream.port=port
    rx=Receiver(write,event,idle=options[0],session=options[1],limit=options[2]*1024*1024)
    try:
        stream.open()
        emit('info','تم فتح '+port+'   •   اختر SEND RESULTS على الجهاز')
        last=0
        while not stop.is_set():
            data=stream.read(max(1,min(stream.in_waiting,32768)))
            rx.tick()
            if data:
                received+=len(data)
                emit('rx',len(data))
                rx.feed(data)
                if received==len(data) and not sent:emit('info','وصلت أول بيانات USB • بانتظار B5 AF')
            if rx.length and time.monotonic()-last>.25:
                last=time.monotonic()
                emit('progress',f'Receiving   {max(0,len(rx.buf)-4):,} / {rx.length:,} bytes')
    finally:
        stream.close()
        emit('info',f'Session totals   /   RX {received:,} bytes  •  TX {sent:,} bytes')
        if rx.started is not None:
            rx.quarantine('Incomplete transfer')
