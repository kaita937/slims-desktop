'use strict';

const { contextBridge, ipcRenderer, webFrame } = require('electron');

// Bridge native dialogs & print so Windows Electron never breaks USB barcode scanner focus
contextBridge.exposeInMainWorld('slimsDesktop', {
  alert: (msg) => ipcRenderer.sendSync('dialog:alert', String(msg ?? '')),
  confirm: (msg) => Boolean(ipcRenderer.sendSync('dialog:confirm', String(msg ?? ''))),
  print: () => ipcRenderer.send('window:print')
});

webFrame.executeJavaScript(`
  (function () {
    if (!window.slimsDesktop) return;
    window.alert = function (msg) {
      return window.slimsDesktop.alert(msg);
    };
    window.confirm = function (msg) {
      return window.slimsDesktop.confirm(msg);
    };
    window.print = function () {
      window.slimsDesktop.print();
    };
  })();
`).catch(() => {});
