#!/usr/bin/env bash
# Codex Web installer for Termux (Android), Linux and macOS.
#
#   curl -fsSL https://raw.githubusercontent.com/YOUR_GITHUB_USERNAME/codex-web/main/install.sh | bash
#
# It can also be run from a copy of the project:  bash install.sh
#
# Settings (environment variables):
#   CODEX_WEB_REPO   git URL to clone     (default: the project repository)
#   CODEX_WEB_DIR    install folder       (default: ~/codex-web)
#   CODEX_WEB_REF    branch or tag        (default: main)
# Flags:
#   --no-codex       do not install the Codex CLI (npm package @openai/codex)
#   --no-deps        do not install git/php/node with the system package manager

set -euo pipefail

REPO="${CODEX_WEB_REPO:-https://github.com/YOUR_GITHUB_USERNAME/codex-web.git}"
REF="${CODEX_WEB_REF:-main}"
INSTALL_DIR="${CODEX_WEB_DIR:-$HOME/codex-web}"
WANT_CODEX=1
WANT_DEPS=1

if [ -t 1 ] && [ -z "${NO_COLOR:-}" ]; then
  C_B=$'\033[1m'; C_G=$'\033[32m'; C_Y=$'\033[33m'; C_R=$'\033[31m'; C_D=$'\033[2m'; C_0=$'\033[0m'
else
  C_B=''; C_G=''; C_Y=''; C_R=''; C_D=''; C_0=''
fi

step() { printf '%s==>%s %s%s%s\n' "$C_G" "$C_0" "$C_B" "$*" "$C_0"; }
note() { printf '    %s%s%s\n' "$C_D" "$*" "$C_0"; }
warn() { printf '%s!%s  %s\n' "$C_Y" "$C_0" "$*" >&2; }
die()  { printf '%serror%s %s\n' "$C_R" "$C_0" "$*" >&2; exit 1; }
have() { command -v "$1" >/dev/null 2>&1; }

is_termux() { [ -n "${TERMUX_VERSION:-}" ] || [ -d /data/data/com.termux/files/usr ]; }

php_ok() { have php && php -r 'exit(PHP_VERSION_ID >= 80100 ? 0 : 1);' >/dev/null 2>&1; }

as_root() {
  if [ "$(id -u)" -eq 0 ]; then
    "$@"
  elif have sudo; then
    sudo "$@"
  else
    die "Root permissions are needed to run: $*  (install sudo, or install the packages yourself and re-run with --no-deps)"
  fi
}

install_packages() {
  # $1 = what is missing, human readable. Remaining args are the logical names: git php node
  local missing="$1"; shift
  step "Installing missing tools: $missing"

  if is_termux; then
    local pkgs=()
    for name in "$@"; do
      case "$name" in
        git) pkgs+=(git) ;;
        php) pkgs+=(php) ;;
        node) pkgs+=(nodejs) ;;
      esac
    done
    pkg install -y "${pkgs[@]}"
    return
  fi

  case "$(uname -s)" in
    Darwin)
      have brew || die "Homebrew is required to install $missing on macOS. See https://brew.sh then re-run this installer."
      local pkgs=()
      for name in "$@"; do
        case "$name" in git) pkgs+=(git) ;; php) pkgs+=(php) ;; node) pkgs+=(node) ;; esac
      done
      brew install "${pkgs[@]}"
      ;;
    Linux)
      local pkgs=()
      if have apt-get; then
        for name in "$@"; do
          case "$name" in git) pkgs+=(git) ;; php) pkgs+=(php-cli) ;; node) pkgs+=(nodejs npm) ;; esac
        done
        as_root apt-get update -y
        as_root apt-get install -y "${pkgs[@]}"
      elif have dnf; then
        for name in "$@"; do
          case "$name" in git) pkgs+=(git) ;; php) pkgs+=(php-cli) ;; node) pkgs+=(nodejs npm) ;; esac
        done
        as_root dnf install -y "${pkgs[@]}"
      elif have pacman; then
        for name in "$@"; do
          case "$name" in git) pkgs+=(git) ;; php) pkgs+=(php) ;; node) pkgs+=(nodejs npm) ;; esac
        done
        as_root pacman -S --needed --noconfirm "${pkgs[@]}"
      elif have apk; then
        for name in "$@"; do
          case "$name" in git) pkgs+=(git) ;; php) pkgs+=(php84-cli php84-mbstring php84-openssl) ;; node) pkgs+=(nodejs npm) ;; esac
        done
        as_root apk add "${pkgs[@]}"
      elif have zypper; then
        for name in "$@"; do
          case "$name" in git) pkgs+=(git) ;; php) pkgs+=(php8-cli) ;; node) pkgs+=(nodejs npm) ;; esac
        done
        as_root zypper --non-interactive install "${pkgs[@]}"
      else
        die "No supported package manager found. Install $missing yourself and re-run with --no-deps."
      fi
      ;;
    *)
      die "Unsupported system: $(uname -s). On Windows use install.ps1."
      ;;
  esac
}

ensure_tools() {
  local missing=() names=()
  have git || { missing+=("git"); names+=(git); }
  php_ok   || { missing+=("php (8.1+)"); names+=(php); }
  if [ "$WANT_CODEX" = 1 ] && ! have codex && ! have npm; then
    missing+=("nodejs/npm"); names+=(node)
  fi
  [ "${#names[@]}" -eq 0 ] && return 0

  if [ "$WANT_DEPS" != 1 ]; then
    die "Missing: ${missing[*]}. Install them, or run again without --no-deps."
  fi
  install_packages "${missing[*]}" "${names[@]}"

  have git || die "git is still not available after installation."
  php_ok   || die "PHP 8.1 or newer is still not available. Your system package may be too old; install a newer PHP and re-run."
}

locate_project() {
  # Use the folder this script lives in when it is part of a project copy.
  local self="${BASH_SOURCE[0]:-}"
  if [ -n "$self" ] && [ -f "$self" ]; then
    local dir
    dir="$(cd -P "$(dirname "$self")" && pwd)"
    if [ -f "$dir/bin/codex-web.php" ]; then
      INSTALL_DIR="$dir"
      return 0
    fi
  fi
  return 1
}

fetch_project() {
  if [ -d "$INSTALL_DIR/.git" ]; then
    step "Updating $INSTALL_DIR"
    git -C "$INSTALL_DIR" fetch --depth 1 origin "$REF"
    git -C "$INSTALL_DIR" checkout -q "$REF" 2>/dev/null || true
    git -C "$INSTALL_DIR" pull --ff-only origin "$REF"
  elif [ -e "$INSTALL_DIR" ] && [ -n "$(ls -A "$INSTALL_DIR" 2>/dev/null)" ]; then
    die "$INSTALL_DIR already exists and is not a Codex Web checkout. Choose another folder with CODEX_WEB_DIR."
  else
    step "Downloading Codex Web into $INSTALL_DIR"
    git clone --depth 1 --branch "$REF" "$REPO" "$INSTALL_DIR"
  fi
}

install_codex() {
  [ "$WANT_CODEX" = 1 ] || return 0
  if have codex; then
    step "Codex CLI already installed"
    note "$(command -v codex)"
    return 0
  fi
  step "Installing the Codex CLI (npm install -g @openai/codex)"
  if npm install -g @openai/codex; then
    return 0
  fi
  warn "Could not install the Codex CLI automatically."
  note "If the error was a permissions problem, either use a user prefix:"
  note "  npm config set prefix ~/.local && npm install -g @openai/codex"
  note "or install it later yourself. Codex Web works as soon as 'codex' is on your PATH."
}

link_launcher() {
  chmod +x "$INSTALL_DIR/bin/codex-web" 2>/dev/null || true
  local target_dir
  if is_termux && [ -n "${PREFIX:-}" ]; then
    target_dir="$PREFIX/bin"
  else
    target_dir="$HOME/.local/bin"
  fi
  mkdir -p "$target_dir"
  ln -sf "$INSTALL_DIR/bin/codex-web" "$target_dir/codex-web"
  step "Command installed: $target_dir/codex-web"

  case ":$PATH:" in
    *":$target_dir:"*) ;;
    *)
      warn "$target_dir is not on your PATH yet."
      note "Add it with:  echo 'export PATH=\"$target_dir:\$PATH\"' >> ~/.bashrc && source ~/.bashrc"
      ;;
  esac
}

main() {
  while [ $# -gt 0 ]; do
    case "$1" in
      --no-codex) WANT_CODEX=0 ;;
      --no-deps)  WANT_DEPS=0 ;;
      -h|--help)  sed -n '2,14p' "${BASH_SOURCE[0]:-/dev/null}" 2>/dev/null | sed 's/^# \{0,1\}//'; exit 0 ;;
      *) die "Unknown option: $1" ;;
    esac
    shift
  done

  [ "$(id -u)" -eq 0 ] && ! is_termux && warn "Running as root. Codex Web will be installed for the root account."

  ensure_tools

  if ! locate_project; then
    case "$REPO" in
      *YOUR_GITHUB_*) die "This copy of the installer still has the placeholder repository URL. Set CODEX_WEB_REPO, or edit the URL at the top of install.sh." ;;
    esac
    fetch_project
  else
    step "Using the project in $INSTALL_DIR"
  fi

  install_codex
  link_launcher

  echo
  printf '%sDone.%s Start Codex Web with:\n\n    %scodex-web%s\n\n' "$C_G" "$C_0" "$C_B" "$C_0"
  echo "Then open the address it prints in your browser."
  if ! have codex; then
    echo
    warn "The Codex CLI is not installed yet. Install it with: npm install -g @openai/codex"
  fi
  echo "First time with Codex? Sign in once with:  codex login"
  echo
  echo "Check everything at any time with:  codex-web doctor"
}

main "$@"
