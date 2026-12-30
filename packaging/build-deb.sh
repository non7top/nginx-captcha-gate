#!/usr/bin/env bash
# usage: build-deb.sh VERSION OUTDIR
set -euo pipefail

version=$1
out=$(mkdir -p "$2" && cd "$2" && pwd)
cd "$(dirname "$0")/.."

root=$(mktemp -d)
trap 'rm -rf "$root"' EXIT
chmod 755 "$root"

app=$root/usr/share/nginx-captcha-gate
doc=$root/usr/share/doc/nginx-captcha-gate

while IFS= read -r -d '' f; do
    install -D -m 0644 "$f" "$root/${f#packaging/root/}"
done < <(find packaging/root -type f -print0)
while IFS= read -r -d '' f; do
    install -D -m 0644 "$f" "$app/$f"
done < <(find src public -type f -print0)
for f in nginx/*.conf; do
    install -D -m 0644 "$f" "$root/etc/nginx/captcha-gate/${f##*/}"
done
install -D -m 0644 README.md "$doc/README.md"
install -m 0644 NOTICE "$doc/NOTICE"
install -m 0644 LICENSE "$doc/copyright"
chmod 700 "$root/etc/captcha-gate"
chmod 600 "$root/etc/captcha-gate/env.conf"

install -d "$root/DEBIAN"
sed "s/@VERSION@/$version/" packaging/debian/control >"$root/DEBIAN/control"
install -m 0755 packaging/debian/preinst packaging/debian/postinst packaging/debian/postrm "$root/DEBIAN/"
(cd "$root" && find etc -type f | sed 's|^|/|' | sort) >"$root/DEBIAN/conffiles"

dpkg-deb --root-owner-group --build "$root" "$out/nginx-captcha-gate_${version}_all.deb"
