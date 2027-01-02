#!/usr/bin/env python3
"""Exercise the probe control flow against a fake Docker CLI; real images still run in CI."""

import http.server
import os
from pathlib import Path
import subprocess
import tempfile
import threading
import unittest


DOCKER_STUB = '''#!/usr/bin/env python3
import os
from pathlib import Path
import subprocess
import sys
args = sys.argv[1:]
state = Path(os.environ['SMOKE_TEST_STATE'])
with (state / 'docker-commands').open('a') as log:
    log.write(' '.join(args) + '\\n')
if args[0] == 'exec' and args[2] == 'pg_isready':
    # Model the official image temporary socket-only server: the old probe
    # succeeds but the network migration is not yet possible.
    if '-h' in args and args[args.index('-h') + 1] == 'postgres' and '-p' in args and args[args.index('-p') + 1] == '5432':
        (state / 'tcp-ready').touch()
    sys.exit(0)
if args[0] == 'exec' and 'psql' in args:
    print(os.environ.get('SMOKE_DATABASE_VERSION', '19|3.7.1'))
    sys.exit(0)
if args[0] == 'exec' and 'id' in args:
    print(os.environ.get('SMOKE_DATABASE_UID', '65532'))
    sys.exit(0)
if args[0] == 'exec' and 'redis-cli' in args and 'INFO' in args:
    print(os.environ.get('SMOKE_REDIS_VERSION', 'redis_version:8.8.0'))
    sys.exit(0)
if args[0] == 'run' and '--rm' in args and 'doctrine:migrations:migrate' in args:
    sys.exit(0 if (state / 'tcp-ready').exists() else 7)
if args[0] == 'exec' and args[2:4] == ['node', '-e']:
    script = args[4].replace('http://127.0.0.1:3000/', os.environ['SMOKE_FIXTURE_URL'])
    sys.exit(subprocess.run(['node', '-e', script]).returncode)
sys.exit(0)
'''


class RuntimeSmokeProbeTest(unittest.TestCase):
    def setUp(self):
        self.fixture = tempfile.TemporaryDirectory()
        self.addCleanup(self.fixture.cleanup)
        self.root = Path(self.fixture.name)
        for name, script in {'docker': DOCKER_STUB, 'sleep': '#!/bin/sh\nexit 0\n'}.items():
            target = self.root / name
            target.write_text(script)
            target.chmod(0o700)
        self.env = {**os.environ, 'PATH': f'{self.root}:{os.environ["PATH"]}', 'SMOKE_TEST_STATE': str(self.root)}
        self.script = Path(__file__).with_name('smoke-runtime-image.sh')

    def run_smoke(self, kind, **env):
        return subprocess.run(['bash', str(self.script), kind], env={**self.env, **env}, capture_output=True, text=True, timeout=30)

    def test_api_waits_for_network_readiness_before_migrating(self):
        result = self.run_smoke('api')
        self.assertEqual(0, result.returncode, result.stderr)
        self.assertTrue((self.root / 'tcp-ready').exists())
        commands = (self.root / 'docker-commands').read_text()
        self.assertIn('.github/ci/redis.Dockerfile --tag lume-redis8:smoke', commands)
        self.assertNotIn('pull redis:8-alpine', commands)

    def test_postgis_requires_real_patched_version(self):
        for version in ('17|3.5.8', '19|3.7.0', '19|3.7.1'):
            with self.subTest(version=version):
                result = self.run_smoke('postgres', SMOKE_DATABASE_VERSION=version)
                self.assertEqual(version == '19|3.7.1', result.returncode == 0, result.stderr)

    def test_postgis_scan_rejects_root(self):
        self.assertNotEqual(0, self.run_smoke('postgres', SMOKE_DATABASE_UID='0').returncode)

    def test_redis_scan_requires_actual_major_eight(self):
        self.assertNotEqual(0, self.run_smoke('redis', SMOKE_REDIS_VERSION='redis_version:7.4.0').returncode)
        self.assertEqual(0, self.run_smoke('redis', SMOKE_REDIS_VERSION='redis_version:8.8.0').returncode)

    def test_web_requires_rendered_page_and_not_an_error_document(self):
        class Handler(http.server.BaseHTTPRequestHandler):
            def do_GET(self):
                self.send_response(200)
                self.send_header('Content-Type', 'text/html; charset=utf-8')
                self.end_headers()
                self.wfile.write(self.server.fixture_html.encode())

            def log_message(self, *_):
                pass

        server = http.server.ThreadingHTTPServer(('127.0.0.1', 0), Handler)
        worker = threading.Thread(target=server.serve_forever, daemon=True)
        worker.start()
        try:
            url = f'http://127.0.0.1:{server.server_port}/'
            server.fixture_html = '<html><head><title>Lume Galicia - Monitorización de Incendios</title></head><body>Lume<span>Galicia</span><a href="tel:085">085</a><a href="tel:112">112</a><a href="/map?report=true">Aviso</a></body></html>'
            result = self.run_smoke('web', SMOKE_FIXTURE_URL=url)
            self.assertEqual(0, result.returncode, result.stderr)
            server.fixture_html = '<html><head><title>Lume Galicia - Monitorización de Incendios</title></head><body>Unavailable</body></html>'
            self.assertNotEqual(0, self.run_smoke('web', SMOKE_FIXTURE_URL=url).returncode)
        finally:
            server.shutdown()
            server.server_close()
            worker.join(timeout=3)


if __name__ == '__main__':
    unittest.main()
