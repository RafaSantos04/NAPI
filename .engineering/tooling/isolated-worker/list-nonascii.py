#!/usr/bin/env python3
"""List every non-ASCII code point on the lines a patch adds to code or config files (AGENT-INFRA-02, step 4).

Usage: python -I list-nonascii.py worker.patch

Mandatory step of the patch hand-off (README section 6). It rejects nothing: it makes the Unicode class visible
without depending on an exhaustive denylist, so the reviewer can account for every code point.
For each added line ('+' lines inside a hunk, never the '+++' header) of every file except Markdown it prints
file, new-file line number, U+XXXX, the Unicode name, and an excerpt with non-ASCII escaped. Invalid UTF-8 is a
finding line, never skipped. Reads the patch in binary; standard library only; no network.
Valid only for a patch produced by the README section 6 command (`git diff` with `diff --git` headers): a
`---`/`+++` pair without a preceding `diff --git a/X b/Y` header, or a `+++` name that differs from the header's
b-name, is ambiguous (git apply may target another file) and exits 2. So does any double-quoted name in a
`diff --git`, `---` or `+++` header: git quotes only names that the README step-2 allowlist rejects anyway, and a
quoted name can hide an escaped NUL byte that makes git truncate it.
Exit code: 0 nothing listed, 1 something listed (inspection required), 2 usage, read or ambiguous-patch error
(reject the patch).
"""
import re
import sys
import unicodedata

HUNK = re.compile(rb'^@@ -\d+(?:,(\d+))? \+(\d+)(?:,(\d+))? @@')


def is_listed(path: str) -> bool:
    """Every file except Markdown (not interpreted; tag characters are rejected by step 3)."""
    return not path.lower().endswith('.md')


def header_names(rest: bytes):
    """Split the two names of a `diff --git` header; None when ambiguous (a name with a space)."""
    names = rest.split(b' ')
    return names if len(names) == 2 and all(names) else None


def esc(text: str) -> str:
    return ''.join(c if ord(c) < 128 else ('\\u%04X' % ord(c) if ord(c) < 0x10000 else '\\U%08X' % ord(c)) for c in text)


def main(argv):
    if len(argv) != 2:
        print('usage: python -I list-nonascii.py worker.patch', file=sys.stderr)
        return 2
    try:
        with open(argv[1], 'rb') as handle:
            data = handle.read()
    except OSError as exc:
        print('read error: %s' % exc.__class__.__name__, file=sys.stderr)
        return 2
    listed = 0
    path, old_rem, new_rem, new_no = '', 0, 0, 0
    git_b, need_plus, plus_seen = None, False, False

    def ambiguous(why):
        print('ambiguous patch: %s; step 4 is valid only for a patch produced by the README section 6 command: reject' % why, file=sys.stderr)
        return 2

    for raw in data.split(b'\n'):
        if old_rem > 0 or new_rem > 0:
            tag = raw[:1]
            if tag == b'+':
                if path and is_listed(path):
                    listed += report(path, new_no, raw[1:])
                new_rem, new_no = new_rem - 1, new_no + 1
            elif tag == b'-':
                old_rem -= 1
            elif tag == b'\\':
                pass
            else:
                old_rem, new_rem, new_no = old_rem - 1, new_rem - 1, new_no + 1
            continue
        if raw[:4] in (b'--- ', b'+++ ') and b'"' in raw[4:] or raw.startswith(b'diff --git ') and b'"' in raw[11:]:
            return ambiguous('quoted name in a header')
        if raw.startswith(b'diff --git '):
            names = header_names(raw[11:])
            if names is None or not names[1].startswith(b'b/'):
                return ambiguous('unparsable diff --git header')
            git_b, need_plus, plus_seen, path = names[1][2:], False, False, ''
            continue
        if raw.startswith(b'--- '):
            if git_b is None or plus_seen:
                return ambiguous('--- header without a preceding diff --git header')
            need_plus = True
            continue
        if raw.startswith(b'+++ '):
            if git_b is None or not need_plus or plus_seen:
                return ambiguous('+++ header without a preceding diff --git header')
            name = raw[4:].split(b'\t')[0]
            plus_seen, need_plus = True, False
            if name == b'/dev/null':
                path = ''
            elif name[:2] != b'b/' or name[2:] != git_b:
                return ambiguous('+++ name differs from the diff --git b-name')
            else:
                path = name[2:].decode('utf-8', 'backslashreplace')
            continue
        match = HUNK.match(raw)
        if match:
            if not plus_seen:
                return ambiguous('hunk without ---/+++ headers')
            old_rem = int(match.group(1)) if match.group(1) is not None else 1
            new_rem = int(match.group(3)) if match.group(3) is not None else 1
            new_no = int(match.group(2))
    print('%d non-ASCII code point(s) or invalid byte(s) listed; every one must be accounted for before applying' % listed)
    return 1 if listed else 0


def report(path: str, number: int, raw: bytes) -> int:
    try:
        text = raw.decode('utf-8')
    except UnicodeDecodeError as exc:
        print('%s:%d  INVALID-UTF8 at byte %d  | %s' % (path, number, exc.start, ''.join(chr(b) if b < 128 else '\\x%02X' % b for b in raw)[:100]))
        return 1
    count = 0
    for char in text:
        if ord(char) < 128:
            continue
        count += 1
        name = unicodedata.name(char, '<unnamed>')
        print('%s:%d  U+%04X %s  | %s' % (path, number, ord(char), name, esc(text)[:100]))
    return count


if __name__ == '__main__':
    sys.exit(main(sys.argv))
