#!/usr/bin/env python3
"""
Unified 4-Tier E2E Test Runner for ТОЧКА ПЛАВЛЕНИЯ.

Usage:
  python tests/e2e/run_e2e.py [--tier {1,2,3,4,all}] [--self-test]
                              [--json-report PATH] [--artifacts-dir PATH]
                              [--php-bin PATH] [--fail-fast] [--verbose]

Exit codes:
  0: All executed checks passed (failed == 0, total > 0) and cleanup succeeded.
  1: One or more checks failed or an unexpected runtime/server failure occurred.
  2: Invalid CLI usage or missing required runtime prerequisite (PHP / Playwright).
"""

from __future__ import annotations

import argparse
import json
import sys
import time
import unittest
from pathlib import Path
from typing import Any

E2E_DIR = Path(__file__).resolve().parent
if str(E2E_DIR) not in sys.path:
    sys.path.insert(0, str(E2E_DIR))

from lib.runtime import (
    THEME4_DIR,
    PhpServer,
    SuiteRunner,
    http_request,
    is_pid_alive,
    is_port_open,
    resolve_php_bin,
)
from lib.wp_client import WpHarnessClient


def _check_prerequisites(php_bin: str | None, need_playwright: bool) -> str:
    resolved_php = resolve_php_bin(php_bin)
    if need_playwright:
        try:
            import playwright.sync_api  # noqa: F401
        except ImportError as exc:
            raise RuntimeError(f"Playwright is required for Tiers 2-4: {exc}") from exc
    return resolved_php


def run_tiers(
    tiers: list[int],
    php_bin: str,
    fail_fast: bool = False,
    verbose: bool = False,
    artifacts_dir: Path | None = None,
) -> dict[str, Any]:
    if artifacts_dir is not None:
        artifacts_dir.mkdir(parents=True, exist_ok=True)

    runner = SuiteRunner(fail_fast=fail_fast, verbose=verbose)
    wp = WpHarnessClient(php_bin)
    t0 = time.perf_counter()

    from tier1_features import run_tier1
    from tier2_boundaries import run_tier2
    from tier3_pairwise import run_tier3
    from tier4_scenarios import run_tier4

    tier_funcs = {
        1: run_tier1,
        2: run_tier2,
        3: run_tier3,
        4: run_tier4,
    }

    with PhpServer(THEME4_DIR, THEME4_DIR / "router.php", php_bin=php_bin) as server:
        for tier_num in tiers:
            if runner.aborted:
                break
            print(f"\n[TIER {tier_num}] Running checks...")
            tier_funcs[tier_num](runner, php_bin=php_bin, server=server, wp=wp)

    total_ms = (time.perf_counter() - t0) * 1000.0
    summary = runner.summary(php_bin=php_bin, tiers_run=tiers, total_ms=total_ms)
    return summary


def _run_internal_selftest_mode(mode: str, php_bin: str, json_report: Path | None) -> int:
    runner = SuiteRunner(fail_fast=False, verbose=False)
    t0 = time.perf_counter()
    with PhpServer(THEME4_DIR, THEME4_DIR / "router.php", php_bin=php_bin) as server:
        base = server.base_url

        def _ok() -> str:
            r = http_request(f"{base}/robots.txt")
            assert r.status == 200
            return "robots.txt 200 OK"

        def _fail() -> str:
            raise AssertionError("Intentional selftest failure")

        runner.run_check("ST.1", 1, "F1", "Selftest live server 200 check", _ok)
        if mode == "fail":
            runner.run_check("ST.2", 1, "F1", "Selftest intentional failure", _fail)

    summary = runner.summary(php_bin=php_bin, tiers_run=[1], total_ms=(time.perf_counter() - t0) * 1000.0)
    if json_report is not None:
        json_report.parent.mkdir(parents=True, exist_ok=True)
        json_report.write_text(json.dumps(summary, ensure_ascii=False, indent=2), encoding="utf-8")
    return int(summary["exit_code"])


def _print_summary(summary: dict[str, Any]) -> None:
    c = summary["counts"]
    print("\n" + "=" * 68)
    print(
        f"E2E SUMMARY: total={c['total']} passed={c['passed']} "
        f"failed={c['failed']} skipped={c['skipped']} "
        f"duration={summary['duration_ms']:.1f}ms"
    )
    for tier_k, stats in sorted(summary["per_tier"].items()):
        print(
            f"  Tier {tier_k}: total={stats['total']} "
            f"passed={stats['passed']} failed={stats['failed']} skipped={stats['skipped']}"
        )
    print("=" * 68)


def build_parser() -> argparse.ArgumentParser:
    parser = argparse.ArgumentParser(description="ТОЧКА ПЛАВЛЕНИЯ 4-Tier E2E Runner")
    parser.add_argument(
        "--tier",
        choices=["1", "2", "3", "4", "all"],
        default="all",
        help="Tier to execute (default: all)",
    )
    parser.add_argument(
        "--self-test",
        action="store_true",
        help="Run runner & harness unittest self-tests",
    )
    parser.add_argument("--json-report", type=Path, default=None, help="Write JSON report to PATH")
    parser.add_argument("--artifacts-dir", type=Path, default=None, help="Optional artifacts directory")
    parser.add_argument("--php-bin", type=str, default=None, help="Path to PHP CLI binary")
    parser.add_argument("--fail-fast", action="store_true", help="Stop on first check failure")
    parser.add_argument("--verbose", action="store_true", help="Print every check result")
    parser.add_argument(
        "--_selftest-mode",
        choices=["pass", "fail"],
        default=None,
        help=argparse.SUPPRESS,
    )
    return parser


def main(argv: list[str] | None = None) -> int:
    parser = build_parser()
    args = parser.parse_args(argv)

    if args.self_test:
        suite = unittest.defaultTestLoader.discover(
            start_dir=str(E2E_DIR),
            pattern="test_runner_selftest.py",
        )
        res = unittest.TextTestRunner(verbosity=2 if args.verbose else 1).run(suite)
        return 0 if res.wasSuccessful() else 1

    if args._selftest_mode:
        try:
            php_bin = _check_prerequisites(args.php_bin, need_playwright=False)
        except Exception as exc:
            print(f"[PREREQ ERROR] {exc}", file=sys.stderr)
            return 2
        return _run_internal_selftest_mode(args._selftest_mode, php_bin, args.json_report)

    tiers = [1, 2, 3, 4] if args.tier == "all" else [int(args.tier)]
    need_pw = any(t in (2, 3, 4) for t in tiers)

    try:
        php_bin = _check_prerequisites(args.php_bin, need_playwright=need_pw)
    except Exception as exc:
        print(f"[PREREQ ERROR] {exc}", file=sys.stderr)
        return 2

    try:
        summary = run_tiers(
            tiers=tiers,
            php_bin=php_bin,
            fail_fast=args.fail_fast,
            verbose=args.verbose,
            artifacts_dir=args.artifacts_dir,
        )
    except Exception as exc:
        print(f"[RUNTIME ERROR] {type(exc).__name__}: {exc}", file=sys.stderr)
        return 1

    if args.json_report is not None:
        args.json_report.parent.mkdir(parents=True, exist_ok=True)
        args.json_report.write_text(json.dumps(summary, ensure_ascii=False, indent=2), encoding="utf-8")

    _print_summary(summary)
    return int(summary["exit_code"])


if __name__ == "__main__":
    sys.exit(main())
