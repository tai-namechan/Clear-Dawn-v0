#!/usr/bin/env bash
# Larastan のベースライン（phpstan-baseline.neon）を作り直す。
#
# phpstan の --generate-baseline はファイルを丸ごと上書きし、冒頭の説明コメントを消すため、
# 説明（"parameters:" より前の行）を退避してから生成し、件数を書き換えて戻す。
# 既存のエラーを直したときは、このスクリプトで使われなくなった記録を消す。
set -euo pipefail

cd "$(dirname "$0")/.."

header="$(mktemp)"
trap 'rm -f "$header"' EXIT
awk '/^parameters:/{exit} {print}' phpstan-baseline.neon > "$header"

vendor/bin/phpstan analyse --memory-limit=1G --no-progress --generate-baseline >/dev/null

total="$(grep -E $'^\t\t\tcount: ' phpstan-baseline.neon | awk '{s+=$2} END{print s+0}')"
sed -i.bak -E "s/^# 生成時点（[0-9-]+）で [0-9]+ 件。/# 生成時点（$(date +%F)）で ${total} 件。/" "$header" && rm -f "$header.bak"

cat "$header" phpstan-baseline.neon > phpstan-baseline.neon.tmp
mv phpstan-baseline.neon.tmp phpstan-baseline.neon

echo "phpstan-baseline.neon を更新しました（${total} 件）。"
