#!/bin/sh
# Installed as /usr/local/lib/napi-worker/key-helper, root-owned. Claude Code apiKeyHelper: prints the dedicated provider key, which lives only in the sandbox.
exec tr -d '\r\n' < "$HOME/.secrets/anthropic_key"
