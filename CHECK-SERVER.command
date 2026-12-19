#!/bin/bash
set -euo pipefail
cd "$(dirname "$0")"
booking_php="/Applications/XAMPP/xamppfiles/bin/php"
if [ ! -x "$booking_php" ]; then booking_php="$(command -v php || true)"; fi
if [ -z "$booking_php" ]; then echo "PHP not found. Start/install XAMPP first."; exit 1; fi
while IFS= read -r -d '' booking_file; do "$booking_php" -l "$booking_file" >/dev/null; done < <(find . -type f -name '*.php' -print0)
echo "PHP syntax check passed"
"$booking_php" tests/media_test.php
"$booking_php" tests/room_permissions_test.php
"$booking_php" tests/dashboard_test.php
echo "Read-only checks complete. No database rows were changed."
