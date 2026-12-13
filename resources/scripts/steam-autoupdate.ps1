# C+CLub: автообновление Steam-игр на игровом сервере клуба.
#
# Каждые несколько минут скрипт сравнивает сборку (buildid) каждой установленной игры с последней
# сборкой в Steam. Если вышло обновление, он сразу скачивает его через SteamCMD в ту же папку игры
# и обновляет файл appmanifest, чтобы Steam на клиентах видел игру как обновлённую.
#
# С C+CLub: в «Обновлениях» нажмите «Подключить сервер» и выполните выданную команду — она скачает
# этот скрипт и сделает шаг 1 с токеном. Скрипт будет отчитываться в C+CLub, выполнять «Обновить сейчас»
# из админки и обновлять сам себя.
#
# Установка без C+CLub (PowerShell от имени администратора, на сервере с играми):
#   1) powershell -ExecutionPolicy Bypass -File steam-autoupdate.ps1 -Install
#      Скрипт скопирует себя в C:\ProgramData\CClubSteamUpdate, скачает SteamCMD и создаст config.json.
#   2) Откройте C:\ProgramData\CClubSteamUpdate\config.json и укажите папки библиотек Steam и логин.
#   3) Один раз войдите в SteamCMD вручную (пароль и код Steam Guard вводите сами, скрипт их не хранит):
#        C:\ProgramData\CClubSteamUpdate\steamcmd\steamcmd.exe +login ЛОГИН +quit
#   4) Проверка без обновления:  powershell -ExecutionPolicy Bypass -File C:\ProgramData\CClubSteamUpdate\steam-autoupdate.ps1 -DryRun
#
# Дальше задача «C+CLub Steam AutoUpdate» запускается сама: при старте Windows и каждые N минут.
#
# Valorant (Riot Client), Мир танков (Lesta Game Center) и World of Tanks (Wargaming Game Center)
# обновляют их лаунчеры, команды для обновления у них нет. Скрипт держит эти лаунчеры запущенными
# (задача «C+CLub Launchers» под пользователем сервера) и следит за версиями игр.
# Журнал: C:\ProgramData\CClubSteamUpdate\logs

param(
    [string]$Token = '',  # токен сервера из C+CLub (ccg_…); выдаётся в разделе «Обновления»
    [switch]$Install,     # установить SteamCMD, config.json и задачу в планировщике
    [switch]$Uninstall,   # удалить задачу из планировщика (файлы остаются)
    [switch]$DryRun,      # только показать, каким играм нужно обновление
    [switch]$Force,       # прогнать SteamCMD по всем играм (с учётом onlyApps), даже если сборка совпадает
    [switch]$Launchers    # запустить лаунчеры, если они закрыты (так работает задача «C+CLub Launchers»)
)

$ErrorActionPreference = 'Stop'
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12

$Home_   = Join-Path $env:ProgramData 'CClubSteamUpdate'
$CfgPath = Join-Path $Home_ 'config.json'
$LogDir  = Join-Path $Home_ 'logs'
$TaskName = 'C+CLub Steam AutoUpdate'
$LauncherTask = 'C+CLub Launchers'
$LauncherNames = @{ riot = 'Riot Client'; lesta = 'Lesta Game Center'; wargaming = 'Wargaming Game Center' }
$Api = '__API__'      # адрес C+CLub; подставляется сервером при скачивании
$Utf8 = New-Object Text.UTF8Encoding $false
$Utf8Bom = New-Object Text.UTF8Encoding $true

function Write-Log([string]$msg, [string]$level = 'INFO') {
    $line = '{0} [{1}] {2}' -f (Get-Date -Format 'yyyy-MM-dd HH:mm:ss'), $level, $msg
    Write-Host $line
    if (-not (Test-Path $LogDir)) { New-Item -ItemType Directory -Force -Path $LogDir | Out-Null }
    [IO.File]::AppendAllText((Join-Path $LogDir ('update-{0}.log' -f (Get-Date -Format 'yyyyMMdd'))), $line + "`r`n", $Utf8)
}

function Test-Admin {
    ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
}

# Лаунчеры на сервере: Riot Client по записи Riot, Game Center'ы Lesta и Wargaming — в папках GameCenter
# на дисках (до 2 уровней вглубь) и в ProgramData.
function Find-Launchers {
    $r = [ordered]@{}
    try {
        $ri = Get-Content (Join-Path $env:ProgramData 'Riot Games\RiotClientInstalls.json') -Raw | ConvertFrom-Json
        $p = ([string]$ri.rc_default) -replace '/', '\'
        if ($p -and (Test-Path -LiteralPath $p)) { $r.riot = $p }
    } catch {}
    $dirs = @()
    foreach ($d in (Get-PSDrive -PSProvider FileSystem | Where-Object { $_.Free -gt 0 })) {
        $dirs += Get-ChildItem $d.Root -Directory -Depth 2 -Filter 'GameCenter' -ErrorAction SilentlyContinue
    }
    $dirs += @((Join-Path $env:ProgramData 'Wargaming.net\GameCenter'), (Join-Path $env:ProgramData 'Lesta\GameCenter')) | Where-Object { Test-Path $_ } | ForEach-Object { Get-Item $_ }
    foreach ($dir in $dirs) {
        if (-not $r.Contains('wargaming') -and (Test-Path (Join-Path $dir.FullName 'wgc.exe'))) { $r.wargaming = Join-Path $dir.FullName 'wgc.exe' }
        if (-not $r.Contains('lesta') -and (Test-Path (Join-Path $dir.FullName 'lgc.exe'))) { $r.lesta = Join-Path $dir.FullName 'lgc.exe' }
    }
    return $r
}

# Библиотеки Steam: из настроек самого Steam (libraryfolders.vdf) и папки steamapps на дисках (до 2 уровней).
function Find-SteamLibraries {
    $cand = New-Object System.Collections.Generic.List[string]
    foreach ($k in 'HKLM:\SOFTWARE\WOW6432Node\Valve\Steam', 'HKLM:\SOFTWARE\Valve\Steam') {
        try {
            $root = (Get-ItemProperty $k -ErrorAction Stop).InstallPath
            if (-not $root) { continue }
            $cand.Add($root)
            $vdf = Join-Path $root 'steamapps\libraryfolders.vdf'
            if (Test-Path $vdf) {
                foreach ($m in [regex]::Matches([IO.File]::ReadAllText($vdf), '"path"\s+"([^"]+)"')) { $cand.Add(($m.Groups[1].Value -replace '\\\\', '\')) }
            }
        } catch {}
    }
    foreach ($d in (Get-PSDrive -PSProvider FileSystem | Where-Object { $_.Free -gt 0 })) {
        foreach ($dir in Get-ChildItem $d.Root -Directory -Depth 2 -Filter 'steamapps' -ErrorAction SilentlyContinue) { $cand.Add($dir.Parent.FullName) }
    }
    $seen = @{}
    $out = @()
    foreach ($c in $cand) {
        $c = $c.TrimEnd('\')
        if (-not $c -or $seen.ContainsKey($c.ToLower()) -or $c -match '\\steamapps\\common\\' -or $c -match 'CClubSteamUpdate') { continue }
        $seen[$c.ToLower()] = $true
        if (Test-Path (Join-Path $c 'steamapps\appmanifest_*.acf')) { $out += $c }
    }
    return $out
}

# Папки игр Lesta и Wargaming: в них лежит game_info.xml (ищем на всех дисках до 2 уровней вглубь).
function Find-TankGames {
    $out = @()
    foreach ($d in (Get-PSDrive -PSProvider FileSystem | Where-Object { $_.Free -gt 0 })) {
        foreach ($dir in @(Get-Item $d.Root) + @(Get-ChildItem $d.Root -Directory -Depth 1 -ErrorAction SilentlyContinue)) {
            foreach ($g in Get-ChildItem $dir.FullName -Directory -ErrorAction SilentlyContinue) {
                if (Test-Path (Join-Path $g.FullName 'game_info.xml')) { $out += $g.FullName }
            }
        }
    }
    return @($out | Select-Object -Unique)
}

# ---------------------------------------------------------------- установка
if ($Install) {
    if (-not (Test-Admin)) { throw 'Запустите PowerShell от имени администратора.' }
    New-Item -ItemType Directory -Force -Path $Home_, $LogDir | Out-Null
    $self = Join-Path $Home_ 'steam-autoupdate.ps1'
    $scriptSha = ''
    if ($Api -notlike '__*') {
        # Скачан из C+CLub: сохраняем свежую копию (с BOM, чтобы Windows PowerShell читал кириллицу).
        $text = Invoke-RestMethod "$Api/game-agent/steam-autoupdate.ps1" -UseBasicParsing
        [IO.File]::WriteAllText($self, $text, $Utf8Bom)
        $scriptSha = -join ([Security.Cryptography.SHA256]::Create().ComputeHash($Utf8.GetBytes($text)) | ForEach-Object { $_.ToString('x2') })
    } elseif ($PSCommandPath -and $PSCommandPath -ne $self) {
        Copy-Item -LiteralPath $PSCommandPath -Destination $self -Force
    }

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
        $found = @(Find-SteamLibraries)
        $cfg = [ordered]@{
            libraries        = @($found)        # папки библиотек Steam (внутри них лежит steamapps)
            steamUser        = ''               # логин Steam-аккаунта, на котором куплены игры
            appUsers         = @{}              # если часть игр на другом аккаунте: { "271590": "login2" }
            onlyApps         = @()              # обновлять только эти appid (пусто = все установленные)
            skipApps         = @(228980)        # не трогать (228980 = Steamworks Common Redistributables)
            intervalMinutes  = 3                # как часто проверять обновления
            steamcmd         = $steamcmd
            server           = ''               # адрес C+CLub (заполняется при установке с токеном)
            token            = ''
            scriptSha        = ''
            launchers        = (Find-Launchers) # Riot Client, Lesta и Wargaming Game Center на этом сервере
            keepLaunchersRunning = $true        # запускать лаунчеры, если они закрыты
        }
        [IO.File]::WriteAllText($CfgPath, ($cfg | ConvertTo-Json -Depth 4), $Utf8)
    }
    $c = Get-Content $CfgPath -Raw -Encoding UTF8 | ConvertFrom-Json
    foreach ($k in 'server', 'token', 'scriptSha') { if (-not $c.PSObject.Properties[$k]) { $c | Add-Member $k '' } }
    if (-not $c.PSObject.Properties['launchers']) { $c | Add-Member launchers ([pscustomobject](Find-Launchers)) }
    if (-not $c.PSObject.Properties['keepLaunchersRunning']) { $c | Add-Member keepLaunchersRunning $true }
    if ($Token) { $c.token = $Token; $c.server = $Api }
    if ($scriptSha) { $c.scriptSha = $scriptSha }
    [IO.File]::WriteAllText($CfgPath, ($c | ConvertTo-Json -Depth 4), $Utf8)
    # В config.json токен: читать его могут только администраторы и SYSTEM.
    icacls $CfgPath /inheritance:r /grant:r 'SYSTEM:F' '*S-1-5-32-544:F' | Out-Null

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

    # Лаунчеры — обычные программы с окном: их держит запущенными задача под пользователем,
    # который сейчас вошёл на сервер (на сервере клуба он должен оставаться в системе).
    $found = @($c.launchers.PSObject.Properties | Where-Object { $_.Value })
    if ($found.Count) {
        $me = [Security.Principal.WindowsIdentity]::GetCurrent().Name
        $la = New-ScheduledTaskAction -Execute 'powershell.exe' -Argument ('-NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File "{0}" -Launchers' -f $self)
        $lt = @((New-ScheduledTaskTrigger -AtLogOn -User $me),
                (New-ScheduledTaskTrigger -Once -At (Get-Date).AddMinutes(1) -RepetitionInterval (New-TimeSpan -Minutes 5)))
        $lp = New-ScheduledTaskPrincipal -UserId $me -LogonType Interactive -RunLevel Highest
        $ls = New-ScheduledTaskSettingsSet -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 5) -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries
        Register-ScheduledTask -TaskName $LauncherTask -Action $la -Trigger $lt -Settings $ls -Principal $lp -Force | Out-Null
        Write-Host ("Лаунчеры: {0}. Их держит запущенными задача «{1}» под пользователем {2}." -f (($found | ForEach-Object { $LauncherNames[$_.Name] }) -join ', '), $LauncherTask, $me)
        Write-Host 'Войдите в каждом лаунчере в аккаунт и включите автообновление игр (в Riot Client: Настройки → VALORANT → Автообновление).' -ForegroundColor Yellow
    }

    Write-Host ''
    Write-Host "Готово. Задача «$TaskName» проверяет обновления каждые $interval мин." -ForegroundColor Green
    if ($c.token) { Write-Host 'Сервер подключён к C+CLub: список игр появится в разделе «Обновления» после первой проверки.' }
    Write-Host "1) Проверьте папки библиотек и впишите логин Steam в $CfgPath"
    Write-Host ("   Найдено библиотек: {0}" -f (@((Get-Content $CfgPath -Raw | ConvertFrom-Json).libraries) -join ', '))
    Write-Host "2) Один раз войдите в SteamCMD (пароль и Steam Guard вводите сами):"
    Write-Host ("   `"{0}`" +login ЛОГИН +quit" -f $steamcmd)
    Write-Host "3) Проверка: powershell -ExecutionPolicy Bypass -File `"$self`" -DryRun"
    return
}

if ($Uninstall) {
    Unregister-ScheduledTask -TaskName $TaskName -Confirm:$false -ErrorAction SilentlyContinue
    Unregister-ScheduledTask -TaskName $LauncherTask -Confirm:$false -ErrorAction SilentlyContinue
    Write-Host "Задачи «$TaskName» и «$LauncherTask» удалены. Файлы остались в $Home_."
    return
}

# ---------------------------------------------------------------- проверка и обновление
if (-not (Test-Path $CfgPath)) { throw "Нет $CfgPath. Сначала запустите скрипт с -Install." }
$cfg = Get-Content $CfgPath -Raw -Encoding UTF8 | ConvertFrom-Json

# ---------------------------------------------------------------- сторож лаунчеров (в сеансе пользователя)
if ($Launchers) {
    if ($cfg.PSObject.Properties['keepLaunchersRunning'] -and -not $cfg.keepLaunchersRunning) { return }
    $session = [Diagnostics.Process]::GetCurrentProcess().SessionId
    foreach ($l in @($cfg.launchers.PSObject.Properties)) {
        $exe = [string]$l.Value
        if (-not $exe -or -not (Test-Path -LiteralPath $exe)) { continue }
        $proc = [IO.Path]::GetFileNameWithoutExtension($exe)
        if (Get-Process $proc -ErrorAction SilentlyContinue | Where-Object { $_.SessionId -eq $session }) { continue }
        try {
            Start-Process -FilePath $exe -WorkingDirectory (Split-Path $exe) -WindowStyle Minimized
            Write-Log ("{0} был закрыт — запустил снова, чтобы он обновлял игры." -f $LauncherNames[$l.Name])
        } catch { Write-Log ("Не удалось запустить {0}: {1}" -f $LauncherNames[$l.Name], $_.Exception.Message) 'WARN' }
    }
    return
}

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
    $linked = ($cfg.PSObject.Properties['token'] -and $cfg.token -and $cfg.server)

    # ---- связь с C+CLub
    function Invoke-CClub([string]$method, [string]$path, $body) {
        $h = @{ Authorization = 'Bearer ' + $cfg.token; 'X-Agent-Host' = $env:COMPUTERNAME; Accept = 'application/json' }
        $p = @{ Uri = ($cfg.server.TrimEnd('/') + '/api/v1/games/' + $path); Method = $method; Headers = $h; TimeoutSec = 30; UseBasicParsing = $true }
        if ($body) { $p.Body = $Utf8.GetBytes(($body | ConvertTo-Json -Depth 5 -Compress)); $p.ContentType = 'application/json; charset=utf-8' }
        return Invoke-RestMethod @p
    }
    $forced = @()
    if ($linked) {
        try {
            $remote = Invoke-CClub 'GET' 'config' $null
            $forced = @($remote.force | ForEach-Object { [string]$_ })
            # Новая версия скрипта: скачиваем, сверяем SHA-256 и подменяем файл — заработает со следующего запуска.
            if ($remote.script -and $remote.script.sha256 -and $remote.script.sha256 -ne $cfg.scriptSha -and $PSCommandPath) {
                $text = Invoke-RestMethod $remote.script.url -UseBasicParsing -TimeoutSec 30
                $sha = -join ([Security.Cryptography.SHA256]::Create().ComputeHash($Utf8.GetBytes($text)) | ForEach-Object { $_.ToString('x2') })
                if ($sha -eq $remote.script.sha256 -and $text -match 'CClubSteamUpdate') {
                    [IO.File]::WriteAllText($PSCommandPath, $text, $Utf8Bom)
                    $cfg.scriptSha = $sha
                    [IO.File]::WriteAllText($CfgPath, ($cfg | ConvertTo-Json -Depth 4), $Utf8)
                    Write-Log 'Скрипт обновлён из C+CLub — новая версия начнёт работу со следующей проверки.'
                }
            }
        } catch { Write-Log ('C+CLub недоступен: ' + $_.Exception.Message) 'WARN' }
    }

    function Get-AcfValue([string]$text, [string]$key) {
        $m = [regex]::Match($text, '"' + [regex]::Escape($key) + '"\s+"([^"]*)"')
        if ($m.Success) { return $m.Groups[1].Value } else { return $null }
    }

    # Список библиотек пуст — находим их сами и запоминаем в config.json.
    if (-not @($cfg.libraries | Where-Object { $_ }).Count) {
        $libs = @(Find-SteamLibraries)
        if ($libs.Count) {
            $cfg.libraries = $libs
            if (-not $DryRun) { [IO.File]::WriteAllText($CfgPath, ($cfg | ConvertTo-Json -Depth 4), $Utf8) }
            Write-Log ('Найдены библиотеки Steam: ' + ($libs -join ', '))
        } else { Write-Log 'Библиотеки Steam не найдены — укажите их в libraries в config.json.' 'WARN' }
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
            if ($only.Count -and $only -notcontains $id -and $forced -notcontains $id) { continue }
            if ($skip -contains $id) { continue }
            $games += [pscustomobject]@{ Source = 'steam'; Key = $id; Id = $id; Name = (Get-AcfValue $t 'name'); InstallDir = (Get-AcfValue $t 'installdir');
                Build = (Get-AcfValue $t 'buildid'); Manifest = $f.FullName; Library = $lib; Latest = $null; State = 'unknown'; Error = $null }
        }
    }
    # ---- игры лаунчеров: Valorant (Riot), танки Lesta и Wargaming
    $launcherStatus = @()
    $other = @()
    $lc = $null
    if ($cfg.PSObject.Properties['launchers']) { $lc = $cfg.launchers }
    function Test-Running([string]$exe) {
        if (-not $exe) { return $false }
        return [bool](Get-Process ([IO.Path]::GetFileNameWithoutExtension($exe)) -ErrorAction SilentlyContinue)
    }
    if ($lc -and $lc.PSObject.Properties['riot'] -and $lc.riot) {
        $running = Test-Running $lc.riot
        $auto = $null
        $yaml = Join-Path $env:ProgramData 'Riot Games\Metadata\valorant.live\valorant.live.product_settings.yaml'
        if (Test-Path $yaml) {
            $y = [IO.File]::ReadAllText($yaml)
            $auto = $y -match 'auto_patching_enabled_by_player:\s*true'
            $m = [regex]::Match($y, 'product_install_full_path:\s*"([^"]+)"')
            $exe = if ($m.Success) { Join-Path ($m.Groups[1].Value -replace '/', '\') 'ShooterGame\Binaries\Win64\VALORANT-Win64-Shipping.exe' } else { $null }
            if ($exe -and (Test-Path -LiteralPath $exe)) {
                $item = Get-Item -LiteralPath $exe
                # Версия зашита в сам файл игры строкой «release-13.11-shipping-…-6022148». Читаем файл
                # только когда он изменился, результат запоминаем в valorant.json.
                $vcache = Join-Path $Home_ 'valorant.json'
                $ticks = [string]$item.LastWriteTimeUtc.Ticks
                $localVer = $null; $localCl = $null
                $cached = $null
                try { $cached = Get-Content $vcache -Raw -Encoding UTF8 | ConvertFrom-Json } catch {}
                if ($cached -and [string]$cached.ticks -eq $ticks) { $localVer = $cached.version; $localCl = $cached.cl }
                else {
                    $fs = $null
                    try {
                        $fs = [IO.File]::Open($exe, 'Open', 'Read', 'ReadWrite')
                        $latin = [Text.Encoding]::GetEncoding(28591)
                        $buf = New-Object byte[] (16MB); $tail = ''
                        while (($n = $fs.Read($buf, 0, $buf.Length)) -gt 0) {
                            $chunk = $tail + $latin.GetString($buf, 0, $n)
                            $mm = [regex]::Match($chunk, 'release-(\d{2}\.\d{2})-shipping-\d+-(\d{5,})')
                            if ($mm.Success) { $localCl = $mm.Groups[2].Value; $localVer = $mm.Groups[1].Value + '.00.' + $localCl; break }
                            $tail = $chunk.Substring([Math]::Max(0, $chunk.Length - 200))
                        }
                    } catch {} finally { if ($fs) { $fs.Dispose() } }
                    if (-not $DryRun) { [IO.File]::WriteAllText($vcache, (@{ ticks = $ticks; version = $localVer; cl = $localCl } | ConvertTo-Json), $Utf8) }
                }
                $g = [pscustomobject]@{ Source = 'riot'; Key = 'valorant'; Name = 'VALORANT'; Build = $null; Latest = $null; State = 'unknown'; Error = $null }
                $g.Build = if ($localVer) { $localVer } else { 'файл от ' + $item.LastWriteTime.ToString('dd.MM.yyyy') }
                try {
                    # Последняя версия — по справочнику valorant-api.com (сторонний, не Riot).
                    $v = (Invoke-RestMethod 'https://valorant-api.com/v1/version' -TimeoutSec 20 -UseBasicParsing).data
                    $g.Latest = [string]$v.version
                    $remoteCl = ([regex]::Matches(([string]$v.version + ' ' + [string]$v.riotClientVersion), '\d{5,}') | ForEach-Object { $_.Value } | Select-Object -Last 1)
                    $fresh = $null
                    if ($localCl -and $remoteCl) { $fresh = ($localCl -eq $remoteCl) }
                    elseif ($v.buildDate) { $fresh = ($item.LastWriteTimeUtc -ge ([datetime]$v.buildDate).ToUniversalTime().AddHours(-12)) }   # нет номера — сравниваем дату файла с датой сборки
                    if ($fresh -eq $true) { $g.State = 'ok' } elseif ($fresh -eq $false) { $g.State = $(if ($running) { 'updating' } else { 'outdated' }) }
                } catch { Write-Log ('VALORANT: не удалось узнать последнюю версию — ' + $_.Exception.Message) 'WARN' }
                if (-not $running) { $g.Error = 'Riot Client не запущен — Valorant не обновится.' }
                elseif ($auto -eq $false) { $g.Error = 'В Riot Client выключено автообновление Valorant: Настройки → VALORANT → включить автообновление.' }
                $other += $g
            }
        }
        $launcherStatus += @{ key = 'riot'; name = 'Riot Client'; running = $running; auto_update = $auto }
    }
    $tankNames = @{ 'MT.RU.PRODUCTION' = 'Мир танков'; 'MT.PT.PRODUCTION' = 'Мир танков · общий тест'; 'WOT.EU.PRODUCTION' = 'World of Tanks (EU)';
        'WOT.NA.PRODUCTION' = 'World of Tanks (NA)'; 'WOT.ASIA.PRODUCTION' = 'World of Tanks (Asia)'; 'WOWS.WW.PRODUCTION' = 'World of Warships'; 'MK.RU.PRODUCTION' = 'Мир кораблей';
        'WOTB.WW.PRODUCTION' = 'World of Tanks Blitz'; 'WOTB.RU.PRODUCTION' = 'Tanks Blitz'; 'TB.RU.PRODUCTION' = 'Tanks Blitz' }
    $tankRunning = @{}
    $tankAuto = @{}
    foreach ($src in 'lesta', 'wargaming') {
        if (-not ($lc -and $lc.PSObject.Properties[$src] -and $lc.$src)) { continue }
        $exe = [string]$lc.$src
        $tankRunning[$src] = Test-Running $exe
        $tankAuto[$src] = $null
        $prefs = Join-Path (Split-Path $exe) 'preferences.xml'
        if (Test-Path $prefs) {
            $m = [regex]::Match([IO.File]::ReadAllText($prefs), '(?i)<[a-z_]*auto_?update[a-z_]*>\s*(true|false|0|1)\s*<')
            if ($m.Success) { $tankAuto[$src] = $m.Groups[1].Value -in @('true', '1') }
        }
        $launcherStatus += @{ key = $src; name = $LauncherNames[$src]; running = $tankRunning[$src]; auto_update = $tankAuto[$src] }
    }
    # Файл может быть занят лаунчером, который как раз обновляет игру: читаем с общим доступом.
    function Read-Shared([string]$path) {
        $fs = [IO.File]::Open($path, 'Open', 'Read', 'ReadWrite,Delete')
        try { return (New-Object IO.StreamReader($fs, $Utf8)).ReadToEnd() } finally { $fs.Dispose() }
    }
    $tankDirs = @(Find-TankGames)
    Write-Log ('Игры Lesta/Wargaming: ' + $(if ($tankDirs.Count) { $tankDirs -join '; ' } else { 'не найдены' }))
    foreach ($dir in $tankDirs) {
        try { $t = Read-Shared (Join-Path $dir 'game_info.xml') }
        catch { Write-Log ("Не удалось прочитать {0}\game_info.xml: {1}" -f $dir, $_.Exception.Message) 'WARN'; continue }
        $id = [regex]::Match($t, '<id>\s*([^<\s]+)\s*</id>').Groups[1].Value
        $ver = [regex]::Match($t, '<version name="client" installed="([^"]*)" available="([^"]*)"')
        if (-not $id -or -not $ver.Success) { Write-Log ("{0}: в game_info.xml нет id или версии клиента" -f $dir) 'WARN'; continue }
        # Чей лаунчер: игры Lesta (Мир танков, Мир кораблей, Tanks Blitz) — по id и по папке.
        $src = $(if ($id -match '^(MT|MK|TB)\.' -or $id -match '\.RU\.' -or $dir -match 'Lesta') { 'lesta' } else { 'wargaming' })
        $running = [bool]$tankRunning[$src]
        $g = [pscustomobject]@{ Source = $src; Key = $id; Name = $(if ($tankNames[$id]) { $tankNames[$id] } else { $id }); Build = $ver.Groups[1].Value; Latest = $ver.Groups[2].Value; State = 'ok'; Error = $null }
        if ($g.Build -ne $g.Latest) { $g.State = $(if ($running) { 'updating' } else { 'outdated' }) }
        if (-not $tankRunning.ContainsKey($src)) {
            $g.Error = $LauncherNames[$src] + ' не найден на сервере — игра не обновится сама.'
            if ($g.State -eq 'ok') { $g.State = 'unknown' }
        } elseif (-not $running) {
            $g.Error = $LauncherNames[$src] + ' не запущен — новые версии не проверяются и не скачиваются.'
            if ($g.State -eq 'ok') { $g.State = 'unknown' }
        } elseif ($tankAuto[$src] -eq $false) { $g.Error = 'В ' + $LauncherNames[$src] + ' выключено автообновление игр.' }
        $other += $g
    }

    # Версия игры лаунчера изменилась с прошлой проверки — значит, она обновилась: сообщаем в C+CLub.
    $statePath = Join-Path $Home_ 'state.json'
    $prev = @{}
    try { (Get-Content $statePath -Raw -Encoding UTF8 | ConvertFrom-Json).PSObject.Properties | ForEach-Object { $prev[$_.Name] = [string]$_.Value } } catch {}
    $launcherEvents = @()
    $now_ = @{}
    foreach ($g in $other) {
        $k = $g.Source + ':' + $g.Key
        $now_[$k] = $g.Build
        if ($prev.ContainsKey($k) -and $prev[$k] -and $g.Build -and $prev[$k] -ne $g.Build) {
            Write-Log ("{0} обновлена лаунчером: {1} → {2}" -f $g.Name, $prev[$k], $g.Build)
            $launcherEvents += @{ source = $g.Source; key = $g.Key; ok = $true; from = $prev[$k]; to = $g.Build }
        }
    }
    if (-not $DryRun) { [IO.File]::WriteAllText($statePath, ($now_ | ConvertTo-Json), $Utf8) }
    foreach ($g in $other) { if ($g.State -ne 'ok' -or $g.Error) { Write-Log ("{0}: {1} → {2}. {3}" -f $g.Name, $g.Build, $g.Latest, $g.Error) } }

    if (-not $games.Count -and -not $other.Count) { Write-Log 'Игр для проверки не найдено.' 'WARN'; return }

    function Send-Report($events, [bool]$complete) {
        if (-not $linked -or $DryRun) { return }
        $list = @(@($games) + @($other) | ForEach-Object {
            $item = @{ source = $_.Source; key = [string]$_.Key; name = $_.Name; build = $_.Build; latest = $_.Latest; state = $_.State; error = $_.Error }
            if ($_.Source -eq 'steam') { $item.app_id = [int]$_.Id }
            $item })
        try { Invoke-CClub 'POST' 'report' @{ games = $list; events = @($events); complete = $complete; launchers = @($launcherStatus) } | Out-Null }
        catch { Write-Log ('Не удалось отправить отчёт в C+CLub: ' + $_.Exception.Message) 'WARN' }
    }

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
            $g.Latest = Get-LatestBuild $g.Id
            if (-not $g.Latest) { Write-Log ("{0} ({1}): Steam не вернул номер сборки" -f $g.Name, $g.Id) 'WARN' }
            elseif ($g.Latest -eq $g.Build) { $g.State = 'ok' }
            else { $g.State = 'outdated' }
        } catch {
            Write-Log ("{0} ({1}): не удалось узнать версию — {2}" -f $g.Name, $g.Id, $_.Exception.Message) 'WARN'
        }
        if ($g.State -eq 'outdated' -or $Force -or $forced -contains $g.Id) { $todo += $g }
    }
    if (-not $todo.Count) {
        if ($DryRun) { Write-Log ("Все {0} Steam-игр в актуальной версии." -f $games.Count) }
        Send-Report $launcherEvents $true
        return
    }

    foreach ($g in $todo) {
        if ($g.State -eq 'outdated') { Write-Log ("Есть обновление: {0} ({1}) сборка {2} → {3}" -f $g.Name, $g.Id, $g.Build, $g.Latest) }
        else { Write-Log ("Проверка файлов по запросу: {0} ({1})" -f $g.Name, $g.Id) }
    }
    if ($DryRun) { return }

    if (Get-Process steam -ErrorAction SilentlyContinue) {
        Write-Log 'На сервере запущен клиент Steam. Если он тоже обновляет эту библиотеку, они будут мешать друг другу — отключите в нём автообновление или закройте его.' 'WARN'
    }
    $inv = [Globalization.CultureInfo]::InvariantCulture
    # Вошёл ли SteamCMD в аккаунт: после ручного входа логин сохраняется в steamcmd\config\config.vdf.
    $vdf = Join-Path (Split-Path $steamcmd) 'config\config.vdf'
    $known = ''
    if (Test-Path $vdf) { $known = [IO.File]::ReadAllText($vdf) }
    # Steam ответил «Rate Limit Exceeded» — 30 минут не входим, чтобы не продлевать блокировку.
    $pausePath = Join-Path $Home_ 'steam-pause.txt'
    $pausedUntil = $null
    try { $pausedUntil = [datetime]::Parse((Get-Content $pausePath -Raw).Trim(), $inv, [Globalization.DateTimeStyles]::RoundtripKind) } catch {}
    if ($pausedUntil -and $pausedUntil -lt (Get-Date)) { $pausedUntil = $null }
    # Игры, которых нет в аккаунте: помним сутки, чтобы не входить в Steam ради них при каждой проверке.
    $nsPath = Join-Path $Home_ 'not-owned.json'
    $notOwned = @{}
    try { (Get-Content $nsPath -Raw -Encoding UTF8 | ConvertFrom-Json).PSObject.Properties | ForEach-Object { $notOwned[$_.Name] = $_.Value } } catch {}
    function Save-NotOwned { if (-not $DryRun) { [IO.File]::WriteAllText($nsPath, ($notOwned | ConvertTo-Json -Depth 3), $Utf8) } }

    $events = New-Object System.Collections.ArrayList
    $groups = [ordered]@{}
    foreach ($g in $todo) {
        $user = [string]$cfg.steamUser
        if ($cfg.appUsers -and $cfg.appUsers.PSObject.Properties[$g.Id]) { $user = [string]$cfg.appUsers.($g.Id) }
        $g | Add-Member User $user -Force
        $g | Add-Member From $g.Build -Force
        $isForced = $Force -or ($forced -contains $g.Id)
        $ns = $notOwned[$g.Id]
        if (-not $user) { $g.State = 'failed'; $g.Error = 'Не указан логин Steam в config.json.'; continue }
        if ($known -notmatch ('"' + [regex]::Escape($user) + '"')) {
            # Без сохранённого входа SteamCMD спросил бы пароль — не запускаем, только показываем в C+CLub.
            $g.State = 'failed'; $g.Error = "SteamCMD ещё не вошёл в аккаунт «$user». Один раз выполните вручную: steamcmd +login $user +quit"; continue
        }
        if ($ns -and $ns.user -eq $user -and -not $isForced -and ([datetime]$ns.at -gt (Get-Date).AddHours(-24))) {
            $g.State = 'not_owned'; $g.Error = "Нет в аккаунте «$user»"; continue
        }
        if ($pausedUntil) {
            $g.State = 'outdated'; $g.Error = 'Steam временно ограничил вход. Повтор после ' + $pausedUntil.ToString('HH:mm') + '.'; continue
        }
        $g.State = 'queued'
        if (-not $groups.Contains($user)) { $groups[$user] = New-Object System.Collections.ArrayList }
        [void]$groups[$user].Add($g)
    }
    Send-Report $launcherEvents $false

    # Прогресс обновления для полоски в C+CLub (не чаще раза в 10 секунд; ошибки связи не мешают обновлению).
    function Send-Progress($game, [string]$stage, [double]$pct, [int64]$done, [int64]$total) {
        if (-not $linked) { return }
        try { Invoke-CClub 'POST' 'progress' @{ source = 'steam'; key = [string]$game.Id; progress = [math]::Round($pct, 2); done = $done; total = $total; stage = $stage } | Out-Null } catch {}
    }

    # Итог по одной игре: перенос appmanifest, статус, событие для C+CLub.
    function Complete-Game($g, [bool]$ok, [string]$msg, [double]$mins) {
        if ($ok) {
            # SteamCMD пишет свой appmanifest в <папка игры>\steamapps. Переносим его в библиотеку,
            # чтобы Steam на клиентах видел новую сборку и не пытался обновлять игру сам.
            $cmdManifest = Join-Path $g.GameDir ("steamapps\appmanifest_{0}.acf" -f $g.Id)
            if (Test-Path $cmdManifest) {
                $t = [IO.File]::ReadAllText($cmdManifest)
                $t = [regex]::Replace($t, '("installdir"\s+")[^"]*(")', { param($m) $m.Groups[1].Value + $g.InstallDir + $m.Groups[2].Value })
                Copy-Item -LiteralPath $g.Manifest -Destination ($g.Manifest + '.bak') -Force
                [IO.File]::WriteAllText($g.Manifest, $t, $Utf8)
                $nb = Get-AcfValue $t 'buildid'
                if ($nb) { $g.Build = $nb }
            }
            $g.State = 'ok'; $g.Error = $null
            if ($g.Latest -and $g.Build -ne $g.Latest) { $g.State = 'outdated' }
            $notOwned.Remove($g.Id)
            Write-Log ("Готово: {0} — сборка {1}, {2} мин." -f $g.Name, $g.Build, $mins)
            [void]$events.Add(@{ source = 'steam'; key = [string]$g.Id; app_id = [int]$g.Id; ok = $true; from = $g.From; to = $g.Build; minutes = $mins })
        } elseif ($msg -eq 'not_owned') {
            $g.State = 'not_owned'; $g.Error = "Нет в аккаунте «$($g.User)»"
            $notOwned[$g.Id] = @{ user = $g.User; at = (Get-Date).ToString('o') }
            Write-Log ("{0}: нет в аккаунте {1}" -f $g.Name, $g.User) 'WARN'
        } else {
            $g.State = 'failed'; $g.Error = $msg
            Write-Log ("{0}: {1}" -f $g.Name, $msg) 'ERROR'
            [void]$events.Add(@{ source = 'steam'; key = [string]$g.Id; app_id = [int]$g.Id; ok = $false; from = $g.From; to = $g.Latest; minutes = $mins; message = $msg })
        }
    }

    # Понятная причина вместо кода SteamCMD.
    function Get-SteamReason([string]$text) {
        if ($text -match 'No subscription') { return 'not_owned' }
        if ($text -match 'Not enough disk space|0x202\b') { return 'Не хватает места на диске.' }
        if ($text -match 'Disk write failure|0x6\b') { return 'Ошибка записи на диск: файлы игры заняты (игра запущена?) или нет прав.' }
        if ($text -match 'Missing file permissions') { return 'Нет прав на запись в папку игры.' }
        if ($text -match '0x402\b|0x602\b|0x10E\b|Failed to download|Timeout') { return 'Обрыв загрузки. Повторим при следующей проверке.' }
        $c = [regex]::Match($text, 'state is (0x[0-9a-fA-F]+)')
        if ($c.Success) { return 'SteamCMD не смог обновить игру (код ' + $c.Groups[1].Value + '). Повторим при следующей проверке.' }
        return 'SteamCMD не смог обновить игру. Подробности — в logs\steamcmd-*.log.'
    }

    # Один запуск SteamCMD и один вход на всю очередь аккаунта: Steam ограничивает частые входы.
    # Вывод читается построчно: прогресс идёт в полоску, итог каждой игры — сразу в C+CLub.
    foreach ($user in @($groups.Keys)) {
        $queue = @($groups[$user])
        $a = New-Object System.Collections.ArrayList
        $first = $true
        foreach ($g in $queue) {
            $g | Add-Member GameDir (Join-Path (Join-Path $g.Library 'steamapps\common') $g.InstallDir) -Force
            [void]$a.AddRange(@('+force_install_dir', $g.GameDir))
            if ($first) { [void]$a.AddRange(@('+login', $user)); $first = $false }
            [void]$a.AddRange(@('+app_update', $g.Id))
            if ($g.Latest -and $g.Latest -eq $g.Build) { [void]$a.Add('validate') }   # «Проверить» из админки: сверка файлов
        }
        [void]$a.Add('+quit')
        Write-Log ("SteamCMD ({0}): обновляю {1} игр — {2}" -f $user, $queue.Count, (($queue | ForEach-Object { $_.Name }) -join ', '))

        $psi = New-Object Diagnostics.ProcessStartInfo
        $psi.FileName = $steamcmd
        $psi.Arguments = ($a | ForEach-Object { if ($_ -match '\s') { '"' + $_ + '"' } else { $_ } }) -join ' '
        $psi.UseShellExecute = $false; $psi.CreateNoWindow = $true
        $psi.RedirectStandardOutput = $true; $psi.RedirectStandardError = $true; $psi.RedirectStandardInput = $true
        $p = [Diagnostics.Process]::Start($psi)
        $p.StandardInput.Close()
        $errTask = $p.StandardError.ReadToEndAsync()
        $sb = New-Object Text.StringBuilder
        $deadline = (Get-Date).AddHours(12)
        $lastSent = [datetime]::MinValue; $lastPing = Get-Date; $timedOut = $false
        $ci = 0; $gameStart = Get-Date; $loginError = $null; $chunk = New-Object Text.StringBuilder
        $queue[0].State = 'updating'; Send-Report @() $false
        $pending = $p.StandardOutput.ReadLineAsync()
        while ($true) {
            if ($pending.Wait(1000)) {
                $line = $pending.Result
                if ($null -eq $line) { break }
                [void]$sb.AppendLine($line); [void]$chunk.AppendLine($line)
                if ($line -match 'Rate Limit Exceeded') { $loginError = 'rate' }
                elseif ($line -match 'Login Failure|Invalid Password|Two-factor|Cached credentials not found|Steam Guard') { $loginError = 'login' }
                $m = [regex]::Match($line, 'Update state \(0x[0-9a-fA-F]+\) ([a-zA-Z ]+), progress: ([\d.]+) \((\d+) / (\d+)\)')
                if ($m.Success -and $ci -lt $queue.Count -and ((Get-Date) - $lastSent).TotalSeconds -ge 10) {
                    Send-Progress $queue[$ci] $m.Groups[1].Value.Trim() ([double]::Parse($m.Groups[2].Value, $inv)) ([int64]$m.Groups[3].Value) ([int64]$m.Groups[4].Value)
                    $lastSent = Get-Date
                }
                $r = [regex]::Match($line, "(Success! App '(\d+)' (fully installed|already up to date))|(Error! App '(\d+)' state is)|(ERROR! Failed to install app '(\d+)')")
                if ($r.Success) {
                    $id = @($r.Groups[2].Value, $r.Groups[5].Value, $r.Groups[7].Value) | Where-Object { $_ } | Select-Object -First 1
                    $g = $queue | Where-Object { $_.Id -eq $id } | Select-Object -First 1
                    if ($g -and $g.State -in @('updating', 'queued')) {
                        $mins = [math]::Round(((Get-Date) - $gameStart).TotalMinutes, 1)
                        if ($r.Groups[1].Success) { Complete-Game $g $true $null $mins } else { Complete-Game $g $false (Get-SteamReason $chunk.ToString()) $mins }
                        $chunk.Clear() | Out-Null; $gameStart = Get-Date
                        while ($ci -lt $queue.Count -and $queue[$ci].State -notin @('updating', 'queued')) { $ci++ }
                        if ($ci -lt $queue.Count) { $queue[$ci].State = 'updating' }
                        Send-Report @() $false
                    }
                }
                $pending = $p.StandardOutput.ReadLineAsync()
            }
            if ((Get-Date) -gt $deadline) { $timedOut = $true; break }
            # Раз в минуту — знак, что сервер на связи, даже если SteamCMD долго молчит.
            if ($linked -and ((Get-Date) - $lastPing).TotalSeconds -ge 60 -and ((Get-Date) - $lastSent).TotalSeconds -ge 60) {
                try { Invoke-CClub 'GET' 'config' $null | Out-Null } catch {}
                $lastPing = Get-Date
            }
        }
        if ($timedOut) { try { $p.Kill() } catch {} }
        $p.WaitForExit(30000) | Out-Null
        [IO.File]::AppendAllText((Join-Path $LogDir ('steamcmd-{0}.log' -f (Get-Date -Format 'yyyyMMdd'))), $sb.ToString() + $errTask.Result, $Utf8)

        # Игры, по которым SteamCMD не дал итога.
        $left = @($queue | Where-Object { $_.State -in @('updating', 'queued') })
        if ($loginError -eq 'rate') {
            $until = (Get-Date).AddMinutes(30)
            if (-not $DryRun) { [IO.File]::WriteAllText($pausePath, $until.ToString('o'), $Utf8) }
            Write-Log ('Steam ограничил вход (Rate Limit Exceeded) — следующая попытка после ' + $until.ToString('HH:mm')) 'WARN'
            foreach ($g in $left) { $g.State = 'outdated'; $g.Error = 'Steam временно ограничил вход. Повтор после ' + $until.ToString('HH:mm') + '.' }
        } elseif ($loginError -eq 'login') {
            Write-Log "SteamCMD не вошёл в аккаунт $user" 'ERROR'
            foreach ($g in $left) { $g.State = 'failed'; $g.Error = "SteamCMD не вошёл в аккаунт «$user». Войдите вручную ещё раз: steamcmd +login $user +quit" }
        } else {
            foreach ($g in $left) {
                $msg = $(if ($timedOut) { 'SteamCMD не закончил за 12 часов и был остановлен.' } else { Get-SteamReason $chunk.ToString() })
                Complete-Game $g $false $msg 0
            }
        }
        Save-NotOwned
        Send-Report @() $false
    }
    Save-NotOwned
    Send-Report $events $true
} finally {
    $mutex.ReleaseMutex()
}
