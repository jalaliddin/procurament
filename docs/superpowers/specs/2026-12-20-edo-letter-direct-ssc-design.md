# EDO xati bilan SSCga to‘g‘ridan-to‘g‘ri yuborish va ombordagi o‘xshash TMBlar — qisqa dizayn

Sana: 2026-12-20 · Holat: kelishilgan (buyurtmachi tasdiqladi)

## Maqsad va sabab
Tashkilotda xarid so‘rovini rahbar tasdiqlamaydi. Xaridlar bo‘limi kelishgandan keyin so‘rov egasi (bo‘lim / xizmat yoki tashkilot) SSCga rasmiy xatni EDO (ijro) orqali yuboradi. Tizim shu haqiqiy jarayonni aks ettirishi kerak: rahbar bosqichi yo‘q, SSCga asos — EDO xati. SSC so‘rovni shu xat bilan solishtirib qabul qiladi. Ombor tekshiruvida esa ombordagi tartibsiz nomlangan TMBlar orasidan o‘xshashlari taklif qilinsin, aks holda omborda bor narsa qayta xarid qilinadi.

## Maqsadlar
1. **Rahbar bosqichi olib tashlanadi.** `procurement_agreed` dan keyin «Rahbariyatga yuborish», rahbar tasdig‘i va avtomatik «Rahbar topshiriq xati» PDF’i yo‘q.
2. **«SSCga yuborish» amali** (`procurement_agreed` → `sent_to_ssc`):
   - EDO xati fayllari — **bir yoki bir nechta fayl** (xatning o‘zi va uning ilovalari), kamida bittasi majburiy;
   - EDO xat raqami va sanasi — majburiy; izoh — ixtiyoriy;
   - bajaruvchi — so‘rov bo‘limining boshlig‘i: yangi alohida ruxsat (standart holatda bo‘lim boshlig‘i rolida), doira — o‘z bo‘limi; admin ruxsatni boshqa rolga ham bera oladi;
   - shu amalda SSC topshirig‘i (`TX-YYYY-NNNNN`) yaratiladi; topshiriq xat raqami/sanasi — EDO xatiniki.
   - Xaridlar bo‘limi kelishganda bo‘lim boshlig‘iga «EDO xatini ilova qilib SSCga yuboring» xabari boradi.
3. **SSC tomoni.** Topshiriq sahifasida EDO xati fayllari (ochish/yuklab olish), raqami va sanasi so‘rov bandlari yonida ko‘rinadi.
   - «Qabul qilish» — «EDO xati so‘rovga mos» belgisi majburiy + mas’ul biriktiriladi (hozirgi qabul qilish kabi).
   - «Qaytarish» — yangi amal, izoh majburiy: so‘rov `procurement_agreed` ga qaytadi, topshiriq bekor qilinadi, bo‘lim boshlig‘iga xabar boradi; bo‘lim to‘g‘ri xatni qayta ilova qilib yana yuboradi. Oldingi yuborishdagi fayllar tarixda qoladi, SSC oxirgi yuborishdagi to‘plamni ko‘radi.
4. **Ombordagi o‘xshash TMBlar.** Omborni hozirgidek **so‘rovchi**, so‘rovni yuborishdan oldin tekshiradi va rezerv qiladi. Tekshiruv oynasida ikki qism:
   - «Aniq moslik» — katalogdagi aynan shu TMB (hozirgidek);
   - «O‘xshash TMBlar» — band nomi bilan avtomatik qidiriladi, qidiruv so‘zini o‘zgartirish mumkin; har bir natijada nomi, kodi, ombor, mavjud miqdor va o‘xshashlik darajasi. Katalogga bog‘lanmagan bandlar uchun ham ishlaydi.
   - O‘xshash TMBni rezerv qilishdan oldin «texnik xususiyatlari mos» belgisi majburiy (hozirgidek).
   - Qidiruv AI emas: so‘zlar va raqamlar bo‘yicha; katta-kichik harf, tinish belgilari farqi yo‘q; ko‘rinishi bir xil kirill/lotin harflari (Н/H, Р/P, А/A, С/C, Е/E, О/O, Т/T, К/K, М/M, Х/X, В/B) bir xil hisoblanadi. Real ma’lumot rus tilida va tartibsiz: «Автомат включатель ВА…», «Автоматический выключатель NXB-63…», «Тонер НР 1010» (kirillcha «НР»).
5. **Mavjud ma’lumot.** `management_review` holatidagi so‘rovlar `procurement_agreed` ga qaytariladi (timeline’da tizim yozuvi bilan). Eski rahbar tasdiqlari, topshiriq xatlari va `management` bosqichidagi approvals tarixda o‘zgarmay qoladi.
6. **Ko‘rinadigan joylar.** Dashboard’dagi «Rahbar tasdig‘ini kutayotganlar» o‘rniga «EDO xatini kutayotganlar»; tasdiqlash inbox’i, bildirishnomalar, ochiq tavsif sahifasi va hujjatlar (ASSUMPTIONS D2–D4, C5, F9; README) yangi oqimga moslanadi.

## Maqsad emas
- Real ombor faylini (1C «Склад №1» — guruhlangan qatorlar, katalogsiz) import qilish — alohida vazifa.
- EDO/ijro tizimi bilan avtomatik integratsiya — xat qo‘lda ilova qilinadi.
- SSC tomonidan ombordan ajratish (B varianti) — rad etilgan.
- AI/semantik moslik.

## Anti-maqsadlar (texnik ishlasa ham muvaffaqiyatsizlik)
- O‘xshash TMB inson tasdig‘isiz rezerv qilinsa yoki so‘rov miqdori/summasi avtomatik o‘zgarsa.
- EDO xatisiz so‘rov SSCga o‘tib ketsa.
- Eski so‘rovlar tarixi (rahbar tasdiqlari, xatlar) o‘chsa yoki buzilsa.
- Workflow `WorkflowService::transition()` dan tashqarida o‘zgarsa.

## Cheklovlar
- Barcha status o‘tishlari `WorkflowService::transition()` orqali, qulf + audit + bildirishnoma bilan (ARCHITECTURE §2.2).
- Mavjud o‘rnatishlarda seeder `firstOrCreate` ishlatadi — o‘tishlar, statuslar va ruxsatlar o‘zgarishi **migratsiya** orqali ham qo‘llanishi kerak.
- Fayl qoidalari mavjud attachments tizimidan (tur, hajm, private disk, policy).
- Kodda faqat permission tekshiriladi, rol nomi emas.

## Ko‘rib chiqilgan yondashuvlar
**Omborni kim tekshiradi** (buyurtmachi tanladi — A):
- A) So‘rovchi, yuborishdan oldin (hozirgidek) + o‘xshash TMBlar taklifi. Kichik o‘zgarish, limit va summa so‘rov egasi nazoratida. ✅
- B) SSC qabul qilishda ombordan ajratadi. SSC omborini yaxshi biladi, lekin summa bo‘lim bilmagan holda o‘zgaradi. ✗

**SSCga asos hujjat** (dizaynda kelishilgan):
- EDO xati (fayllar + raqam + sana), tizim PDF’i to‘xtatiladi. ✅
- Tizim PDF’i ham, EDO xati ham — ikki xat bir-biriga zid bo‘lishi mumkin, rahbar imzosi endi yo‘q. ✗

**O‘xshashlik qidiruvi** (quruvchi qarori, buyurtmachi «qanday»ni topshirgan):
- Normallashtirilgan matn bo‘yicha PHP’da ball hisoblash (so‘z/raqam mosligi + trigram o‘xshashlik), nomzodlarni bazadan oldindan saralab. Ombor hajmi — minglab qator, yetarli. ✅ (tavsiya)
- MySQL FULLTEXT (ngram) — kirill/lotin gomogliflarini bilmaydi, ball shkalasi tushunarsiz. ✗
- AI semantik moslik — MVP doirasidan tashqari, `StockMatcher` kengaytma nuqtasi kelajak uchun qoladi. ✗

## Quruvchiga qoldirilgan qarorlar
- EDO fayllari uchun hujjat turi (masalan `edo_letter`) va yuklash tartibi: fayllar avval so‘rovga ilova qilinib, keyin amal bajariladimi yoki bitta multipart so‘rovdami.
- EDO xat raqami/sanasini qayerda saqlash (`procurement_assignments.letter_number/letter_date` dan qayta foydalanish ma’qul).
- O‘xshashlik algoritmi tafsilotlari, chegara balli va natijalar soni (taxminan 10 ta).
- Rezerv aniq mos kelmagan katalog TMBsi uchun qilinganda bandga qanday bog‘lanishi (rezerv `catalog_item_id` sini saqlaydi; band katalogi o‘zgarmaydi).
- Rahbar bilan bog‘liq kod (ruxsat `approve_management`, `management_*` statuslar) — o‘chirish yoki nofaol qoldirish; tarix ko‘rinishi buzilmasligi shart.
