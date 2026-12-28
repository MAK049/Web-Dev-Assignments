#!/usr/bin/env bash
# Resets the demo database, starts PHP's built-in server, runs the tests, stops the server.
set -e
cd "$(dirname "$0")/.."
php seed.php
php -S 127.0.0.1:8081 -t public >/dev/null 2>&1 &
SERVER=$!
trap 'kill $SERVER 2>/dev/null' EXIT
sleep 1
php tests/run_tests.php
