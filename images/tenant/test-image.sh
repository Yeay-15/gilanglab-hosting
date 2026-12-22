#!/usr/bin/env bash
# test-image.sh [versi...] - uji image tenant (DoD Fase 0c). Image harus sudah ada (build.sh / docker load).
# Container dijalankan dengan limit seperti produksi. Asersi limit hanya untuk Docker
# (Podman rootless tidak selalu menerapkan limit CPU/memori).
# Kontrak runtime: /run wajib tmpfs mode=1777 (s6-overlay preinit; lihat HANDOFF.md Bagian 7).
# Variabel S6_YES_I_WANT_A_WORLD_WRITABLE_RUN_BECAUSE_KUBERNETES sudah di-ENV-kan di Dockerfile.
set -u
cd "$(dirname "$0")"
ENGINE="${ENGINE:-$(command -v docker >/dev/null 2>&1 && echo docker || echo podman)}"
IMG_BASE="${IMG_BASE:-docker.io/gilanglab/laravel-tenant}"
VERSIONS="${*:-8.3 8.4}"
pass=0; fail=0
ok()  { echo "PASS  $1"; pass=$((pass+1)); }
bad() { echo "FAIL  $1"; fail=$((fail+1)); }

WORK="$(mktemp -d)"
mkdir -p "$WORK/app/public"
cat > "$WORK/app/public/index.php" <<'PHP'
<?php
header('Content-Type: application/json');
echo json_encode([
  'php' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
  'uid' => function_exists('posix_getuid') ? posix_getuid() : null,
  'memory_limit' => ini_get('memory_limit'),
  'opcache' => ini_get('opcache.enable'),
]);
PHP
chmod -R a+rX "$WORK"

cleanup() { for v in $VERSIONS; do "$ENGINE" rm -f "paas_img_test_$v" >/dev/null 2>&1; done; rm -rf "$WORK"; }
trap cleanup EXIT

# Suffix label SELinux hanya untuk Podman; Docker di VivoBook (tanpa SELinux) memakai :ro polos.
MOUNT_OPTS="ro"
[ "$ENGINE" = podman ] && MOUNT_OPTS="ro,z"

for v in $VERSIONS; do
  IMG="$IMG_BASE:$v"; C="paas_img_test_$v"
  echo "== $IMG =="
  if ! "$ENGINE" image inspect "$IMG" >/dev/null 2>&1; then bad "image $IMG tidak ada"; continue; fi
  echo "ukuran: $("$ENGINE" image inspect -f '{{.Size}}' "$IMG" | awk '{printf "%.0f MB", $1/1024/1024}')"

  "$ENGINE" rm -f "$C" >/dev/null 2>&1
  "$ENGINE" run -d --name "$C" \
    --memory=256m --memory-swap=256m --cpus=0.5 --pids-limit=100 \
    --security-opt=no-new-privileges:true \
    --tmpfs /run:rw,exec,nosuid,nodev,mode=1777 \
    -p 127.0.0.1::8080 \
    -v "$WORK/app:/var/www/html:$MOUNT_OPTS" \
    "$IMG" >/dev/null || { bad "container gagal dijalankan"; continue; }

  st=""
  for _ in $(seq 1 45); do
    [ "$("$ENGINE" inspect -f '{{.State.Running}}' "$C" 2>/dev/null)" = true ] || break
    st="$("$ENGINE" inspect -f '{{.State.Health.Status}}' "$C" 2>/dev/null)"
    [ "$st" = healthy ] && break
    sleep 2
  done
  if [ "$("$ENGINE" inspect -f '{{.State.Running}}' "$C" 2>/dev/null)" != true ]; then
    bad "container berhenti (exit/oom: $("$ENGINE" inspect -f '{{.State.ExitCode}} {{.State.OOMKilled}}' "$C" 2>/dev/null))"
    echo "--- log container (40 baris terakhir) ---"
    "$ENGINE" logs --tail 40 "$C" 2>&1 | sed 's/^/    /'
    echo "-----------------------------------------"
    continue
  fi
  [ "$st" = healthy ] && ok "container healthy" || bad "container tidak healthy (status: ${st:-kosong})"

  [ "$("$ENGINE" exec "$C" php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')" = "$v" ] \
    && ok "php -v = $v" || bad "versi PHP tidak sesuai tag $v"

  miss="$("$ENGINE" exec "$C" php -r '$m=["pdo_mysql","mbstring","xml","curl","zip","gd","intl","bcmath","exif","ctype","fileinfo","openssl","tokenizer","dom"]; $x=array_values(array_filter($m,fn($e)=>!extension_loaded($e))); if(!function_exists("opcache_get_status")) $x[]="opcache"; echo implode(" ",$x); exit(count($x) ? 1 : 0);' 2>&1)"; rc=$?
  [ "$rc" -eq 0 ] && ok "ekstensi lengkap (pdo_mysql mbstring xml curl zip gd intl bcmath exif + opcache)" || bad "ekstensi tidak lengkap atau exec gagal: $miss"

  [ "$("$ENGINE" exec "$C" id -u)" = 1000 ] && [ "$("$ENGINE" exec "$C" id -g)" = 1000 ] \
    && ok "non-root uid:gid 1000:1000" || bad "uid:gid bukan 1000:1000"

  FPM="$("$ENGINE" exec "$C" php-fpm -tt 2>&1)"
  echo "$FPM" | grep -Eq 'pm = ondemand' && ok "FPM pm = ondemand" || bad "FPM bukan ondemand"
  echo "$FPM" | grep -Eq 'pm\.max_children = 3' && ok "FPM pm.max_children = 3" || bad "FPM max_children bukan 3"
  echo "efektif FPM: $(echo "$FPM" | grep -E 'process_idle_timeout|pm\.max_requests' | sed 's/^.*NOTICE: *//' | tr '\n' ' ')"

  PORT="$("$ENGINE" port "$C" 8080/tcp | head -n1 | sed 's/.*://')"
  body=""
  for _ in $(seq 1 10); do body="$(curl -fsS "http://127.0.0.1:$PORT/" 2>/dev/null)" && break; sleep 1; done
  echo "$body" | grep -q "\"php\":\"$v\"" && ok "HTTP: versi PHP via web = $v" || bad "HTTP: respons tidak sesuai ($body)"
  echo "$body" | grep -q '"uid":1000' && ok "HTTP: proses web berjalan sebagai uid 1000" || bad "HTTP: uid web bukan 1000"
  echo "$body" | grep -q '"memory_limit":"128M"' && ok "HTTP: memory_limit = 128M" || bad "HTTP: memory_limit bukan 128M"
  echo "$body" | grep -Eq '"opcache":"1"' && ok "HTTP: opcache.enable = 1" || bad "HTTP: opcache tidak aktif"

  if [ "$ENGINE" = docker ]; then
    lim="$(docker inspect -f '{{.HostConfig.Memory}} {{.HostConfig.MemorySwap}} {{.HostConfig.PidsLimit}} {{.HostConfig.NanoCpus}}' "$C")"
    [ "$lim" = "268435456 268435456 100 500000000" ] && ok "limit: mem=swap=256m, pids=100, cpus=0.5" || bad "limit tidak sesuai: $lim"
    docker inspect -f '{{.HostConfig.SecurityOpt}}' "$C" | grep -q 'no-new-privileges' \
      && ok "no-new-privileges aktif" || bad "no-new-privileges tidak aktif"
    docker inspect -f '{{json .HostConfig.Tmpfs}}' "$C" | grep -q '/run' \
      && ok "tmpfs /run terpasang" || bad "tmpfs /run tidak terpasang"
  else
    echo "INFO  asersi limit dilewati (engine: $ENGINE); jalankan ulang di Docker (VivoBook)"
  fi
  echo "memori idle: $("$ENGINE" stats --no-stream --format '{{.MemUsage}}' "$C")"
done

echo; echo "Ringkasan: $pass lulus, $fail gagal"
[ "$fail" -eq 0 ]
