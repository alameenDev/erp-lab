"""NP-21H profile verified against the supplied ORU^R01 / HL7 2.3.1 capture."""
import hashlib
import uuid
from datetime import datetime

# Preserve instrument terminology: GRAN/MID are not a five-part differential.
CODES = {
 '6690-2':'WBC', '736-9':'LYM%', '20482-6':'GRAN%', '32155-4':'MID%',
 '731-0':'LYM#', '19023-1':'GRAN#', '32154-7':'MID#', '789-8':'RBC',
 '718-7':'HGB', '4544-3':'HCT', '787-2':'MCV', '785-6':'MCH', '786-4':'MCHC',
 '788-0':'RDW-CV', '21000-5':'RDW-SD', '777-3':'PLT', '32623-1':'MPV',
 '32207-3':'PDW', '11003':'PCT', '48386-7':'P-LCR', '34167-7':'P-LCC',
}
META = {'02001','02002','02003','30525-0','09001','03001'}

def identity(raw):
    """Only transmission time is ignored; result times, control ID and all values remain."""
    rows = raw.decode('utf-8', 'strict').split('\r')
    h = rows[0].split('|')
    if len(h) < 12 or h[0] != 'MSH':
        raise ValueError('Missing HL7 header')
    h[6] = ''
    rows[0] = '|'.join(h)
    return hashlib.sha256('\r'.join(rows).encode('utf-8')).hexdigest()

def ack(raw, code, explanation):
    h=raw.decode('utf-8','strict').split('\r')[0].split('|')
    if len(h)<12 or h[0]!='MSH' or h[1]!='^~\\&' or not h[9]:
        raise ValueError('Cannot acknowledge an invalid header')
    now=datetime.now().astimezone().strftime('%Y%m%d%H%M%S%z')
    body=(f'MSH|^~\\&|DigitalLabBridge|DigitalLab|{h[2]}|{h[3]}|{now}||ACK^R01|{uuid.uuid4().hex}|P|2.3.1\r'
          f'MSA|{code}|{h[9]}|{explanation}\r')
    return b'\x0b'+body.encode('utf-8')+b'\x1c\r'
