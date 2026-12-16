"""Dedicated Digital Lab / Madina DH3x installation. Never reuse another outbox."""
import os
import sys
from pathlib import Path
import desktop

desktop.HOME_DIR = Path(os.environ.get('LOCALAPPDATA', str(Path.home()))) / 'DigitalLab-Madina-DH3x'
desktop.HOME_DIR.mkdir(parents=True, exist_ok=True)
desktop.SETTINGS = desktop.HOME_DIR / 'settings.json'
base = Path(sys.executable if getattr(sys, 'frozen', False) else __file__).resolve().parent
ip_file = base / 'analyzer_ip.txt'
desktop.DEFAULTS.update(adapter='madina_dh3x', port=5600, sample_field=3,
                        analyzer_ip=ip_file.read_text(encoding='utf-8-sig').strip() if ip_file.exists() else '',
                        api_url='')

if __name__ == '__main__':
    if '--smoke-test' in sys.argv:
        import tempfile
        with tempfile.TemporaryDirectory() as tmp:
            desktop.HOME_DIR = Path(tmp)
            desktop.SETTINGS = desktop.HOME_DIR / 'settings.json'
            window = desktop.Window()
            window.root.update()
            window.root.destroy()
    else:
        desktop.Window().root.mainloop()
