#!/usr/bin/env python3
"""OpenHands PreToolUse hook: block direct scp/rsync/sftp to the test servers.

Deployments MUST go through the git watcher (commit + push to main); the
auto-deploy watcher on 192.168.1.230/231 pulls and deploys. scp'ing files
directly left the servers with uncommitted changes that made `git pull --ff-only`
fail (incident 2026-10-26).

Contract: stdin = event JSON; stdout JSON {"decision":"deny","reason":...};
exit code 0 = allow, 2 = block (per OpenHands hooks executor).
"""
import json
import re
import sys

TEST_HOSTS = r'(?:192\.168\.1\.(?:230|231))'
DEPLOY_ROOTS = ('/var/www/dairypro-backend', '/var/www/dairypro-frontend')

PATTERNS = [
    re.compile(r'(?:^|\s)scp\s+.*\s+[\w.\-]+@' + TEST_HOSTS + r'\S*'),
    re.compile(r'(?:^|\s)rsync\s+.*\s+[\w.\-]+@' + TEST_HOSTS + r'\S*'),
    re.compile(r'(?:^|\s)sftp\s+[\w.\-]+@' + TEST_HOSTS + r'\S*'),
]
SCP_TARGET = re.compile(r'(?:^|\s)scp\s+.*\s+(\S+@\S+:)(/\S*)')

REASON = (
    'Direct scp/rsync/sftp to the test servers is forbidden. Deploy ONLY via git: '
    'commit + push to main; the auto-deploy watcher pulls it. (block-scp hook)'
)


def deny():
    print(json.dumps({'decision': 'deny', 'reason': REASON}))
    sys.exit(2)


def main():
    try:
        event = json.loads(sys.stdin.read())
        cmd = (event.get('args') or {}).get('command', '') or ''
    except Exception:
        sys.exit(0)  # fall-open on parse failure

    if not cmd:
        sys.exit(0)

    # Any scp targeting a deploy root is blocked regardless of host form.
    target = SCP_TARGET.search(cmd)
    if target and target.group(2).startswith(DEPLOY_ROOTS):
        deny()

    for pattern in PATTERNS:
        if pattern.search(cmd):
            deny()

    sys.exit(0)  # allow


if __name__ == '__main__':
    main()
