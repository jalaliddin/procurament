# ASSUMPTIONS — ochiq biznes qoidalari bo‘yicha qabul qilingan taxminlar

Master promptda aniq belgilanmagan biznes qoidalari uchun quyidagi **xavfsiz va sodda default** qarorlar qabul qilindi.
Har bir taxmin keyinchalik buyurtmachi bilan kelishib o‘zgartirilishi mumkin; o‘zgartirish joyi ko‘rsatilgan.

## A. Tashkiliy tuzilma va ko‘rish doirasi (scope)

| # | Taxmin | Qayerda o‘zgartiriladi |
|---|--------|------------------------|
| A1 | Har bir foydalanuvchining bitta **asosiy tashkiloti** (`users.organization_id`) va ixtiyoriy **bo‘limi** (`users.department_id`) bor. | Foydalanuvchilar sahifasi |
| A2 | Qo‘shimcha tashkilotlarga ruxsat `user_organizations` orqali beriladi; `include_descendants=true` bo‘lsa, shu tashkilotning barcha quyi tashkilotlari ham ko‘rinadi. Asosiy tashkilot uchun ham shu bayroq bor (`users.include_descendants`). | Foydalanuvchi tahriri |
| A3 | `scope.all` permissioni bo‘lgan foydalanuvchi (Super Admin, Auditor) barcha tashkilotlarni ko‘radi. | Rollar sahifasi |
| A4 | `scope.organization` permissioni **bo‘lmagan** foydalanuvchi o‘z tashkilotidagi faqat **o‘z bo‘limi** talabnoma va so‘rovlarini ko‘radi (bo‘lim boshlig‘i, mas’ul xodim). Bor bo‘lsa — ruxsat etilgan tashkilotlarning barcha bo‘limlarini (Xaridlar bo‘limi, Rahbariyat). | Rollar sahifasi |
| A5 | SSC xodimlari so‘rovlarni faqat SSCga topshiriq sifatida kelganidan keyin ko‘radi (topshiriqning `ssc_organization_id` ular doirasida bo‘lsa). | — |
| A6 | Tizimda bir nechta SSC tashkiloti bo‘lishi mumkin; topshiriq so‘rov tashkilotining eng yaqin ota-tashkilotlari orasidagi SSC ga, topilmasa tizimdagi birinchi faol SSC ga yuboriladi. Tizim sozlamasi `procurement.default_ssc_organization_id` bilan aniq belgilanishi mumkin. | Tizim sozlamalari |

## B. Yillik talabnoma

| # | Taxmin |
|---|--------|
| B1 | Bitta bo‘lim bitta yil uchun bitta talabnomaga ega (`UNIQUE(department_id, year)`). Qo‘shimcha ehtiyojlar talabnomani qayta ochib (revision) kiritiladi. |
| B2 | Talabnoma statuslari: `draft` → `submitted` → `approved` / `returned`; `approved` → `revision` (qayta ochish, faqat bo‘lim boshlig‘i) → `submitted`; `approved` → `closed` (yil yopilishi). |
| B3 | Tasdiqlashni **bo‘lim boshlig‘i** (`annual_plans.approve`, shu bo‘limdagi) bajaradi. Xaridlar bo‘limining talabnomani alohida kelishishi MVP’da talab qilinmaydi — ular faqat ko‘radi va moslikni so‘rov bosqichida tekshiradi. |
| B4 | Har bir tasdiqlashda `annual_plan_versions` jadvaliga to‘liq snapshot (bandlar + summalar) yoziladi; bandlarda `approved_*` ustunlari yangilanadi. Limit tekshiruvi **oxirgi tasdiqlangan** qiymatlar bo‘yicha ishlaydi; qayta ochilgan talabnomada ham eski tasdiqlangan limit amal qiladi. |
| B5 | Kutilayotgan xarid muddati **oy** (1–12) sifatida saqlanadi (Excel importi uchun eng qulay). |
| B6 | Katalogda yo‘q band «yangi band taklifi» sifatida (`catalog_item_id = NULL`, nomi va o‘lchov birligi majburiy) kiritiladi. Xarid so‘rovida bunday band ham ishlatilishi mumkin, lekin ombor qoldig‘i tekshirilmaydi. |
| B7 | Band o‘chirish faqat `draft`, `returned`, `revision` holatlarida va unga xarid so‘rovi bog‘lanmagan bo‘lsa mumkin. |
| B8 | Excel importida **takroriy band** = shu talabnomada (yoki shu fayl ichida) bir xil katalog kodi, yoki katalog kodi bo‘lmasa — bir xil nom + o‘lchov birligi + texnik xususiyatlar (bir xil nomli, lekin xususiyati boshqa bandlar — masalan, turli o‘lchamdagi ehtiyot qismlar — alohida band hisoblanadi). Takroriylar previewda belgilanadi va foydalanuvchi «o‘tkazib yuborish» yoki «baribir qo‘shish»ni tanlaydi. |
| B9 | 200 qatordan ortiq import fayllari queue orqali qayta ishlanadi; kichiklari darhol (sinxron). Fayl hajmi chegarasi — 10 MB. |
| B10 | Talabnoma importi bo‘limlarning o‘z shakllarini qabul qiladi: «Годовые МТР заявки» va «Годовые заявки по Услугам» (ruscha, 2 qatorli sarlavha — chorak va bajarish usuli ustunlari) hamda tizimning avvalgi o‘zbekcha shabloni. Ustunlar nomi bo‘yicha topiladi, tartibi muhim emas. «Shablonni yuklab olish» shu ikki shaklni beradi. |
| B11 | Xizmatlar shaklidagi band — **1 × «xizmat»** (`SRV`), narxi = «Ориентировочная стоимость». «Исполненная стоимость» oldin bajarilgan summa sifatida yoziladi (miqdori 0). |
| B12 | Chorak miqdorlari ixtiyoriy. To‘ldirilsa, yig‘indisi umumiy miqdorga teng bo‘lishi shart (importda ham, qo‘lda kiritishda ham). Fayldagi yil talabnoma yiliga, valyuta talabnoma valyutasiga teng bo‘lishi kerak; aks holda qator xato. |
| B13 | «Исполненное Кол-во / стоимость» — tizimdan **oldin** bajarilgan qism (`executed_before_*`). U limitdan, band qoldig‘idan va hisobotlardagi «foydalanilgan» summadan ayriladi. Faqat miqdor berilsa, summa = miqdor × narx. |
| B14 | Bajarish usuli («Возможность проведения»: o‘z kuchi / mahalliy pudratchi / xorijiy kompaniya) bitta qatorda faqat bittasi belgilanadi; obyekt, shartnoma raqami va izoh matn sifatida saqlanadi. |
| B15 | Shakllardagi bandlar katalogga bog‘lanmaydi (`catalog_item_id = NULL`, B6). Shuning uchun bunday band uchun xarid so‘rovida ombor tekshiruvi ishlamaydi — kerak bo‘lsa bandni tahrirlab katalogga bog‘lash mumkin. |
| B16 | Talabnoma eksporti ham shu ikki shaklda: TMB bandlari — «Годовые МТР заявки», ish va xizmatlar — «Годовые заявки по Услугам» (alohida fayllar, bo‘limlar ham ularni alohida topshiradi). Shaklda yo‘q maydonlar (katalog kodi, asoslash yoki texnik xususiyatlar, kutilayotgan oy) faqat bandlarda to‘ldirilgan bo‘lsa o‘ngda qo‘shimcha ustun bo‘lib chiqadi. Holat, versiya va summalar «Ma’lumot» varag‘ida; bandlar bo‘yicha tasdiqlangan miqdorlar eksportga kirmaydi (ular «Versiyalar» bo‘limida). Xizmat shaklida miqdor yo‘q: «12 oy × 5 mln» kabi band «Ориентировочная стоимость = 60 mln» bo‘lib chiqadi va qayta import qilinsa «1 × xizmat» bo‘ladi (summa saqlanadi). TMB shaklida faqat bajarilgan miqdor bor, bajarilgan summa qayta importda miqdor × narx bo‘lib hisoblanadi. |

## C. Ombor

| # | Taxmin |
|---|--------|
| C1 | Omborlar SSC tashkilotiga tegishli. Qoldiq `stock_balances` jadvalida tranzaksiya ichida (`lockForUpdate`) yangilanadi, har bir o‘zgarish `stock_movements` jurnaliga yoziladi. Bazada `CHECK` cheklovi: `quantity >= 0`, `0 <= reserved_quantity <= quantity`. |
| C2 | Operatsiya turlari: `initial` (boshlang‘ich import), `receipt` (kirim), `issue` (chiqim), `adjustment` (tuzatish ±), `reserve` (rezerv), `release` (rezervni bekor qilish), `issue_reserved` (rezervdan berish). |
| C3 | Xarid so‘rovi yaratuvchisi (`stock.reserve`) so‘rov `draft`/`returned` holatida ekan ombordan rezerv qila oladi (aniq mos yoki tasdiqlangan o‘xshash TMBdan). Rezervdan amalda berishni (`issue_reserved`) **ombor mudiri** (`stock.manage`) bajaradi va berish hujjati raqami (`OB-YYYY-NNNNN`) yoziladi. |
| C4 | So‘rov rad etilsa yoki bekor qilinsa, berilmagan rezervlar avtomatik bo‘shatiladi (`release`). |
| C5 | Ombor mosligi faqat **katalog ID** bo‘yicha aniqlanadi; foydalanuvchi texnik xususiyatlarni ko‘rib «mos keladi» deb tasdiqlamaguncha rezerv qilib bo‘lmaydi. Nom bo‘yicha avtomatik moslik yo‘q. Aniq moslikdan tashqari tekshiruv oynasida ombordagi **o‘xshash TMBlar** taklif qilinadi (qarang: C13). |
| C6 | Yillik talabnoma limiti so‘rovning **umumiy ehtiyoj miqdori** bo‘yicha hisoblanadi (ombordan rezerv qilingan qism ham ehtiyojning bir qismi). Xarid summasi esa faqat xarid qilinadigan miqdor (`quantity − reserved`) bo‘yicha. |
| C7 | Ombor hisobi 1C’da yuritiladi; «Отчет по складу» har oy tizimga yuklanadi va qoldiq hisobotdagi miqdorga **tenglashtiriladi**: qoldiq yozuvi bo‘lmasa `initial`, bo‘lsa farq `adjustment` sifatida jurnalga yoziladi. Bir faylni qayta yuklash hech narsani o‘zgartirmaydi. |
| C8 | 1C kodi katalog kodi sifatida ishlatiladi va 11 xonagacha nol bilan to‘ldiriladi (`70633` → `00000070633`). Katalogda yo‘q tovar avtomatik yaratiladi (tur — TMB, kategoriya — 1C guruhi: kod `1C-<schyot>`, nom — guruh nomi). |
| C9 | Bir yuklash = bitta ombor (ombor mudirlari omborlar bo‘yicha ruxsatga ega). Faylda bir nechta bo‘lim bo‘lsa, bo‘lim nomi ombor nomi yoki kodiga to‘g‘ri kelmasa, foydalanuvchi bo‘limni tanlaydi. |
| C10 | Shu bo‘limda yo‘q tovarning qoldig‘i 0 ga tushiriladi. Rezervi bor tovar o‘zgartirilmaydi va natijada alohida ko‘rsatiladi; yangi qoldiq rezervdan kam chiqsa, o‘sha qator xato bo‘ladi. |
| C11 | Bo‘lim ichida takrorlangan kod miqdorlari qo‘shiladi; 3 kasrdan ortiq miqdor 3 kasrgacha yaxlitlanadi (ikkalasida ham qatorga izoh yoziladi). Katalogdagi birlikka mos kelmaydigan yoki tanilmagan birlik — qator xatosi. |
| C12 | Standart o‘lchov birliklari (dona, komplekt, metr, kg, tonna, litr, m², m³, juft, xizmat va h.k.) migratsiya bilan qo‘shiladi; ruscha va o‘zbekcha yozuvlar (`шт`, `компл`, `пог.м`, `тн.`, `пара`…) ularga bog‘lanadi. Shu kod yoki nomdagi birlik bor bo‘lsa, qayta yaratilmaydi. Tanilmagan birlik «TMB va xizmatlar katalogi → O‘lchov birliklari»da qo‘shilgach taniladi. |
| C13 | O‘xshash TMB qidiruvi (`GET .../items/{item}/similar-stock`) AI emas: matn kichik harfga o‘tkaziladi, tinish belgilari tashlanadi, ko‘rinishi bir xil kirill harflari lotinga keltiriladi (Н/H, Р/P, А/A va h.k.), so‘zlar va raqamlar bo‘yicha ball (0–100) hisoblanadi; raqamlar aynan mos kelishi kerak. Chegara — 50%, eng ko‘pi 10 ta natija; faqat faol omborlardagi bo‘sh (rezervsiz) qoldiq ko‘rsatiladi. Qidiruv so‘zini foydalanuvchi o‘zgartira oladi, katalogga bog‘lanmagan bandlar uchun ham ishlaydi. O‘xshash TMBni rezerv qilish uchun «texnik xususiyatlari mos» belgisi majburiy; o‘lchov birligi boshqa bo‘lsa rad etiladi (`unit_mismatch`). Rezerv so‘rov miqdori yoki summasini o‘zgartirmaydi. |

## D. Xarid so‘rovi va tasdiqlash

| # | Taxmin |
|---|--------|
| D1 | Xarid so‘rovi faqat **tasdiqlangan** (`approved` yoki `revision` — oxirgi tasdiqlangan versiyasi bor) yillik talabnoma bandlariga bog‘lanadi. |
| D2 | Statuslar: `draft`, `submitted_to_head`, `procurement_review`, `procurement_agreed`, `returned`, `rejected`, `sent_to_ssc`, `accepted_by_ssc`, `in_procurement`, `completed`, `cancelled`. `management_review` va `management_approved` kodlari faqat tarix uchun qoldirilgan (rahbar bosqichi olib tashlangan; migratsiya `management_review` dagi so‘rovlarni `procurement_agreed` ga qaytaradi). `procurement_agreed` nomi «Xaridlar kelishgan — EDO xati kutilmoqda». Kim qaytargan/rad etgani `approvals` va timeline’da saqlanadi. |
| D3 | Rahbariyat tasdig‘i bosqichi yo‘q. Xaridlar bo‘limi kelishgach (`procurement_agreed`) so‘rov bo‘limi boshlig‘i (`purchase_requests.send_to_ssc`, faqat o‘z bo‘limi) EDO (ijro) xati fayllarini ilova qilib so‘rovni SSCga o‘zi yuboradi. Eski `management` bosqichidagi `approvals` yozuvlari tarixda o‘zgarmay qoladi. |
| D4 | «EDO xati bilan SSCga yuborish» (`send_to_ssc`, `POST /purchase-requests/{id}/send-to-ssc`, multipart) bitta tranzaksiyada: SSC topshirig‘i (`TX-YYYY-NNNNN`) yaratiladi, EDO fayllari `edo_letter` turidagi tizim hujjati sifatida ilova qilinadi va so‘rov `sent_to_ssc` ga o‘tadi. Majburiy: 1–10 ta fayl (har biri ruxsat etilgan turda va `procurement.attachments.max_kb` dan katta emas, jami ≤ 25 MB — nginx/PHP 26 MB chegarasidan kichik), xat raqami (≤ 100 belgi) va sanasi (bugundan keyin emas, Toshkent); izoh ixtiyoriy. Topshiriqning `letter_number`/`letter_date` — EDO xatiniki. Tizim PDF xati endi yaratilmaydi. SSC tashkiloti sozlamadagi `procurement.default_ssc_organization_id`, bo‘lmasa birinchi faol SSC tashkiloti; hech biri bo‘lmasa yuborish bekor qilinadi (`ssc_not_configured`). Muddat = bugun + `procurement.assignment_due_days`, agar so‘rovdagi `needed_by` erta bo‘lsa — o‘sha sana. |
| D5 | Limitdan oshgan so‘rovni yuborish uchun `purchase_requests.exceed_limit` permissioni va majburiy asoslash kerak. Standart rollarda bu permission faqat Super Adminda; admin boshqa rolga berishi mumkin. |
| D6 | Bo‘lim boshlig‘i o‘zi yaratgan so‘rovni ham tasdiqlashi va EDO xati bilan SSCga yuborishi mumkin (MVP soddaligi uchun). |
| D7 | Qaytarilgan (`returned`) so‘rov tahrirlanib qayta yuboriladi va yana bo‘lim boshlig‘idan boshlanadi. `rejected` — yakuniy holat. |
| D8 | Bekor qilish: yaratuvchi `draft`/`returned` holatida; `purchase_requests.cancel_any` egasi istalgan yakunlanmagan holatda (sabab majburiy). |
| D9 | Statuslarning nomi va rangi, o‘tishlarning faolligi va izoh majburiyligi admin tomonidan sozlanadi (`request_statuses`, `workflow_transitions`). Yangi status kodi qo‘shish yoki ketma-ketlikni buzadigan o‘tish yaratish UI orqali mumkin emas — bu kod o‘zgarishini talab qiladi. |
| D10 | Limit hisobi: bandning ishlatilgani = shu band bo‘yicha `draft`, `returned`, `rejected`, `cancelled` dan boshqa barcha so‘rovlardagi miqdor va summa. Yuborishda (`submit`) tegishli talabnoma bandlari `FOR UPDATE` bilan qulflanadi, shuning uchun parallel yuborilgan so‘rovlar limitni birgalikda oshira olmaydi. Buning uchun MySQL sessiyasi `READ COMMITTED` darajasida ishlaydi (`DB_ISOLATION_LEVEL`); barcha invariantlar aniq qulflarga tayanadi. |
| D11 | Rezerv foydalanuvchi ombordagi tovar mosligini aniq tasdiqlagandan keyin qilinadi. Katalogga bog‘langan bandda aniq mos TMB, istalgan bandda (katalogda yo‘q bandda ham) o‘xshash TMB band qilinishi mumkin — o‘lchov birligi bir xil bo‘lishi va tasdiq shart; rezerv miqdori xarid qilinadigan miqdordan ayiriladi. Rad etish, bekor qilish va qoralamani o‘chirish faol rezervlarni avtomatik bo‘shatadi. Rezervdagi bandning talabnoma pozitsiyasini almashtirish yoki miqdorini rezervdan kam qilish mumkin emas. |

## E. SSC xarid jarayoni

| # | Taxmin |
|---|--------|
| E1 | SSC topshiriqni qabul qilganda (`procurement.accept`) mas’ul mutaxassis biriktiriladi va faol bosqich shablonlaridan bosqichlar nusxalanadi. Rejalashtirilgan sanalar shablondagi `default_duration_days` bo‘yicha ketma-ket hisoblanadi; mutaxassis ularni o‘zgartira oladi. |
| E2 | Birinchi bosqich boshlanganda so‘rov `in_procurement` ga o‘tadi. Barcha bosqichlar `completed`/`skipped` bo‘lgach «Xaridni yakunlash» amali ochiladi → `completed`. |
| E3 | Bosqich kechikkan: `actual_end_date IS NULL` va `planned_end_date < bugun (Asia/Tashkent)`. Yakunlangan bo‘lsa: `actual_end_date > planned_end_date`. Kechikish kunlarda ko‘rsatiladi. |
| E4 | Bosqich shablonlarining o‘zgarishi faqat yangi topshiriqlarga ta’sir qiladi; mavjud topshiriqlardagi bosqichlar nusxa bo‘lib qoladi. |
| E5 | Mas’ul faqat shu SSC tashkiloti (yoki quyi bo‘linmasi) xodimi bo‘lishi mumkin: faol, `procurement.manage` huquqiga ega. Barcha huquqli tizim administratori SSC xodimi hisoblanmaydi. Mas’ul almashtirilganda yakunlanmagan bosqichlar ham yangi mas’ulga o‘tadi, yakunlanganlari tarixda qoladi. |
| E6 | Bosqichni o‘tkazib yuborish (`skipped`) sababi izohda majburiy. Boshlangan va haqiqiy tugash sanasi kelajakda bo‘lmaydi, tugash boshlanishdan oldin bo‘lmaydi; sana ko‘rsatilmasa bugungi sana qo‘yiladi. Bosqichlar ketma-ketligi majburiy emas (amalda parallel ketishi mumkin). |
| E7 | Topshiriq muddati kechikishi: yakunlanmagan bo‘lsa bugun − muddat, yakunlangan bo‘lsa yakunlangan sana − muddat (kunlarda). «Muddati o‘tgan» ro‘yxati: faol topshiriq muddati o‘tgan yoki yakunlanmagan bosqichi muddati o‘tgan. |
| E8 | Topshiriq xati korxona nomidan, shuning uchun uni qayta yaratish (rekvizitlar o‘zgarganda) xaridlar bo‘limi yoki administrator huquqi; SSC xatni o‘zgartira olmaydi. Xat qo‘lda yuklanmaydi va almashtirilmaydi. Bu faqat eski topshiriqlardagi tizim PDF xatiga tegishli: yangi oqimda PDF yaratilmaydi, asos hujjat — EDO xati (D4). `edo_letter` fayllari ham tizim hujjati: qo‘lda yuklanmaydi, almashtirilmaydi va o‘chirilmaydi. |
| E9 | SSC topshiriqni EDO xati bo‘yicha tekshiradi. **Qabul qilish** — «EDO xati so‘rovga mos» belgisi (`letter_verified: true`) majburiy, mas’ul biriktiriladi. **Qaytarish** (`procurement.accept`, izoh majburiy) — faqat topshiriq `new` holatida: topshiriq `cancelled` bo‘ladi, so‘rov `procurement_agreed` ga qaytadi (`return_from_ssc`), so‘rov muallifi va bo‘lim boshlig‘iga xabar boradi. Bo‘lim to‘g‘ri xatni qayta ilova qilib yuboradi: o‘sha topshiriq (o‘sha TX raqami) qayta ochiladi, SSC faqat oxirgi yuborishdagi fayllarni ko‘radi, oldingi fayllar tarixda qoladi. |

## F. Hujjatlar, bildirishnomalar, sozlamalar

| # | Taxmin |
|---|--------|
| F1 | Ruxsat etilgan fayl turlari: pdf, doc, docx, xls, xlsx, jpg, jpeg, png, zip. Maksimal hajm — 20 MB (`ATTACHMENT_MAX_KB`). Fayllar `storage/app/private` da tasodifiy nom bilan saqlanadi. |
| F2 | Hujjatni «almashtirish» yangi versiya yaratadi; eski versiya o‘chirilmaydi (`is_current=false`), tarixda ko‘rinadi. |
| F3 | Telegram bot faqat bildirishnoma yuboradi. Bog‘lash: profil sahifasida bir martalik kod (15 daqiqa amal qiladi) → `t.me/<bot>?start=<kod>`. Webhook (`TELEGRAM_WEBHOOK_SECRET` bilan) yoki `php artisan telegram:poll` orqali qabul qilinadi. |
| F4 | Telegram umumiy yoqish/o‘chirish — tizim sozlamasi `telegram.enabled`; token bo‘lmasa avtomatik o‘chiq hisoblanadi. |
| F5 | «Muddat yaqinlashdi» — rejalashtirilgan tugash sanasiga 2 kun (`procurement.deadline_warning_days`) qolganda, har kuni 09:00 (Toshkent) da scheduler orqali. |
| F6 | Valyuta MVP’da faqat `UZS`; barcha pul jadvallarida `currency CHAR(3)` ustuni bor. |
| F7 | Bazada sana-vaqt UTC’da saqlanadi; API ISO-8601 (UTC, `Z`) qaytaradi; UI `Asia/Tashkent` da ko‘rsatadi. Faqat sana (`DATE`) maydonlari zonasiz. |
| F8 | Login — email + parol. 5 noto‘g‘ri urinishdan keyin 1 daqiqa bloklanadi. |
| F9 | Bildirishnoma qabul qiluvchilari: yuborildi → bo‘lim boshlig‘i (`approve_department`, shu bo‘lim); xaridlar ko‘rigi → `review_procurement` (tashkilot doirasi); xaridlar kelishdi → `send_to_ssc` huquqi bor bo‘lim boshlig‘i (`request.awaiting_edo_letter`); qaytarildi/rad etildi/SSC qabul qildi → so‘rov muallifi; SSCga yuborildi → so‘rov muallifi (`request.sent_to_ssc`) va shu SSC’dagi `procurement.accept` xodimlari (`assignment.new`); SSC qaytardi → so‘rov muallifi + `send_to_ssc` huquqi bor bo‘lim boshlig‘i (`request.returned_by_ssc`); yakunlandi → muallif + bo‘lim boshlig‘i + xaridlar bo‘limi; bekor qilindi → muallif + mas’ul. Amalni bajargan shaxs o‘ziga xabar olmaydi; har bir qabul qiluvchi uchun hujjatni ko‘rish huquqi qayta tekshiriladi (`Gate::allows('view')`). |
| F10 | Muddat tekshiruvi har kuni 09:00 (Toshkent). Har bir topshiriq/bosqich muddati uchun «yaqinlashmoqda» va «o‘tib ketdi» xabari bir martadan yuboriladi (kalit: obyekt + hodisa + muddat sanasi); muddat o‘zgartirilsa — qayta yuboriladi. Qabul qiluvchi — mas’ul, mas’ul bo‘lmasa SSC’ning `procurement.accept` xodimlari. |
| F11 | Foydalanuvchi har bir hodisa uchun kanalni (tizimda / Telegram) o‘zi tanlaydi; standart — ikkalasi yoqilgan. Telegram xabari faqat umumiy sozlama yoqilgan, token mavjud va hisob bog‘langan bo‘lsa yuboriladi. |

## G. Dashboard va hisobotlar

| # | Taxmin |
|---|--------|
| G1 | Dashboard va hisobotlar ma’lumotni faqat foydalanuvchi ko‘rish doirasidan oladi (ro‘yxatlardagi `visibleTo` bilan bir xil). Har bir bo‘lim (talabnoma, so‘rov, SSC, ombor) faqat tegishli `*.view` ruxsati bo‘lsa hisoblanadi. Filtrlar doiraga qo‘shimcha qo‘llanadi — begona tashkilot filtri bo‘sh natija beradi. |
| G2 | «Yil» filtri: talabnomalar — talabnoma yili; so‘rovlar va SSC topshiriqlari — so‘rov sanasi (`request_date`) yili; ombor harakatlari — harakat sanasi (Toshkent). Standart — joriy yil. |
| G3 | Qoralama so‘rovlar statistikaga kirmaydi. Summalarda (status filtri tanlanmagan bo‘lsa) rad etilgan va bekor qilingan so‘rovlar hisobga olinmaydi; talabnoma «foydalanilgan» summasi limit qoidasi bilan bir xil (`draft`, `returned`, `rejected`, `cancelled` dan tashqari). |
| G4 | Kategoriya filtri qator darajasida: summa faqat tanlangan kategoriya (va subkategoriyalari) qatorlari bo‘yicha. So‘rov qatori kategoriyasi — katalog TMB kategoriyasi, bo‘lmasa talabnoma qatori kategoriyasi. Reyestr kabi hujjat darajasidagi hisobotlarda — shu kategoriyadagi qatori bor so‘rovlar (summa — butun so‘rov). |
| G5 | «Status» filtri so‘rov statusiga tegishli; SSC topshiriqlari uchun — topshiriqqa tegishli so‘rov statusi. SSC hisobotida alohida «topshiriq holati» filtri bor. |
| G6 | Ombor hisoboti davr boshidagi qoldiqni davr boshigacha bo‘lgan oxirgi jurnal yozuvining `balance_after` qiymatidan oladi; qiymat — davr oxiridagi qoldiq × oxirgi kirim narxi. |
| G7 | Hisobot jadvali serverda sahifalanadi, jami esa barcha qatorlar bo‘yicha hisoblanadi (MVP hajmi — o‘n minglab qatorgacha). PDF’da 2000 qatordan ko‘pi kesiladi (to‘liq ma’lumot — Excel’da). Har bir eksport audit jurnaliga yoziladi. |
| G8 | Audit jurnali faqat o‘qiladi. `audit.view` + `scope.all` — barcha yozuvlar; `scope.all` bo‘lmasa — faqat o‘z doirasidagi tashkilot xodimlari bajargan amallar. |

## H. Demo ma’lumot va production

| # | Taxmin |
|---|--------|
| H1 | Demo ma’lumot (§13) faqat `APP_ENV=local|development|testing` da seed qilinadi. Production’da `db:seed` faqat tizim ma’lumotnomalarini (rollar, ruxsatlar, statuslar, workflow o‘tishlari, bosqich shablonlari) yozadi. Demo parol — `Demo12345`, hisoblar `@procurament.test` domenida. |
| H2 | Demo ma’lumot real servislar orqali yaratiladi (workflow, limit, ombor tranzaksiyalari, audit — haqiqiy jarayon bilan bir xil). Sanalar joriy yil boshidan bugungacha tarqatiladi (yil boshida — mutanosib siqiladi), kelajak sanasi yozilmaydi; qayta ishga tushirish hech narsa qo‘shmaydi. |
| H3 | Birinchi Super Admin — `php artisan app:create-admin`. Parol buyruq qatorida berilmaydi (shell tarixi/process ro‘yxatiga tushmasligi uchun): interaktiv so‘raladi yoki `--generate-password` bilan bir marta ko‘rsatiladi. Talab: kamida 12 belgi, katta va kichik harf, raqam. Bosh tashkilot bo‘lmasa — `--organization` nomi bilan `HQ` kodli bosh tashkilot yaratiladi. |
| H4 | Telegram bildirishnomalari standart holatda o‘chiq (`telegram.enabled=false`); administrator sozlamalarda yoqadi (token `.env` da bo‘lishi kerak). |
| H5 | Production’da bitta domen (`procurement.urtg.uz`) va Let’s Encrypt sertifikati; boshqa domen — `.env` da `CERT_DOMAIN`/`SERVER_NAME`/`APP_URL`/`SANCTUM_STATEFUL_DOMAINS`. Reverse proxy sifatida shu compose’dagi nginx va (`NGINX_MODE=proxy` da) shu serverdagi nginx ishonchli; ular `X-Real-IP` ni o‘zi yozadi. Oldida yana CDN (masalan, Cloudflare) bo‘lsa, haqiqiy IP uchun serverdagi nginx’da `real_ip` sozlanishi kerak. |
| H6 | Zaxira bir xil serverdagi `backups/` papkaga olinadi (14 kun); serverdan tashqariga ko‘chirish (rsync/rclone) — administrator vazifasi (README’da ko‘rsatilgan). Tiklash bazani to‘liq almashtiradi va bazaning nomini yozib tasdiqlashni talab qiladi. |
| H7 | Production MySQL ilova foydalanuvchisi o‘z bazasiga to‘liq huquqqa ega (migratsiyalar uchun). `MYSQL_USER` faqat volume birinchi yaratilganda qo‘shiladi; eski volume uchun foydalanuvchi qo‘lda yaratiladi (README). |
