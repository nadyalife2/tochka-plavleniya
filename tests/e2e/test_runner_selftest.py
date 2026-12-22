"""
Unit self-tests for tests/e2e/run_e2e.py and tests/e2e/lib/runtime.py.
Validates deterministic exit codes, zero leaked php.exe processes on exception,
proxy bypass against blocking HTTP_PROXY, port-conflict retry, and wp_harness --self-test.
"""

from __future__ import annotations

import json
import os
import socket
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path

E2E_DIR = Path(__file__).resolve().parent
if str(E2E_DIR) not in sys.path:
    sys.path.insert(0, str(E2E_DIR))

from lib.runtime import (
    THEME4_DIR,
    PhpServer,
    find_free_port,
    http_request,
    is_pid_alive,
    is_port_open,
    list_child_php_pids,
    resolve_php_bin,
)
from lib.wp_client import WpHarnessClient

RUN_E2E_PY = E2E_DIR / "run_e2e.py"


class RunnerSelfTests(unittest.TestCase):
    def test_wp_harness_selftest_exits_zero(self) -> None:
        wp = WpHarnessClient()
        res = wp.self_test()
        self.assertEqual(res.returncode, 0, f"wp_harness --self-test failed:\n{res.stdout}\n{res.stderr}")

    def test_runner_pass_exit_code_0_and_clean_json(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            report_path = Path(tmp) / "pass.json"
            proc = subprocess.Popen(
                [sys.executable, str(RUN_E2E_PY), "--_selftest-mode", "pass", "--json-report", str(report_path)],
                stdout=subprocess.PIPE,
                stderr=subprocess.PIPE,
                text=True,
            )
            stdout, stderr = proc.communicate(timeout=30)
            self.assertEqual(proc.returncode, 0, f"Expected exit 0, got {proc.returncode}: {stderr}")
            data = json.loads(report_path.read_text(encoding="utf-8"))
            self.assertEqual(data["counts"]["failed"], 0)
            self.assertEqual(data["counts"]["passed"], 1)
        self.assertEqual(list_child_php_pids(proc.pid), set(), "Leaked php.exe child after passing run")

    def test_runner_assertion_failure_exit_code_1_and_teardown(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            report_path = Path(tmp) / "fail.json"
            proc = subprocess.Popen(
                [sys.executable, str(RUN_E2E_PY), "--_selftest-mode", "fail", "--json-report", str(report_path)],
                stdout=subprocess.PIPE,
                stderr=subprocess.PIPE,
                text=True,
            )
            stdout, stderr = proc.communicate(timeout=30)
            self.assertEqual(proc.returncode, 1, f"Expected exit 1, got {proc.returncode}: {stderr}")
            data = json.loads(report_path.read_text(encoding="utf-8"))
            self.assertGreaterEqual(data["counts"]["failed"], 1)
        self.assertEqual(list_child_php_pids(proc.pid), set(), "Leaked php.exe child after failing run")

    def test_server_cleanup_on_uncaught_exception(self) -> None:
        captured_pid: int | None = None
        captured_port: int | None = None

        with self.assertRaises(RuntimeError):
            with PhpServer(THEME4_DIR, THEME4_DIR / "router.php") as srv:
                captured_pid = srv.pid
                captured_port = srv.port
                self.assertIsNotNone(captured_pid)
                self.assertTrue(is_pid_alive(captured_pid))
                r = http_request(f"{srv.base_url}/robots.txt")
                self.assertEqual(r.status, 200)
                raise RuntimeError("Simulated unhandled test crash")

        assert captured_pid is not None and captured_port is not None
        self.assertFalse(is_pid_alive(captured_pid), f"php.exe PID {captured_pid} survived exception!")
        self.assertFalse(is_port_open(captured_port), f"Port {captured_port} still open after teardown!")

    def test_server_closes_handles_on_popen_oserror(self) -> None:
        srv = PhpServer(THEME4_DIR.parent / "does_not_exist_docroot_xyz", THEME4_DIR / "router.php")
        with self.assertRaises(OSError):
            srv.start()
        self.assertIsNone(srv._stdout_file)
        self.assertIsNone(srv._stderr_file)

    def test_proxy_bypass_helper(self) -> None:
        old_http = os.environ.get("HTTP_PROXY")
        old_https = os.environ.get("HTTPS_PROXY")
        os.environ["HTTP_PROXY"] = "http://127.0.0.1:65531"
        os.environ["HTTPS_PROXY"] = "http://127.0.0.1:65531"
        try:
            with PhpServer(THEME4_DIR, THEME4_DIR / "router.php") as srv:
                r = http_request(f"{srv.base_url}/robots.txt")
                self.assertEqual(r.status, 200)
                self.assertIn("Googlebot", r.text)
        finally:
            if old_http is None:
                os.environ.pop("HTTP_PROXY", None)
            else:
                os.environ["HTTP_PROXY"] = old_http
            if old_https is None:
                os.environ.pop("HTTPS_PROXY", None)
            else:
                os.environ["HTTPS_PROXY"] = old_https

    def test_ephemeral_port_retry_on_conflict(self) -> None:
        captured_pid: int | None = None
        captured_port: int | None = None
        with socket.socket(socket.AF_INET, socket.SOCK_STREAM) as blocker:
            blocker.bind(("127.0.0.1", 0))
            blocker.listen(1)
            occupied_port = int(blocker.getsockname()[1])
            free_port = find_free_port()

            with PhpServer(
                THEME4_DIR,
                THEME4_DIR / "router.php",
                port_candidates=[occupied_port, free_port],
                max_retries=3,
            ) as srv:
                captured_pid = srv.pid
                captured_port = srv.port
                self.assertNotEqual(srv.port, occupied_port)
                r = http_request(f"{srv.base_url}/robots.txt")
                self.assertEqual(r.status, 200)

        assert captured_pid is not None and captured_port is not None
        self.assertFalse(is_pid_alive(captured_pid), f"php.exe PID {captured_pid} survived exit!")
        self.assertFalse(is_port_open(captured_port), f"Port {captured_port} still open after exit!")

    def test_invalid_cli_and_missing_php_exit_2(self) -> None:
        proc_bad_tier = subprocess.run(
            [sys.executable, str(RUN_E2E_PY), "--tier", "99"],
            capture_output=True,
            text=True,
            timeout=15,
        )
        self.assertEqual(proc_bad_tier.returncode, 2)

        proc_bad_php = subprocess.run(
            [sys.executable, str(RUN_E2E_PY), "--tier", "1", "--php-bin", "Z:\\no_such_php_bin_999.exe"],
            capture_output=True,
            text=True,
            timeout=15,
        )
        self.assertEqual(proc_bad_php.returncode, 2)


if __name__ == "__main__":
    unittest.main()
