"""Read a single local result for inspection. No uploader, settings or queue."""
import base64
import struct
import zlib
from pathlib import Path

from dh3x import IMAGES, parse_dh3x


def png_ok(data):
    """Validate chunk CRCs, dimensions and bounded image decompression before Tk."""
    if not data.startswith(b'\x89PNG\r\n\x1a\n') or len(data) < 45:
        return False
    if data[8:16] != b'\x00\x00\x00\rIHDR': return False
    width,height,depth,color,compression,filtering,interlace=struct.unpack('>IIBBBBB',data[16:29])
    allowed={0:(1,2,4,8,16),2:(8,16),3:(1,2,4,8),4:(8,16),6:(8,16)}
    if not (1<=width<=1024 and 1<=height<=1024 and depth in allowed.get(color,()) and compression==filtering==0 and interlace in (0,1)):
        return False
    channels={0:1,2:3,3:1,4:2,6:4}[color]
    rowbytes=lambda w: (w*channels*depth+7)//8+1
    if interlace==0: expected=rowbytes(width)*height
    else:
        expected=0
        for x,y,dx,dy in ((0,0,8,8),(4,0,8,8),(0,4,4,8),(2,0,4,4),(0,2,2,4),(1,0,2,2),(0,1,1,2)):
            w=max(0,(width-x+dx-1)//dx); h=max(0,(height-y+dy-1)//dy)
            if w and h: expected+=rowbytes(w)*h
    pos=8; chunks=[]
    while pos+12<=len(data):
        size=int.from_bytes(data[pos:pos+4],'big');tag=data[pos+4:pos+8];end=pos+8+size
        if end+4>len(data) or data[end:end+4]!=struct.pack('>I',zlib.crc32(data[pos+4:end])): return False
        if tag==b'IHDR' and pos!=8: return False
        if tag==b'IDAT': chunks.append(data[pos+8:end])
        if tag==b'IEND':
            if not chunks or size or end+4!=len(data): return False
            try:
                dec=zlib.decompressobj(); raw=dec.decompress(b''.join(chunks),expected+1)
                if len(raw)!=expected or not dec.eof or dec.unused_data or dec.unconsumed_tail:return False
                if interlace==0 and any(raw[i]>4 for i in range(0,len(raw),rowbytes(width))):return False
                return True
            except zlib.error:return False
        pos=end+4
    return False


def inspect_result(data):
    if data.startswith(b'\x0b') and data.endswith(b'\x1c\r'):
        data = data[1:-2]
    if len(data) > 65535 or data.count(b'MSH|') != 1:
        raise ValueError('Open one complete ORU result')
    parsed = parse_dh3x(data)
    images, seen = {}, set()
    for line in data.decode('utf-8').split('\r'):
        row = line.split('|')
        if row[0] != 'OBX':
            continue
        code, _, label = row[3].partition('^')
        name = IMAGES.get(code)
        if not name:
            continue
        if name in seen:
            images.pop(name, None)
            continue
        seen.add(name)
        ed = row[5].split('^')
        if (row[2] != 'ED' or row[11] != 'F' or len(ed) != 5 or ed[1:4] != ['Image', 'PNG', 'Base64']
                or label.split('^')[0] not in (name+' Histogram. BMP', name+' Histogram. PNG')):
            continue
        try:
            if png_ok(base64.b64decode(ed[4], validate=True)):
                images[name] = ed[4]
        except ValueError:
            pass
    return parsed['observations'], images
