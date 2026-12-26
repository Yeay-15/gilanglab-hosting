#!/usr/bin/env bash
# paas-firewall.sh - isolasi tenant GilangLab (ADR-05). Idempotent. Hanya produksi (Docker + iptables).
# Pakai: paas-firewall.sh up | down | status
#
# Rantai buatan sendiri:
#   PAAS-FWD  dipanggil dari DOCKER-USER (lalu lintas yang di-forward: container -> LAN/Tailscale/container lain)
#   PAAS-IN   dipanggil dari INPUT       (container -> layanan di host: ssh, Cockpit, Portainer, dst.)
# DOCKER-USER saja TIDAK menjangkau container -> host; karena itu PAAS-IN wajib ada.
set -euo pipefail

POOL_TENANT="10.77.128.0/17"   # network tenant_{id}_net (dialokasikan portal)
NET_DB="10.77.2.0/24"          # paas_db_net
IP_DB="10.77.2.2"              # paas_shared_db
LAN="192.168.1.0/24"
TAILNET="100.64.0.0/10"
FWD=PAAS-FWD
INP=PAAS-IN

ipt() { iptables -w 5 "$@"; }

dns_upstream() {
  # Resolver upstream non-loopback. Docker meneruskan DNS eksternal dari dalam netns container,
  # jadi resolver di LAN harus diizinkan agar tenant tetap bisa resolve nama.
  local f=/run/systemd/resolve/resolv.conf
  [ -r "$f" ] || f=/etc/resolv.conf
  awk '$1=="nameserver" && $2 !~ /^127\./ && $2 !~ /:/ {print $2}' "$f"
}

ensure_jump() { # chain target
  ipt -C "$1" -j "$2" 2>/dev/null || ipt -I "$1" 1 -j "$2"
}

down() {
  local c
  for pair in "DOCKER-USER:$FWD" "INPUT:$INP"; do
    c="${pair%%:*}"
    while ipt -C "$c" -j "${pair##*:}" 2>/dev/null; do ipt -D "$c" -j "${pair##*:}"; done
  done
  for c in "$FWD" "$INP"; do
    if ipt -nL "$c" >/dev/null 2>&1; then ipt -F "$c"; ipt -X "$c"; fi
  done
}

warn_bridge_nf() {
  # Tanpa br_netfilter/sysctl=1, lalu lintas intra-bridge tidak melewati
  # iptables: isolasi antar-peserta paas_db_net tidak berlaku (sesi #49).
  local v
  v="$(sysctl -n net.bridge.bridge-nf-call-iptables 2>/dev/null || true)"
  if [ "$v" != "1" ]; then
    echo "PERINGATAN: net.bridge.bridge-nf-call-iptables='${v:-tidak ada}' (bukan 1) — isolasi intra-bridge TIDAK aktif. Muat br_netfilter (modules-load.d) dan set sysctl=1." >&2
  fi
}

up() {
  warn_bridge_nf
  ipt -nL DOCKER-USER >/dev/null 2>&1 || { echo "DOCKER-USER tidak ada: Docker belum berjalan?" >&2; exit 1; }

  ipt -N "$FWD" 2>/dev/null || ipt -F "$FWD"
  ipt -N "$INP" 2>/dev/null || ipt -F "$INP"

  # --- forward (DOCKER-USER) ---
  ipt -A "$FWD" -m conntrack --ctstate ESTABLISHED,RELATED -j RETURN
  local ns
  for ns in $(dns_upstream); do
    ipt -A "$FWD" -s "$POOL_TENANT" -d "$ns" -p udp --dport 53 -j RETURN
    ipt -A "$FWD" -s "$POOL_TENANT" -d "$ns" -p tcp --dport 53 -j RETURN
  done
  ipt -A "$FWD" -s "$POOL_TENANT" -d "$LAN"           -j DROP   # LAN rumah
  ipt -A "$FWD" -s "$POOL_TENANT" -d "$TAILNET"       -j DROP   # Tailscale
  ipt -A "$FWD" -s "$POOL_TENANT" -d 172.16.0.0/12    -j DROP   # bridge Docker lain (katiber_*, portainer)
  ipt -A "$FWD" -s "$POOL_TENANT" -d 10.77.0.0/17     -j DROP   # network kontrol PaaS (ctrl, docker, db)
  ipt -A "$FWD" -s "$POOL_TENANT" -d 169.254.0.0/16   -j DROP   # link-local / metadata
  # paas_db_net: hanya menuju DB:3306; antar-peserta (tenant<->tenant, tenant<->portal) diblokir.
  ipt -A "$FWD" -s "$NET_DB" -d "$IP_DB" -p tcp --dport 3306 -j RETURN
  ipt -A "$FWD" -s "$NET_DB" -d "$NET_DB" -j DROP
  ipt -A "$FWD" -j RETURN

  # --- input (menuju host) ---
  ipt -A "$INP" -m conntrack --ctstate ESTABLISHED,RELATED -j RETURN
  ipt -A "$INP" -s "$POOL_TENANT" -j DROP
  ipt -A "$INP" -s "$NET_DB" -j DROP
  ipt -A "$INP" -j RETURN

  ensure_jump DOCKER-USER "$FWD"
  ensure_jump INPUT "$INP"
}

status() {
  ipt -S DOCKER-USER; ipt -S "$FWD" 2>/dev/null || echo "($FWD belum ada)"
  ipt -S "$INP" 2>/dev/null || echo "($INP belum ada)"
  echo "net.bridge.bridge-nf-call-iptables = $(sysctl -n net.bridge.bridge-nf-call-iptables 2>/dev/null || echo 'tidak ada (br_netfilter belum dimuat)')"
}

case "${1:-}" in
  up)     up ;;
  down)   down ;;
  status) status ;;
  *) echo "Pakai: $0 up|down|status" >&2; exit 2 ;;
esac
