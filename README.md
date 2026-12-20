# Procurement MVP — procurement.urtg.uz

Yillik talabnomadan boshlab ombor tekshiruvi, xarid so‘rovi, ko‘p bosqichli tasdiqlash va SSC xarid jarayonigacha bo‘lgan zanjirni yuritadigan veb-tizim.

**Xarid so‘rovi oqimi:** so‘rov egasi tayyorlaydi → bo‘lim boshlig‘i tasdiqlaydi → xaridlar bo‘limi kelishadi → bo‘lim boshlig‘i EDO (ijro) xati fayllarini ilova qilib so‘rovni SSCga yuboradi → SSC xatni tekshirib topshiriqni qabul qiladi yoki izoh bilan qaytaradi (qaytarilsa, bo‘lim to‘g‘ri xatni qayta yuboradi). Rahbariyat tasdig‘i bosqichi yo‘q; «Rahbariyat» roli jarayonni dashboard va hisobotlar orqali kuzatadi. Omborda so‘rov bandiga aniq mos TMB bilan birga o‘xshash nomli TMBlar ham taklif qilinadi.

| Qatlam | Texnologiya |
|--------|-------------|
| Backend | Laravel 13 (PHP 8.4), REST `/api/v1`, Sanctum SPA cookie auth, spatie/permission |
| Baza | MySQL 8.4 |
| Frontend | React 19 + TypeScript + Vite, Mantine 9, TanStack Query, React Hook Form + Zod |
| Infratuzilma | Docker Compose: `nginx`, `backend`, `queue-worker`, `scheduler`, `frontend`, `mysql` (+ production’da `certbot`) |

Batafsil hujjatlar:
- [PROJECT_PLAN.md](PROJECT_PLAN.md): bosqichlar va holat.
- [ARCHITECTURE.md](ARCHITECTURE.md): arxitektura va xavfsizlik.
- [DATABASE.md](DATABASE.md): sxema va ERD.
- [API_SPEC.md](API_SPEC.md): endpointlar.
- [ASSUMPTIONS.md](ASSUMPTIONS.md): qabul qilingan biznes qoidalari.

---

## 1. Ubuntu serverni tayyorlash

Ubuntu 22.04 yoki 24.04 uchun. Docker Engine va Compose plagini kerak, Compose **2.24.4+** bo‘lishi shart: prod faylda `!override` ishlatilgan.

```bash
sudo apt-get update && sudo apt-get install -y ca-certificates curl git make
sudo install -m 0755 -d /etc/apt/keyrings
sudo curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] \
  https://download.docker.com/linux/ubuntu $(. /etc/os-release && echo $VERSION_CODENAME) stable" \
  | sudo tee /etc/apt/sources.list.d/docker.list >/dev/null
sudo apt-get update && sudo apt-get install -y docker-ce docker-ce-cli containerd.io docker-compose-plugin
sudo usermod -aG docker "$USER"   # keyin qayta login qiling
docker compose version
```

Local frontend testlari va lint uchun hostda **Node.js 22+** ham kerak (masalan `nvm` orqali). Backend uchun hostga PHP o‘rnatish shart emas: hamma narsa konteynerda ishlaydi.

Barcha buyruqlar ro‘yxati: `make help`.

---

## 2. Local development

```bash
make setup      # .env yaratadi, APP_KEY, build, ishga tushirish, migratsiya va demo seed
```

Ilova http://localhost:8088 da ochiladi. MySQL hostdan `127.0.0.1:3307` portida, `root / root` bilan (faqat local).

| Vazifa | Buyruq |
|--------|--------|
| Ishga tushirish / to‘xtatish | `make up` / `make down` |
| Kod o‘zgarishlari bilan (live kod + Vite HMR) | `make dev` / `make dev-down` |
| Image’larni qayta qurish | `docker compose up -d --build` |
| Migratsiya | `make migrate` |
| Demo seed | `make seed` |
| Bazani noldan yaratish va demo seed (**ma’lumotlar o‘chadi**) | `make fresh` |
| Loglar | `make logs` yoki `make logs s=backend` |
| Artisan | `make artisan c="route:list"` |
| Konteyner shell | `make shell` |
| Holat | `make ps` |

`root / root` va `.env.example` dagi qiymatlar **faqat local development uchun**. Production sozlamalari 4-bo‘limda.

### Demo foydalanuvchilar (FAQAT DEVELOPMENT)

> ⚠️ Bu hisoblar faqat `APP_ENV=local|development|testing` muhitida yaratiladi. Production’da `db:seed` faqat tizim ma’lumotnomalarini (rollar, statuslar, bosqich shablonlari) yozadi, demo foydalanuvchi va demo ma’lumot **yaratilmaydi** (bu test bilan tekshirilgan).

Hammasi uchun parol: **`Demo12345`**

| Email | Rol | Tashkilot |
|-------|-----|-----------|
| admin@procurament.test | Super Admin | Markaziy apparat |
| rahbar@procurament.test | Rahbariyat | Markaziy apparat (+ quyi tashkilotlar) |
| xarid@procurament.test | Xaridlar bo‘limi | Markaziy apparat (+ quyi tashkilotlar) |
| at.boshliq@procurament.test | Bo‘lim boshlig‘i | AT bo‘limi |
| at.xodim@procurament.test | Bo‘lim xodimi | AT bo‘limi |
| xojalik.boshliq@procurament.test | Bo‘lim boshlig‘i | Xo‘jalik bo‘limi |
| xojalik.xodim@procurament.test | Bo‘lim xodimi | Xo‘jalik bo‘limi |
| toshkent.boshliq@procurament.test | Bo‘lim boshlig‘i | Toshkent MB |
| ssc.mutaxassis@procurament.test | SSC mutaxassisi | SSC |
| ssc.ombor@procurament.test | SSC ombor mudiri | SSC |
| auditor@procurament.test | Auditor | Markaziy apparat |

Demo seed ma’lumotlari real servislar orqali, joriy yil davomida tarqatilgan sanalar bilan yaratiladi:
- 4 ta tashkilot, katalog va omborlar;
- 3 ta yillik talabnoma;
- har xil statusdagi 13 ta xarid so‘rovi;
- 6 ta SSC topshirig‘i: o‘z vaqtida, kechikkan va muddati yaqin.

Shuning uchun dashboard va hisobotlar darhol ma’noli ko‘rinadi.

---

## 3. Testlar, lint va build (CI uchun)

| Tekshiruv | Buyruq |
|-----------|--------|
| Backend testlar (PHPUnit, alohida MySQL test bazasida) | `make test-backend`, filtr bilan: `make test-backend args="--filter=ApprovalWorkflowTest"` |
| Frontend testlar (Vitest + Testing Library) | `make test-frontend` (`cd frontend && npm test`) |
| Hammasi | `make test` |
| Lint: Pint, ESLint, TypeScript | `make lint` |
| Frontend production build | `make build-frontend` |

CI pipeline uchun tartib (toza muhitda; dev compose `./backend` ni konteynerga ulaydi):

```bash
cp .env.example .env && make key
DEV="docker compose -f docker-compose.yml -f docker-compose.dev.yml"
$DEV build backend
$DEV run --rm --no-deps -u "$(id -u):$(id -g)" backend composer install --no-interaction --prefer-dist
make lint            # Pint + ESLint + TypeScript (frontend uchun avval: cd frontend && npm ci)
make test-backend    # MySQL’ni o‘zi ishga tushiradi, testlar alohida test bazasida
(cd frontend && npm test && npm run build)
$DEV run --rm --no-deps -u "$(id -u):$(id -g)" backend composer audit
(cd frontend && npm audit --omit=dev)
```

Muhim testlar:
- `tests/Feature/EndToEnd/ProcurementScenarioTest.php`: master promptdagi §14 ssenariy API orqali boshidan oxirigacha.
- Tashkilotlararo izolyatsiya, ikki marta tasdiqlash, omborda bir vaqtdagi chiqim (race), ruxsatlar.
- `tests/Feature/Seed/DemoSeedTest.php`: demo seed production’da ishlamasligi.

---

## 4. Production’ga o‘rnatish (HTTPS)

Talablar:
- `procurement.urtg.uz` domenining DNS A-yozuvi serverga yo‘naltirilgan;
- 80 va 443 portlar ochiq.

```bash
git clone <repo> /opt/procurament && cd /opt/procurament   # yoki kodni boshqa yo‘l bilan ko‘chiring
cp .env.production.example .env
chmod 600 .env
nano .env        # <...> belgilangan barcha qiymatlarni to‘ldiring (pastga qarang)
make key         # APP_KEY yaratadi
make prod-up     # build + ishga tushirish (migratsiyalar backend start’ida avtomatik)
make prod-seed   # tizim ma’lumotnomalari: rollar, ruxsatlar, statuslar, bosqich shablonlari
make prod-cert   # Let’s Encrypt sertifikati (birinchi marta)
make prod-create-admin
```

### `.env` dagi majburiy qiymatlar

| O‘zgaruvchi | Izoh |
|-------------|------|
| `DB_USERNAME` | Ilova foydalanuvchisi (`procurament`). **`root` bo‘lishi mumkin emas** |
| `DB_PASSWORD` | Kamida 12 belgi, kuchli parol: `openssl rand -base64 32` |
| `MYSQL_ROOT_PASSWORD` | Boshqa kuchli parol. Faqat MySQL ichki boshqaruvi va zaxira uchun |
| `APP_KEY` | `make key` yozadi |
| `CERTBOT_EMAIL` | Let’s Encrypt ogohlantirishlari uchun admin email |
| `TELEGRAM_*` | Ixtiyoriy. Bot faqat bildirishnoma yuboradi |

Backend konteyneri ishga tushganda xavfsizlik tekshiruvidan o‘tadi. Agar `APP_KEY` bo‘sh bo‘lsa, `APP_DEBUG=true` bo‘lsa, `DB_USERNAME=root` bo‘lsa yoki DB paroli bo‘sh, qisqa yoki namunadagi qiymat bo‘lsa, konteyner **ishga tushmaydi** va sababini logga yozadi.

### HTTPS sertifikati

- Sertifikat bo‘lmaguncha nginx «bootstrap» rejimida ishlaydi: faqat ACME challenge va health, qolgan so‘rovlarga 503 qaytaradi.
- `make prod-cert` sertifikatni oladi va nginx’ni HTTPS rejimiga o‘tkazadi (HTTP → HTTPS 301, HSTS).
- Avval sinab ko‘rish uchun: `CERTBOT_STAGING=1 make prod-cert`. Keyin haqiqiy sertifikatga o‘tish uchun staging sertifikatini o‘chirib, `make prod-cert` ni qayta ishga tushiring:
  ```bash
  docker compose -f docker-compose.yml -f docker-compose.prod.yml run --rm --entrypoint certbot certbot delete --cert-name procurement.urtg.uz
  make prod-cert
  ```
- `certbot` servisi sertifikatni har 12 soatda yangilashga urinadi, nginx esa uni har 12 soatda qayta o‘qiydi.
- Serverda boshqa nginx allaqachon 80/443 portlarni egallagan bo‘lsa, quyidagi bo‘limga qarang.

### Serverda o‘z nginx’ingiz bo‘lsa (masalan, 8073-port)

Agar VPS’da boshqa saytlar uchun nginx allaqachon ishlayotgan bo‘lsa, 80 va 443 portlar band bo‘ladi. Bu holda HTTPS’ni o‘sha nginx boshqaradi. Ilova konteyneri esa faqat lokal portda oddiy HTTP’ni qabul qiladi (`NGINX_MODE=proxy`).

**1. `.env` ga qo‘shing:**

```dotenv
NGINX_MODE=proxy
HTTP_PORT=127.0.0.1:8073
# Bu rejimda ishlatilmaydi, faqat 443 band bo‘lmasligi uchun (8443 band bo‘lsa — istalgan bo‘sh port)
HTTPS_PORT=127.0.0.1:8443
```

`127.0.0.1` majburiy: ilova internetdan to‘g‘ridan-to‘g‘ri, HTTPS’siz ochilmasligi kerak. `APP_URL=https://procurement.urtg.uz` o‘zgarmaydi.

**2. Serverdagi nginx sozlamasi:** `/etc/nginx/sites-available/procurement.urtg.uz`

```nginx
server {
    listen 80;
    server_name procurement.urtg.uz;

    # Ilova 20 MB gacha fayl qabul qiladi (nginx standarti 1 MB — busiz yuklash 413 beradi)
    client_max_body_size 26m;

    location / {
        proxy_pass http://127.0.0.1:8073;
        proxy_http_version 1.1;
        proxy_set_header Host              $host;
        proxy_set_header X-Real-IP         $remote_addr;
        proxy_set_header X-Forwarded-For   $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_set_header X-Forwarded-Port  $server_port;
        proxy_read_timeout 130s;
        proxy_send_timeout 130s;
    }
}
```

`Host`, `X-Real-IP` va `X-Forwarded-Proto` qatorlari majburiy:
- `Host` bo‘lmasa, ilova so‘rovni 400 bilan rad etadi;
- `X-Real-IP` bo‘lmasa, barcha foydalanuvchilar bitta IP’dan kelgandek ko‘rinadi: audit noto‘g‘ri yoziladi va login limiti hammaga birdan qo‘llanadi.

**3. Yoqish va HTTPS:**

```bash
sudo ln -s /etc/nginx/sites-available/procurement.urtg.uz /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
sudo apt-get install -y certbot python3-certbot-nginx
sudo certbot --nginx -d procurement.urtg.uz --redirect   # 443 va HTTP→HTTPS yo‘naltirishni qo‘shadi, yangilash avtomatik
```

**4. Ilovani ishga tushiring:** `make prod-up`, `make prod-seed`, `make prod-create-admin`.
- `make prod-cert` bu rejimda kerak emas va ishlamaydi.
- Ilova konteynerdagi `certbot` servisi ham hech narsa qilmaydi.
- HSTS sarlavhasini ilova o‘zi qo‘shadi, uni serverdagi nginx’ga qo‘shish shart emas.

Login faqat HTTPS orqali ishlaydi, chunki sessiya cookie’lari `Secure`. Shuning uchun avval `certbot --nginx` ni bajaring.

**Tekshirish:** `curl -I https://procurement.urtg.uz` 200 qaytarishi kerak. Saytni brauzerda ochgandan keyin `make prod-logs s=nginx` da sizning haqiqiy IP manzilingiz ko‘rinishi kerak, `172.x.x.x` emas.

### Birinchi administrator

Parol argument sifatida berilmaydi. U interaktiv so‘raladi (kamida 12 belgi, katta va kichik harf, raqam) yoki generatsiya qilinib bir marta ko‘rsatiladi:

```bash
make prod-create-admin
# yoki bir qatorda (bosh tashkilot hali bo‘lmasa --organization majburiy):
docker compose -f docker-compose.yml -f docker-compose.prod.yml exec backend \
  php artisan app:create-admin --name="Ism Familiya" --email=admin@urtg.uz \
  --organization="Tashkilot to‘liq nomi" --generate-password
```

Qolgan tashkilotlar, bo‘limlar va foydalanuvchilar admin panel orqali kiritiladi.

### Telegram bildirishnomalari

1. BotFather’da bot yarating va `.env` ga yozing: `TELEGRAM_BOT_TOKEN=...`, `TELEGRAM_BOT_USERNAME=...` (`@` siz). Keyin `make prod-up`.
2. Administrator: Sozlamalar → «Telegram bildirishnomalari yoqilgan» ni yoqadi. Bu sozlama standart holatda o‘chiq.
3. Har bir foydalanuvchi: «Profil» → «Telegram’ni bog‘lash» → bot havolasini ochib, **Start** ni bosadi (havola 15 daqiqa amal qiladi). Bot «✅ Hisobingiz … bog‘landi» deb javob beradi.
4. Tekshirish: Sozlamalar → «Test xabar yuborish».

Botga kelgan **Start** xabarini `telegram-poll` servisi qabul qiladi (`make prod-ps` da `Up` bo‘lishi kerak). Shuning uchun:
- bitta bot tokeni bilan faqat bitta joyda ishlating. Shu token lokal kompyuterda ham ishlab tursa, ikkala servis bir-biriga xalaqit beradi;
- botda webhook o‘rnatilmagan bo‘lishi kerak. Avval o‘rnatilgan bo‘lsa, o‘chiring: `curl "https://api.telegram.org/bot<TOKEN>/deleteWebhook"`.

Bot javob bermasa: `make prod-logs s=telegram-poll`. Xabarlar kelmasa: `make prod-logs s=queue-worker`.

### Ma’lumot yuklash: talabnoma shakllari va oylik 1C hisoboti

- **Yillik talabnoma.** Talabnoma sahifasi → «Excel’dan import». Bo‘limlar o‘zlarining «Годовые МТР заявки» va «Годовые заявки по Услугам» fayllarini o‘zgartirmasdan yuklaydi; bo‘sh shakllar shu sahifadagi «TMB shakli» va «Xizmatlar shakli» tugmalarida. Choraklar yig‘indisi umumiy miqdorga, fayldagi yil talabnoma yiliga teng bo‘lishi kerak — aks holda qator oldindan ko‘rishda xato bilan chiqadi.
- **Talabnomani eksport qilish.** Talabnoma sahifasi → «…» menyusi → «Excel’ga eksport»: «TMB shakli (МТР)» va «Xizmatlar shakli» — bo‘limlarning o‘sha shakllarida, alohida fayllar.
- **Ombor (har oy).** Omborlar → ombor menyusi → «Qoldiqlarni import qilish» → «1C hisoboti». 1C’dagi «Отчет по складу» `.xls` faylini yuklang. Faylda bir nechta ombor bo‘limi bo‘lsa, shu omborga qaysi biri yozilishini tanlaysiz. Qoldiq hisobotdagi miqdorga tenglashtiriladi, farq ombor jurnaliga yoziladi, katalogda yo‘q tovar 1C kodi bilan qo‘shiladi, hisobotda yo‘q tovar 0 ga tushadi (rezervi borlari bundan mustasno). Bir faylni ikki marta yuklash hech narsani o‘zgartirmaydi.
- **Tanilmagan o‘lchov birligi** (masalan, `м/к`) bo‘lsa, «TMB va xizmatlar katalogi» → «O‘lchov birliklari» bo‘limida shu qisqa nom bilan birlik qo‘shing va faylni qayta yuklang.

Batafsil qoidalar: `ASSUMPTIONS.md`, B10–B16 va C7–C12.

### Production boshqaruvi

| Vazifa | Buyruq |
|--------|--------|
| Holat | `make prod-ps` |
| Loglar | `make prod-logs` yoki `make prod-logs s=backend` (Laravel loglari `backend-storage` volume’ida, `storage/logs`, 30 kun saqlanadi) |
| To‘xtatish (ma’lumotlar saqlanadi) | `make prod-down` |
| Migratsiya (qo‘lda) | `make prod-migrate` |
| Image’larni qayta qurish | `make prod-build` |

`migrate:fresh`, `db:wipe` kabi buyruqlar production’da Laravel tomonidan **bloklangan**. `make fresh` production’da ishlamaydi.

### Mavjud MySQL volume haqida

MySQL konteyneri `MYSQL_USER`/`DB_USERNAME` foydalanuvchisini faqat **volume birinchi marta yaratilganda** qo‘shadi. Agar baza avval root bilan ishga tushirilgan bo‘lsa, foydalanuvchini qo‘lda yarating:

```bash
docker compose -f docker-compose.yml -f docker-compose.prod.yml exec mysql mysql -uroot -p
```
```sql
CREATE USER 'procurament'@'%' IDENTIFIED BY '<DB_PASSWORD bilan bir xil>';
GRANT ALL PRIVILEGES ON procurament.* TO 'procurament'@'%';
FLUSH PRIVILEGES;
```

---

## 5. Zaxira nusxa va tiklash

```bash
make backup          # local
make prod-backup     # production
```

`backups/` ichida ikkita fayl hosil bo‘ladi:
- `db-YYYYmmdd-HHMMSS.sql.gz`: `mysqldump --single-transaction`, ilovani to‘xtatmasdan olinadi;
- `storage-YYYYmmdd-HHMMSS.tar.gz`: yuklangan fayllar (`storage/app`).

Fayllar `0600` ruxsat bilan yoziladi va `gzip -t` bilan tekshiriladi. 14 kundan eski nusxalar o‘chiriladi. Sozlash uchun: `BACKUP_DIR=/srv/backups KEEP_DAYS=30 make prod-backup`.

Har kuni avtomatik zaxira uchun `crontab -e` ga qo‘shing:

```cron
30 2 * * * cd /opt/procurament && make prod-backup >> /var/log/procurament-backup.log 2>&1
```

> Nusxalarni boshqa serverga yoki obyekt omboriga ham ko‘chiring (`rsync`, `rclone`). Bir serverdagi zaxira disk ishdan chiqsa yo‘qoladi.

**Tiklash.** Joriy baza va berilsa fayllar to‘liq almashtiriladi, shuning uchun avval `make prod-backup` qiling:

```bash
make prod-restore f=backups/db-20261220-020000.sql.gz files=backups/storage-20261220-020000.tar.gz
```

Skript tasdiq uchun baza nomini yozishni so‘raydi. Keyin quyidagilarni bajaradi:
1. ilovani maintenance rejimiga o‘tkazadi va worker’larni to‘xtatadi;
2. bazani qayta yaratib import qiladi va fayllarni almashtiradi;
3. migratsiyalarni ishlatadi;
4. ilovani qayta yoqadi.

Xato bo‘lsa ham ilova va worker’lar qayta yoqiladi.

---

## 6. Yangilash

```bash
make update
```

Skript ketma-ket bajaradi:
1. zaxira nusxa;
2. `git pull --ff-only`;
3. `docker compose build --pull`;
4. qayta ishga tushirish (migratsiyalar avtomatik);
5. backend sog‘lomligini kutish va `migrate:status` ko‘rsatish.

Muammo bo‘lsa, oldingi kodga qayting va 5-bo‘limdagi kabi so‘nggi zaxiradan tiklang.

---

## 7. Xavfsizlik bo‘yicha qisqa ma’lumot

**Autentifikatsiya va ruxsatlar**
- Sanctum SPA cookie auth: httpOnly, production’da `Secure` cookie, CSRF (`XSRF-TOKEN`). Token localStorage’da saqlanmaydi.
- Har bir API endpoint autentifikatsiya, permission va policy bilan himoyalangan.
- Ma’lumot ko‘rinishi tashkilot va bo‘lim doirasi (scope) bilan cheklangan.

**Rate limit**
- Login: email+IP bo‘yicha 5/min, IP bo‘yicha 20/min, IP’dan qat’i nazar email bo‘yicha 10/min.
- API: 240/min. Import: 10/min.

**Proxy va host**
- Faqat ichki Docker tarmoqlari ishonchli proxy hisoblanadi. nginx mijozdan kelgan `X-Forwarded-*` sarlavhalarini o‘zinikiga almashtiradi, shuning uchun IP’ni soxtalashtirib bo‘lmaydi.
- Noma’lum `Host` sarlavhasi rad etiladi.

**HTTP sarlavhalari**
- CSP (`script-src 'self'`), HSTS, `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`.

**Production muhiti**
- `APP_DEBUG=false`, sessiyalar shifrlangan.
- DB alohida foydalanuvchi bilan ishlaydi (root emas), secretlar faqat `.env` orqali. `.env` Git’ga kirmaydi.
- Destruktiv artisan buyruqlari bloklangan.

**Fayllar va audit**
- Fayllar private diskda saqlanadi, yuklab olish faqat policy tekshiruvidan keyin.
- Audit jurnali o‘zgartirilmaydi (faqat qo‘shiladi).

**Cheklovlar (MVP)**
- Telegram bot faqat bildirishnoma yuboradi, bot orqali tasdiqlash yo‘q.
- Tizim rasmiy imzo o‘rnini bosuvchi avtomatik imzo yaratmaydi.
