"""Madina Dymind DH3x — the raw ORU is the only source of histogram pixels."""
import re
from np21h import CODES, ack

ADAPTER = 'madina_dh3x'
IMAGES = {'12003': 'WBC', '12053': 'RBC', '12103': 'PLT'}

# Mirror MadinaDh3x::verify for local preview. The server still verifies the original.
DETAILS = frozenset('02001 02002 02003 30525-0 09001 03001 12001 12004 12002 12051 12052 12101 12102'.split())
CLINICAL = frozenset('''leucocytosis leukocytosis leucopenia leukopenia neutrophilia neutropenia
lymphocytosis lymphopenia monocytosis eosinophilia basophilia erythrocytosis anemia anaemia
microcytosis macrocytosis microcytes macrocytes anisocytosis hypochromia thrombocytosis
thrombocytopenia'''.split())

def extra_fields(text):
    fields=[]
    number=0
    for line in text.split('\r'):
        if not line.startswith('OBX|'):continue
        number+=1
        row=line.split('|')
        if len(row)<12:continue  # parse_dh3x rejects truncated records separately
        code,_,label=row[3].partition('^')
        name=label.split('^',1)[0].strip(' \t\n\r\v\0')
        if code in CODES or code in IMAGES or code in DETAILS:continue
        state=row[5] if row[2]=='IS' and row[5] in ('T','F') else ''
        if (code=='13001' and state=='F') or (state and name.lower() in CLINICAL):continue
        safe=code if re.fullmatch(r'[0-9]{1,5}(?:-[0-9])?',code) else '?'
        locator=f'OBX#{number}:{safe}'+('='+state if state else '')
        fields.append(dict(locator=locator,label=name[:80],state=state or '—'))
    return fields

def review_note(text):
    fields=extra_fields(text)
    if not fields:return ''
    ids=' / '.join(x['locator'] for x in fields[:4])
    return 'DH3x: تنبيه أو حقل غير معرّف • '+ids+' • راجع تنبيهات العينة على الجهاز.'


def header(raw):
    fields = raw.split(b'\r', 1)[0].decode('utf-8').split('|')
    if (len(fields) < 12 or fields[:4] != ['MSH', '^~\\&', 'DH3x', 'Dymind']
            or fields[11] != '2.3.1' or not re.fullmatch(r'[A-Za-z0-9_.:-]{1,100}', fields[9])):
        raise ValueError('Expected a Dymind DH3x HL7 2.3.1 header')
    return fields


def parse_dh3x(raw):
    h = header(raw)
    if (h[8] != 'ORU^R01' or raw.count(b'MSH|') != 1 or not raw.endswith(b'\r') or
            re.search(rb'[\x00-\x0c\x0e-\x1f]', raw)):
        raise ValueError('Expected a complete ORU^R01 result')
    rows = [line.split('|') for line in raw.decode('utf-8').split('\r') if line]
    orders = [r for r in rows if r[0] == 'OBR']
    if len(orders) != 1 or len(orders[0]) < 8 or orders[0][4].split('^')[0] != '01001':
        raise ValueError('Expected a single automated count')
    barcode = orders[0][3].split('^')[0].strip()
    if len(barcode) > 255 or any(ch in barcode for ch in '\\~&'):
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
