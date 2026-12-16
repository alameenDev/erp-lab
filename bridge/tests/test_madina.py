"""The fixture is synthetic. Three distinct solid PNG tiles test transport, not clinical interpretation."""
import base64
import hashlib
import json
import socket
import struct
import sys
import tempfile
import unittest
import zlib
from pathlib import Path
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
import dh3x
from core import Api, Bridge, DeliveryError, Store
from protocols import MLLPStream
from preview_madina import inspect_result

CONFIG = dict(adapter=dh3x.ADAPTER, api_url='https://example.test/api', device_id=7,
              token='a'*64, port=5600, analyzer_ip='127.0.0.1', listen_ip='127.0.0.1')


def tile(i):
    def chunk(tag, data):
        return struct.pack('>I', len(data)) + tag + data + struct.pack('>I', zlib.crc32(tag+data))
    rgb = (b'\x22\x88\xbb', b'\x99\x44\x66', b'\x33\x99\x77')[i]
    png = (b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', struct.pack('>IIBBBBB', 156, 111, 8, 2, 0, 0, 0))
           + chunk(b'IDAT', zlib.compress((b'\0' + rgb*156)*111)) + chunk(b'IEND', b''))
    return base64.b64encode(png).decode()


def sample():
    lines = ['MSH|^~\\&|DH3x|Dymind|||20261215111000||ORU^R01|TEST-01|P|2.3.1||||||UNICODE',
             'PID|1', 'PV1|1', 'OBR|1||000014|01001^Automated Count^99MRC||20261215110500|20261215111000',
             'OBX|1|IS|02003^Test Mode^99MRC||||||||F', 'OBX|2|NM|30525-0^Age^LN|||yr|||||F']
    for i, (code, test) in enumerate(dh3x.CODES.items(), 3):
        lines.append(f'OBX|{i}|NM|{code}^{test}^{"99MRC" if test=="PCT" else "LN"}||5.00|u|2-9|~N|||F')
    lines.append('OBX|24|NM|12001^WBC Histogram. Left Line^99MRC||15||||||F')
    for i, (code, name) in enumerate(dh3x.IMAGES.items()):
        lines.append(f'OBX|{i+25}|ED|{code}^{name} Histogram. BMP^99MRC||^Image^PNG^Base64^{tile(i)}||||||F')
    return ('\r'.join(lines)+'\r').encode()


def frame(data):
    return b'\x0b'+data+b'\x1c\r'


class MadinaTests(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.path = Path(tmp.name)/'bridge.sqlite3'
        self.store = Store(self.path)

    def test_loopback_query_then_split_result_and_resend(self):
        fixture = json.loads(Path(__file__).with_name('madina_payload.json').read_text(encoding='utf-8'))
        raw = fixture['raw_message'].encode()
        orm = b'MSH|^~\\&|DH3x|Dymind|||20261215110500||ORM^O01|ORDER-1|P|2.3.1\rORC|RF||000014||IP\r'
        bridge = Bridge(CONFIG, self.store)
        with socket.socket() as listener:
            listener.bind(('127.0.0.1', 0))
            listener.listen(1)
            with socket.create_connection(listener.getsockname(), timeout=3) as client, listener.accept()[0] as server:
                import threading
                worker = threading.Thread(target=bridge.receive_hl7, args=(server,), daemon=True)
                worker.start()
                client.sendall(frame(orm))
                self.assertIn(b'MSA|AR|ORDER-1|', client.recv(4096))
                self.assertEqual(self.store.counts(), {})
                mid = raw.index(b'Base64')+75
                client.sendall(frame(raw)[:mid])
                client.sendall(frame(raw)[mid:]+frame(raw))
                replies, stream = [], MLLPStream()
                while len(replies) < 2:
                    chunk = client.recv(4096)
                    self.assertTrue(chunk)
                    replies.extend(stream.feed(chunk))
                self.assertTrue(all(b'MSA|AA|TEST-01|' in ack for ack in replies))
                client.shutdown(socket.SHUT_WR)
                worker.join(3)
        saved = Store(self.path)
        self.assertEqual(saved.counts(), {'pending':1})
        data = json.loads(saved.next(CONFIG)['payload'])
        self.assertEqual(data['specimen_barcode'], '000014')
        self.assertEqual(data['raw_message'].encode(), raw)
        self.assertEqual(data['delivery_id'], hashlib.sha256(raw).hexdigest())
        self.assertEqual(len(data['parsed_results']), 21)
        self.assertEqual(data, fixture)
        sig = raw.replace(b'20261215111000', b'20261215111111', 1)
        saved.capture(sig, CONFIG)
        self.assertEqual(saved.counts(), {'pending':1})
        _, pngs = inspect_result(raw)
        saved.capture(sig.replace(pngs['WBC'].encode(), pngs['RBC'].encode()), CONFIG)
        self.assertEqual(saved.counts(), {'pending':2})

    def test_local_preview_drops_corrupt_images_and_refuses_partial_frames(self):
        raw = sample()
        values, pngs = inspect_result(frame(raw))
        self.assertEqual(len(values), 21)
        self.assertEqual(pngs, {'WBC': tile(0), 'RBC': tile(1), 'PLT': tile(2)})
        damaged = bytearray(base64.b64decode(tile(1)))
        damaged[-5] ^= 1
        _, pngs = inspect_result(raw.replace(tile(1).encode(), base64.b64encode(damaged)))
        self.assertEqual(set(pngs), {'WBC', 'PLT'})
        for bad in (frame(raw)[:-2], raw+raw, raw[:200], b'log file'):
            with self.assertRaises(ValueError):
                inspect_result(bad)

    def test_capture_preserves_invalid_measurements_for_server_review(self):
        raw = sample().replace(b'||5.00|', b'||**.*|', 1) + b'OBX|28|IS|13001^Background/Aspiration Abn.^99MRC||T||||||F\r'
        self.store.capture(raw, CONFIG)
        self.assertEqual(json.loads(self.store.next(CONFIG)['payload'])['parsed_results'][0]['value'], '**.*')
        for bad in [raw.replace(b'000014', b''), raw.replace(b'DH3x', b'OTHER'), raw+b'OBR|2||7\r']:
            self.assertEqual(self.store.capture(bad, CONFIG)['status'], 'review')

    def test_wrong_tenant_and_offline(self):
        api = Api(dict(CONFIG, lab_id=33))
        response = dict(protocol='labbridge-v1', device_id=7, idempotency=True,
                        madina_histograms=True, lab_id=34, adapters=[dh3x.ADAPTER])
        with patch.object(api, 'post', return_value=response):
            with self.assertRaises(DeliveryError): api.check()
            response['lab_id'] = 33
            api.check()
            response['adapters'] = ['np21h']
            with self.assertRaises(DeliveryError): api.check()
        self.store.capture(sample(), CONFIG)
        bridge = Bridge(CONFIG, self.store, api=api)
        with patch.object(api, 'deliver', side_effect=DeliveryError('offline')):
            bridge.upload_once()
        self.store.retry()
        self.assertFalse(self.store.can_change_destination(dict(CONFIG, device_id=8)))
        with patch.object(api, 'deliver', return_value=dict(id=40, histogram_count=3, status='applied')):
            bridge.upload_once()
        self.assertEqual(self.store.counts(), {'sent':1})


if __name__ == '__main__':
    unittest.main()
