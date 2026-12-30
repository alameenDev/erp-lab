const {contextBridge,ipcRenderer}=require('electron');
contextBridge.exposeInMainWorld('connectLab',input=>ipcRenderer.invoke('lab:connect',input));