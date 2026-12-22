#!/usr/bin/env python3
# This file is part of Moodle - https://moodle.org/
#
# Moodle is free software: you can redistribute it and/or modify
# it under the terms of the GNU General Public License as published by
# the Free Software Foundation, either version 3 of the License, or
# (at your option) any later version.
#
# Moodle is distributed in the hope that it will be useful,
# but WITHOUT ANY WARRANTY; without even the implied warranty of
# MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
# GNU General Public License for more details.
#
# You should have received a copy of the GNU General Public License
# along with Moodle.  If not, see <https://www.gnu.org/licenses/>.
"""Checks a binder for auditors without Moodle. Needs only Python 3.8 or later.

Usage: python3 check_binder.py [folder with the unpacked binder]

Copyright 2026 Fliega, https://github.com/Fliega
License: GNU GPL v3 or later
"""
import base64
import csv
import hashlib
import json
import pathlib
import sys

FIELDS = ("seq", "issueid", "action", "actorid", "details", "timecreated", "previoushash")


def sha256(data):
    return hashlib.sha256(data).hexdigest()


def lines(path):
    with open(path, encoding="utf-8") as file:
        for line in file:
            yield json.loads(line)


def digest(disclosure):
    return base64.urlsafe_b64encode(hashlib.sha256(disclosure.encode()).digest()).decode().rstrip("=")


def read(disclosures):
    """Personal details by name. Each disclosure has a salt, a name and a value."""
    details = {}
    for disclosure in disclosures:
        _, name, value = json.loads(base64.urlsafe_b64decode(disclosure + "=" * (-len(disclosure) % 4)))
        details[name] = value
    return details


def check_files(folder):
    """Compares all files with the list of hashes."""
    listed = {"SHA256SUMS"}
    for line in (folder / "SHA256SUMS").read_text(encoding="utf-8").splitlines():
        expected, name = line.split("  ", 1)
        listed.add(name)
        path = folder / name
        if not path.is_file():
            yield f"{name}: missing"
        elif sha256(path.read_bytes()) != expected:
            yield f"{name}: changed"
    for path in folder.rglob("*"):
        name = path.relative_to(folder).as_posix()
        if path.is_file() and name not in listed:
            yield f"{name}: not in SHA256SUMS"


def check_ledger(folder, hashes, actions):
    """Calculates the hash of every entry again, and collects what the ledger says about each credential."""
    previous = "0" * 64
    for number, entry in enumerate(lines(folder / "ledger.jsonl"), 1):
        text = json.dumps({key: entry[key] for key in FIELDS}, sort_keys=True, separators=(",", ":"), ensure_ascii=False)
        if entry["seq"] != number or entry["previoushash"] != previous:
            yield f"Entry {entry['seq']}: does not follow the entry before it"
        if sha256(text.encode()) != entry["entryhash"]:
            yield f"Entry {entry['seq']}: changed"
        previous = hashes[entry["seq"]] = entry["entryhash"]
        actions.setdefault(entry["issueid"], {})[entry["action"]] = json.loads(entry["details"])


def check_credentials(folder, actions):
    """Compares credentials and PDF files with the ledger."""
    names = {}
    with open(folder / "credentials.csv", encoding="utf-8-sig", newline="") as file:
        for row in list(csv.reader(file))[1:]:
            # An apostrophe in front keeps spreadsheets from reading a name as a formula.
            names[row[-1]] = row[0].lstrip("'")
    for credential in lines(folder / "credentials.jsonl"):
        code = credential["code"]
        entries = actions.get(credential["id"], {})
        payload = credential["payload"]
        if sha256(payload.encode()) != entries.get("issued", {}).get("payloadhash"):
            yield f"Credential {code}: does not match the ledger"
        elif json.loads(payload)["code"] != code:
            yield f"Credential {code}: has another code"
        if (credential["status"] == "revoked") != ("revoked" in entries):
            yield f"Credential {code}: has another status in the ledger"
        # After erasure, only the digests of the personal details are left.
        digests = sorted(digest(disclosure) for disclosure in credential["disclosures"])
        details = read(credential["disclosures"])
        if details != credential["details"] or digests and digests != json.loads(payload)["digests"]:
            yield f"Credential {code}: the personal details do not match the ledger"
        if digests and names.get(code) != details["recipientname"].lstrip("'"):
            yield f"Credential {code}: has another recipient in credentials.csv"
        path = folder / "documents" / f"{code}.pdf"
        if path.is_file() and sha256(path.read_bytes()) != entries.get("document", {}).get("sha256"):
            yield f"Credential {code}: the PDF file does not match the ledger"


def check_time_stamps(folder, hashes):
    """Compares the stamped hashes with the ledger. The time stamps themselves have to be checked with OpenSSL."""
    for path in sorted(folder.glob("timestamps/*.txt")):
        if hashes.get(int(path.stem)) != path.read_text(encoding="utf-8"):
            yield f"Entry {path.stem}: changed after its time stamp"


def main():
    folder = pathlib.Path(sys.argv[1]) if len(sys.argv) > 1 else pathlib.Path(__file__).resolve().parent
    hashes, actions = {}, {}
    problems = [
        *check_files(folder),
        *check_ledger(folder, hashes, actions),
        *check_credentials(folder, actions),
        *check_time_stamps(folder, hashes),
    ]
    for problem in problems:
        print(problem)
    print(f"Entries: {len(hashes)}")
    print(f"Last hash: {hashes[max(hashes)] if hashes else '-'}")
    print(f"SHA-256 of SHA256SUMS: {sha256((folder / 'SHA256SUMS').read_bytes())}")
    print(f"Problems: {len(problems)}" if problems else "The binder is intact.")
    return 1 if problems else 0


if __name__ == "__main__":
    sys.exit(main())
