# ARCHITECTURE — procurement.urtg.uz

## 1. Umumiy ko‘rinish

```
                 ┌──────────────────────── Docker Compose ───────────────────────────┐
  Brauzer ──HTTP(S)──► nginx (reverse proxy, TLS)                                       │
                 │      ├── /api/*, /sanctum/*  ──FastCGI──► backend (Laravel, PHP-FPM) │
                 │      └── /*                  ──HTTP────► frontend (static SPA)       │
                 │                                                                      │
                 │   backend ─┬─► mysql (named volume: mysql-data)                      │
                 │            └─► storage volume (private fayllar)                      │
                 │   queue-worker (php artisan queue:work)  ─► mysql (jobs jadvali)     │
                 │   scheduler   (php artisan schedule:work) ─► kechikish/eslatmalar    │
                 │                                   └──► Telegram Bot API (HTTPS)      │
                 └──────────────────────────────────────────────────────────────────────┘
```

* **backend** — Laravel REST API (`/api/v1`), Sanctum SPA (cookie + CSRF) autentifikatsiyasi.
* **frontend** — React + TypeScript + Vite build natijasi; ichki nginx-unprivileged SPA fallback bilan beradi.
* **queue-worker** va **scheduler** — backend image’i, boshqa buyruq bilan.
* **mysql** — MySQL 8.4, ma’lumotlar `mysql-data` named volume’da.

## 2. Backend tuzilmasi

```
backend/app/
  Enums/            # Status, turlar (PHP enum)
  Http/Controllers/Api/V1/   # yupqa controllerlar
  Http/Requests/    # FormRequest validatsiya
  Http/Resources/   # bir xil JSON format
  Models/           # Eloquent + scope’lar (visibleTo)
  Policies/         # obyekt darajasidagi ruxsat
  Services/         # biznes qoidalar
     Access/DataScope.php           # tashkilot/bo‘lim ko‘rish doirasi
     Workflow/WorkflowService.php   # BARCHA status o‘tishlari shu yerdan
     Stock/StockService.php         # qoldiq + jurnal, row locking
     AnnualPlan/AnnualPlanService.php, LimitService.php
     Import/  (ExcelImportService, AnnualPlanImporter, StockImporter)
     Procurement/ (AssignmentService, StageService, AssignmentLetterService)
     Reports/ReportService.php, DashboardService.php
     Audit/ActivityLogger.php
     DocumentNumberService.php, SettingsService.php, AttachmentService.php
  Jobs/             # ProcessImportBatch, SendTelegramMessage
  Notifications/    # WorkflowNotification (+ TelegramChannel)
  Console/Commands/ # procurement:check-deadlines, telegram:poll
```

### Asosiy qoidalar
1. **Controller yupqa**: FormRequest → Policy → Service → Resource.
2. **Status o‘zgarishi faqat `WorkflowService::transition()`** orqali: o‘tish `workflow_transitions` jadvalidan tekshiriladi, qator `lockForUpdate()` bilan qulflanadi, `approvals` va `activity_logs` ga yoziladi, bildirishnoma commit’dan keyin yuboriladi. Ikki marta tasdiqlash: ikkinchi so‘rov qulf bo‘shagach statusni o‘zgargan holda topadi va `409 Conflict` oladi. Har bir obyekt turining `WorkflowHandler`i ruxsat (`authorize`), biznes tekshiruvi (`validate`), qo‘shimcha amallar (`apply`) va avtomatik keyingi qadam (`followUp`) ni belgilaydi — hozir hech bir handler uni ishlatmaydi (rahbar bosqichi olib tashlangan, `send_to_ssc` bo‘lim boshlig‘i amali); tizim qadamlari (`accept`, `start`, `complete`, `return_from_ssc`) ham shu tranzaksiyada, ruxsat tekshiruvisiz, audit’da `system: true` bilan yoziladi.
3. **Ombor**: `StockService` har bir operatsiyada `stock_balances` qatorini `lockForUpdate()` bilan oladi, yangi qoldiqni hisoblaydi, manfiy bo‘lsa rad etadi, jurnalga `balance_after` bilan yozadi. Bazadagi `CHECK` cheklovlari oxirgi himoya chizig‘i.
4. **Ko‘rish doirasi**: `DataScope` foydalanuvchi uchun ruxsat etilgan tashkilot ID’larini (keshlangan daraxt asosida) hisoblaydi; modellar `scopeVisibleTo(User)` orqali ro‘yxat, dashboard va hisobotlarda bir xil qo‘llaydi. Policy’lar ham shu xizmatdan foydalanadi (IDOR himoyasi).
5. **RBAC**: `spatie/laravel-permission`. Kodda faqat **permission** tekshiriladi, rol nomi emas. Rollar va ularning permissionlari UI orqali o‘zgartiriladi.
6. **Audit**: `activity_logs` — faqat INSERT; model darajasida update/delete taqiqlangan, API’da o‘zgartirish endpointi yo‘q. Har bir yozuvda: foydalanuvchi, vaqt, amal, oldingi/yangi status, izoh, IP.
7. **Pul**: `DECIMAL(18,2)`, miqdor `DECIMAL(15,3)`. Hisob-kitob PHP’da `bcmath` (string) orqali — float ishlatilmaydi (`App\Support\Money`).
8. **Hujjat raqamlari**: `document_sequences` jadvali + `lockForUpdate` → `PR-2026-000001` (xarid so‘rovi), `TX-2026-00001` (SSC topshirig‘i va xati), `OB-2026-00001` (ombor jurnali).
9. **Tranzaksiyalar**: MySQL sessiyasi `READ COMMITTED` (`DB_ISOLATION_LEVEL`). Limit, qoldiq va status invariantlari faqat aniq `lockForUpdate()` qulflariga tayanadi (qulflar doim bir xil tartibda — `id` bo‘yicha — olinadi), `REPEATABLE READ` dagi gap-lock va eskirgan snapshot muammolari bo‘lmaydi.

### Bir xil JSON format
```json
// muvaffaqiyatli ro‘yxat
{ "data": [...], "meta": { "current_page": 1, "per_page": 20, "total": 134, "last_page": 7 } }
// bitta obyekt
{ "data": { ... } }
// xato
{ "message": "Tushunarli xabar", "errors": { "field": ["..."] }, "code": "validation_error" }
```
Xato kodlari: `401 unauthenticated`, `403 forbidden`, `404 not_found`, `409 conflict` (status allaqachon o‘zgargan), `422 validation_error` / `business_rule`, `429 too_many_requests`, `500 server_error` (texnik tafsilotlarsiz).

## 3. Frontend tuzilmasi

```
frontend/src/
  api/          # axios client (CSRF, xatolarni normallashtirish), modul bo‘yicha query hook’lar
  auth/         # AuthProvider, useAuth, can(permission), RequirePermission
  components/   # DataTable, StatusBadge, PageHeader, EmptyState, ErrorState, MoneyText,
                # AttachmentsPanel, CommentsPanel, TimelinePanel, ImportWizard, ConfirmButton
  i18n/         # i18next, locales/uz.json (ru/en keyin qo‘shiladi)
  layout/       # AppShell: sidebar (permission bo‘yicha), header (breadcrumb, tashkilot, bildirishnoma, profil)
  lib/          # format (pul, sana Asia/Tashkent), constants
  pages/        # modul sahifalari
```
* Server holati — TanStack Query; formalar — React Hook Form + Zod; UI — Mantine + mantine-datatable; grafiklar — Recharts (Mantine Charts orqali).
* Barcha matnlar `t('...')` orqali — tarjima qo‘shish uchun faqat yangi locale fayli kerak.

## 4. Xavfsizlik
* Sanctum SPA: httpOnly sessiya cookie + `XSRF-TOKEN`; tokenlar localStorage’da saqlanmaydi.
* Rate limit: `login` — 5/min (email+IP), 20/min (IP), 10/min (email, IP’dan qat’i nazar); `import` 10/min; umumiy API 240/min.
* Ishonchli proxy — faqat xususiy tarmoqlar (`10/8`, `172.16/12`, `192.168/16`, ya’ni Docker ichi); nginx mijozdan kelgan `X-Forwarded-*`/`X-Real-IP` ni `$remote_addr` bilan almashtiradi — IP soxtalashtirib bo‘lmaydi (audit va rate limit to‘g‘ri IP bilan). `trustHosts()` — faqat `APP_URL` host’i.
* HTTP sarlavhalar: CSP (`script-src 'self'`, `object-src 'none'`, `frame-ancestors 'self'`), HSTS (HTTPS’da), `X-Frame-Options`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`.
* `/api/*` mehmon so‘rovlariga har doim JSON 401 (login sahifasiga redirect yo‘q).
* Fayllar: MIME + kengaytma + hajm tekshiruvi, private disk, yuklab olish faqat policy orqali, nom `Str::uuid()`.
* `APP_DEBUG=false` production’da; xatolar foydalanuvchiga umumiy xabar bilan qaytadi, tafsilot logda.
* Secretlar faqat `.env` / environment orqali; `.env` Git’ga kirmaydi.
* Production’da DB root ishlatilmaydi (`docker-compose.prod.yml` `DB_USERNAME`/`DB_PASSWORD` majburiy). Backend entrypoint production’da ishga tushishdan oldin tekshiradi: `APP_KEY` bor, `APP_DEBUG` o‘chiq, DB foydalanuvchi root emas, parol bo‘sh/namuna/12 belgidan qisqa emas — aks holda konteyner ishga tushmaydi.
* Production’da `migrate:fresh`, `db:wipe` va boshqa destruktiv buyruqlar bloklangan (`DB::prohibitDestructiveCommands`). Demo seed faqat `local|development|testing` muhitida; birinchi admin — `php artisan app:create-admin` (parol argument orqali berilmaydi).

## 4.1. Production deploy
```
 Internet ─► :80  nginx ─► /.well-known/acme-challenge (certbot webroot), qolgani 301 → https
          ─► :443 nginx (TLS 1.2/1.3, HSTS) ─► backend / frontend (yuqoridagi kabi)
 certbot  — har 12 soatda `renew`; nginx har 12 soatda konfiguratsiyani qayta o‘qiydi
```
* `docker-compose.prod.yml` asosiy compose ustiga qo‘shiladi: 80/443 portlar, `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, MySQL ilova foydalanuvchisi, test bazasi yaratilmaydi.
* nginx sertifikat yo‘q bo‘lsa «bootstrap» konfiguratsiyasida ishlaydi (faqat ACME + health, qolgani 503) — `docker/nginx/prod/10-select-config.envsh` start’da tanlaydi.
* `NGINX_MODE=proxy` — serverda tashqi nginx bo‘lsa: TLS o‘sha yerda, konteyner faqat `127.0.0.1:<port>` da HTTP (`docker/nginx/prod/proxy.conf.template`). Mijoz IP’si `X-Real-IP` dan (realip moduli), protokol/port `X-Forwarded-Proto/Port` dan — faqat lokal/Docker tarmog‘idan kelgan so‘rovda; HSTS’ni ilova o‘zi qo‘shadi. Noto‘g‘ri `NGINX_MODE` qiymatida nginx ishga tushmaydi.
* Zaxira: `scripts/backup.sh` (`mysqldump --single-transaction` + `storage/app` tar, 0600, 14 kun rotatsiya), tiklash `scripts/restore.sh` (maintenance rejimi, worker’lar to‘xtatiladi), yangilash `scripts/update.sh`. Buyruqlar — [README.md](README.md).

## 5. Kengaytirish nuqtalari (AI va integratsiyalar — keyingi bosqich)
* `App\Services\Stock\SimilarStockFinder` (+ `StockText`) — ombordagi o‘xshash TMBlarni normallashtirilgan matn (kirill/lotin ko‘rinishdosh harflar, raqamlar aynan) bo‘yicha topadi; AI emas. AI semantik moslik keyinchalik shu qidiruvning o‘rniga yoki yoniga ulanadi.
* `App\Contracts\RequestValidator` — hozir limit tekshiruvi; AI texnik/narx tekshiruvi qo‘shimcha validator sifatida ulanadi.
* Notification kanallari: `database`, `telegram`; email — Laravel `mail` kanalini `WorkflowNotification::via()` ga qo‘shish kifoya.
* Elektron imzo: `attachments` versiyalash va `procurement_assignments.letter_*` maydonlari imzo metama’lumotlari uchun kengaytiriladi.

## 6. Qarorlar jurnali (qisqa ADR)
| # | Qaror | Sabab |
|---|-------|-------|
| 1 | Laravel 13 (12+ talabiga mos joriy barqaror versiya), PHP 8.4, MySQL 8.4 | Talab qilingan stek; joriy barqaror versiyalar |
| 2 | Sanctum SPA cookie auth (token emas) | XSS orqali token o‘g‘irlanishining oldini olish; frontend bir domenda |
| 3 | spatie/laravel-permission | Sinovdan o‘tgan RBAC; ko‘p rol; permission asosida |
| 4 | `stock_balances` + `stock_movements` | Tez o‘qish + to‘liq jurnal; tranzaksiya va `CHECK` bilan sinxron |
| 5 | Workflow o‘tishlari bazada | Admin sozlay oladi, lekin kod tasdiqlagan ketma-ketlikdan chiqib bo‘lmaydi |
| 6 | PhpSpreadsheet (to‘g‘ridan-to‘g‘ri) | Shablon, validatsiya va eksport uchun to‘liq nazorat |
| 7 | DomPDF + DejaVu Sans | O‘zbek lotin belgilarini qo‘llaydi, qo‘shimcha servis talab qilmaydi |
| 8 | Database queue/cache/session | MVP uchun Redis’siz sodda infratuzilma; keyin Redis’ga `.env` orqali o‘tiladi |
| 9 | Frontend alohida static container | Backend va frontend mustaqil deploy qilinadi; asosiy nginx faqat proxy |
| 10 | Telegram — Laravel HTTP client, SDK’siz | Bog‘liqlik kam, queue + retry bilan yetarli |
| 11 | HTTPS — nginx + certbot (webroot) konteynerlari | Tashqi bog‘liqliksiz, sertifikat avtomatik yangilanadi; bitta domen uchun yetarli |
| 12 | Frontend sahifalari route darajasida lazy (React Router `lazy`) | Asosiy bundle 1,9 MB → ~0,95 MB; grafiklar faqat dashboard ochilganda yuklanadi |
