param(
    [ValidateSet('start', 'stop', 'inspect')][string]$Action = 'start',
    [string]$LanAddress,
    [ValidateRange(1,65535)][int]$FrontendPort = 5173,
    [ValidateRange(1,65535)][int]$BackendPort = 8000,
    [string]$HttpsCert,
    [string]$HttpsKey
)
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$runtime = Join-Path $root '.dev-lan'
$statePath = Join-Path $runtime 'processes.json'
$backend = Join-Path $root 'backend'
$frontend = Join-Path $root 'frontend'

function Get-LanNetwork {
    $adapters = [Net.NetworkInformation.NetworkInterface]::GetAllNetworkInterfaces() |
        Where-Object { $_.OperationalStatus -eq 'Up' -and $_.NetworkInterfaceType -notin @('Loopback','Tunnel') }
    $candidates = @(
        foreach ($adapter in $adapters) {
            $properties = $adapter.GetIPProperties()
            $gateway = $properties.GatewayAddresses | Where-Object { $_.Address.AddressFamily -eq 'InterNetwork' -and $_.Address.ToString() -ne '0.0.0.0' }
            if (!$gateway -and !$LanAddress) { continue }
            foreach ($address in $properties.UnicastAddresses) {
                $ip = $address.Address.ToString()
                if ($address.Address.AddressFamily -ne 'InterNetwork' -or $ip.StartsWith('169.254.') -or ($LanAddress -and $LanAddress -ne $ip)) { continue }
                $bytes = $address.Address.GetAddressBytes()
                $mask = $address.IPv4Mask.GetAddressBytes()
                $prefix = (($mask | ForEach-Object { [Convert]::ToString($_, 2) }) -join '' -replace '0', '').Length
                $network = (0..3 | ForEach-Object { $bytes[$_] -band $mask[$_] }) -join '.'
                [pscustomobject]@{ Address = $ip; Cidr = "$network/$prefix"; Interface = $adapter.Name }
            }
        }
    )
    if ($candidates.Count -eq 1) { return $candidates[0] }
    if ($candidates.Count -gt 1 -and !$LanAddress) {
        try {
            $preferred = Get-NetRoute -AddressFamily IPv4 -DestinationPrefix '0.0.0.0/0' |
                Sort-Object @{Expression={$_.RouteMetric + $_.InterfaceMetric}} |
                Select-Object -First 1 -ExpandProperty InterfaceAlias
            $matching = @($candidates | Where-Object Interface -eq $preferred)
            if ($matching.Count -eq 1) { return $matching[0] }
        } catch {
            Write-Verbose $_
        }
    }
    throw "Could not select one active LAN address. Candidates: $($candidates.Address -join ', '). Use -LanAddress to select one."
}

function Get-OwnedProcess($entry) {
    $process = Get-Process -Id $entry.pid -ErrorAction SilentlyContinue
    if ($process -and $process.StartTime.ToUniversalTime().Ticks.ToString() -eq $entry.started -and $process.Path -eq $entry.executable) {
        return $process
    }
}

function Stop-TrackedServers {
    if (!(Test-Path -LiteralPath $statePath)) { return }
    $entries = Get-Content -LiteralPath $statePath -Raw | ConvertFrom-Json
    foreach ($entry in $entries) {
        $process = Get-OwnedProcess $entry
        if ($process) {
            if ($entry.tree) {
                & taskkill.exe /PID $process.Id /T /F | Out-Host
                if ($LASTEXITCODE -ne 0 -and (Get-OwnedProcess $entry)) {
                    throw "Could not stop $($entry.name) (PID $($entry.pid))."
                }
            } else {
                Stop-Process -InputObject $process
            }
            Write-Host "Stopped $($entry.name) (PID $($entry.pid))."
        }
    }
    Remove-Item -LiteralPath $statePath
}

function Start-TrackedServer($name, $directory, $port) {
    $runner = Join-Path $PSScriptRoot 'dev-service.bat'
    $arguments = '/d /s /c ""{0}" {1} {2}"' -f $runner, $name, $port
    $process = Start-Process -FilePath $env:ComSpec -ArgumentList $arguments -WorkingDirectory $directory -PassThru -WindowStyle Normal
    [pscustomobject]@{ name = $name; pid = $process.Id; started = $process.StartTime.ToUniversalTime().Ticks.ToString(); executable = $env:ComSpec; tree = $true }
}

New-Item -ItemType Directory -Force -Path $runtime | Out-Null
$launcherLock = [IO.File]::Open((Join-Path $runtime 'launcher.lock'), 'OpenOrCreate', 'ReadWrite', 'None')
try {
if ($Action -eq 'stop') { Stop-TrackedServers; exit 0 }

$lan = Get-LanNetwork
Write-Host "LAN address $($lan.Address) on $($lan.Interface), subnet $($lan.Cidr)"
if ($Action -eq 'inspect') { exit 0 }

if (Test-Path -LiteralPath $statePath) {
    $stored = Get-Content -LiteralPath $statePath -Raw | ConvertFrom-Json
    $active = @($stored | Where-Object { Get-OwnedProcess $_ })
    if ($active.Count) { throw 'Project servers are already running. Use stop-dev.bat before restarting.' }
}
$busy = @( [Net.NetworkInformation.IPGlobalProperties]::GetIPGlobalProperties().GetActiveTcpListeners() |
    Where-Object { $_.Port -in @($FrontendPort, $BackendPort) } )
if ($busy.Count) { throw "Port $FrontendPort or $BackendPort is already in use. Stop the previous development server before running start-dev.bat." }

$php = (Get-Command php.exe).Source
Get-Command npm.cmd -ErrorAction Stop | Out-Null
$autoload = Join-Path $backend 'vendor/autoload.php'
$vite = Join-Path $frontend 'node_modules/vite/bin/vite.js'
foreach ($required in @($autoload, $vite, (Join-Path $backend '.env'))) {
    if (!(Test-Path -LiteralPath $required)) { throw "Missing $required. See README.md for installation." }
}
if (Test-Path -LiteralPath (Join-Path $backend 'bootstrap/cache/config.php')) {
    throw 'Laravel configuration is cached. Run php artisan config:clear from backend before using the development launcher.'
}

$env:APP_ENV = 'local'
if ([bool]$HttpsCert -ne [bool]$HttpsKey) { throw 'Provide both -HttpsCert and -HttpsKey to enable HTTPS.' }
$frontendScheme = 'http'
$env:SESSION_SECURE_COOKIE = 'false'
if ($HttpsCert) {
    $env:ATTENDANCE_DEV_HTTPS_CERT = (Resolve-Path -LiteralPath $HttpsCert).Path
    $env:ATTENDANCE_DEV_HTTPS_KEY = (Resolve-Path -LiteralPath $HttpsKey).Path
    $frontendScheme = 'https'
    $env:SESSION_SECURE_COOKIE = 'true'
}
$env:APP_URL = "${frontendScheme}://$($lan.Address):${FrontendPort}"
$env:SESSION_SAME_SITE = 'lax'
$env:SESSION_DOMAIN = 'null'
$env:SANCTUM_STATEFUL_DOMAINS = "localhost:${FrontendPort},127.0.0.1:${FrontendPort},$($lan.Address):${FrontendPort}"
$env:ATTENDANCE_DEV_API_TARGET = "http://127.0.0.1:${BackendPort}"
$env:ATTENDANCE_DEV_LAN_CIDR = $lan.Cidr

$envText = Get-Content -LiteralPath (Join-Path $backend '.env') -Raw
if (!$env:ATTENDANCE_LOCAL_PROXY_KEY -and $envText -notmatch '(?m)^ATTENDANCE_LOCAL_PROXY_KEY=\S{32,}\s*$') {
    $proxyBytes = [byte[]]::new(32)
    $generator = [Security.Cryptography.RandomNumberGenerator]::Create()
    try { $generator.GetBytes($proxyBytes) } finally { $generator.Dispose() }
    $env:ATTENDANCE_LOCAL_PROXY_KEY = [Convert]::ToBase64String($proxyBytes)
}

Push-Location $backend
try {
    & $php artisan attendance:auto-clock-out --check-database
    if ($LASTEXITCODE -ne 0) { throw 'MySQL database check failed. Start MySQL in Laragon and run php artisan migrate if needed.' }
    & $php artisan attendance:auto-clock-out
    if ($LASTEXITCODE -ne 0) { throw 'Automatic clock-out recovery failed. Check the Laravel log.' }
} finally {
    Pop-Location
}

$entries = @()
try {
    $entries += Start-TrackedServer 'backend' $backend $BackendPort
    ConvertTo-Json -InputObject $entries | Set-Content -LiteralPath $statePath -Encoding utf8
    $entries += Start-TrackedServer 'frontend' $frontend $FrontendPort
    ConvertTo-Json -InputObject $entries | Set-Content -LiteralPath $statePath -Encoding utf8
    $entries += Start-TrackedServer 'scheduler' $backend 0
    ConvertTo-Json -InputObject $entries | Set-Content -LiteralPath $statePath -Encoding utf8
    $ready = $false
    for ($attempt = 0; $attempt -lt 20; $attempt++) {
        foreach ($entry in $entries) {
            if (!(Get-OwnedProcess $entry)) { throw "$($entry.name) failed to start. Check its terminal and Laravel logs." }
        }
        try {
            $result = Invoke-WebRequest -Uri "${frontendScheme}://127.0.0.1:${FrontendPort}/up" -UseBasicParsing -TimeoutSec 2
            if ($result.StatusCode -eq 200) { $ready = $true; break }
        } catch {}
        Start-Sleep -Milliseconds 500
    }
    if (!$ready) { throw 'Vite could not reach Laravel. Check the Backend and Frontend terminals.' }
} catch {
    Stop-TrackedServers
    throw
}

Write-Host "Frontend on this computer: ${frontendScheme}://localhost:${FrontendPort}"
Write-Host "Frontend on the LAN: $env:APP_URL"
Write-Host "Backend: http://$($lan.Address):${BackendPort}"
Write-Host 'Scheduler: running automatic clock-out at midnight and checking overdue records every minute.'
} finally {
    $launcherLock.Dispose()
}

