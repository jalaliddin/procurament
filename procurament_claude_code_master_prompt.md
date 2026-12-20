# Claude Code — procurament.urtg.uz platformasi uchun master prompt

## 1. Loyiha maqsadi

Sen tajribali Solution Architect, Senior Laravel Developer, Senior React Developer, DevOps Engineer va UI/UX Designer sifatida ishlaysan.

`procurament.urtg.uz` — korxona markaziy apparati, quyi tashkilotlari, bo‘lim va xizmatlarining tovar-moddiy boyliklar (TMB), ishlar va xizmatlarga bo‘lgan yillik ehtiyojlarini shakllantirish, xarid so‘rovlarini kelishish, xarid jarayonlarini boshqarish va monitoring qilish uchun yagona ichki procurement platformasi.

Hozirgi vazifa — AI va murakkab avtomatlashtirishlarni keyingi bosqichga qoldirgan holda, kundalik foydalanishga tayyor, barqaror, xavfsiz va kengaytiriladigan **Procurement MVP** ishlab chiqish. Tizimning asosiy jarayonlari to‘liq ishlashi kerak; faqat maket yoki statik sahifalar yaratma.

## 2. Texnologik stek

### Backend
- PHP 8.3+ va Laravel 12+ (mavjud muhitdagi mos, barqaror versiyani tanla).
- Laravel REST API.
- MySQL 8.
- Authentication: Laravel Sanctum.
- Authorization: Laravel Policies/Gates va role-permission mexanizmi.
- Request validation: Form Request.
- API Resource orqali bir xil JSON javob formati.
- Queue va scheduled jobs uchun Laravel queue; MVP uchun database queue ishlatish mumkin.
- Audit log: muhim amallar, status o‘zgarishlari va tasdiqlashlarni qayd etish.

### Frontend
- React + TypeScript.
- Vite.
- Mantine UI.
- React Router.
- TanStack Query (server state).
- React Hook Form va Zod (form validation).
- Mantine DataTable yoki Mantine komponentlari asosida jadval.
- Axios yoki yagona API client.
- Chart kutubxonasi zarur bo‘lsa Recharts.
- Barcha interfeyslar responsive bo‘lsin.

### Infra
- Docker va Docker Compose.
- Nginx reverse proxy.
- Backend, frontend, MySQL va queue worker alohida servislar sifatida tashkil etilsin.
- `.env` orqali sozlash.
- Production uchun PHP-FPM + Nginx yoki loyihaga mos Laravel container arxitekturasi.
- MySQL ma’lumotlari named volume orqali saqlansin.
- Healthcheck, restart policy va loglar sozlansin.

**Muhim:** MySQL uchun foydalanuvchi bergan boshlang‘ich lokal sozlamalar: `root / root`. Bular faqat local development uchun. Production konfiguratsiyada root hisobidan foydalanma; alohida DB user, kuchli parol va secret environment variables talab qilinsin. `.env` va maxfiy ma’lumotlar Git’ga kiritilmasin.

## 3. Ishlash qoidalari

1. Avval repository va mavjud kodni tekshir. Mavjud loyiha bo‘lsa, uning ishlayotgan qismlarini buzma.
2. Ishni boshlashdan oldin `PROJECT_PLAN.md`, `ARCHITECTURE.md`, `DATABASE.md` va `API_SPEC.md` hujjatlarini yarat yoki yangila.
3. Har bir modulni to‘liq ishlaydigan holatda yakunla: migration, model, validation, policy, API, UI, test.
4. Keraksiz murakkablik va overengineering qilma. MVP uchun sodda, lekin keyin kengayadigan arxitektura tanla.
5. Har bir muhim qarorni qisqacha hujjatlashtir.
6. Demo uchun hardcode qilingan ma’lumotlarni real CRUD/API o‘rniga ishlatma. Seeders faqat demo va test ma’lumotlari uchun.
7. UI’dagi barcha tugmalar amalda ishlasin. Ishlamaydigan `#` link, bo‘sh modal yoki faqat ko‘rinish uchun tugma qoldirma.
8. Har bir API endpoint autentifikatsiya va ruxsatlar bilan himoyalansin.
9. Pul qiymatlarini `DECIMAL` bilan saqla; float ishlatma. Valyuta MVP’da UZS bo‘lsin, lekin keyingi kengayish uchun currency maydoni nazarda tutilsin.
10. Sana-vaqt bazada yagona standartda saqlansin, UI’da `Asia/Tashkent` vaqt zonasida ko‘rsatilsin.
11. Interfeys tili hozircha o‘zbek lotin yozuvida bo‘lsin. Matnlarni keyinchalik rus va ingliz tiliga tarjima qilish oson bo‘ladigan qilib tashkil et.
12. Har bir bosqich yakunida testlarni ishga tushir, xatolarni tuzat va bajarilgan ishlarni hisobot qil.
13. Aniqlashtirish talab qiladigan biznes qoidalarida taxminni yashirma: `ASSUMPTIONS.md` ga yoz va xavfsiz, sodda default tanla.
14. Har bir modulni tugatgandan so‘ng keyingi modulga o‘tishdan oldin build va test holatini tekshir.

## 4. Tashkiliy tuzilma va foydalanuvchilar

Tizim ko‘p tashkilotli korxona tuzilmasini qo‘llab-quvvatlashi kerak.

### Tashkilot daraxti
- Bosh tashkilot / markaziy apparat.
- Quyi tashkilotlar.
- Tashkilot ichidagi bo‘lim va xizmatlar.
- Xarid qiluvchi markazlashgan tashkilot — Shared Service Center (SSC).

Tashkilotlar ierarxik bo‘lsin: parent-child bog‘lanish. Har bir foydalanuvchi o‘z tashkiloti va ruxsat berilgan quyi tuzilmalar doirasidagi ma’lumotlarni ko‘rsin. Markaziy administratorga barcha tashkilotlar bo‘yicha ko‘rish huquqi berilishi mumkin.

### MVP rollari

RBAC asosida rollar va permissionlar yarat:

1. **Super Admin**
   - Tizim sozlamalari, barcha tashkilotlar, foydalanuvchilar, rollar va ruxsatlarni boshqaradi.
2. **Rahbariyat**
   - Umumiy dashboard va monitoring.
   - Kelishuv/tasdiqlash uchun yuborilgan hujjatlarni ko‘rish.
   - O‘z vakolati doirasida tasdiqlash yoki rad etish.
3. **Xaridlar bo‘limi**
   - Yillik talabnomalar va xarid so‘rovlarini ko‘rish.
   - Talabnoma bandlariga muvofiqlikni tekshirish.
   - So‘rovni kelishish, qaytarish yoki rad etish.
4. **Bo‘lim/xizmat boshlig‘i**
   - O‘z bo‘limining yillik talabnomasini kiritish va boshqarish.
   - Xarid so‘rovlarini yaratish.
   - O‘z bo‘limi so‘rovlarining holatini kuzatish.
5. **Bo‘lim/xizmat mas’ul xodimi**
   - Ruxsat berilgan talabnoma va so‘rovlarni kiritish/tahrirlash.
6. **SSC xarid mutaxassisi**
   - Rahbariyat tasdiqlagan xarid topshiriqlarini qabul qilish.
   - Xarid jarayoni bosqichlarini yuritish.
   - Hujjatlar va muddatlarni biriktirish.
7. **SSC ombor mudiri**
   - Ombor TMB qoldiqlarini yuritish.
   - Kirim/chiqim va qoldiq ma’lumotlarini ko‘rish.
8. **Kuzatuvchi / Auditor**
   - Faqat o‘qish, hisobot va audit ma’lumotlarini ko‘rish.

Rollarni kod ichida qattiq bog‘lab qo‘yma. Permissionlar orqali sozlanadigan qil. Foydalanuvchi bir nechta rolga ega bo‘lishi mumkin. Har bir foydalanuvchining tashkilotga tegishliligi aniq bo‘lsin.

## 5. MVP funksional modullari

### 5.1. Dashboard

Rol va tashkilotga qarab dashboard ko‘rsat.

Asosiy KPI:
- Joriy yilgi talabnomalar soni.
- Talab qilingan umumiy summa.
- Kelishuvda turgan so‘rovlar.
- Rahbar tasdig‘ini kutayotgan so‘rovlar.
- SSCga yuborilgan xarid topshiriqlari.
- Jarayondagi xaridlar.
- Yakunlangan xaridlar.
- Muddati kechikayotgan xaridlar.
- Omborda mavjud TMBlar soni yoki qiymati (ma’lumot mavjud bo‘lsa).

Grafiklar:
- Oylar kesimida xarid so‘rovlari.
- Statuslar kesimida so‘rovlar.
- Tashkilotlar kesimida talab qilingan summa.
- Xarid jarayonlari bo‘yicha muddat monitoringi.

Dashboard filtrlari: yil, tashkilot, bo‘lim, kategoriya va status. Foydalanuvchi ko‘rishga haqli bo‘lmagan ma’lumotlar statistikaga ham qo‘shilmasin.

### 5.2. TMB va xizmatlar katalogi

Markaziy katalog yarat:
- Nomi.
- Kategoriya va subkategoriya.
- Turi: TMB / ish / xizmat.
- O‘lchov birligi.
- Tavsif.
- Texnik xususiyatlar.
- Faollik holati.
- Zarur bo‘lsa katalog kodi.

Kategoriyalar va o‘lchov birliklari CRUD orqali boshqarilsin. Katalog elementlari talabnoma va xarid so‘rovlarida qayta ishlatilsin.

### 5.3. Yillik talabnoma

Har bir bo‘lim yoki xizmat yil uchun o‘z talabnomasini shakllantiradi.

Funksiyalar:
- Yil tanlash.
- Talabnoma yaratish.
- Katalogdan TMB/xizmat tanlash yoki yangi band taklif qilish.
- Miqdor, o‘lchov birligi, taxminiy birlik narxi va umumiy summani kiritish.
- Texnik tavsif va asoslantirish.
- Excel import.
- Excel export.
- Talabnoma bandlarini tahrirlash, o‘chirish (faqat ruxsat etilgan statusda).
- Rahbariga yuborish.
- Yuborilgan, tasdiqlangan, qaytarilgan va yopilgan holatlarni ko‘rish.

Excel import:
- Import uchun yuklab olinadigan namunaviy `.xlsx` shablon yarat.
- Importdan oldin preview ko‘rsat.
- Ustunlar validatsiyasi va xatolarni qator raqami bilan ko‘rsat.
- Takroriy bandlarni aniqlash va foydalanuvchidan tasdiq so‘rash.
- Import natijasi: muvaffaqiyatli, xatoli va o‘tkazib yuborilgan qatorlar.
- Import fayli va import tarixini saqlash.
- Katta fayllarni queue orqali qayta ishlash mumkin.

Yillik talabnoma bandi maydonlari:
- Katalog elementi.
- Turi.
- Texnik ko‘rsatkichlar.
- Miqdor.
- O‘lchov birligi.
- Taxminiy birlik narxi.
- Jami summa.
- Izoh/asos.
- Kutilayotgan xarid muddati.
- Status.

Talabnoma tasdiqlangandan so‘ng uning versiyasi va tasdiqlangan qiymatlari audit uchun saqlansin. Keyingi o‘zgarishlar tarixda ko‘rinsin.

### 5.4. SSC ombori va qoldiqlar

SSC omboridagi mavjud TMBlar xarid so‘rovi berilishidan oldin tekshirilishi uchun ombor moduli bo‘lsin.

MVP funksiyalari:
- Omborlar ro‘yxati.
- TMB qoldiqlari.
- Kirim va chiqim operatsiyalari.
- Qoldiqni ko‘rish.
- TMB bo‘yicha qidirish va filter.
- Excel orqali boshlang‘ich qoldiqlarni import qilish.
- Excel export.
- Import preview va validatsiya.
- Har bir operatsiya tarixi.

Ombor qoldig‘i faqat bitta `quantity` maydonini o‘zgartirish orqali yuritilmasin. `stock_movements` yoki shunga teng tranzaksion jurnal bo‘lsin: kirim, chiqim, tuzatish, rezerv. Qoldiq shu operatsiyalar asosida hisoblanishi yoki transaction bilan sinxron saqlanishi kerak.

Xarid so‘rovi yaratilganda katalog elementi, texnik xususiyatlar va mavjud qoldiqni foydalanuvchiga ko‘rsat. Bir xil nomga qarab avtomatik ravishda mos deb hisoblama. MVP’da katalog ID, kategoriya va texnik atributlar asosida qidiruv hamda foydalanuvchi tasdig‘i bilan moslik belgisi bo‘lsin. AI orqali semantik moslikni aniqlash keyingi bosqichga qoldiriladi.

Omborda yetarli miqdor bo‘lsa:
- Ombordan ajratish/rezerv qilish imkonini ber.
- Rezerv miqdori va mavjud qoldiq alohida ko‘rsatilsin.
- Ombordan berish hujjati va operatsiya tarixi qayd etilsin.
- Yetishmagan miqdor uchun xarid so‘rovi davom ettirilishi mumkin.

### 5.5. Xarid so‘rovi

Bo‘lim yillik talabnoma tasdiqlanganidan keyin xarid so‘rovini yaratishi mumkin.

So‘rov tarkibi:
- So‘rov raqami (avtomatik va noyob).
- Sana.
- Tashkilot va bo‘lim.
- So‘rovchi.
- Yillik talabnoma va tegishli bandga bog‘lanish.
- TMB/xizmat.
- Texnik xususiyatlar.
- Miqdor.
- Taxminiy narx va summa.
- Zarurat asosnomasi.
- Kerakli sana/muddat.
- Ilova hujjatlar.
- Ombordagi mavjud qoldiq natijasi.
- Ombordan ajratilgan miqdor.
- Xarid qilinishi kerak bo‘lgan qoldiq miqdor.

Bir so‘rovda bir nechta band bo‘lishi mumkin. So‘rov bandlari yillik talabnoma bandi bilan bog‘langan bo‘lsin. Talabnoma limitidan oshish holati aniqlansa, tizim ogohlantirsin va maxsus ruxsat bo‘lmasa yuborishga yo‘l qo‘ymasin.

So‘rov jarayoni:
1. Qoralama.
2. Bo‘lim boshlig‘iga yuborilgan.
3. Xaridlar bo‘limi ko‘rib chiqishida.
4. Xaridlar bo‘limi kelishgan / qaytargan / rad etgan.
5. Rahbar tasdig‘ida.
6. Rahbar tasdiqlagan / rad etgan.
7. SSCga yuborilgan.
8. SSC qabul qilgan.
9. Xarid jarayonida.
10. Yakunlangan.
11. Bekor qilingan.

Statuslar konfiguratsiyalanadigan bo‘lsin, lekin noto‘g‘ri ketma-ketlikka ruxsat berilmasin. Har bir status o‘zgarishi kim, qachon, qanday izoh bilan bajarganini saqlasin.

Kelishish va tasdiqlashda:
- Tasdiqlash.
- Rad etish (sabab majburiy).
- Qayta ishlash uchun qaytarish (izoh majburiy).
- Hujjat biriktirish.
- Izohlar tarixi.

### 5.6. Rahbar tasdig‘i va topshiriq xati

Xaridlar bo‘limi so‘rovni tekshirib kelishgandan so‘ng rahbariyatga yuboradi.

Rahbar:
- So‘rov va barcha ilovalarni ko‘radi.
- Yillik talabnoma bilan bog‘liqligini ko‘radi.
- Ombor qoldig‘i va xarid qilinadigan miqdorni ko‘radi.
- Tasdiqlaydi, rad etadi yoki qaytaradi.
- Tasdiqlanganda SSCga xarid qilish topshirig‘i shakllantiriladi.

MVP’da topshiriq xatini PDF ko‘rinishida generatsiya qilish imkonini yarat:
- Korxona nomi va rekvizitlari sozlamadan olinadi.
- Xat raqami va sanasi.
- Kimga: SSC.
- Xarid qilinadigan TMB/xizmatlar ro‘yxati.
- Miqdor va taxminiy summa.
- Bajarish muddati.
- Rahbar F.I.Sh. va lavozimi (sozlamadan).
- Ilovalar ro‘yxati.

Elektron raqamli imzo integratsiyasi hozircha shart emas. PDF hujjat tizimda saqlansin, yuklab olish va ko‘rish mumkin bo‘lsin. Rasmiy imzo o‘rnini bosuvchi avtomatik imzo chizmasini yaratma.

### 5.7. SSC xarid jarayonlari

SSC tasdiqlangan topshiriqni qabul qiladi va xarid jarayonini bosqichma-bosqich yuritadi.

Xarid jarayoni bosqichlari admin tomonidan sozlanadigan bo‘lsin. Dastlabki standart bosqichlar:
1. Topshiriq SSCga kelib tushdi.
2. Mas’ul xarid mutaxassisi biriktirildi.
3. Xarid hujjatlari tayyorlanmoqda.
4. Xarid usuli/boshlash jarayoni belgilandi.
5. Takliflar yoki tijorat hujjatlari yig‘ilmoqda.
6. Takliflar ko‘rib chiqilmoqda.
7. Yetkazib beruvchi tanlandi.
8. Shartnoma rasmiylashtirilmoqda.
9. Shartnoma tuzildi.
10. Yetkazib berish kutilmoqda.
11. Tovar/xizmat qabul qilindi.
12. Xarid yakunlandi.

Bu bosqichlar korxonaning amaldagi xarid tartibiga moslab admin tomonidan o‘zgartirilishi, qo‘shilishi, tartibi almashtirilishi mumkin. Tizim qonunchilik yoki xarid tartibining o‘rnini bosmasin; jarayon bosqichlari sozlanadigan monitoring vositasi bo‘lsin.

Har bir bosqichda:
- Bosqich nomi.
- Status.
- Boshlangan sana.
- Rejalashtirilgan tugash sanasi.
- Haqiqiy tugash sanasi.
- Mas’ul xodim.
- Izoh.
- Hujjatlar.
- Kechikish belgisi.

### 5.8. Timeline va monitoring

Rahbar, bo‘lim boshlig‘i, so‘rovchi va SSC mas’ullari xaridning to‘liq tarixini ko‘ra olsin.

Timeline’da:
- So‘rov yaratildi.
- Kimga yuborildi.
- Kim ko‘rib chiqdi.
- Kelishildi/qaytarildi/rad etildi.
- Rahbar tasdiqladi.
- SSCga yuborildi va qabul qilindi.
- Har bir xarid bosqichi o‘zgardi.
- Hujjat qo‘shildi.
- Izoh qoldirildi.
- Xarid yakunlandi.

Timeline yozuvlari o‘chirilmasin va audit uchun saqlansin. Har bir yozuvda foydalanuvchi, vaqt, amal turi, oldingi va yangi status hamda izoh bo‘lsin.

Kechikish monitoringi:
- Rejalashtirilgan sana o‘tib ketgan bo‘lsa, kechikkan deb belgila.
- Dashboard va ro‘yxatlarda vizual ogohlantirish.
- Muddatlar bo‘yicha filter.
- Kechikish davomiyligini kunlarda ko‘rsat.

### 5.9. Hujjatlar

Quyidagi hujjatlarni tegishli obyektlarga biriktirish:
- Yillik talabnoma fayllari.
- Texnik topshiriq.
- Tijorat takliflari.
- Kelishuv hujjatlari.
- Rahbar topshiriq xati.
- Shartnoma.
- Hisob-faktura va dalolatnomalar.
- Qabul qilish hujjatlari.
- Boshqa ilovalar.

Talablar:
- Fayl turi va hajmiga cheklov.
- Fayllarni private storage’da saqlash.
- Yuklab olishda authorization tekshirish.
- Fayl nomini xavfsiz saqlash.
- Hujjat nomi, turi, yuklagan foydalanuvchi va sana.
- Hujjat versiyalari yoki almashtirish tarixi.

### 5.10. Bildirishnomalar va Telegram

MVP’da avvalo tizim ichidagi bildirishnomalar va emailga tayyor kengaytiriladigan notification arxitekturasi yaratiladi. Telegram bot integratsiyasi ham MVP doirasida amalga oshirilsin, lekin u sozlamadan yoqib/o‘chiriladigan bo‘lsin.

Telegram:
- Bot token `.env` orqali.
- Foydalanuvchi Telegram chat ID’ni xavfsiz bog‘lash.
- Bot orqali tasdiqlash kabi xavfli amallarni MVP’da bajarma; bot faqat bildirishnoma yuborsin.
- Har bir foydalanuvchi notification sozlamalarini boshqarsin.

Bildirishnomalar:
- Bo‘lim boshlig‘iga yangi so‘rov kelganda.
- Xaridlar bo‘limiga ko‘rib chiqish uchun so‘rov kelganda.
- So‘rov qaytarilganda yoki rad etilganda.
- Rahbar tasdig‘ini kutayotgan hujjat bo‘lganda.
- Rahbar tasdiqlaganda/rad etganda.
- SSCga yangi topshiriq kelganda.
- Xarid bosqichi o‘zgarganda.
- Muddat yaqinlashganda yoki kechikkanda.
- Xarid yakunlanganda.

Notification’da so‘rov raqami, nomi, status, amal bajargan shaxs va tizimga olib boruvchi havola bo‘lsin. Faqat foydalanuvchi ruxsatiga mos ma’lumot yuborilsin. Telegram yuborish queue orqali amalga oshsin; xatolik log qilinsin va qayta urinish mexanizmi bo‘lsin.

### 5.11. Hisobotlar

MVP hisobotlari:
- Yillik talabnomalar hisoboti.
- Tashkilotlar kesimida talablar.
- Kategoriya kesimida talablar.
- Xarid so‘rovlari reyestri.
- Statuslar kesimida xaridlar.
- SSC xarid jarayonlari hisoboti.
- Muddati kechikkan xaridlar.
- Ombor qoldiqlari va harakatlari.
- Rejalashtirilgan va yakunlangan xaridlar.

Excel va PDF export. Hisobotlarda foydalanuvchining scope/ruxsatlari majburiy qo‘llansin.

## 6. Hozircha keyingi bosqichga qoldiriladigan funksiyalar

Quyidagilarni hozir implementatsiya qilma, lekin arxitekturani keyinchalik ulash mumkin bo‘ladigan qilib yarat:

- AI orqali ombordagi o‘xshash TMBlarni semantik aniqlash.
- AI orqali yillik talabnoma bandi va xarid so‘rovini texnik ko‘rsatkich, narx va miqdor bo‘yicha tekshirish.
- AI tavsiya va anomaliya aniqlash.
- AI chatbot.
- Elektron raqamli imzo integratsiyasi.
- ERP, buxgalteriya va boshqa tashqi tizimlar bilan integratsiya.
- Murakkab tender/auksion integratsiyalari.
- Yetkazib beruvchilar portali.
- Avtomatik narx tahlili va bozor monitoringi.

MVP’da AI yo‘qligini foydalanuvchiga xato sifatida ko‘rsatma. Ombor mosligini katalog va atributlar bo‘yicha qidirish, keyin inson tomonidan tasdiqlash mexanizmi bilan bajar.

## 7. Ma’lumotlar bazasi — asosiy entitylar

Normalizatsiyalangan MySQL sxemasini ishlab chiq. Kamida quyidagi jadvallarni ko‘rib chiq:

- `organizations` — tashkilotlar daraxti.
- `departments` — bo‘lim va xizmatlar.
- `users`.
- `roles`, `permissions`, pivot jadvallar.
- `user_organizations` yoki foydalanuvchi tashkilot bog‘lanishi.
- `categories`, `units`.
- `catalog_items`.
- `annual_plans`.
- `annual_plan_items`.
- `warehouses`.
- `stock_balances` (zarur bo‘lsa).
- `stock_movements`.
- `purchase_requests`.
- `purchase_request_items`.
- `approval_steps` yoki workflow konfiguratsiyasi.
- `approvals`.
- `procurement_orders` / `purchase_assignments`.
- `procurement_stages`.
- `procurement_stage_logs`.
- `attachments`.
- `comments`.
- `activity_logs` / audit log.
- `notifications`.
- `telegram_accounts` yoki Telegram bog‘lanish jadvali.
- `system_settings`.
- Excel import job va import natijalari jadvallari.

Har bir jadval uchun:
- Primary key.
- Foreign key.
- Indexlar.
- Unique constraint.
- `created_at`, `updated_at`.
- Zarur bo‘lsa `deleted_at`.
- Tashkilot scope va audit talablari.

Pul, miqdor va o‘lchov qiymatlari uchun aniq decimal precision tanla. Muhim tranzaksiyalarda `DB::transaction()` va kerak bo‘lsa row locking ishlat. Bir xarid so‘rovini ikki marta tasdiqlash yoki ombor qoldig‘ini parallel operatsiyada manfiyga tushirishga yo‘l qo‘yma.

## 8. Backend arxitekturasi va API

Laravel’da modulga ajratilgan, lekin ortiqcha qatlamlarga bo‘linmagan arxitektura ishlat.

Tavsiya:
- `app/Models`
- `app/Http/Controllers/Api/V1`
- `app/Http/Requests`
- `app/Http/Resources`
- `app/Policies`
- `app/Services`
- `app/Actions` (faqat murakkab biznes amallari uchun)
- `app/Jobs`
- `app/Notifications`
- `app/Enums`
- `app/Exceptions`

Controller’lar yupqa bo‘lsin. Biznes qoidalar service/action qatlamida bo‘lsin. Status o‘zgarishlari bitta markaziy workflow service orqali amalga oshsin.

API versiyalangan bo‘lsin: `/api/v1/...`

Kamida quyidagi endpoint guruhlarini ishlab chiq:
- Auth va profile.
- Organizations/departments.
- Users/roles/permissions.
- Catalog/categories/units.
- Annual plans/items/import/export.
- Warehouses/stock/import/export.
- Purchase requests/items.
- Approvals.
- Procurement assignments/stages/timeline.
- Attachments.
- Notifications.
- Reports.
- Settings.

Har bir list endpoint:
- Pagination.
- Search.
- Filter.
- Sort.
- Ruxsat scope.
- Bir xil response format.

API xatolari foydalanuvchiga tushunarli, lekin maxfiy texnik ma’lumotlarni oshkor qilmaydigan bo‘lsin.

## 9. Frontend UI/UX talablari

Dizayn zamonaviy enterprise SaaS uslubida bo‘lsin. Mantine UI’dan izchil foydalan.

### Umumiy layout
- Chap sidebar: modullar.
- Yuqori navbar: sahifa nomi, breadcrumb, tashkilot konteksti, notification, profil.
- Asosiy kontent: toza va keng ish maydoni.
- Responsive sidebar.
- Light theme asosiy; dark theme keyingi bosqich bo‘lishi mumkin.
- Minimal, professional rang palitrasi.
- Ortiqcha gradient, katta dekorativ element va keraksiz animatsiyalardan qoch.

### UX
- Loading skeleton.
- Empty state va foydali CTA.
- Error state va qayta urinish.
- Toast notifications.
- Form validation.
- Destructive amallarda confirmation dialog.
- Jadvalda search, filter, sorting, pagination.
- Statuslar uchun rangli badge.
- Sana va pul formatlari o‘zbekcha.
- Katta jadvallarda sticky header va kerakli ustunlarni boshqarish.
- Detail sahifalarda asosiy ma’lumot, hujjatlar, izohlar va timeline tablari.
- Bir xil komponentlar va design tokens.

### Kerakli sahifalar
1. Login.
2. Dashboard.
3. Tashkilotlar.
4. Bo‘lim va xizmatlar.
5. Foydalanuvchilar va rollar.
6. TMB/xizmatlar katalogi.
7. Yillik talabnomalar ro‘yxati.
8. Yillik talabnoma yaratish/tahrirlash/detail.
9. Excel import wizard.
10. Omborlar ro‘yxati.
11. Ombor qoldiqlari.
12. Ombor kirim/chiqim tarixi.
13. Xarid so‘rovlari ro‘yxati.
14. Xarid so‘rovi yaratish/detail.
15. Kelishuv va tasdiqlash inbox’i.
16. SSC xarid topshiriqlari.
17. Xarid jarayoni detail va timeline.
18. Hisobotlar.
19. Bildirishnomalar.
20. Profil va Telegram bog‘lash.
21. Tizim sozlamalari.

## 10. Xavfsizlik va audit

- Barcha biznes endpointlar autentifikatsiyalangan bo‘lsin.
- Har bir obyekt uchun Policy tekshiruvi.
- IDOR’ga qarshi tashkilot va permission scope.
- Mass assignment himoyasi.
- CSRF/CORS sozlamalari.
- Rate limiting, ayniqsa login va import endpointlarida.
- Fayl upload MIME/type/size tekshiruvi.
- Private file storage.
- SQL injection va XSS himoyasi.
- Parollar Laravel hashing bilan.
- Login urinishlari va muhim amallar logi.
- Tasdiqlash, rad etish, status o‘zgarishi va ombor operatsiyalari audit qilinsin.
- Audit log oddiy foydalanuvchi tomonidan o‘zgartirilmasin.
- Production’da debug o‘chiq bo‘lsin.
- Secret va tokenlar source code’da bo‘lmasin.

## 11. Docker va Nginx

Docker Compose’da kamida:
- `nginx`
- `backend` (Laravel/PHP-FPM)
- `frontend` (build qilingan React statik fayllari yoki development serveri — muhitga qarab)
- `mysql`
- `queue-worker`

Zaruratga ko‘ra `scheduler` alohida servis bo‘lishi mumkin.

Nginx:
- `procurament.urtg.uz` domeni.
- `/api` so‘rovlari backend’ga.
- Frontend route’lari React SPA fallback bilan.
- Upload hajmi va timeout sozlamalari.
- Production’da HTTPS uchun Certbot/Let’s Encrypt bilan mos konfiguratsiya.
- Real TLS sertifikatini faqat serverda sozlash; lokal muhitda HTTP ishlashi mumkin.

Fayllar:
- `docker-compose.yml`
- `docker-compose.prod.yml` (agar alohida production override kerak bo‘lsa)
- `Dockerfile` backend
- `Dockerfile` frontend
- `docker/nginx/default.conf`
- `.env.example`
- `Makefile` yoki foydali scriptlar
- `README.md`

README’da Ubuntu serverda ishga tushirish, migration, seeder, build, log ko‘rish, backup/restore va update qilish buyruqlarini yoz.

## 12. Testlash

Backend:
- Unit testlar: narx/summa, limit, qoldiq va workflow qoidalari.
- Feature testlar: login, permission, annual plan, import, ombor, purchase request, approval, SSC stage, attachment.
- Tashkilotlararo ma’lumotlar izolyatsiyasi.
- Bir xil so‘rovni takroran tasdiqlashdan himoya.
- Ombor qoldig‘i race condition ssenariylari.

Frontend:
- Muhim formalar validation.
- API error va loading state.
- Role-based navigation.
- Asosiy foydalanuvchi oqimlari uchun component/integration testlar.

CI uchun kamida lint, test va build buyruqlarini README’da ko‘rsat.

## 13. Seed ma’lumotlari

Development uchun demo seederlar:
- Bitta bosh tashkilot.
- Bir nechta quyi tashkilot.
- Bir nechta bo‘lim/xizmat.
- Har bir asosiy rol uchun demo foydalanuvchi.
- TMB kategoriyalari va o‘lchov birliklari.
- 10–20 ta katalog elementi.
- Demo yillik talabnoma.
- Demo ombor va qoldiqlar.
- Turli statusdagi xarid so‘rovlari.
- Demo xarid timeline.

Demo login/parollar faqat development uchun bo‘lsin va README’da aniq belgilanib, production’da seed qilinmasin.

## 14. Asosiy end-to-end ssenariy

Quyidagi jarayon boshidan oxirigacha ishlashini ta’minla:

1. Bo‘lim mas’uli tizimga kiradi.
2. O‘z bo‘limining yillik talabnomasini Excel’dan import qiladi yoki qo‘lda kiritadi.
3. Talabnomani bo‘lim boshlig‘iga yuboradi.
4. Bo‘lim boshlig‘i tasdiqlaydi.
5. Keyinchalik, masalan, AT bo‘limi monoblok xarid qilish uchun so‘rov yaratadi.
6. Tizim SSC omboridagi katalog va qoldiqni ko‘rsatadi.
7. Omborda mavjud miqdor rezerv qilinishi yoki berilishi mumkin; yetishmagan miqdor xaridga yuboriladi.
8. Tizim so‘rovni yillik talabnoma bandi, miqdor va summa bilan solishtiradi. Limitdan oshsa ogohlantiradi yoki ruxsatga ko‘ra bloklaydi.
9. Xaridlar bo‘limi so‘rov va ilovalarni ko‘rib chiqib kelishadi, qaytaradi yoki rad etadi.
10. Kelishilgan so‘rov rahbar tasdig‘iga yuboriladi.
11. Rahbar tasdiqlaydi va SSC uchun topshiriq xati yaratiladi.
12. SSC topshiriqni qabul qiladi va mas’ul xodimni biriktiradi.
13. SSC xarid bosqichlarini, muddatlarni, hujjatlarni va izohlarni yangilaydi.
14. So‘rovchi, bo‘lim boshlig‘i va rahbariyat ruxsat doirasida timeline orqali jarayonni kuzatadi.
15. Tegishli foydalanuvchilarga tizim ichida va Telegram orqali bildirishnoma boradi.
16. Xarid yakunlanganda yakuniy status va hujjatlar saqlanadi.

## 15. Qabul mezonlari

MVP tayyor deb hisoblanishi uchun:

- Docker Compose orqali yangi muhitda ishga tushishi.
- Login/logout va RBAC ishlashi.
- Tashkilotlararo ma’lumotlar ajratilgan bo‘lishi.
- Katalog CRUD ishlashi.
- Yillik talabnoma CRUD va Excel import/export ishlashi.
- SSC ombori va Excel qoldiq importi ishlashi.
- Xarid so‘rovi yillik talabnoma bandiga bog‘lanishi.
- Ombor qoldig‘i ko‘rsatilishi va rezerv/chiqim operatsiyasi xavfsiz ishlashi.
- Kelishuv va rahbar tasdig‘i workflow’i ishlashi.
- SSC topshirig‘i va xarid bosqichlari ishlashi.
- Timeline va audit log to‘liq ishlashi.
- Hujjat yuklash va xavfsiz yuklab olish ishlashi.
- Telegram notification sozlangan token bilan ishlashi.
- Dashboard va asosiy hisobotlar real API ma’lumotlarini ko‘rsatishi.
- Muhim backend testlar o‘tishi.
- Frontend production build xatosiz yakunlanishi.
- README orqali boshqa dasturchi loyihani ishga tushira olishi.

## 16. Ishni bajarish ketma-ketligi

Quyidagi tartibda ishlagin:

### Phase 0 — Discovery va loyiha hujjatlari
- Repository’ni tekshir.
- Texnologiyalar va mavjud fayllarni aniqlagin.
- Yuqoridagi talablar bo‘yicha ERD va arxitektura hujjatini tayyorla.
- Ochiq biznes taxminlarini `ASSUMPTIONS.md` ga yoz.
- Ish rejasini `PROJECT_PLAN.md` ga yoz.

### Phase 1 — Foundation
- Docker, Nginx, Laravel, React, MySQL.
- Auth, RBAC, tashkilotlar va bo‘limlar.
- Umumiy UI layout, API client, error handling.

### Phase 2 — Master data
- Katalog, kategoriyalar, o‘lchov birliklari.
- Foydalanuvchilar va tashkilot sozlamalari.

### Phase 3 — Annual planning
- Yillik talabnoma.
- Excel import/export.
- Tasdiqlash va versiyalash.

### Phase 4 — Warehouse
- Omborlar, qoldiqlar, harakatlar.
- Excel import/export.
- Rezerv va chiqim.

### Phase 5 — Purchase requests and approvals
- Xarid so‘rovlari.
- Yillik talabnoma bilan limit tekshiruvi.
- Xaridlar bo‘limi kelishuvi.
- Rahbar tasdig‘i.
- PDF topshiriq xati.

### Phase 6 — SSC procurement tracking
- SSC inbox.
- Mas’ul biriktirish.
- Bosqichlar va muddatlar.
- Timeline, hujjatlar va izohlar.

### Phase 7 — Notifications and reports
- In-app notification.
- Telegram bot.
- Dashboard va hisobotlar.

### Phase 8 — QA and production readiness
- Testlar.
- Security review.
- Performance va indekslar.
- Backup/restore yo‘riqnomasi.
- Production Docker/Nginx sozlamalari.
- Yakuniy README.

Har bir phase tugagach:
1. O‘zgargan fayllar va bajarilgan ishlarni sanab ber.
2. Ishga tushirilgan testlar va natijalarini ko‘rsat.
3. Aniqlangan muammolarni tuzat.
4. Keyingi phase’ga o‘tishdan oldin build holatini tekshir.

## 17. Claude Code uchun yakuniy ko‘rsatma

Endi repository’ni tekshirishdan boshla. Avval Phase 0’ni bajar va hujjatlarni yarat. So‘ng Phase 1’dan boshlab MVP’ni ketma-ket ishlab chiq.

Faqat reja yoki kod namunalarini yozib to‘xtab qolma — repository ichida real fayllarni yarat, migration va testlarni yoz, Docker’da ishga tushirib tekshir. Mavjud muhitda biror buyruqni bajarish xavfli bo‘lsa, avval sababini tushuntir va xavfsiz alternativani tanla.

Har bir bosqichda quyidagi ustuvorlikka amal qil:

**To‘g‘ri biznes jarayoni → ma’lumotlar yaxlitligi → xavfsizlik → foydalanish qulayligi → dizayn.**

MVP doirasidan tashqaridagi AI va murakkab tashqi integratsiyalarni hozircha qo‘shma. Ular uchun faqat kengaytirish nuqtalarini tayyorla.
