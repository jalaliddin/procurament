# PROJECT_PLAN — Procurement MVP (procurement.urtg.uz)

**Maqsad:** kundalik foydalanishga tayyor procurement MVP: yillik talabnoma → ombor tekshiruvi → xarid so‘rovi → kelishuv → rahbar tasdig‘i → SSC xarid jarayoni → monitoring.

**Arxitektura:** Laravel 13 REST API (`/api/v1`, Sanctum SPA) + React/TS/Mantine SPA, Docker Compose (nginx, backend, frontend, mysql, queue-worker, scheduler). Batafsil: [ARCHITECTURE.md](ARCHITECTURE.md), [DATABASE.md](DATABASE.md), [API_SPEC.md](API_SPEC.md), [ASSUMPTIONS.md](ASSUMPTIONS.md).

**Ustuvorlik:** to‘g‘ri biznes jarayoni → ma’lumotlar yaxlitligi → xavfsizlik → foydalanish qulayligi → dizayn.

## Global cheklovlar
- PHP 8.4, Laravel 13, MySQL 8.4; React + TypeScript + Vite + Mantine + TanStack Query + RHF + Zod.
- Pul `DECIMAL(18,2)`, miqdor `DECIMAL(15,3)`, `currency` ustuni (UZS); float ishlatilmaydi.
- Bazada UTC, UI’da `Asia/Tashkent`; interfeys tili o‘zbek lotin, barcha matnlar i18n orqali.
- Har bir endpoint `auth:sanctum` + Policy/permission + tashkilot scope.
- Status o‘zgarishi faqat `WorkflowService` orqali; ombor faqat `StockService` orqali.
- Local MySQL `root/root` faqat development; production’da alohida DB user.
- Seeder’lar faqat demo/test uchun; production’da seed qilinmaydi.

## Review focus (testlarda alohida tekshiriladi)
1. Bir so‘rovni ikki marta tasdiqlash / parallel tasdiqlash → ikkinchisi `409`.
2. Ombor qoldig‘i parallel chiqimda manfiyga tushmasligi (fork bilan race test + `CHECK`).
3. Boshqa tashkilot/bo‘lim obyektiga ID orqali kirish (IDOR) → `403/404`, dashboard/hisobotlarda ham ko‘rinmasligi.
4. Limitdan oshgan so‘rov ruxsatsiz yuborilmasligi; parallel so‘rovlar limitni birgalikda oshira olmasligi.
5. Noto‘g‘ri Excel fayl (bo‘sh, noto‘g‘ri ustunlar, matnli miqdor, takroriy qator) — qator raqami bilan xato, hech narsa yozilmaydi.

---

## Phase 0 — Discovery va hujjatlar ✅
- [x] Repository tekshirildi: bo‘sh (faqat master prompt). Hostda PHP/Composer yo‘q → backend to‘liq Docker’da.
- [x] `ARCHITECTURE.md`, `DATABASE.md` (ERD), `API_SPEC.md`, `ASSUMPTIONS.md`, `PROJECT_PLAN.md`.

## Phase 1 — Foundation ✅ (27 test)
**Natija:** `docker compose up` → login sahifasi, kirish/chiqish, permission bo‘yicha sidebar, tashkilot/bo‘lim CRUD.
- Docker: `backend/Dockerfile` (base/dev/prod), `frontend/Dockerfile`, `docker/nginx/default.conf`, `docker-compose.yml`, `docker-compose.dev.yml`, `docker-compose.prod.yml`, `.env.example`, `Makefile`.
- Laravel: Sanctum SPA, spatie/permission, `uz` lokal, xato formatlash (`bootstrap/app.php`), `ApiController` yordamchilari, `ListQuery` (pagination/search/filter/sort), `DataScope`, `ActivityLogger`, `DocumentNumberService`, `SettingsService`, `Money`.
- Migratsiyalar: tashkilotlar, bo‘limlar, users, user_organizations, permission jadvallari, activity_logs, system_settings, document_sequences.
- Seeder: permissionlar, 8 rol, tashkilot daraxti, demo foydalanuvchilar.
- Frontend: Vite + Mantine skeleti, i18n, API client, AuthProvider, AppLayout, Login, Tashkilotlar, Bo‘limlar.
- **Testlar:** login/logout/rate-limit, nofaol foydalanuvchi, `me` permissionlari, DataScope (daraxt, include_descendants), tashkilot CRUD permission.

## Phase 2 — Master data ✅ (43 test)
- Kategoriyalar (subkategoriya), o‘lchov birliklari, katalog (texnik xususiyatlar JSON), foydalanuvchilar CRUD + rol biriktirish + qo‘shimcha scope, rollar/permissionlar UI, tizim sozlamalari (rekvizitlar, rahbar F.I.Sh.).
- **Testlar:** katalog CRUD + validatsiya, unique kod, foydalanuvchi boshqa tashkilotga ruxsatsiz biriktirilmasligi, rol permission o‘zgarishi.

## Phase 3 — Annual planning ✅ (74 test)
- Talabnoma CRUD, bandlar, summa hisoblash (bcmath), workflow (submit/approve/return/reopen/close) orqali `WorkflowService`, versiya snapshot, export, import (shablon → preview → takroriylar → tasdiq → natija, tarix, queue).
- UI: ro‘yxat, yaratish/detail (bandlar jadvali, versiyalar, hujjatlar, timeline), import wizard.
- **Testlar:** summa, status bo‘yicha tahrir taqiqi, boshqa bo‘lim talabnomasiga kirish, versiya yaratilishi, import xatolari qator raqami bilan, takroriylar, import natijasi.

## Phase 4 — Warehouse ✅ (90 test)
- Omborlar CRUD, `StockService` (receipt/issue/adjustment/reserve/release/issue_reserved), qoldiqlar, harakatlar jurnali, boshlang‘ich qoldiq importi, export, rezervlar ro‘yxati.
- UI: omborlar, qoldiqlar (filtr, export, tezkor harakat), kirim/chiqim tarixi (davr/tur filtri, export), band qilinganlar (berish/bekor qilish), boshlang‘ich qoldiq import wizard.
- **Testlar:** manfiy qoldiqqa yo‘l qo‘ymaslik, rezerv > mavjud bo‘lsa rad, race condition (pcntl fork), jurnal `balance_after` to‘g‘riligi.
- Nginx upstream’lari Docker DNS orqali qayta aniqlanadi (konteyner qayta yaratilganda 502 bo‘lmasligi uchun).

## Phase 5 — Purchase requests and approvals ✅ (113 test)
- So‘rov CRUD (ko‘p band, talabnoma bandiga bog‘lash), limit tekshiruvi (`lockForUpdate`), ombor tekshiruvi + moslik tasdig‘i + rezerv, workflow (bo‘lim boshlig‘i → xaridlar bo‘limi → rahbariyat), approvals inbox, rahbar tasdig‘ida SSC topshirig‘i + PDF xat, rad/bekor qilishda rezervni bo‘shatish.
- Workflow dvigateliga avtomatik tizim qadamlari (`followUp`, `systemTransition`) qo‘shildi; xat `send_to_ssc` qadamida, rahbariyat tasdig‘i yozilgandan keyin yaratiladi (font subsetting — ~28 KB).
- MySQL sessiyasi `READ COMMITTED`: parallel yuborishdagi deadlock bartaraf etildi, limit invarianti talabnoma bandlari qulfiga tayanadi.
- Ombor jurnali raqami `OB-`, topshiriq/xat raqami `TX-` (hujjatlardagi kelishuvga muvofiq).
- UI: so‘rovlar ro‘yxati (doira: hammasi/faol/meniki/navbatimda), yaratish/tahrirlash formasi (jonli limit tekshiruvi), so‘rov sahifasi (amallar, limit ogohlantirishi, xat PDF, bandlar/ombor/rezerv, kelishuvlar, hujjatlar, izohlar, tarix), tasdiqlash navbati, admin: statuslar va o‘tishlar sozlamasi.
- **Testlar:** limit ogohlantirish/bloklash/override, parallel yuborishda limit (pcntl fork), noto‘g‘ri ketma-ketlik `422`, takroriy tasdiq `409`, majburiy izoh, inbox scope, PDF yaratilishi va undagi kelishuv tarixi, xat yuklab olish ruxsati, SSC sozlanmaganda rollback, rezerv/bo‘shatish.

## Phase 6 — SSC procurement tracking ✅ (122 test)
- SSC inbox (menyu hisoblagichi bilan), qabul qilish + mas’ul (faqat SSC xodimi), bosqichlar shablondan nusxalanishi va rejalashtirilgan sanalar, bosqich yangilash (sana validatsiyasi, o‘tkazib yuborish sababi), bosqich tarixi, kechikish kunlari, yakunlash sharti, mas’ulni almashtirish, xatni ko‘rish/qayta yaratish.
- So‘rov holatlari (`accepted_by_ssc` → `in_procurement` → `completed`) tizim amallari bilan; qulflash tartibi so‘rov → topshiriq → bosqich.
- Bosqich hujjatlari va izohlari (polimorf `procurement-stages`), umumiy timeline so‘rov + topshiriq + bosqichlar.
- Xavfsizlik: rasmiy topshiriq xatini qo‘lda yuklash/almashtirish taqiqlandi (`system_types`).
- UI: topshiriqlar ro‘yxati (yangi/faol/meniki/muddati o‘tgan), topshiriq sahifasi (bosqichlar jadvali, tezkor boshlash/bajarish, tahrirlash, hujjat/izoh/tarix paneli), sozlamalarda bosqich shablonlari (CRUD, tartib, faollik).
- **Testlar:** qabul faqat SSC scope’ida va mos mas’ul bilan, takroriy qabul `409`, bosqichlar nusxalanishi va sanalari, kechikish kunlari va filtr, yakunlash sharti, hujjat yuklash/yuklab olish ruxsati, timeline, xat ruxsatlari, shablon o‘zgarishi faqat yangi topshiriqlarga ta’siri.
- Headless Chrome’da UI smoke: qabul qilish → bosqich boshlash → izohsiz o‘tkazib yuborishda xato → izoh bilan saqlash → tarix.

## Phase 7 — Notifications, dashboard, reports ✅ (138 test)
- Bildirishnomalar: workflow hodisalari (`WorkflowTransitioned` → listener), bosqich o‘zgarishi, mas’ul biriktirish, talabnoma hodisalari; qabul qiluvchilar ruxsat + scope + `view` gate bilan; amal bajaruvchiga yuborilmaydi. Kanal sozlamalari (tizimda / Telegram) har bir hodisa uchun.
- Telegram: bir martalik kod bilan bog‘lash, webhook (secret header) va `telegram:poll`, `SendTelegramMessage` (queue, retry/backoff, 429, 400/403 da hisob nofaol), sozlamalarda test xabar. Bot faqat xabar yuboradi.
- `procurement:check-deadlines` — har kuni 09:00 (Toshkent); har bir muddat uchun har hodisa bir marta.
- Dashboard: 9 KPI, 4 grafik (oylar, statuslar, tashkilotlar, muddat monitoringi + eng ko‘p kechikkanlar), filtrlar (yil, tashkilot, bo‘lim, kategoriya, status); har bir bo‘lim ruxsat bo‘yicha.
- 9 hisobot (`ReportQueries` — yagona scope qatlami), sahifalangan jadval + jami, Excel va PDF eksport (audit’ga yoziladi).
- Audit jurnali sahifasi (qidiruv o‘zbekcha amal nomi bo‘yicha ham, guruh/amal va sana filtrlari, tafsilot paneli).
- UI: Dashboard, Bildirishnomalar (o‘qilmagan, barchasini o‘qish, havola), profilda Telegram va bildirishnoma sozlamalari, Hisobotlar, Audit; menyuda bildirishnoma hisoblagichi.
- **Testlar:** bildirishnoma zanjiri va scope, preferences, Telegram (bog‘lash, webhook secret, escaping, 403 da nofaol), muddat buyrug‘i bir martalik; dashboard scope (bo‘lim/tashkilot/SSC/ombor), kategoriya va status filtrlari; hisobot ro‘yxati ruxsat bo‘yicha, reyestr scope va jami, barcha 9 hisobot JSON/XLSX/PDF, ombor aylanmasi, eksport auditi, audit jurnali ruxsati va qidiruvi. Mutatsion tekshiruv: scope yoki hisobot ruxsati o‘chirilsa testlar yiqiladi.

## Phase 8 — QA va production readiness ✅ (backend 146 test, frontend 17 test)
- **E2E:** master prompt §14 ssenariysi API orqali boshidan oxirigacha (`tests/Feature/EndToEnd/ProcurementScenarioTest.php`, 100+ tekshiruv): Excel import, talabnoma tasdig‘i, ombor tekshiruvi va rezerv, limit, qaytarish/qayta yuborish, ikki marta tasdiqlash (409/422), SSC topshirig‘i va xat PDF, ombordan chiqim, 12 bosqich, hujjatlar, izohlar, timeline, bildirishnomalar (tizim + Telegram), yakunlash, begona foydalanuvchiga 403. Brauzerda ham qo‘lda tekshirildi.
- **Demo seed (§13):** `DemoDataSeeder` — real servislar orqali, joriy yil bo‘ylab vaqt bo‘yicha tarqatilgan ma’lumot (13 so‘rov, 6 SSC topshirig‘i: o‘z vaqtida / kechikkan / muddati yaqin, ombor harakatlari); production’da ishlamaydi (test bilan).
- **Frontend testlar (Vitest + RTL):** login validatsiyasi va redirect, API xato holatlari (422 maydon xatolari, 401 sessiya tugashi, 419 CSRF yangilash, tarmoq xatosi, sahifadagi xato + «Qayta urinish»), rolga qarab menyu va ruxsatsiz sahifa, so‘rov formasi validatsiyasi, bildirishnomalar.
- **Xavfsizlik ko‘rigi va tuzatishlar:** `Accept` header’siz API so‘rovi 500 berardi → JSON 401; `X-Forwarded-For` orqali IP soxtalashtirish → ishonchli proxy faqat ichki tarmoq + nginx header’larni almashtiradi + `trustHosts`; login uchun email bo‘yicha qo‘shimcha limit; production’da destruktiv buyruqlar bloklandi; CSP; `composer audit` / `npm audit` — 0 zaiflik.
- **Ishlash:** `procurement_assignments(status, due_date)` va `stock_movements(created_at)` indekslari; hisobotlarda `whereYear` → indeksga mos sana oralig‘i; frontend sahifalari lazy (asosiy bundle 1,9 MB → 0,95 MB).
- **Production:** `docker-compose.prod.yml` (80/443, certbot, root’siz DB foydalanuvchi), nginx HTTPS/bootstrap rejimlari, entrypoint xavfsizlik tekshiruvi, `.env.production.example`, `app:create-admin`, `scripts/backup.sh|restore.sh|update.sh|init-cert.sh`, Makefile `prod-*` buyruqlari. Alohida izolyatsiyalangan prod stekda (self-signed sertifikat) to‘liq sinab ko‘rildi: HTTPS, sarlavhalar, root’siz DB, zaxira → o‘zgartirish → tiklash.
- **Topilgan va tuzatilgan xatolar:** so‘rovlar ro‘yxatida `letter_date` yo‘qligi sababli 500 (strict mode), login’dan keyin oldingi sahifaga qaytmaslik, dashboard kechikish badge’i kesilishi.
- **README.md:** Ubuntu o‘rnatish, local va production ishga tushirish, migratsiya, seed, build, loglar, zaxira/tiklash, yangilash, CI buyruqlari, demo hisoblar (faqat development).

## Phase 8 dan keyin ✅ (backend 162 test, frontend 23 test)
- **Production:** reverse proxy rejimi (`NGINX_MODE=proxy` — serverdagi nginx + certbot ortida), domen `procurement.urtg.uz`.
- **Landing sahifa:** tizim haqida, ishlash tartibi (9 qadam), rollar, savollar; `/` (mehmon) va `/about`.
- **Bo‘limlarning o‘z shakllari** (`templatefiles/` asosida, ASSUMPTIONS B10–B16, C7–C12):
  - talabnoma importi «Годовые МТР заявки» va «Годовые заявки по Услугам» shakllarini qabul qiladi (2 qatorli sarlavha, choraklar, obyekt, shartnoma, bajarish usuli, oldin bajarilgan qism); bandlarda shu maydonlar ko‘rinadi va tahrirlanadi; shablon tugmalari shu ikki shaklni beradi;
  - oldin bajarilgan qism limit, band qoldig‘i va hisobotlarda hisobga olinadi;
  - 1C «Отчет по складу» oylik sinxronlash: qoldiq hisobotga tenglashtiriladi, yo‘q tovar katalogga qo‘shiladi, hisobotda yo‘q tovar 0 ga tushadi, rezervli tovar saqlanadi, bir nechta bo‘limli faylda bo‘lim tanlanadi;
  - standart o‘lchov birliklari va ularning ruscha/o‘zbekcha yozuvlari migratsiya bilan qo‘shildi;
  - talabnoma eksporti ham shu ikki shaklda (TMB va xizmatlar alohida fayl), eksport qilingan faylni qayta import qilish mumkin.
  - Real fayllar bilan tekshirildi: MTR 69/69, xizmatlar 6/6, 1C 1-bo‘lim 612/612, 2-bo‘lim 340/343 (3 qatorda tanilmagan birlik).

## Har bir phase yakunida
1. `make test` (backend) va `npm run build && npm test` (frontend).
2. O‘zgargan fayllar va natijalar hisoboti.
3. Topilgan muammolarni tuzatish, keyin keyingi phase.
