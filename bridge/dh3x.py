"""Madina Dymind DH3x — the raw ORU is the only source of histogram pixels."""
import re
from np21h import CODES, ack

ADAPTER = 'madina_dh3x'
IMAGES = {'12003': 'WBC', '12053': 'RBC', '12103': 'PLT'}


def header(raw):
    fields = raw.split(b'\r', 1)[0].decode('utf-8').split('|')
    if (len(fields) < 12 or fields[:4] != ['MSH', '^~\\&', 'DH3x', 'Dymind']
            or fields[11] != '2.3.1' or not re.fullmatch(r'[A-Za-z0-9_.:-]{1,100}', fields[9])):
        raise ValueError('Expected a Dymind DH3x HL7 2.3.1 header')
    return fields


def parse_dh3x(raw):
    h = header(raw)
    if (h[8] != 'ORU^R01' or not raw.endswith(b'\r') or
            re.search(rb'[\x00-\x0c\x0e-\x1f]', raw)):
        raise ValueError('Expected a complete ORU^R01 result')
    rows = [line.split('|') for line in raw.decode('utf-8').split('\r') if line]
    orders = [r for r in rows if r[0] == 'OBR']
    if len(orders) != 1 or len(orders[0]) < 8 or orders[0][4].split('^')[0] != '01001':
        raise ValueError('Expected a single automated count')
    barcode = orders[0][3].split('^')[0].strip()
    if not barcode or len(barcode) > 255 or any(ch in barcode for ch in '\\~&'):
        raise ValueError('Invalid sample ID in OBR-3')
    observations, seen, images = [], set(), set()
    for r in rows:
        if r[0] != 'OBX':
            continue
        if len(r) < 12:
            raise ValueError('Truncated OBX')
        ident = r[3].split('^')
        code = ident[0]
        if code in IMAGES and r[2] == 'ED':
            images.add(IMAGES[code])
        if code not in CODES:
            continue  # The server checks flags, ED and unknown fields against the original.
        name = CODES[code]
        if len(ident) < 2 or ident[1] != name or r[2] != 'NM' or code in seen:
            raise ValueError('Inconsistent or repeated CBC measurement')
        seen.add(code)
        observations.append(dict(code=name, name=name, value=r[5], raw_value=r[5],
                                 unit=r[6], reference=r[7], flag=r[8], status=r[11],
                                 research_only=False, accession=barcode))
    if not observations:
        raise ValueError('No DH3x results')
    return dict(adapter=ADAPTER, observations=observations, comments=[], warnings=[],
                orders=[dict(accession=barcode, control_id=h[9], image_fields=sorted(images))])


def reply(raw, code, explanation):
    h = header(raw)
    response = ack(raw, code, explanation)
    if h[8] == 'ORM^O01':
        return response.replace(b'|ACK^R01|', b'|ACK^O01|', 1)
    return response
