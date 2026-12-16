"""Read a single local result for inspection. No uploader, settings or queue."""
import base64
import struct
import zlib
from pathlib import Path

from dh3x import IMAGES, parse_dh3x


def png_ok(data):
    if not data.startswith(b'\x89PNG\r\n\x1a\n') or len(data) < 45:
        return False
    if data[8:16] != b'\x00\x00\x00\rIHDR' or not all(1 <= n <= 1024 for n in struct.unpack('>II', data[16:24])):
        return False
    pos = 8
    pixels = False
    while pos + 12 <= len(data):
        size = int.from_bytes(data[pos:pos+4], 'big')
        tag = data[pos+4:pos+8]
        end = pos + 8 + size
        if end+4 > len(data) or data[end:end+4] != struct.pack('>I', zlib.crc32(data[pos+4:end])):
            return False
        if tag == b'IEND':
            return pixels and size == 0 and end+4 == len(data)
        if tag == b'IDAT':
            pixels = True
        pos = end+4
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


def open_preview(parent=None):
    import tkinter as tk
    from tkinter import filedialog, messagebox, ttk

    source = filedialog.askopenfilename(parent=parent, title='Dymind DH3x · ORU^R01',
                                        filetypes=[('HL7 message', '*.hl7'), ('All files', '*.*')])
    if not source:
        return
    try:
        with Path(source).open('rb') as f:
            rows, images = inspect_result(f.read(65539))
    except (ValueError, OSError):
        messagebox.showerror('DH3x', 'اختر ملف HL7 لنتيجة ORU واحدة كاملة، وليس سجل الشبكة أو طلب ORM.', parent=parent)
        return
    win = tk.Toplevel(parent)
    win.title('Digital Lab   /   Madina   ·   DH3x   /   Local preview')
    box = ttk.Frame(win, padding=16)
    box.pack(fill='both', expand=True)
    ttk.Label(box, text='معاينة محلية فقط • لا رفع ولا اعتماد • راجع تنبيهات الجهاز في النتائج الواردة',
              anchor='e').pack(fill='x')
    ttk.Label(box, text=f"OBR-3: {rows[0]['accession'][:36]}    ·    CBC: {len(rows)}/21",
              font=('Segoe UI', 13, 'bold')).pack(anchor='w', pady=9)
    cols = ['Test', 'Result', 'Unit', 'Reference Range', 'Flag']
    grid = ttk.Frame(box)
    grid.pack(fill='both', expand=True)
    table = ttk.Treeview(grid, columns=cols, show='headings', height=12)
    scroll = ttk.Scrollbar(grid, command=table.yview)
    table.configure(yscrollcommand=scroll.set)
    scroll.pack(side='right', fill='y')
    table.pack(fill='both', expand=True)
    for col, width in zip(cols, (100, 115, 115, 185, 85)):
        table.heading(col, text=col)
        table.column(col, width=width, anchor='center')
    for row in rows:
        table.insert('', 'end', values=[row[k] for k in ('name', 'value', 'unit', 'reference', 'flag')])
    panels = ttk.Frame(box)
    panels.pack(fill='x', pady=10)
    for i, name in enumerate(IMAGES.values()):
        panels.columnconfigure(i, weight=1, uniform='panel')
        ttk.Label(panels, text=name, font=('Segoe UI', 10, 'bold')).grid(column=i, row=0)
        label = ttk.Label(panels, text='Missing / invalid', foreground='#92400e')
        label.grid(column=i, row=1, pady=6)
        if name in images:
            try:
                image = tk.PhotoImage(master=win, data=images[name], format='png')
                scale = max(1, (image.width()+179)//180, (image.height()+134)//135)
                label.image = image if scale == 1 else image.subsample(scale, scale)
                label.configure(image=label.image, text='')
            except tk.TclError:
                pass
    if parent is not None and not parent.winfo_viewable():
        win.wait_window()


if __name__ == '__main__':
    import tkinter as tk
    root = tk.Tk()
    root.withdraw()
    open_preview(root)
    root.destroy()
