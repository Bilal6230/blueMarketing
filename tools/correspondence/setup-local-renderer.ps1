param([switch]$ConfigureEnv,[switch]$ConfigureOnly)
$ErrorActionPreference = 'Stop'
$root = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$venv = Join-Path $env:LOCALAPPDATA 'BlueMarketing\CorrespondenceRenderer'
$python = Join-Path $venv 'Scripts\python.exe'
function Assert-NativeSuccess([string]$step) {
    if ($LASTEXITCODE -ne 0) { throw "$step failed (exit $LASTEXITCODE)." }
}
if ($ConfigureOnly -and !(Test-Path $python)) { throw 'Renderer not installed for this Windows user. Run setup without -ConfigureOnly.' }
if (!(Test-Path $python)) {
    if (Get-Command py -ErrorAction SilentlyContinue) {
        & py -3 -m venv $venv
    } elseif (Get-Command python -ErrorAction SilentlyContinue) {
        & python -m venv $venv
    } else {
        throw 'Python 3 is required. Install Python from python.org, then rerun this script.'
    }
    Assert-NativeSuccess 'Create Python environment'
}
if (!$ConfigureOnly) {
& $python -m pip install -r (Join-Path $PSScriptRoot 'requirements.txt')
Assert-NativeSuccess 'Install renderer dependencies'
& $python -m playwright install chromium
Assert-NativeSuccess 'Install Chromium'
}
& $python -c "import playwright,qrcode,pypdf,PIL"
Assert-NativeSuccess 'Check installed renderer packages'
$browser = (& $python -c "from playwright.sync_api import sync_playwright; p=sync_playwright().start(); print(p.chromium.executable_path); p.stop()").Trim()
Assert-NativeSuccess 'Locate Chromium'
if (!(Test-Path $browser)) { throw 'Chromium executable was not found.' }
$pythonValue = $python.Replace('\','/')
$browserValue = $browser.Replace('\','/')
Write-Host "CORRESPONDENCE_PYTHON=""$pythonValue"""
Write-Host "CORRESPONDENCE_CHROMIUM=""$browserValue"""
if ($ConfigureEnv) {
    $envFile = Join-Path $root '.env'
    if (!(Test-Path $envFile)) { throw '.env does not exist. No configuration changed.' }
    $body = [IO.File]::ReadAllText($envFile)
    foreach ($entry in @(@('CORRESPONDENCE_PYTHON',$pythonValue),@('CORRESPONDENCE_CHROMIUM',$browserValue))) {
        $key=$entry[0];$value=$entry[1]
        if ($value.Contains('"') -or $value.Contains("'") -or $value.Contains('$') -or $value.Contains("#")) { throw "Unsupported path characters for $key." }
        $line=$key+'="'+$value+'"'
        $pattern='(?m)^\s*'+[regex]::Escape($key)+'[ \t]*=[^\r\n]*'
        if ([regex]::IsMatch($body,$pattern)) { $body=[regex]::Replace($body,$pattern,[System.Text.RegularExpressions.MatchEvaluator]{param($m) $line}) }
        else { $body=$body.TrimEnd([char[]]"`r`n")+"`r`n"+$line+"`r`n" }
    }
    [IO.File]::WriteAllText($envFile,$body,(New-Object System.Text.UTF8Encoding($false)))
    Write-Host 'Renderer configuration saved. Run php artisan optimize:clear and restart the local Laravel server if necessary.'
}
Write-Host 'Renderer dependencies verified. PHP and browser acceptance are separate.'
