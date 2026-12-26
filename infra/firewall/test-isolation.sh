#!/usr/bin/env bash
# test-isolation.sh - uji isolasi tenant (DoD Fase 0b). Docker produksi saja.
# Jalankan SETELAH: infra up + paas-firewall.sh up. Tidak mengubah container lain; membersihkan diri.
set -u
HOST_LAN_IP="${HOST_LAN_IP:-192.168.1.25}"
LAN_GW="$(ip route | awk '/^default/ {print $3; exit}')"
TS_IP="$(tailscale ip -4 2>/dev/null | head -n1 || true)"
NET_T=paas_test_net
A=paas_test_a
B=paas_test_b
IMG=docker.io/library/alpine:3.20
pass=0; fail=0

# Tanpa ini rule intra-bridge (tenant<->tenant via paas_db_net) tidak berlaku.
BRIDGE_NF="$(sysctl -n net.bridge.bridge-nf-call-iptables 2>/dev/null || true)"
if [ "$BRIDGE_NF" != "1" ]; then
  echo "PERINGATAN: net.bridge.bridge-nf-call-iptables='${BRIDGE_NF:-tidak ada}' (bukan 1) — uji tenant<->tenant via paas_db_net akan GAGAL." >&2
fi

cleanup() { docker rm -f "$A" "$B" >/dev/null 2>&1; docker network rm "$NET_T" >/dev/null 2>&1; }
trap cleanup EXIT
cleanup

docker network create --subnet 10.77.128.0/28 "$NET_T" >/dev/null || { echo "gagal membuat $NET_T"; exit 1; }
docker run -d --name "$A" --network "$NET_T" --ip 10.77.128.2 "$IMG" sleep 600 >/dev/null
docker run -d --name "$B" --network "$NET_T" --ip 10.77.128.3 "$IMG" \
  sh -c 'while true; do nc -l -p 8080 </dev/null >/dev/null 2>&1; done' >/dev/null

HAVE_DB_NET=0
if docker network inspect paas_db_net >/dev/null 2>&1; then
  docker network connect --ip 10.77.2.51 paas_db_net "$A" && \
  docker network connect --ip 10.77.2.52 paas_db_net "$B" && HAVE_DB_NET=1
fi
sleep 2

probe() { docker exec "$A" nc -w 2 "$1" "$2" </dev/null >/dev/null 2>&1; }
blocked() { # deskripsi host port
  if probe "$2" "$3"; then echo "FAIL  terjangkau (harus DIBLOKIR): $1 -> $2:$3"; fail=$((fail+1))
  else echo "PASS  diblokir: $1"; pass=$((pass+1)); fi
}
open() { # deskripsi host port
  if probe "$2" "$3"; then echo "PASS  terjangkau: $1"; pass=$((pass+1))
  else echo "FAIL  tidak terjangkau (harus TERBUKA): $1 -> $2:$3"; fail=$((fail+1)); fi
}

echo "== Harus DIBLOKIR =="
blocked "tenant -> host LAN IP :22"         "$HOST_LAN_IP" 22
blocked "tenant -> host LAN IP :9090 (Cockpit)" "$HOST_LAN_IP" 9090
blocked "tenant -> gateway bridge :22"      10.77.128.1 22
if [ -n "$LAN_GW" ]; then
  if docker exec "$A" ping -c1 -W2 "$LAN_GW" >/dev/null 2>&1; then echo "FAIL  ping ke gateway LAN $LAN_GW terjangkau"; fail=$((fail+1))
  else echo "PASS  diblokir: tenant -> gateway LAN (ping)"; pass=$((pass+1)); fi
fi
[ -n "$TS_IP" ] && blocked "tenant -> IP Tailscale host :22" "$TS_IP" 22
KDB_IP="$(docker inspect -f '{{(index .NetworkSettings.Networks "katiber-web_default").IPAddress}}' katiber_db 2>/dev/null)"
[ -n "$KDB_IP" ] && blocked "tenant -> katiber_db :3306" "$KDB_IP" 3306
if [ "$HAVE_DB_NET" = 1 ]; then
  blocked "tenant -> tenant lain via paas_db_net :8080" 10.77.2.52 8080
fi
docker inspect paas_caddy >/dev/null 2>&1 && blocked "tenant -> Caddy Admin API :2019" 10.77.0.2 2019
PX_IP="$(docker inspect -f '{{(index .NetworkSettings.Networks "paas_docker_net").IPAddress}}' paas_docker_proxy 2>/dev/null)"
[ -n "$PX_IP" ] && blocked "tenant -> docker_socket_proxy :2375" "$PX_IP" 2375

echo "== Harus TERBUKA =="
open "satu network tenant (Caddy -> app, tetap jalan)" 10.77.128.3 8080
[ "$HAVE_DB_NET" = 1 ] && docker inspect paas_shared_db >/dev/null 2>&1 && open "tenant -> paas_shared_db :3306" 10.77.2.2 3306
if docker exec "$A" nslookup example.com >/dev/null 2>&1; then echo "PASS  terjangkau: resolusi DNS"; pass=$((pass+1))
else echo "FAIL  resolusi DNS gagal"; fail=$((fail+1)); fi
open "internet (1.1.1.1:443)" 1.1.1.1 443

echo; echo "Ringkasan: $pass lulus, $fail gagal"
[ "$fail" -eq 0 ]
