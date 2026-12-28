!macro customUnInit
  ${ifNot} ${isUpdated}
    nsExec::ExecToLog `powershell.exe -NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -Command "$$t = [IO.Path]::GetFullPath('$INSTDIR').TrimEnd('\','/').ToLowerInvariant(); Get-Process httpd,mariadbd,mysqld -ErrorAction SilentlyContinue | Where-Object { $$_.Path -and $$_.Path.ToLowerInvariant().StartsWith($$t) } | Stop-Process -Force -ErrorAction SilentlyContinue"`
  ${endIf}
!macroend

!macro customUnInstall
  ${ifNot} ${isUpdated}
    nsExec::ExecToLog `netsh.exe advfirewall firewall delete rule name="SLiMS Desktop WiFi HTTP"`
    ${if} $isDeleteAppData == "1"
      RMDir /r "$LOCALAPPDATA\SLiMS-Desktop"
    ${else}
      ${IfNot} ${Silent}
        IfFileExists "$LOCALAPPDATA\SLiMS-Desktop\*.*" 0 +3
          MessageBox MB_YESNO|MB_ICONQUESTION|MB_DEFBUTTON2 "Apakah Anda juga ingin menghapus seluruh DATA PERPUSTAKAAN (database buku, anggota, transaksi, sampul, dan PDF) di $LOCALAPPDATA\SLiMS-Desktop?$\r$\n$\r$\nPilih 'Tidak' (No) jika ingin menyimpan data perpustakaan untuk digunakan kembali." IDNO +2
          RMDir /r "$LOCALAPPDATA\SLiMS-Desktop"
      ${EndIf}
    ${endIf}
  ${endIf}
!macroend
