# Codex Web installer for Windows (PowerShell 5.1 or newer).
#
# PowerShell:
#   irm https://raw.githubusercontent.com/YOUR_GITHUB_USERNAME/codex-web/main/install.ps1 | iex
#
# CMD:
#   powershell -NoProfile -ExecutionPolicy Bypass -Command "irm https://raw.githubusercontent.com/YOUR_GITHUB_USERNAME/codex-web/main/install.ps1 | iex"
#
# From a copy of the project:
#   powershell -NoProfile -ExecutionPolicy Bypass -File .\install.ps1
#
# Settings (environment variables, set them before running):
#   CODEX_WEB_REPO       git URL to clone      (default: the project repository)
#   CODEX_WEB_DIR        install folder        (default: %USERPROFILE%\codex-web)
#   CODEX_WEB_REF        branch or tag         (default: main)
#   CODEX_WEB_NO_CODEX   set to 1 to skip installing the Codex CLI
#
# This file is intentionally plain ASCII so it survives any download method.

function Install-CodexWeb {
    $ErrorActionPreference = 'Stop'

    $repo = if ($env:CODEX_WEB_REPO) { $env:CODEX_WEB_REPO } else { 'https://github.com/YOUR_GITHUB_USERNAME/codex-web.git' }
    $ref = if ($env:CODEX_WEB_REF) { $env:CODEX_WEB_REF } else { 'main' }
    $dir = if ($env:CODEX_WEB_DIR) { $env:CODEX_WEB_DIR } else { Join-Path $env:USERPROFILE 'codex-web' }
    $wantCodex = ($env:CODEX_WEB_NO_CODEX -ne '1')

    function Write-Step([string]$Text) { Write-Host "==> $Text" -ForegroundColor Green }
    function Write-Note([string]$Text) { Write-Host "    $Text" -ForegroundColor DarkGray }
    function Test-Command([string]$Name) { return [bool](Get-Command $Name -ErrorAction SilentlyContinue) }

    function Update-SessionPath {
        $machine = [Environment]::GetEnvironmentVariable('Path', 'Machine')
        $user = [Environment]::GetEnvironmentVariable('Path', 'User')
        $env:Path = (@($machine, $user) | Where-Object { $_ }) -join ';'
    }

    function Test-PhpVersion {
        if (-not (Test-Command 'php')) { return $false }
        & php -r 'exit(PHP_VERSION_ID >= 80100 ? 0 : 1);' | Out-Null
        return ($LASTEXITCODE -eq 0)
    }

    function Install-WithWinget([string]$Id, [string]$Label) {
        if (-not (Test-Command 'winget')) {
            throw "winget was not found, so $Label cannot be installed automatically. Install 'App Installer' from the Microsoft Store (or install $Label yourself), then run this script again."
        }
        Write-Step "Installing $Label with winget"
        & winget install --id $Id -e --accept-package-agreements --accept-source-agreements
        if ($LASTEXITCODE -ne 0) {
            throw "winget could not install $Label (exit code $LASTEXITCODE)."
        }
        Update-SessionPath
    }

    # --- Tools ---------------------------------------------------------------
    if (-not (Test-Command 'git')) { Install-WithWinget 'Git.Git' 'Git' }
    if (-not (Test-Command 'git')) { throw 'Git was installed but is not visible yet. Open a new terminal window and run this installer again.' }

    if (-not (Test-PhpVersion)) { Install-WithWinget 'PHP.PHP.8.4' 'PHP 8.4' }
    if (-not (Test-PhpVersion)) { throw 'PHP 8.1 or newer was installed but is not visible yet. Open a new terminal window and run this installer again.' }

    if ($wantCodex -and -not (Test-Command 'codex') -and -not (Test-Command 'npm')) {
        Install-WithWinget 'OpenJS.NodeJS.LTS' 'Node.js (LTS)'
    }

    # --- Project files -------------------------------------------------------
    $here = $PSScriptRoot
    if ($here -and (Test-Path -LiteralPath (Join-Path $here 'bin\codex-web.php'))) {
        $dir = $here
        Write-Step "Using the project in $dir"
    }
    elseif (Test-Path -LiteralPath (Join-Path $dir '.git')) {
        Write-Step "Updating $dir"
        & git -C $dir fetch --depth 1 origin $ref
        if ($LASTEXITCODE -ne 0) { throw 'git fetch failed.' }
        & git -C $dir pull --ff-only origin $ref
        if ($LASTEXITCODE -ne 0) { throw 'git pull failed.' }
    }
    else {
        if ($repo -like '*YOUR_GITHUB_*') {
            throw 'This copy of the installer still has the placeholder repository URL. Set CODEX_WEB_REPO, or edit the URL at the top of install.ps1.'
        }
        if ((Test-Path -LiteralPath $dir) -and (Get-ChildItem -LiteralPath $dir -Force | Select-Object -First 1)) {
            throw "$dir already exists and is not a Codex Web checkout. Choose another folder with CODEX_WEB_DIR."
        }
        Write-Step "Downloading Codex Web into $dir"
        & git clone --depth 1 --branch $ref $repo $dir
        if ($LASTEXITCODE -ne 0) { throw 'git clone failed.' }
    }

    # --- Codex CLI -----------------------------------------------------------
    if ($wantCodex) {
        if (Test-Command 'codex') {
            Write-Step 'Codex CLI already installed'
        }
        else {
            Write-Step 'Installing the Codex CLI (npm install -g @openai/codex)'
            # npm.cmd avoids PowerShell script execution policy problems with npm.ps1.
            & npm.cmd install -g '@openai/codex'
            if ($LASTEXITCODE -ne 0) {
                Write-Host '!  Could not install the Codex CLI automatically. Install it later with: npm install -g @openai/codex' -ForegroundColor Yellow
            }
            else {
                Update-SessionPath
            }
        }
    }

    # --- PATH ----------------------------------------------------------------
    $bin = Join-Path $dir 'bin'
    $userPath = [Environment]::GetEnvironmentVariable('Path', 'User')
    $parts = @()
    if ($userPath) { $parts = @($userPath -split ';' | Where-Object { $_ }) }
    $present = $parts | Where-Object { $_.TrimEnd('\') -ieq $bin.TrimEnd('\') }
    if (-not $present) {
        [Environment]::SetEnvironmentVariable('Path', (($parts + $bin) -join ';'), 'User')
        Write-Step "Added $bin to your user PATH"
    }
    if (@($env:Path -split ';') -notcontains $bin) { $env:Path = "$env:Path;$bin" }

    Write-Host ''
    Write-Host 'Done. Start Codex Web with:' -ForegroundColor Green
    Write-Host ''
    Write-Host '    codex-web'
    Write-Host ''
    Write-Host 'Open a NEW terminal window first if the command is not found yet.'
    Write-Host 'Then open the address it prints in your browser.'
    Write-Host ''
    if (-not (Test-Command 'codex')) {
        Write-Host '!  The Codex CLI is not available yet: npm install -g @openai/codex' -ForegroundColor Yellow
    }
    Write-Host 'First time with Codex? Sign in once with:  codex login'
    Write-Host 'Check everything at any time with:  codex-web doctor'
    Write-Host ''
    Write-Host 'Note: Codex support on native Windows is experimental. If you run into problems,' -ForegroundColor DarkGray
    Write-Host 'use WSL (Ubuntu) and follow the Linux instructions instead.' -ForegroundColor DarkGray
}

try {
    Install-CodexWeb
}
catch {
    Write-Host ''
    Write-Host ("error: " + $_.Exception.Message) -ForegroundColor Red
    # Only end the process when run as a file. Under "irm | iex" an exit would close the user's window.
    if ($PSScriptRoot) { exit 1 }
}
