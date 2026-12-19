$ErrorActionPreference = 'Stop'

$projectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$frontendPath = Join-Path $projectRoot 'frontend'
$backendPath = Join-Path $projectRoot 'backend'
$packagePath = Join-Path $projectRoot 'cpanel-package'
$appPath = Join-Path $packagePath 'app'
$publicPath = Join-Path $packagePath 'public'

if (-not (Get-Command npm -ErrorAction SilentlyContinue)) {
    throw 'Node.js and npm are required on this computer to build the frontend.'
}

Push-Location $frontendPath
try {
    npm ci
    if ($LASTEXITCODE -ne 0) { throw 'npm ci failed.' }
    npm run build
    if ($LASTEXITCODE -ne 0) { throw 'The frontend production build failed.' }
} finally {
    Pop-Location
}

if (Test-Path -LiteralPath $packagePath) {
    Remove-Item -LiteralPath $packagePath -Recurse -Force
}
New-Item -ItemType Directory -Path $appPath, $publicPath -Force | Out-Null
Get-ChildItem -LiteralPath $backendPath -Force | Copy-Item -Destination $appPath -Recurse -Force

# Exclude local dependencies, environment secrets, and transient/runtime data.
foreach ($path in @(
    (Join-Path $appPath '.env'),
    (Join-Path $appPath 'vendor'),
    (Join-Path $appPath 'storage'),
    (Join-Path $appPath 'bootstrap\cache')
)) {
    if (Test-Path -LiteralPath $path) {
        Remove-Item -LiteralPath $path -Recurse -Force
    }
}

New-Item -ItemType Directory -Path `
    (Join-Path $appPath 'storage\app\private'), `
    (Join-Path $appPath 'storage\framework\cache\data'), `
    (Join-Path $appPath 'storage\framework\sessions'), `
    (Join-Path $appPath 'storage\framework\views'), `
    (Join-Path $appPath 'storage\logs'), `
    (Join-Path $appPath 'bootstrap\cache') -Force | Out-Null

$distPath = Join-Path $frontendPath 'dist'
if (-not (Test-Path -LiteralPath (Join-Path $distPath 'index.html'))) {
    throw 'Frontend build output was not created.'
}
Get-ChildItem -LiteralPath $distPath -Force | Copy-Item -Destination $publicPath -Recurse -Force

@"
<?php
// Keep the Laravel application outside the web document root.
require dirname(__DIR__) . '/app/public/index.php';
"@ | Set-Content -LiteralPath (Join-Path $publicPath 'index.php') -Encoding ascii

@"
Options -Indexes
RewriteEngine On

# Send Laravel endpoints through the private application's front controller.
RewriteRule ^(api|sanctum|up)(/|$) index.php [L,QSA]

# Serve built assets directly and send browser routes to the React SPA.
RewriteCond %{REQUEST_FILENAME} -f [OR]
RewriteCond %{REQUEST_FILENAME} -d
RewriteRule ^ - [L]
RewriteRule ^ index.html [L]
"@ | Set-Content -LiteralPath (Join-Path $publicPath '.htaccess') -Encoding ascii

Write-Host "cPanel package created at: $packagePath"
Write-Host 'Upload app/ outside the domain document root and set the domain document root to public/.'
