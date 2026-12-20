# To‘q ko‘k sidebar va zamonaviy dashboard — qisqa dizayn

Sana: 2026-12-20. Holat: foydalanuvchi tasdiqlagan.

## Maqsad
Tizim ishga tushishidan oldin rahbariyatga ko‘rsatishga arziydigan, professional ko‘rinishga ega bo‘lsin (foydalanuvchi so‘rovi: chap sidebar to‘q ko‘k, dashboard zamonaviyroq).

## Doira
- **Kiradi:** ilova qobig‘i (sidebar, header), umumiy ko‘rinish (kartalar, fon) va bosh sahifadagi dashboard.
- **Kirmaydi:** backend va API o‘zgarishlari, yangi ko‘rsatkichlar (masalan, trend yoki % o‘zgarish), dark mode, login va landing sahifalari.
- **Bo‘lmasligi kerak:** ruxsatlar bo‘yicha ko‘rinadigan bandlar va bo‘limlar o‘zgarishi; mobil ko‘rinishning buzilishi; tegishli bo‘lmagan sahifalarning buzilishi; mavjud testlarning yiqilishi.

## Ko‘rib chiqilgan yo‘llar
1. **Mantine theme va mavjud komponentlar ustida qayta bezash (tanlandi).** Ilova Mantine 9 ga qurilgan, ranglar `theme.ts` da. Kam kod bilan barcha sahifalar bir xil yangilanadi.
2. Yangi UI kutubxonasi yoki Tailwind qo‘shish. Bog‘liqlik va ish hajmi katta, mavjud sahifalar bilan nomuvofiqlik paydo bo‘ladi.
3. Faqat sidebar rangini almashtirish. Dashboard haqidagi so‘rovni bajarmaydi.

## Dizayn
- **Sidebar:** to‘q ko‘k (`#13294b`, landing sahifadagi `--ink` rangi bilan bir xil), tepadan pastgacha to‘liq bo‘yda (AppShell `layout="alt"`). Logo va tizim nomi sidebar tepasiga ko‘chadi. Matn va ikonkalar och rangda, tanlangan band yorqin ko‘k (brand) fonda, hover yengil. Badge’lar va ichki menyular (Ombor, Boshqaruv) saqlanadi.
- **Header:** oq rangda, faqat kontent ustida turadi. Unda tashkilot nomi, qo‘ng‘iroqcha va profil menyusi; mobil ko‘rinishda burger tugmasi.
- **Umumiy ko‘rinish:** sahifa foni `#f4f7fb`. Paper va Card standart holatda chegarasiz, yengil soyali, burchaklari kattaroq.
- **Dashboard:**
  - KPI kartalar guruhlarga bo‘linadi: «Yillik talabnomalar», «Xarid so‘rovlari», «SSC xaridlari», «Ombor». Har guruhning sarlavhasi va ikonka rangi bor. Rolga ko‘ra ko‘rinadigan guruhlar hozirgidek `sections` dan olinadi.
  - Asosiy summa (`plans` bo‘lsa — talab qilingan summa, aks holda so‘rovlar summasi) to‘q ko‘k «hero» kartada ko‘rsatiladi.
  - Muddati o‘tganlar 0 dan ko‘p bo‘lsa, qizil urg‘u bilan ajralib turadi.
  - Filtrlar ixchamroq bo‘ladi. Diagrammalar yangi kartalarda chiziladi, mavjud tekshirilgan palitra saqlanadi. Statuslar diagrammasi bitta rangda qoladi: backend bergan 10 dan ortiq status rangi (indigo/violet/grape, cyan/teal) diagrammada bir-biridan ajralmaydi, nomlar esa o‘qda yozilgan.
- **Mobil:** sidebar burger tugmasi orqali ochiladi.

## Quruvchiga qoldirilgan
Aniq soya va radius qiymatlari, ikonka ranglari, diagramma detallari. Natija admin, bo‘lim xodimi va SSC rollarida skrinshot bilan tekshiriladi.
