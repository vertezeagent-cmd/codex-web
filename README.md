<div align="center">

# Codex Web

**A modern browser interface for the OpenAI Codex CLI, written in PHP.**
Run it from Termux (or any computer) and use Codex from your phone's browser, with proper Arabic and RTL support.

[English](README.md) · [العربية](README.ar.md)

[![Follow @medou.20 on Instagram](https://img.shields.io/badge/Instagram-@medou.20-E4405F?style=for-the-badge&logo=instagram&logoColor=white)](https://www.instagram.com/medou.20)

![PHP 8.1+](https://img.shields.io/badge/PHP-8.1%2B-777BB4?logo=php&logoColor=white)
![Platforms](https://img.shields.io/badge/Termux%20%C2%B7%20Linux%20%C2%B7%20macOS%20%C2%B7%20Windows-informational)
![License MIT](https://img.shields.io/badge/license-MIT-green)

<img src="docs/mobile-ar-empty.png" alt="Codex Web on a phone, Arabic, dark theme" width="260"> &nbsp;
<img src="docs/mobile-ar-chat.png" alt="A finished answer with code, a table and a quote" width="260">

<img src="docs/desktop-dark.png" alt="Codex Web on a desktop, dark theme" width="720">

</div>

> **Why this exists.** The Codex CLI runs in Termux, but a terminal there renders Arabic (and other right-to-left text) badly. Codex Web starts a small local web server from Termux, so you talk to Codex in the browser, where text, code and attachments look right.

> Codex Web is an independent community project. It is not affiliated with or endorsed by OpenAI. It drives the official `codex` command-line tool that you install yourself.

---

## Features

- **Chat UI that feels like an app**: dark, light or automatic theme, smooth animations, phone drawer and desktop sidebar, installable to the home screen.
- **Live progress while Codex works**: every step (reasoning summary, shell command, file change, web search, MCP call, plan) appears as it happens, and replies are revealed progressively.
- **Stop button**: ends the run and kills everything Codex started (the whole process tree).
- **Attach images and files**: picker, drag and drop, or paste. Images are passed to Codex with `-i`; other files are listed in the prompt by their path so Codex can read them.
- **Conversations that continue**: each chat resumes the same Codex thread, so follow-up questions keep their context.
- **Survives a dropped connection**: runs live in a background worker; if the page reloads or the phone sleeps, the UI reconnects and catches up.
- **Per-chat settings**: model, reasoning effort, sandbox mode and working folder, with a built-in folder picker.
- **Real RTL support**: Arabic and English interface out of the box (more languages by adding one JSON file), correct mixed-direction text, lists and code.
- **Private by default**: listens on `127.0.0.1` only. Optional token login when you open it to your network.
- **No build step, no database, no Composer**: plain PHP 8.1+ and vanilla JavaScript.

## Install

Pick your system. The installer sets up PHP, Git, Node.js and the Codex CLI if they are missing, downloads Codex Web and adds the `codex-web` command.

> Replace `YOUR_GITHUB_USERNAME` with the GitHub account that hosts this repository.

### Termux (Android)

Install Termux from [F-Droid](https://f-droid.org/packages/com.termux/) (the Play Store build is outdated), then:

```sh
curl -fsSL https://raw.githubusercontent.com/YOUR_GITHUB_USERNAME/codex-web/main/install.sh | bash
```

Start it and open the address it prints in your phone's browser:

```sh
codex-web
```

<details>
<summary>Manual install on Termux</summary>

```sh
pkg update
pkg install -y git php nodejs
npm install -g @openai/codex
git clone https://github.com/YOUR_GITHUB_USERNAME/codex-web.git ~/codex-web
ln -sf ~/codex-web/bin/codex-web "$PREFIX/bin/codex-web"
codex login
codex-web
```

</details>

### Linux and macOS

```sh
curl -fsSL https://raw.githubusercontent.com/YOUR_GITHUB_USERNAME/codex-web/main/install.sh | bash
codex-web
```

The script uses `apt`, `dnf`, `pacman`, `apk`, `zypper` or Homebrew for missing tools. Pass `--no-deps` to skip that, or `--no-codex` if Codex is already installed. Make sure `~/.local/bin` is on your `PATH`.

### Windows (PowerShell)

```powershell
irm https://raw.githubusercontent.com/YOUR_GITHUB_USERNAME/codex-web/main/install.ps1 | iex
```

### Windows (CMD)

```bat
powershell -NoProfile -ExecutionPolicy Bypass -Command "irm https://raw.githubusercontent.com/YOUR_GITHUB_USERNAME/codex-web/main/install.ps1 | iex"
```

Then, in a **new** terminal window (CMD or PowerShell):

```bat
codex-web
```

<details>
<summary>Manual install on Windows, CMD</summary>

```bat
winget install --id Git.Git -e
winget install --id PHP.PHP.8.4 -e
winget install --id OpenJS.NodeJS.LTS -e
rem Close this window and open a new one, then:
npm install -g @openai/codex
git clone https://github.com/YOUR_GITHUB_USERNAME/codex-web.git "%USERPROFILE%\codex-web"
cd /d "%USERPROFILE%\codex-web"
php bin\codex-web.php
```

To run `codex-web` from anywhere in CMD, use the installer above (it adds the `bin` folder to your PATH), or call `"%USERPROFILE%\codex-web\bin\codex-web.cmd"` directly.

</details>

<details>
<summary>Manual install on Windows, PowerShell</summary>

```powershell
winget install --id Git.Git -e
winget install --id PHP.PHP.8.4 -e
winget install --id OpenJS.NodeJS.LTS -e
# Close this window and open a new one, then:
npm.cmd install -g '@openai/codex'
git clone https://github.com/YOUR_GITHUB_USERNAME/codex-web.git "$env:USERPROFILE\codex-web"
Set-Location "$env:USERPROFILE\codex-web"
php bin\codex-web.php

# Optional: add the command to your PATH for future terminals
$bin = "$env:USERPROFILE\codex-web\bin"
[Environment]::SetEnvironmentVariable('Path', [Environment]::GetEnvironmentVariable('Path','User') + ";$bin", 'User')
```

</details>

> **Windows note.** The Windows launcher and installer have not been tested on real hardware by the author, so treat them as best effort and please report problems. Codex's own support for native Windows is experimental; if Codex misbehaves there, install [WSL](https://learn.microsoft.com/windows/wsl/install) (Ubuntu) and follow the Linux instructions inside it. Windows also runs PHP's built-in server with a single worker, so the UI uses polling instead of server-sent events (it still works, with slightly less immediate updates).

### From a downloaded copy (zip or git clone)

```sh
git clone https://github.com/YOUR_GITHUB_USERNAME/codex-web.git
cd codex-web
bash install.sh          # Termux, Linux, macOS
# or just run it without installing anything:
php bin/codex-web.php
```

### First run

1. Sign in to Codex once: `codex login` (or configure an API key the way the Codex CLI documents).
2. Check everything: `codex-web doctor`
3. Start: `codex-web` and open **http://127.0.0.1:8765**

On a phone, open the page in Chrome and choose *Add to Home screen* to get an app-like launcher.

## Usage

```text
codex-web [start] [options]     Start the web UI (default)
codex-web doctor                Check PHP, Codex and the data folder
codex-web token [--new]         Print or rotate the saved access token
codex-web update                Update to the latest version (git pull)
codex-web help | version
```

| Option | Meaning |
| --- | --- |
| `--host <addr>` | Address to bind. Default `127.0.0.1`. |
| `-p, --port <n>` | Port. Default `8765`. |
| `--lan` | Listen on every interface (`0.0.0.0`). A token is required and generated for you. |
| `--token <secret>` | Require this token. Open `http://host:port/?token=<secret>` once to sign in. |
| `--cwd <dir>` | Default working folder for new chats. |
| `--sandbox <mode>` | `read-only`, `workspace-write` or `danger-full-access`. |
| `--codex <path>` | Path to the `codex` executable. |
| `--workers <n>` | PHP server workers. Default `8` (ignored on Windows). |
| `--open` | Open the browser after starting. |
| `-q, --quiet` | Do not print the banner. |
| `--verbose` | Show the server's request log in the terminal instead of a log file. |

Examples:

```sh
codex-web --cwd ~/projects --sandbox workspace-write
codex-web --lan                    # reach it from another device on your Wi-Fi
codex-web --port 9000 --open
```

PowerShell: `$env:CODEX_WEB_PORT = 9000; codex-web` · CMD: `set CODEX_WEB_PORT=9000 && codex-web`

### Using it from another device

`codex-web --lan` prints a `Network` URL that already contains the access token. Anyone who has that token can make Codex run commands on your device, so only do this on a network you trust. For access over the internet, put it behind a VPN such as Tailscale or WireGuard rather than exposing the port.

### Keeping it alive on Android

The launcher takes a Termux wake lock while the server runs. If Android still stops Termux in the background, disable battery optimisation for Termux and keep its notification enabled.

### Sandbox on Termux

Codex's own sandbox relies on Linux features that Android does not always allow. If commands fail with sandbox errors, open *Settings* in the UI and choose **Full access**, or start with `--sandbox danger-full-access`. Full access lets Codex run any command without restrictions, so use it only on projects and prompts you trust.

## Configuration

Everything can be set with environment variables or a `.env` file in the project folder (see [`.env.example`](.env.example)). Command line options win over the environment, which wins over `.env`.

| Variable | Default | Purpose |
| --- | --- | --- |
| `CODEX_WEB_HOST` | `127.0.0.1` | Address to bind |
| `CODEX_WEB_PORT` | `8765` | Port |
| `CODEX_WEB_TOKEN` | empty | Access token (auto-generated for non-loopback binds) |
| `CODEX_WEB_ALLOWED_HOSTS` | empty | Extra accepted `Host` names, for reverse proxies |
| `CODEX_BIN` | `codex` | Codex executable |
| `CODEX_WEB_CWD` | home folder | Default working folder |
| `CODEX_WEB_SANDBOX` | `workspace-write` | Default sandbox mode |
| `CODEX_WEB_MODEL` | empty | Default model (empty = Codex default) |
| `CODEX_WEB_EXTRA_ARGS` | empty | Extra arguments for every `codex exec` call |
| `CODEX_WEB_MAX_SECONDS` | `0` | Stop runs after this many seconds (0 = unlimited) |
| `CODEX_WEB_MAX_UPLOAD_MB` | `50` | Largest upload |
| `CODEX_WEB_LANG` | `auto` | `auto`, `en`, `ar` or any file in `lang/` |
| `CODEX_WEB_TITLE` | `Codex Web` | Name shown in the interface |
| `CODEX_WEB_HOME` | `~/.codex-web` | Chats, runs and uploads |
| `CODEX_WEB_HIDE_CREDIT` | unset | Set to `1` to hide the author credit |
| `PHP_CLI_SERVER_WORKERS` | `8` | Parallel server workers (not on Windows) |

**Add a language:** copy `lang/en.json` to `lang/<code>.json`, translate the values and set `_meta.name` and `_meta.dir` (`ltr` or `rtl`). It shows up in *Settings → Language*.

## How it works

```text
Browser  ──HTTP/SSE──▶  php -S (public/index.php)  ──spawns──▶  bin/worker.php  ──▶  codex exec --json
   ▲                          │                                        │
   └──── events (resumable) ◀─┴──────  data/runs/<id>/events.jsonl ◀───┘
```

- Sending a message creates a *run*. A detached worker starts `codex exec --json` (or `codex exec resume <thread>` for follow-ups), reads its JSONL output and appends numbered events to a file.
- The page follows that file through Server-Sent Events, or by polling when the server cannot serve parallel requests. Because the events are on disk, a reload or a dropped connection just resumes from the last event it saw.
- *Stop* writes a flag the worker checks, then terminates Codex and every child process it started.
- Everything is stored as plain JSON files under `CODEX_WEB_HOME`, with atomic writes and a lock.

### About "streaming"

`codex exec --json` reports **whole items** (a finished command, a finished message, a file change), not individual tokens. Codex Web therefore shows each step the moment Codex reports it and reveals message text progressively, but it cannot show a reply word by word before Codex has produced it.

## Security

- The server binds to `127.0.0.1` by default. Other devices cannot reach it unless you use `--lan` or `--host`.
- Requests are checked against an allow-list of `Host` names (DNS rebinding protection). IP addresses and `localhost` are always accepted.
- Every write request needs a custom header and a matching `Origin`; cross-site requests are rejected.
- Optional token login uses a constant-time comparison, a `SameSite=Strict` HttpOnly cookie and a delay after wrong guesses.
- Strict Content-Security-Policy, no inline scripts, and all IDs are validated.
- **A signed-in user can make Codex run commands as your user.** That is the point of the tool, so treat the token like a password.

## Troubleshooting

| Problem | What to try |
| --- | --- |
| `codex-web: command not found` | Open a new terminal. On Linux make sure `~/.local/bin` is on `PATH`. On Windows, the installer adds `bin` to your user PATH. |
| "Codex CLI was not found" | `npm install -g @openai/codex`, then `codex-web doctor`. Use `CODEX_BIN` if it lives somewhere unusual. |
| Codex asks you to sign in | Run `codex login` in a terminal, then retry. |
| Port already in use | `codex-web --port 8766`, or stop the other instance. |
| The page loads but nothing updates | Check `codex-web doctor`. On Windows the UI polls; make sure no proxy buffers `/api/events`. |
| Commands fail with sandbox errors on Android | Use *Full access* (see above). |
| "Unexpected Host header" | Add the name you use to `CODEX_WEB_ALLOWED_HOSTS`. |
| Anything else | The server log is at `~/.codex-web/server.log` (or run with `--verbose`); each run also has a `worker.log` in `~/.codex-web/runs/<id>/`. |

## Development

```sh
php bin/codex-web.php --verbose          # run from a checkout
CODEX_BIN=tests/mock-codex.php php bin/codex-web.php
php tests/smoke.php                      # end-to-end test against the mock (Linux, macOS, Termux)
```

`tests/mock-codex.php` is a stand-in for the Codex CLI that speaks the same JSONL protocol, so you can work on the interface without an account. Put the word `slow` in a prompt for a long-running command, `fail` for a failing turn, or `long` for a long Markdown answer.

Project layout: `src/` (PHP backend), `views/` (HTML templates), `public/` (router, CSS, ES modules, icons), `lang/` (translations), `bin/` (launcher and worker).

## Author

Made by **medou.20**. Come say hi on Instagram: **[instagram.com/medou.20](https://www.instagram.com/medou.20)**

A small credit chip linking to that profile appears in the interface; set `CODEX_WEB_HIDE_CREDIT=1` if you would rather hide it. To show the official Instagram logo in that chip, download the logo SVG from Instagram's brand resources and save it as `public/assets/icons/instagram.svg`. It is picked up automatically.

## License

[MIT](LICENSE)
