# katiber_db — ringkasan stack Portainer `katiber-web`

Definisi asli hidup di **Portainer stack** (bukan file compose di host):

```
/var/lib/docker/volumes/portainer_data/_data/compose/1/docker-compose.yml
```

Ubah lewat UI Portainer saat Portainer menyala. Hasil `docker inspect`
terverifikasi sesi #49:

| Properti | Nilai |
|---|---|
| Image | `mariadb:10.11` |
| Restart | `unless-stopped` |
| Memory / Swap | 256m / 512m (`268435456` / `536870912`) — permanen di definisi stack |
| Port | `127.0.0.1:3306` |
| Bind mount data | `/home/hadikosyah/docker/katiber/mariadb_data:/var/lib/mysql` |
| Network | `katiber-web_default` (172.20.0.2) |
| Env (nama saja) | `MYSQL_DATABASE=katiber_db`, `MYSQL_ROOT_PASSWORD=***` |

> Kredensial root saat ini lemah/placeholder dan pernah tertempel di
> percakapan pengembangan — rotasi terencana masih terbuka (HANDOFF,
> "Keputusan yang menunggu pemilik" #3). Jangan expose nilai apa pun di sini.
