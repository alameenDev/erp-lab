"""Windows current-user DPAPI protection for local payloads and credentials."""
import ctypes
from ctypes import wintypes
import os

CRYPTPROTECT_UI_FORBIDDEN = 0x01
PURPOSE = "Digital Lab Connect PRO LabHub token v1"

class DATA_BLOB(ctypes.Structure):
    _fields_ = [('cbData', wintypes.DWORD), ('pbData', ctypes.c_void_p)]

def _dpapi(data, *, decrypt=False):
    if os.name != 'nt':
        raise OSError('Encrypted token storage is available on Windows only.')
    if not isinstance(data, bytes) or not data or len(data) > 65536:
        raise ValueError('Invalid protected data.')
    crypt = ctypes.WinDLL('crypt32.dll', use_last_error=True)
    kernel = ctypes.WinDLL('kernel32.dll', use_last_error=True)
    blob_pointer = ctypes.POINTER(DATA_BLOB)
    if decrypt:
        function = crypt.CryptUnprotectData
        function.argtypes = [blob_pointer, ctypes.POINTER(wintypes.LPWSTR), blob_pointer,
                             ctypes.c_void_p, ctypes.c_void_p, wintypes.DWORD, blob_pointer]
        description = None
    else:
        function = crypt.CryptProtectData
        function.argtypes = [blob_pointer, wintypes.LPCWSTR, blob_pointer,
                             ctypes.c_void_p, ctypes.c_void_p, wintypes.DWORD, blob_pointer]
        description = PURPOSE
    function.restype = wintypes.BOOL
    kernel.LocalFree.argtypes = [ctypes.c_void_p]
    kernel.LocalFree.restype = ctypes.c_void_p
    buffer = ctypes.create_string_buffer(data, len(data))
    incoming = DATA_BLOB(len(data), ctypes.cast(buffer, ctypes.c_void_p))
    output = DATA_BLOB()
    try:
        if not function(ctypes.byref(incoming), description, None, None, None,
                        CRYPTPROTECT_UI_FORBIDDEN, ctypes.byref(output)):
            raise OSError('Windows could not ' + ('unlock' if decrypt else 'protect') + ' the device token.')
        if not output.pbData or not 0 < output.cbData <= 65536:
            raise OSError('Windows returned an invalid protected token.')
        return ctypes.string_at(output.pbData, output.cbData)
    finally:
        ctypes.memset(buffer, 0, len(data))
        if output.pbData:
            # Clear the decrypted native buffer before returning it to Windows.
            if decrypt and output.cbData <= 65536:
                ctypes.memset(output.pbData, 0, output.cbData)
            kernel.LocalFree(output.pbData)

def protect(data):
    return _dpapi(data)

def unprotect(data):
    return _dpapi(data, decrypt=True)

