# C+CLub: автообновление Steam-игр на игровом сервере клуба.
#
# Каждые несколько минут скрипт сравнивает сборку (buildid) каждой установленной игры с последней
# сборкой в Steam. Если вышло обновление, он сразу скачивает его через SteamCMD в ту же папку игры
# и обновляет файл appmanifest, чтобы Steam на клиентах видел игру как обновлённую.
#
# Установка (PowerShell от имени администратора, на сервере с играми):
#   1) powershell -ExecutionPolicy Bypass -File steam-autoupdate.ps1 -Install
#      Скрипт скопирует себя в C:\ProgramData\CClubSteamUpdate, скачает SteamCMD и создаст config.json.
#   2) Откройте C:\ProgramData\CClubSteamUpdate\config.json и укажите папки библиотек Steam и логин.
#   3) Один раз войдите в SteamCMD вручную (пароль и код Steam Guard вводите сами, скрипт их не хранит):
#        C:\ProgramData\CClubSteamUpdate\steamcmd\steamcmd.exe +login ЛОГИН +quit
#   4) Проверка без обновления:  powershell -ExecutionPolicy Bypass -File C:\ProgramData\CClubSteamUpdate\steam-autoupdate.ps1 -DryRun
#
# Дальше задача «C+CLub Steam AutoUpdate» запускается сама: при старте Windows и каждые N минут.
# Журнал: C:\ProgramData\CClubSteamUpdate\logs

param(
    [switch]$Install,     # установить SteamCMD, config.json и задачу в планировщике
    [switch]$Uninstall,   # удалить задачу из планировщика (файлы остаются)
    [switch]$DryRun,      # только показать, каким играм нужно обновление
    [switch]$Force        # прогнать SteamCMD по всем играм (с учётом onlyApps), даже если сборка совпадает
)

$ErrorActionPreference = 'Stop'
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12

$Home_   = Join-Path $env:ProgramData 'CClubSteamUpdate'
$CfgPath = Join-Path $Home_ 'config.json'
$LogDir  = Join-Path $Home_ 'logs'
$TaskName = 'C+CLub Steam AutoUpdate'
$Utf8 = New-Object Text.UTF8Encoding $false

function Write-Log([string]$msg, [string]$level = 'INFO') {
    $line = '{0} [{1}] {2}' -f (Get-Date -Format 'yyyy-MM-dd HH:mm:ss'), $level, $msg
    Write-Host $line
    if (-not (Test-Path $LogDir)) { New-Item -ItemType Directory -Force -Path $LogDir | Out-Null }
    [IO.File]::AppendAllText((Join-Path $LogDir ('update-{0}.log' -f (Get-Date -Format 'yyyyMMdd'))), $line + "`r`n", $Utf8)
}

function Test-Admin {
    ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
}

# ---------------------------------------------------------------- установка
if ($Install) {
    if (-not (Test-Admin)) { throw 'Запустите PowerShell от имени администратора.' }
    New-Item -ItemType Directory -Force -Path $Home_, $LogDir | Out-Null
    $self = Join-Path $Home_ 'steam-autoupdate.ps1'
    if ($PSCommandPath -ne $self) { Copy-Item -LiteralPath $PSCommandPath -Destination $self -Force }

    $steamcmdDir = Join-Path $Home_ 'steamcmd'
    $steamcmd = Join-Path $steamcmdDir 'steamcmd.exe'
    if (-not (Test-Path $steamcmd)) {
        Write-Host 'Скачиваю SteamCMD...'
        New-Item -ItemType Directory -Force -Path $steamcmdDir | Out-Null
        $zip = Join-Path $env:TEMP 'steamcmd.zip'
        Invoke-WebRequest 'https://steamcdn-a.akamaihd.net/client/installer/steamcmd.zip' -OutFile $zip -UseBasicParsing
        Expand-Archive -LiteralPath $zip -DestinationPath $steamcmdDir -Force
        Remove-Item $zip -Force
        Write-Host 'Первый запуск SteamCMD (он скачает свои файлы, 1-2 минуты)...'
        & $steamcmd +quit | Out-Null
    }

    if (-not (Test-Path $CfgPath)) {
        # Библиотеки Steam, найденные на дисках сервера (папки, где есть steamapps\appmanifest_*.acf).
        $found = @()
        foreach ($d in (Get-PSDrive -PSProvider FileSystem | Where-Object { $_.Free -gt 0 })) {
            foreach ($p in @('Steam', 'SteamLibrary', 'Games\Steam', 'Games\SteamLibrary', 'Program Files (x86)\Steam')) {
                $root = Join-Path $d.Root $p
                if (Test-Path (Join-Path $root 'steamapps\appmanifest_*.acf')) { $found += $root }
            }
        }
        $cfg = [ordered]@{
            libraries        = @($found)        # папки библиотек Steam (внутри них лежит steamapps)
            steamUser        = ''               # логин Steam-аккаунта, на котором куплены игры
            appUsers         = @{}              # если часть игр на другом аккаунте: { "271590": "login2" }
            onlyApps         = @()              # обновлять только эти appid (пусто = все установленные)
            skipApps         = @(228980)        # не трогать (228980 = Steamworks Common Redistributables)
            intervalMinutes  = 3                # как часто проверять обновления
            steamcmd         = $steamcmd
        }
        [IO.File]::WriteAllText($CfgPath, ($cfg | ConvertTo-Json -Depth 4), $Utf8)
    }

    $action = New-ScheduledTaskAction -Execute 'powershell.exe' -Argument ('-NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File "{0}"' -f $self)
    $interval = 3
    try { $interval = [int]((Get-Content $CfgPath -Raw | ConvertFrom-Json).intervalMinutes) } catch {}
    if ($interval -lt 1) { $interval = 3 }
    $triggers = @((New-ScheduledTaskTrigger -AtStartup),
                  (New-ScheduledTaskTrigger -Once -At (Get-Date).AddMinutes(1) -RepetitionInterval (New-TimeSpan -Minutes $interval)))
    # Если прошлое обновление ещё идёт (большой патч), новый запуск пропускается.
    $settings = New-ScheduledTaskSettingsSet -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Hours 6) -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries
    $principal = New-ScheduledTaskPrincipal -UserId 'SYSTEM' -LogonType ServiceAccount -RunLevel Highest
    Register-ScheduledTask -TaskName $TaskName -Action $action -Trigger $triggers -Settings $settings -Principal $principal -Force | Out-Null

    Write-Host ''
    Write-Host "Готово. Задача «$TaskName» проверяет обновления каждые $interval мин." -ForegroundColor Green
    Write-Host "1) Проверьте папки библиотек и впишите логин Steam в $CfgPath"
    Write-Host ("   Найдено библиотек: {0}" -f (@((Get-Content $CfgPath -Raw | ConvertFrom-Json).libraries) -join ', '))
    Write-Host "2) Один раз войдите в SteamCMD (пароль и Steam Guard вводите сами):"
    Write-Host ("   `"{0}`" +login ЛОГИН +quit" -f $steamcmd)
    Write-Host "3) Проверка: powershell -ExecutionPolicy Bypass -File `"$self`" -DryRun"
    return
}

if ($Uninstall) {
    Unregister-ScheduledTask -TaskName $TaskName -Confirm:$false -ErrorAction SilentlyContinue
    Write-Host "Задача «$TaskName» удалена. Файлы остались в $Home_."
    return
}

# ---------------------------------------------------------------- проверка и обновление
if (-not (Test-Path $CfgPath)) { throw "Нет $CfgPath. Сначала запустите скрипт с -Install." }
$cfg = Get-Content $CfgPath -Raw -Encoding UTF8 | ConvertFrom-Json
$steamcmd = [string]$cfg.steamcmd
if (-not (Test-Path $steamcmd)) { throw "Не найден SteamCMD: $steamcmd" }

# Один запуск за раз, даже если скрипт запустили вручную, пока работает задача.
$mutex = New-Object Threading.Mutex($false, 'Global\CClubSteamAutoUpdate')
if (-not $mutex.WaitOne(0)) { Write-Log 'Предыдущая проверка ещё идёт — пропускаю.'; return }

try {
    # Старые журналы (больше 14 дней) удаляются.
    Get-ChildItem $LogDir -Filter 'update-*.log' -ErrorAction SilentlyContinue | Where-Object { $_.LastWriteTime -lt (Get-Date).AddDays(-14) } | Remove-Item -Force -ErrorAction SilentlyContinue

    $only = @($cfg.onlyApps | ForEach-Object { [string]$_ })
    $skip = @($cfg.skipApps | ForEach-Object { [string]$_ })

    function Get-AcfValue([string]$text, [string]$key) {
        $m = [regex]::Match($text, '"' + [regex]::Escape($key) + '"\s+"([^"]*)"')
        if ($m.Success) { return $m.Groups[1].Value } else { return $null }
    }

    # Установленные игры: appmanifest_*.acf в каждой библиотеке.
    $games = @()
    foreach ($lib in @($cfg.libraries)) {
        $apps = Join-Path $lib 'steamapps'
        if (-not (Test-Path $apps)) { Write-Log "Нет папки $apps — проверьте libraries в config.json" 'WARN'; continue }
        foreach ($f in Get-ChildItem $apps -Filter 'appmanifest_*.acf') {
            $t = [IO.File]::ReadAllText($f.FullName)
            $id = Get-AcfValue $t 'appid'
            if (-not $id) { continue }
            if ($only.Count -and $only -notcontains $id) { continue }
            if ($skip -contains $id) { continue }
            $games += [pscustomobject]@{ Id = $id; Name = (Get-AcfValue $t 'name'); InstallDir = (Get-AcfValue $t 'installdir');
                Build = (Get-AcfValue $t 'buildid'); Manifest = $f.FullName; Library = $lib }
        }
    }
    if (-not $games.Count) { Write-Log 'Игр для проверки не найдено.' 'WARN'; return }

    # Последняя сборка в Steam (ветка public). Источник тот же, что у раздела «Обновления» в C+CLub.
    function Get-LatestBuild([string]$id) {
        $r = Invoke-RestMethod -Uri "https://api.steamcmd.net/v1/info/$id" -TimeoutSec 20 -UseBasicParsing
        $b = $r.data.$id.depots.branches.public.buildid
        if ($b -match '^\d+$') { return [string]$b }
        return $null
    }

    $todo = @()
    foreach ($g in $games) {
        try {
            $latest = Get-LatestBuild $g.Id
            if (-not $latest) { Write-Log ("{0} ({1}): Steam не вернул номер сборки" -f $g.Name, $g.Id) 'WARN'; continue }
            if ($Force -or $latest -ne $g.Build) {
                $g | Add-Member Latest $latest
                $todo += $g
            }
        } catch {
            Write-Log ("{0} ({1}): не удалось узнать версию — {2}" -f $g.Name, $g.Id, $_.Exception.Message) 'WARN'
        }
    }
    if (-not $todo.Count) { if ($DryRun) { Write-Log ("Все {0} игр в актуальной версии." -f $games.Count) }; return }

    foreach ($g in $todo) { Write-Log ("Есть обновление: {0} ({1}) сборка {2} → {3}" -f $g.Name, $g.Id, $g.Build, $g.Latest) }
    if ($DryRun) { return }

    if (Get-Process steam -ErrorAction SilentlyContinue) {
        Write-Log 'На сервере запущен клиент Steam. Если он тоже обновляет эту библиотеку, они будут мешать друг другу — отключите в нём автообновление или закройте его.' 'WARN'
    }

    foreach ($g in $todo) {
        $user = [string]$cfg.steamUser
        if ($cfg.appUsers -and $cfg.appUsers.PSObject.Properties[$g.Id]) { $user = [string]$cfg.appUsers.($g.Id) }
        if (-not $user) { Write-Log ("{0}: не указан логин Steam в config.json" -f $g.Name) 'ERROR'; continue }

        $gameDir = Join-Path (Join-Path $g.Library 'steamapps\common') $g.InstallDir
        Write-Log ("Обновляю {0} в {1}..." -f $g.Name, $gameDir)
        $started = Get-Date
        $out = & $steamcmd +force_install_dir $gameDir +login $user +app_update $g.Id +quit 2>&1 | Out-String
        $mins = [math]::Round(((Get-Date) - $started).TotalMinutes, 1)
        [IO.File]::AppendAllText((Join-Path $LogDir ('steamcmd-{0}.log' -f (Get-Date -Format 'yyyyMMdd'))), $out, $Utf8)

        if ($out -match "Success! App '$($g.Id)' (fully installed|already up to date)") {
            # SteamCMD пишет свой appmanifest в <папка игры>\steamapps. Переносим его в библиотеку,
            # чтобы Steam на клиентах видел новую сборку и не пытался обновлять игру сам.
            $cmdManifest = Join-Path $gameDir ("steamapps\appmanifest_{0}.acf" -f $g.Id)
            if (Test-Path $cmdManifest) {
                $t = [IO.File]::ReadAllText($cmdManifest)
                $t = [regex]::Replace($t, '("installdir"\s+")[^"]*(")', { param($m) $m.Groups[1].Value + $g.InstallDir + $m.Groups[2].Value })
                Copy-Item -LiteralPath $g.Manifest -Destination ($g.Manifest + '.bak') -Force
                [IO.File]::WriteAllText($g.Manifest, $t, $Utf8)
            }
            Write-Log ("Готово: {0} обновлена до сборки {1} за {2} мин." -f $g.Name, $g.Latest, $mins)
        } elseif ($out -match 'No subscription') {
            Write-Log ("{0}: у аккаунта «{1}» нет этой игры. Укажите нужный аккаунт в appUsers." -f $g.Name, $user) 'ERROR'
        } elseif ($out -match 'Login Failure|Invalid Password|Two-factor|password:|Steam Guard') {
            Write-Log ("{0}: SteamCMD не вошёл в аккаунт «{1}». Войдите вручную ещё раз: steamcmd +login {1} +quit" -f $g.Name, $user) 'ERROR'
            break
        } elseif ($out -match 'Not enough disk space|0x202') {
            Write-Log ("{0}: не хватает места на диске для обновления." -f $g.Name) 'ERROR'
        } else {
            $tail = ($out -split "`r?`n" | Where-Object { $_ -match 'Error|ERROR|Failed|state is' } | Select-Object -Last 2) -join ' | '
            Write-Log ("{0}: обновление не завершилось. {1} Подробно: logs\steamcmd-*.log" -f $g.Name, $tail) 'ERROR'
        }
    }
} finally {
    $mutex.ReleaseMutex()
}
