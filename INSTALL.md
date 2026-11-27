# 2PTrade — Deployment Guide (online + offline)

## 1. Recommended architecture

**Iisang server, iisang database, walang sync.** Ang pinakamagandang setup para gumana nang maayos *parehong online at offline* ay:

```
Mga phone/PC sa tindahan ──Wi-Fi/LAN──> [Always-on PC: Apache + MySQL + PHP]
                                              ^
                                              │ Cloudflare Tunnel (free, HTTPS)
                                              v
                                    Remote users sa internet
```

- **Offline (walang internet):** gumagamit ang mga device sa LAN ng `https://10.134.44.251/2ptrade1/`. Buong system ang gumagana — login, order, upload, reports — dahil ang server ay nasa local network, hindi sa internet.
- **Online:** ang Cloudflare Tunnel (o Tailscale) ay nagpapakilala ng parehong server sa internet via domain + HTTPS. **Hindi na kailangang mag-sync ng database** dahil iisang MySQL ang ginagamit ng pareho.

Bakit hindi dalawang hiwalay na deployment (cloud + local)? Dahil magkakahiwalay ang orders at stock, at magkakaroon ng conflict. Iwasan ito maliban na lang kung talagang kailangan.

### Gagamitin
| Kailangan | Tool |
|---|---|
| Web server + PHP + MySQL sa main PC | **Laragon** (Windows, madali) o Ubuntu + Apache + MySQL (Linux) |
| LAN access offline | Wi-Fi router + LAN IP ng main PC |
| Online access nang walang port-forwarding | **Cloudflare Tunnel** (`cloudflared`, free) — may domain at auto HTTPS |
| Private remote access (opsyon, mas madali) | **Tailscale** (WireGuard VPN) |
| PWA / "Install app" sa phone | Service Worker + `manifest.json` (nasa system na) |
| Backup | `mysqldump` + Windows Task Scheduler |

---

## 2. I-set up ang local server (offline-capable)

1. I-install at i-start ang **Laragon** → `Start All` (Apache + MySQL). Kailangan ang PHP 8.1+.
2. Ilagay ang project sa `C:\laragon\www\2ptrade1\`.
3. Sa MySQL/phpMyAdmin, gumawa ng database na `2ptrade_db`, pagkatapos i-import:
   - `database/2ptrade_db.sql` — kung gusto mo ng demo/seed data, **o**
   - `database/schema.sql` — kung blangko ang gusto mo.
4. I-edit ang `.env` (nasa folder root):
   ```ini
   APP_ENV=production
   APP_DEBUG=0
   APP_TIMEZONE=Asia/Manila
   SESSION_SECURE=0
   UPLOAD_MAX_BYTES=5242880

   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_NAME=2ptrade_db
   DB_USER=root
   DB_PASS=root
   DB_CHARSET=utf8mb4
   ```
   > **Huwag** i-set ang `SESSION_SECURE=1` kung gagamit ka ng HTTP sa LAN — magfa-fail ang login. Ang `0` ay gumagana sa parehong HTTP (LAN) at HTTPS (tunnel).
5. Hanapin ang LAN IP ng main PC:
   ```cmd
   ipconfig
   ```
   Aktwal sa setup na 'to: `10.134.44.251`. Pwede itong magbago; i-check uli ang `ipconfig` kung may error.
6. I-allow ang Apache sa **Windows Firewall** (inbound TCP port **80 at 443**). Sa Laragon: `Menu → Apache → Allow firewall`.
7. Sa router, i-set ang **DHCP reservation** para hindi magbago ang IP ng main PC. Huwag patayin ang PC (o gamitin ang "High performance" power plan).
   > **PWA requirement:** kailangan ang HTTPS sa LAN. I-install ang local CA (`C:\laragon\etc\ssl\2ptrade\ca.crt`) sa **Trusted Root Certification Authorities** ng bawat device bago buksan ang HTTPS URL.
8. Sa ibang device, buksan: `https://10.134.44.251/2ptrade1/login.php`.
9. I-verify ang kalusugan ng system: `https://10.134.44.251/2ptrade1/test_connection.php` — dapat ipakita ang `Database connected successfully!` at `OK` sa PWA files.
10. **I-install ang PWA mula sa HTTPS LAN URL** (browser menu → *Install app* / *Add to Home screen*). Mahalaga: ang `start_url` ng installed PWA ay naka-lock sa URL na pinag-installan mo. Kung mula sa public domain mo i-install, kapag nawala ang internet ay hindi nito maabot ang server. Kung mula sa HTTPS LAN IP, gagana ito kahit offline ang internet.

---

## 3. Online access via Cloudflare Tunnel (recommended)

Hindi na kailangang magbukas ng port sa router, at libre ang HTTPS.

1. Gumawa ng Cloudflare account at idagdag ang domain mo (hal. `example.com`) bilang nameserver.
2. I-download ang `cloudflared` para sa Windows: https://developers.cloudflare.com/cloudflare-one/connections/connect-networks/downloads/
   Ilagay hal. sa `C:\cloudflared\cloudflared.exe`.
3. Sa CMD/Administrator:
   ```cmd
   cloudflared tunnel login
   cloudflared tunnel create 2ptrade
   ```
4. Gumawa ng `C:\cloudflared\config.yml`:
   ```yaml
   tunnel: <UUID-mula-sa-create>
   credentials-file: C:\Users\<USER>\.cloudflared\<UUID>.json

   ingress:
     - hostname: 2ptrade.example.com
       service: http://localhost:80
     - service: http_status:404
   ```
5. I-route ang DNS at i-run:
   ```cmd
   cloudflared tunnel route dns 2ptrade 2ptrade.example.com
   cloudflared tunnel --config C:\cloudflared\config.yml run 2ptrade
   ```
6. I-install bilang serbisyo para auto-start:
   ```cmd
   cloudflared service install
   ```
7. Test: `https://2ptrade.example.com/2ptrade1/test_connection.php`.

> Ang code ay **hindi na nakadepende sa folder name**. Ang manifest, service worker, at registration ay awtomatikong nag-a-adjust kung naka-deploy sa `/2ptrade1/`, sa domain root, o sa likod ng tunnel.

### Ginamit na setup: Tailscale (private, walang public domain) ✅

**Naka-install at naka-connect na sa main PC:**
- Tailscale version: `1.104.7` (Windows service, *Automatic*)
- Tailnet account: `casapaoshereen@`
- Tailscale IP: `100.70.100.84`
- MagicDNS: `chewsuntea.tail16c0f1.ts.net`

**Online URL gamit ang Tailscale:**
```
http://chewsuntea.tail16c0f1.ts.net/2ptrade1/login.php
```
(o `http://100.70.100.84/2ptrade1/login.php`)

**Sa bawat remote device (phone/laptop):**
1. I-install ang Tailscale mula sa https://tailscale.com/download
2. Mag-login gamit ang **iisang account** (`casapaoshereen@`).
3. Buksan ang URL sa itaas. Naka-encrypt (WireGuard), walang port forwarding, at gumagana kahit anong network.

**Offline sa tindahan:** gamitin pa rin ang LAN IP (`https://10.134.44.251/2ptrade1/`) — hindi kailangan ang Tailscale kapag nasa iisang Wi-Fi.

> Kung gusto ng PWA sa phone para sa offline, i-install ito **mula sa HTTPS LAN URL**. Ang PWA na naka-install mula sa Tailscale/public URL ay para sa remote access at hindi gagana kapag walang internet.

**Verify sa main PC:**
```cmd
"C:\Program Files\Tailscale\tailscale.exe" status
```

### PRIMARY: Permanenteng public link — ngrok Free ✅

Walang biniling domain ang kailangan. Ang ngrok free account ay may **static dev domain** na **hindi nagbabago** kahit mag-restart.

**PERMANENT PUBLIC URL (ibibahagi):**
```
https://dismiss-broadness-frays.ngrok-free.dev/2ptrade1/login.php
```

- Gumagana sa **kahit sinong may link** (hindi kailangan ng Tailscale o domain).
- **HTTPS** → pwede ang PWA install ("Add to Home screen") mula sa URL na 'to.
- **Auto-start:** `2ptrade-ngrok.vbs` sa Startup folder.
- Ang dev domain ay nakatali sa ngrok account at **permanenteng hindi nagbabago**.
- Ang URL ay **fixed** — hindi na kailangang hanapin o i-update kahit mag-restart ang PC.
- **Browser warning:** sa unang bisita, makikita ng visitor ang ngrok "Visit Site" page — i-click lang nila ito bago makapasok.
- Free limits: 20,000 requests/month, 1GB bandwidth (sapat sa maliit na shop).

**Setup details (tapos na):**
```cmd
C:\laragon\bin\ngrok\ngrok.exe config add-authtoken <TOKEN>
C:\laragon\bin\ngrok\ngrok.exe http 80
```
Config file: `C:\Users\ChewSun\AppData\Local\ngrok\ngrok.yml`

### Fallback: Cloudflare Quick Tunnel

Pwede ring magpatakbo ng quick tunnel bilang backup, pero **hindi ito permanent** — nagbabago ang URL sa bawat restart ng cloudflared/PC. Huwag gamitin ang lumang URL sa docs; kumuha ng **bagong URL** mula sa:

```
C:\cloudflared\quicktunnel.log
```

o i-double-click ang `C:\cloudflared\show-url.bat`. Ang primary link na ibibahagi ay ang permanenteng ngrok URL sa itaas.

**Kung gusto mo ng sariling branded domain** (hal. `2ptrade.yourdomain.com`, walang ngrok warning): bumili lang ng domain, idagdag sa Cloudflare, tapos gumawa tayo ng **named tunnel** (Hakbang 2–7 sa itaas). Pwede itong co-exist sa ngrok at Tailscale.

---

## 4. Kung cloud-only ang gusto (walang always-on PC)

Pwede rin, **pero hindi ito gagana kapag nawala ang internet** — ang PWA ay magpapakita lang ng offline notice.

- **InfinityFree / shared hosting:** i-upload ang **buong laman** ng folder sa `htdocs/` (including `pwa-icons/`, `uploads/`, at `.env`), gumawa ng MySQL DB, i-edit ang `.env`, i-import ang SQL, tapos bisitahin ang `/test_connection.php`. Ang `config/database.php` ay nagbasa na ng `.env` kahit disabled ang `putenv()`.
- **VPS (Ubuntu + nginx + PHP-FPM + MariaDB + Certbot):** pinakamaganda para sa production kung kailangan ng tuloy-tuloy na online availability.
- Sa pareho: panatilihing writable ang `uploads/` at `logs/` (755).

---

## 5. Ano ang mangyayari kapag offline? (Installed PWA)

Walang hiwalay na offline page, full-width banner, o **Sync now** button. Ang login, dashboard, home, sidebar, at mga button ay **parehong app pages** na naka-cache. May maliit na status pill sa ibabang kaliwa kapag offline o may hintayang aksyon; pag-pinindot ito, lalabas ang compact list ng pending items. Makakapag-log in, makakapasok sa dashboard/home, makakapag-browse, at makakapag-place ng order/message/product pati ang **mag-edit o mag-delete ng existing product** pa rin. Ang pagkakaiba lang ay **hindi isinusulat sa database ang mga bagong aksyon hangga't walang tunay na internet**.

| Sitwasyon | Resulta |
|---|---|
| Nawala ang internet, buhay ang main PC at LAN | Makakapag-log in at makakapag-browse sa LAN IP / installed PWA. Pero kahit maabot ang local database, **hindi agad nase-save** ang bagong order, message, o product. |
| Nawala ang internet, walang server na maabot (hal. naka-install mula sa Render) | Mabubukas ang **cached login page**. Pag-log in, mabubukas ang cached **dashboard** o **home** kasama ang sidebar—hindi hiwalay na offline screen. |
| Nag-order / nag-message / nag-add, nag-edit, o nag-delete ng product habang offline | Natuloy ang aksyon at **itinago sa IndexedDB outbox** ng device. Makikita ito sa status pill bilang waiting; hindi pa ito nasa database ng server. Sa offline edit, **mga binagong field lang** ang itinatala; sa offline delete, **buong snapshot** ng product ang itinatala. |
| Bumalik ang koneksyon | Awtomatikong ire-replay ang outbox via **Background Sync** o `online`/connectivity event. Kukunin muna ang bagong CSRF token; kung expired ang session, mananatili ang outbox hangga't hindi nag-log in ulit. May push alert ang owner. |
| May failed item | Makikita ang error sa status list. Automatic retry sa 30s → 60s → 120s → 240s; pwede ring pindutin ang **Retry** sa mismong item para i-reset agad. |
| Nagbago ang product sa server habang offline ang edit o delete | Hindi overtaken ng lumang edit at hindi bura ang bagong product. Makikita ang **Review** sa status list; pwede itong i-**Retry** o alisin (**Remove**) pag na-review na ang bagong values. |
| Product na may **Cancelled** order | Pwede nang idelete. Ang item rows ng cancelled orders ay ididetats muna para mawala ang FK, pero mananatili ang order totals/history. Ang active o completed order ay patuloy na humaharang sa delete. |
| Nag-browse ng chicken/pork habang offline | May paalala na **cached products** ang nakikita at pwede nang hindi updated ang presyo/stock. Sa server muling sine-check ang presyo at stock bago ma-confirm ang order. |
| Nag-log out | Binubura ang offline role cookies at localStorage hint, kaya ang susunod na bukas ay **login page** muna kahit naka-cache ang dashboard/home. |
| Owner nag-set ng order sa **Ready** | Makakatanggap ng Web Push ang buyer **kahit sarado ang app** (subscription nasa server, hindi depende sa bukas na tab). |

**Paano alam kung tunay na online?** Hindi ginagamit ang `navigator.onLine` dahil `true` ito kahit LAN lang ang koneksyon. Sinusuri muna ng `js/connectivity.js` ang public internet (`connectivitycheck.gstatic.com`, `google.com`, `cloudflare.com`) bago ang `api/connectivity.php` ng app. Kapag hindi pumasa, hindi isinusulat sa database ang anumang offline action.

**Workflow ng order:** `Pending → Confirmed → Processing → Ready → Delivered` (sa database, ang Delivered ay `Completed`). Pwede ring i-cancel hanggang hindi pa Delivered; ang active order na naka-cancel ay ibabalik ang stock.

**Ano ang naka-cache:** login page, CSS/JS, icons, logo, at public catalog (`api/catalog.php`). Ang dashboard, home, at ibang app pages ay **naka-cache pag binuksan online** at muling isiniserve kapag offline. Dahil dito, gamitin ang PWA sa personal device; ang naka-cache na page ay snapshot ng huling online session. Ang server pa rin ang nag-compute ng presyo at stock pag nag-replay ng offline order.

### Web Push setup (owner + buyer notifications)

1. Sa **existing na database**, i-import ang `database/pwa-upgrade.sql`. Idinadagdag nito ang status na `Ready` sa `orders` at ang mga tables na `push_subscriptions`, `offline_action_keys`, at `offline_order_keys`. Para sa bagong install, sapat na ang `database/schema.sql`.
2. Ang VAPID keys ay nasa `.env`:
   ```ini
   VAPID_PUBLIC_KEY=<public key>
   VAPID_PRIVATE_KEY=<private key>
   VAPID_SUBJECT=mailto:admin@2ptrade.local
   ```
   May fallback keys sa `config/vapid.php` para gumana agad kahit walang env vars. Kung gusto ng sariling keys, gamitin ang WebPush library (`vendor/` ay naka-commit na, kaya hindi na kailangan ng Composer sa deploy).
3. Sa bawat phone/PC: i-install ang PWA at mag-log in. **Walang Enable notifications button**; lalabas ang permission prompt ng browser sa unang interaction sa loob ng owner/customer page, at ise-save ng app ang subscription nang tahimik. Kailangan ang Notification permission at HTTPS (ang LAN ay may local CA; ang Render ay HTTPS na).
4. Kapag na-replay ang offline order o message, may push sa owner. Kapag nag-set ang owner ng **Ready**, may push sa buyer kahit hindi nakabukas ang app.

### Limitasyon

- Ang **offline login** ay hindi nakakapag-verify ng password sa database; ginagamit ang huling online role para buksan ang cached dashboard/home. Kailangan mag-login ulit online para ma-verify ang account at ma-replay ang mga action. Ang pag-log out ay nagbubura ng role hint, kaya babalik sa login page ang app.
- Kung **GCash** ang pipiliin habang offline, ang order ay itinatala muna bilang **Cash on Delivery**; kailangan ang tunay na internet para ma-upload ang payment proof.
- Ang offline **pag-edit** at **pag-delete** ng product ay ligtas na naka-queue. Kung binago ang parehong field (edit) o anumang field ng product (delete) sa ibang device/page habang offline, **hindi ito isasaplay**. Kailangang i-review ang bagong values sa status list, pwede i-**Retry** o alisin (**Remove**) ang pending item.
- Ang **Background Sync** ay hindi suportado sa iOS Safari; doon ginagamit ang `online`/connectivity event at automatic replay tuwing bubuksan ang app. Kailangan ang iOS 16.4+ at *Add to Home Screen* para sa Web Push.
- Ang push notification ay dumadating **kapag may koneksyon na**; ang local outbox ay para sa pagpapadala ng aksyon pag bumalik ang koneksyon.

---

## 6. Backup (huwang kalimutan)

I-schedule araw-araw gamit ang Windows Task Scheduler. Halimbawa ng `.bat`:

```bat
@echo off
set STAMP=%date:~-4,4%%date:~-10,2%%date:~-7,2%
mysqldump -u root -proot 2ptrade_db > "C:\backups\2ptrade_%STAMP%.sql"
xcopy /E /Y "C:\laragon\www\2ptrade1\uploads\payment-proofs" "C:\backups\proofs_%STAMP%\" >nul
copy /Y "C:\laragon\www\2ptrade1\.env" "C:\backups\env_%STAMP%.txt" >nul
```

I-copy ang backups sa ibang device o cloud storage, at **subukan ang restore** paminsan-minsan.

---

## 7. Final checklist

- [ ] `test_connection.php` → database OK at lahat ng PWA files `OK`
- [ ] Local CA (`C:\laragon\etc\ssl\2ptrade\ca.crt`) naka-trust sa main PC **at sa bawat device**
- [ ] HTTPS LAN gumagana: `https://10.134.44.251/2ptrade1/test_connection.php`
- [ ] Login bilang customer at owner
- [ ] Test order + GCash proof upload
- [ ] PWA naka-install sa phone **mula sa HTTPS LAN URL**
- [ ] Patayin ang internet (LAN lang) → gumagana pa rin
- [ ] Tailscale service `Running` / `Automatic` → `http://chewsuntea.tail16c0f1.ts.net/2ptrade1/test_connection.php` gumagana
- [ ] Remote device naka-login sa iisang tailnet at na-access ang system
- [ ] Permanenteng ngrok URL gumagana at naibahagi sa gustong user: `https://dismiss-broadness-frays.ngrok-free.dev/2ptrade1/login.php`
- [ ] PWA naka-install sa phone mula sa **HTTPS LAN URL** (offline) o public URL (remote)
- [ ] Naka-schedule ang backup
