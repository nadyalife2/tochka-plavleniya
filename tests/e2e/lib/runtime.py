"""
Runtime primitives for self-contained E2E testing on Windows & POSIX:
- PHP binary resolution (--php-bin -> PHP_BIN/PHP_EXE -> PATH -> C:\\Users\\nadya\\php_portable\\php.exe)
- Ephemeral port allocation + PhpServer context manager with CREATE_NEW_PROCESS_GROUP,
  tempfile-backed logs (preventing pipe deadlocks), port-conflict retries, and
  atexit + __exit__ process-tree teardown (taskkill /PID /T /F fallback).
- Proxy-free HTTP helpers (ProxyHandler({})) bypassing host HTTP_PROXY/HTTPS_PROXY.
- Playwright Chromium headless factory (--proxy-bypass-list=<-loopback>).
- CheckResult & SuiteRunner orchestration primitives.
"""

from __future__ import annotations

import atexit
import dataclasses
import os
import shutil
import socket
import subprocess
import tempfile
import time
import traceback
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path
from typing import Any, Callable

REPO_ROOT = Path(__file__).resolve().parents[3]
THEME4_DIR = REPO_ROOT / "theme4"
WP_THEME_DIR = REPO_ROOT / "wp-content" / "themes" / "tchp"
WP_PLUGIN_FILE = REPO_ROOT / "wp-content" / "plugins" / "tchp-content" / "tchp-content.php"
PREVIEW_DIR = REPO_ROOT / "preview-snyusya"
VIEWPORTS = [375, 768, 1024, 1440]

_ACTIVE_SERVERS: set["PhpServer"] = set()


def _cleanup_all_servers() -> None:
    for srv in list(_ACTIVE_SERVERS):
        try:
            srv.close()
        except Exception:
            pass


atexit.register(_cleanup_all_servers)


def resolve_php_bin(explicit: str | None = None) -> str:
    """Resolve PHP CLI binary matching tests/run-all-tests.py precedence."""
    if explicit:
        p = Path(explicit)
        if p.exists() and p.is_file():
            return str(p)
        resolved = shutil.which(explicit)
        if resolved:
            return resolved
        raise FileNotFoundError(f"Explicit --php-bin not found: {explicit}")

    candidates: list[Path | str] = []
    for env_key in ("PHP_BIN", "PHP_EXE"):
        val = os.environ.get(env_key)
        if val:
            candidates.append(val)
    which_php = shutil.which("php")
    if which_php:
        candidates.append(which_php)
    candidates.append(Path(r"C:\Users\nadya\php_portable\php.exe"))
    candidates.append(Path.home() / "php_portable" / "php.exe")

    for cand in candidates:
        p = Path(cand)
        if p.exists() and p.is_file():
            return str(p)
        resolved = shutil.which(str(cand))
        if resolved:
            return resolved

    raise FileNotFoundError(
        "PHP binary not found. Pass --php-bin, set PHP_BIN/PHP_EXE, or install C:\\Users\\nadya\\php_portable\\php.exe."
    )


def find_free_port(host: str = "127.0.0.1") -> int:
    """Allocate an ephemeral free TCP port on loopback."""
    with socket.socket(socket.AF_INET, socket.SOCK_STREAM) as s:
        s.bind((host, 0))
        return int(s.getsockname()[1])


def is_port_open(port: int, host: str = "127.0.0.1", timeout: float = 0.25) -> bool:
    with socket.socket(socket.AF_INET, socket.SOCK_STREAM) as s:
        s.settimeout(timeout)
        return s.connect_ex((host, port)) == 0


def is_pid_alive(pid: int) -> bool:
    """Check whether an OS process ID is currently alive."""
    if pid <= 0:
        return False
    if os.name == "nt":
        res = subprocess.run(
            ["tasklist", "/FI", f"PID eq {pid}", "/FO", "CSV", "/NH"],
            capture_output=True,
            text=True,
            timeout=5,
        )
        out = (res.stdout or "").strip()
        if not out or "No tasks are running" in out or "INFO:" in out:
            return False
        return f'"{pid}"' in out or f",{pid}," in out
    try:
        os.kill(pid, 0)
        return True
    except OSError:
        return False


def list_php_pids() -> set[int]:
    """Return all running php.exe PIDs (for zero-leak verification)."""
    if os.name != "nt":
        return set()
    res = subprocess.run(
        ["tasklist", "/FI", "IMAGENAME eq php.exe", "/FO", "CSV", "/NH"],
        capture_output=True,
        text=True,
        timeout=5,
    )
    pids: set[int] = set()
    for line in (res.stdout or "").splitlines():
        line = line.strip()
        if not line or "No tasks are running" in line or "INFO:" in line:
            continue
        parts = [p.strip().strip('"') for p in line.split(",")]
        if len(parts) >= 2 and parts[1].isdigit():
            pids.add(int(parts[1]))
    return pids


def list_child_php_pids(parent_pid: int) -> set[int]:
    """Return running php.exe PIDs whose ParentProcessId matches `parent_pid`."""
    if os.name != "nt" or parent_pid <= 0:
        return set()
    res = subprocess.run(
        [
            "powershell",
            "-NoProfile",
            "-Command",
            f"Get-CimInstance Win32_Process -Filter \"Name = 'php.exe' AND ParentProcessId = {int(parent_pid)}\" | Select-Object -ExpandProperty ProcessId",
        ],
        capture_output=True,
        text=True,
        timeout=10,
    )
    pids: set[int] = set()
    for line in (res.stdout or "").splitlines():
        s = line.strip()
        if s.isdigit():
            pids.add(int(s))
    return pids


class PhpServer:
    """
    Isolated `php -S 127.0.0.1:<port>` server context manager with:
    - Ephemeral port selection & up to `max_retries` port-conflict retries
    - Tempfile-backed stdout/stderr (no pipe buffer deadlock)
    - CREATE_NEW_PROCESS_GROUP + taskkill /T /F teardown guarantee
    """

    def __init__(
        self,
        docroot: Path | str = THEME4_DIR,
        router: Path | str | None = None,
        php_bin: str | None = None,
        port: int | None = None,
        port_candidates: list[int] | None = None,
        max_retries: int = 3,
        startup_timeout: float = 6.0,
    ) -> None:
        self.docroot = Path(docroot).resolve()
        self.router = Path(router).resolve() if router else None
        self.php_bin = resolve_php_bin(php_bin)
        self.requested_port = port
        self.port_candidates = list(port_candidates) if port_candidates else []
        self.max_retries = max(1, max_retries)
        self.startup_timeout = startup_timeout

        self.port: int | None = None
        self.proc: subprocess.Popen[bytes] | None = None
        self.pid: int | None = None
        self._stdout_file: Any = None
        self._stderr_file: Any = None
        self._closed = False

    @property
    def base_url(self) -> str:
        if self.port is None:
            raise RuntimeError("PhpServer has not been started")
        return f"http://127.0.0.1:{self.port}"

    def _build_env(self) -> dict[str, str]:
        env = os.environ.copy()
        env["NO_PROXY"] = "127.0.0.1,localhost"
        env["no_proxy"] = "127.0.0.1,localhost"
        return env

    def start(self) -> "PhpServer":
        last_err = ""
        attempts: list[int] = []
        if self.port_candidates:
            attempts.extend(self.port_candidates)
        elif self.requested_port is not None:
            attempts.append(self.requested_port)

        while len(attempts) < self.max_retries:
            attempts.append(find_free_port())

        for idx, candidate_port in enumerate(attempts[: self.max_retries]):
            if is_port_open(candidate_port, timeout=0.1):
                last_err = f"Port {candidate_port} already accepting connections"
                continue

            self._closed = False
            self._stdout_file = tempfile.TemporaryFile(mode="w+b")
            self._stderr_file = tempfile.TemporaryFile(mode="w+b")
            cmd = [
                self.php_bin,
                "-S",
                f"127.0.0.1:{candidate_port}",
                "-t",
                str(self.docroot),
            ]
            if self.router is not None:
                cmd.append(str(self.router))

            creationflags = subprocess.CREATE_NEW_PROCESS_GROUP if os.name == "nt" else 0
            try:
                self.proc = subprocess.Popen(
                    cmd,
                    cwd=str(self.docroot),
                    env=self._build_env(),
                    stdout=self._stdout_file,
                    stderr=self._stderr_file,
                    creationflags=creationflags,
                )
            except OSError:
                self.close()
                raise
            self.pid = self.proc.pid
            self.port = candidate_port
            _ACTIVE_SERVERS.add(self)

            deadline = time.monotonic() + self.startup_timeout
            started = False
            while time.monotonic() < deadline:
                if self.proc.poll() is not None:
                    break
                if is_port_open(candidate_port, timeout=0.15):
                    started = True
                    break
                time.sleep(0.05)

            if started and self.proc.poll() is None:
                self._closed = False
                return self

            last_err = self.read_logs()
            self.close()
            if idx == self.max_retries - 1:
                break

        raise RuntimeError(
            f"Failed to start PhpServer after {self.max_retries} attempt(s): {last_err}"
        )

    def read_logs(self) -> str:
        chunks: list[str] = []
        for label, fp in (("stdout", self._stdout_file), ("stderr", self._stderr_file)):
            if fp is not None:
                try:
                    fp.seek(0)
                    raw = fp.read().decode("utf-8", errors="replace").strip()
                    if raw:
                        chunks.append(f"[{label}] {raw}")
                except Exception:
                    pass
        return "\n".join(chunks)

    def close(self) -> None:
        if self._closed and self.proc is None:
            return
        self._closed = True
        _ACTIVE_SERVERS.discard(self)

        proc = self.proc
        self.proc = None
        if proc is not None:
            pid = proc.pid
            try:
                if proc.poll() is None:
                    proc.terminate()
                    try:
                        proc.wait(timeout=2.0)
                    except subprocess.TimeoutExpired:
                        if os.name == "nt":
                            subprocess.run(
                                ["taskkill", "/PID", str(pid), "/T", "/F"],
                                capture_output=True,
                                timeout=5,
                            )
                        proc.kill()
                        proc.wait(timeout=2.0)
                elif os.name == "nt" and is_pid_alive(pid):
                    subprocess.run(
                        ["taskkill", "/PID", str(pid), "/T", "/F"],
                        capture_output=True,
                        timeout=5,
                    )
            except Exception:
                try:
                    proc.kill()
                except Exception:
                    pass

        for fp in (self._stdout_file, self._stderr_file):
            if fp is not None:
                try:
                    fp.close()
                except Exception:
                    pass
        self._stdout_file = None
        self._stderr_file = None

    def __enter__(self) -> "PhpServer":
        return self.start()

    def __exit__(self, exc_type: Any, exc: Any, tb: Any) -> None:
        self.close()


@dataclasses.dataclass
class HttpResponse:
    status: int
    headers: dict[str, str]
    body: bytes
    url: str

    @property
    def text(self) -> str:
        return self.body.decode("utf-8", errors="replace")

    def header(self, name: str, default: str = "") -> str:
        lower = name.lower()
        for k, v in self.headers.items():
            if k.lower() == lower:
                return v
        return default


class _NoRedirectHandler(urllib.request.HTTPRedirectHandler):
    def redirect_request(
        self, req: Any, fp: Any, code: int, msg: str, headers: Any, newurl: str
    ) -> None:
        return None


def http_request(
    url: str,
    method: str = "GET",
    data: bytes | dict[str, str] | None = None,
    headers: dict[str, str] | None = None,
    follow_redirects: bool = True,
    timeout: float = 10.0,
) -> HttpResponse:
    """
    Execute an HTTP request against loopback bypassing host HTTP_PROXY / HTTPS_PROXY.
    """
    handlers: list[Any] = [urllib.request.ProxyHandler({})]
    if not follow_redirects:
        handlers.append(_NoRedirectHandler())
    opener = urllib.request.build_opener(*handlers)

    payload: bytes | None = None
    req_headers = dict(headers or {})
    if isinstance(data, dict):
        payload = urllib.parse.urlencode(data).encode("utf-8")
        req_headers.setdefault("Content-Type", "application/x-www-form-urlencoded")
    elif isinstance(data, bytes):
        payload = data

    req = urllib.request.Request(url, data=payload, headers=req_headers, method=method)
    try:
        with opener.open(req, timeout=timeout) as resp:
            raw = resp.read()
            hdrs = {k: v for k, v in resp.headers.items()}
            return HttpResponse(status=int(resp.status), headers=hdrs, body=raw, url=resp.geturl())
    except urllib.error.HTTPError as err:
        raw = err.read() if err.fp is not None else b""
        hdrs = {k: v for k, v in err.headers.items()} if err.headers else {}
        return HttpResponse(status=int(err.code), headers=hdrs, body=raw, url=url)


def launch_chromium(playwright: Any) -> Any:
    """Launch headless Chromium with loopback proxy bypass."""
    return playwright.chromium.launch(
        headless=True,
        args=["--proxy-bypass-list=<-loopback>", "--no-sandbox"],
    )


def new_browser_context(
    browser: Any,
    width: int = 1440,
    height: int = 900,
    reduced_motion: str | None = None,
    color_scheme: str | None = None,
) -> Any:
    kwargs: dict[str, Any] = {"viewport": {"width": width, "height": height}}
    if reduced_motion is not None:
        kwargs["reduced_motion"] = reduced_motion
    if color_scheme is not None:
        kwargs["color_scheme"] = color_scheme
    return browser.new_context(**kwargs)


@dataclasses.dataclass
class CheckResult:
    id: str
    tier: int
    feature: str
    name: str
    status: str  # PASS | FAIL | SKIP
    duration_ms: float
    details: str = ""

    def to_dict(self) -> dict[str, Any]:
        return dataclasses.asdict(self)


class SuiteRunner:
    """Deterministic check collector & executor."""

    def __init__(self, fail_fast: bool = False, verbose: bool = False) -> None:
        self.fail_fast = fail_fast
        self.verbose = verbose
        self.results: list[CheckResult] = []
        self._aborted = False

    @property
    def aborted(self) -> bool:
        return self._aborted

    def run_check(
        self,
        check_id: str,
        tier: int,
        feature: str,
        name: str,
        fn: Callable[[], str | None],
    ) -> CheckResult:
        if self._aborted:
            res = CheckResult(
                id=check_id,
                tier=tier,
                feature=feature,
                name=name,
                status="SKIP",
                duration_ms=0.0,
                details="Skipped due to --fail-fast",
            )
            self.results.append(res)
            return res

        t0 = time.perf_counter()
        status = "PASS"
        details = ""
        try:
            msg = fn()
            if msg:
                details = str(msg)
        except AssertionError as exc:
            status = "FAIL"
            details = str(exc) or "Assertion failed"
        except Exception as exc:
            status = "FAIL"
            tb = traceback.format_exc(limit=4)
            details = f"{type(exc).__name__}: {exc}\n{tb}"
        dt_ms = round((time.perf_counter() - t0) * 1000.0, 2)

        res = CheckResult(
            id=check_id,
            tier=tier,
            feature=feature,
            name=name,
            status=status,
            duration_ms=dt_ms,
            details=details,
        )
        self.results.append(res)
        if self.verbose or status == "FAIL":
            tag = f"[{status}]"
            print(f"  {tag:<6} {check_id} ({feature}) {name} [{dt_ms:.1f}ms]")
            if status == "FAIL" and details:
                first_line = details.splitlines()[0]
                print(f"         -> {first_line}")
        if status == "FAIL" and self.fail_fast:
            self._aborted = True
        return res

    def summary(self, php_bin: str, tiers_run: list[int], total_ms: float) -> dict[str, Any]:
        passed = sum(1 for r in self.results if r.status == "PASS")
        failed = sum(1 for r in self.results if r.status == "FAIL")
        skipped = sum(1 for r in self.results if r.status == "SKIP")
        total = len(self.results)

        status_map = {"PASS": "passed", "FAIL": "failed", "SKIP": "skipped"}
        per_tier: dict[str, dict[str, int]] = {}
        per_feature: dict[str, dict[str, int]] = {}
        for r in self.results:
            stat_key = status_map[r.status]
            tk = str(r.tier)
            per_tier.setdefault(tk, {"total": 0, "passed": 0, "failed": 0, "skipped": 0})
            per_tier[tk]["total"] += 1
            per_tier[tk][stat_key] += 1

            fk = r.feature
            per_feature.setdefault(fk, {"total": 0, "passed": 0, "failed": 0, "skipped": 0})
            per_feature[fk]["total"] += 1
            per_feature[fk][stat_key] += 1

        exit_code = 0 if (failed == 0 and total > 0) else 1
        return {
            "schema_version": "1.0",
            "php_bin": php_bin,
            "tiers_run": tiers_run,
            "counts": {
                "total": total,
                "passed": passed,
                "failed": failed,
                "skipped": skipped,
            },
            "per_tier": per_tier,
            "per_feature": per_feature,
            "duration_ms": round(total_ms, 2),
            "exit_code": exit_code,
            "results": [r.to_dict() for r in self.results],
        }
