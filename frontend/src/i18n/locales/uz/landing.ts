// Ochiq sahifa (landing): tizim haqida, ishlash tartibi, rollar, savollar.
// Sahifa internetda hammaga ochiq — real tashkilot, xodim yoki summa yozilmaydi.
export default {
  landing: {
    nav: { features: 'Imkoniyatlar', process: 'Ishlash tartibi', roles: 'Rollar', faq: 'Savollar' },
    signIn: 'Tizimga kirish',
    openApp: 'Tizimga o‘tish',
    hero: {
      title: 'Xaridlar talabnomadan yetkazib berishgacha bitta tizimda',
      lead: 'Bo‘limlar yillik ehtiyojni rejalashtiradi, xarid so‘rovlari belgilangan tartibda tasdiqlanadi, SSC esa xaridni bosqichma-bosqich yuritadi. Har bir so‘rov qayerda turgani va muddati doim ko‘rinib turadi.',
      process: 'Ishlash tartibini ko‘rish',
      note: 'Hisobni tizim administratori beradi.',
    },
    sample: {
      label: 'Xarid so‘rovi yo‘lining namunasi',
      title: 'Xarid so‘rovi',
      tag: 'Namuna',
      item: 'Monoblok kompyuter, 5 dona',
      head: 'Bo‘lim boshlig‘i',
      procurement: 'Xaridlar bo‘limi',
      edo: 'EDO xati bilan SSCga yuborish',
      approved: 'Tasdiqladi',
      agreed: 'Kelishdi',
      sent: 'Yubordi',
      ssc: 'SSC xarid jarayoni',
      sscProgress: '5 / 12 bosqich',
      done: 'Yakun',
      due: 'Muddatgacha 18 kun',
    },
    features: {
      title: 'Tizimda nima qilinadi',
      lead: 'Rejalashtirish, tasdiqlash, xarid va ombor bir joyda, hamma uchun bir xil qoidalar bilan.',
      plan: {
        title: 'Yillik talabnoma',
        text: 'Bo‘limlar yil uchun kerakli tovar va xizmatlarni kiritadi yoki Excel’dan yuklaydi. Tasdiqlangan talabnoma so‘rovlar uchun limit bo‘ladi.',
      },
      stock: {
        title: 'Ombor',
        text: 'Qoldiqlar, kirim-chiqim va rezervlar. So‘rov yaratilganda omborda bor tovar avval tekshiriladi.',
      },
      requests: {
        title: 'Xarid so‘rovlari',
        text: 'So‘rov bo‘lim boshlig‘i va xaridlar bo‘limi orqali o‘tadi, so‘ng EDO xati bilan SSCga yuboriladi. Har bir qaror izohi bilan saqlanadi.',
      },
      ssc: {
        title: 'SSC xarid jarayoni',
        text: 'Topshiriq xati, mas’ul mutaxassis, 12 bosqich, hujjatlar va muddat nazorati.',
      },
      notifications: {
        title: 'Bildirishnomalar',
        text: 'Navbat sizga kelganda, so‘rov qaytarilganda yoki muddat yaqinlashganda tizimda va Telegram’da xabar keladi.',
      },
      reports: {
        title: 'Dashboard va hisobotlar',
        text: 'Asosiy ko‘rsatkichlar, kechikishlar va 9 ta hisobot. Excel va PDF ko‘rinishida yuklab olish mumkin.',
      },
    },
    process: {
      title: 'So‘rov qanday yo‘l bosib o‘tadi',
      lead: 'Har bir qadamda kim qaror qabul qilishi oldindan belgilangan. Qaytarish va rad etish faqat izoh bilan bo‘ladi, so‘rov muallifi sababni ko‘radi.',
      phases: { plan: 'Rejalashtirish', approve: 'So‘rov va tasdiqlash', ssc: 'Xarid (SSC)' },
      steps: {
        plan: {
          title: 'Yillik talabnoma',
          who: 'Bo‘lim mas’ul xodimi',
          text: 'Yil uchun kerakli tovar va xizmatlarni qo‘lda yoki Excel shablon orqali kiritadi va talabnomani boshliqqa yuboradi.',
        },
        planApprove: {
          title: 'Talabnoma tasdig‘i',
          who: 'Bo‘lim boshlig‘i',
          text: 'Tasdiqlaydi yoki izoh bilan qaytaradi. Tasdiqlangan talabnoma yil davomida so‘rovlar uchun limit bo‘ladi.',
        },
        request: {
          title: 'Xarid so‘rovi',
          who: 'Bo‘lim mas’ul xodimi',
          text: 'Pozitsiyalar talabnomadan tanlanadi. Tizim limitni va ombordagi qoldiqni tekshiradi: omborda bor qismi rezerv qilinadi, xarid faqat yetishmagan miqdorga qilinadi.',
        },
        head: {
          title: 'Bo‘lim tasdig‘i',
          who: 'Bo‘lim boshlig‘i',
          text: 'So‘rovni tasdiqlab xaridlar bo‘limiga yuboradi, qayta ishlashga qaytaradi yoki rad etadi.',
        },
        procurement: {
          title: 'Kelishish',
          who: 'Xaridlar bo‘limi',
          text: 'So‘rovni tekshiradi va kelishadi. Kelishilgach bo‘lim boshlig‘iga EDO xatini ilova qilish haqida xabar boradi.',
        },
        edo: {
          title: 'EDO xati bilan SSCga yuborish',
          who: 'Bo‘lim boshlig‘i',
          text: 'EDO (ijro) xatining fayllarini (1 tadan 10 tagacha), xat raqami va sanasini kiritib so‘rovni SSCga yuboradi.',
        },
        accept: {
          title: 'Topshiriqni qabul qilish',
          who: 'SSC xarid mutaxassisi',
          text: 'EDO xatini so‘rov bilan solishtiradi: mos bo‘lsa topshiriqni qabul qilib mas’ul biriktiradi, mos bo‘lmasa izoh bilan bo‘limga qaytaradi. Muddat odatda 30 kun; so‘rovda kerakli sana ertaroq ko‘rsatilgan bo‘lsa, o‘sha sana.',
        },
        stages: {
          title: 'Xarid bosqichlari',
          who: 'SSC xarid mutaxassisi',
          text: 'Har bir bosqichning holati, sanalari va hujjatlari (tijorat takliflari, shartnoma) tizimda yuritiladi. Muddat yaqinlashsa yoki o‘tib ketsa, ogohlantirish keladi.',
        },
        complete: {
          title: 'Yakun',
          who: 'SSC xarid mutaxassisi',
          text: 'Tovar yoki xizmat qabul qilingach xarid yakunlanadi. So‘rov muallifi xabar oladi, butun yo‘l tarixda saqlanib qoladi.',
        },
      },
      stagesLabel: 'SSC xarid bosqichlari',
      stageNames: {
        s1: 'Topshiriq SSCga kelib tushdi',
        s2: 'Mas’ul mutaxassis biriktirildi',
        s3: 'Xarid hujjatlari tayyorlanmoqda',
        s4: 'Xarid usuli belgilandi',
        s5: 'Takliflar yig‘ilmoqda',
        s6: 'Takliflar ko‘rib chiqilmoqda',
        s7: 'Yetkazib beruvchi tanlandi',
        s8: 'Shartnoma rasmiylashtirilmoqda',
        s9: 'Shartnoma tuzildi',
        s10: 'Yetkazib berish kutilmoqda',
        s11: 'Tovar yoki xizmat qabul qilindi',
        s12: 'Xarid yakunlandi',
      },
    },
    roles: {
      title: 'Kim nima qiladi',
      lead: 'Har bir foydalanuvchi faqat o‘z roli va tashkiloti doirasidagi ma’lumotni ko‘radi va faqat o‘ziga ruxsat berilgan amallarni bajaradi.',
      role: 'Rol',
      duty: 'Vazifasi',
      staff: { name: 'Bo‘lim/xizmat mas’ul xodimi', text: 'Yillik talabnoma va xarid so‘rovlarini kiritadi, ombordagi qoldiqni tekshiradi va rezerv qiladi.' },
      head: { name: 'Bo‘lim/xizmat boshlig‘i', text: 'Bo‘lim talabnomasi va so‘rovlarini tasdiqlaydi, qaytaradi yoki rad etadi; xaridlar bo‘limi kelishgach so‘rovni EDO xati bilan SSCga yuboradi.' },
      procurement: { name: 'Xaridlar bo‘limi', text: 'So‘rovlarni tekshiradi va kelishadi, tovarlar katalogini yuritadi.' },
      management: { name: 'Rahbariyat', text: 'Jarayonni dashboard va hisobotlar orqali kuzatadi (monitoring).' },
      sscSpecialist: { name: 'SSC xarid mutaxassisi', text: 'Topshiriqni qabul qiladi, bosqichlar va hujjatlarni yuritadi, xaridni yakunlaydi.' },
      sscWarehouse: { name: 'SSC ombor mudiri', text: 'Ombor qoldiqlari va kirim-chiqimni yuritadi, rezerv qilingan tovarni beradi.' },
      auditor: { name: 'Kuzatuvchi / Auditor', text: 'Ma’lumotlarni faqat ko‘radi: hisobotlar va barcha amallar jurnali.' },
      admin: { name: 'Administrator', text: 'Tashkilotlar, foydalanuvchilar, rollar va tizim sozlamalarini boshqaradi.' },
    },
    faq: {
      title: 'Ko‘p beriladigan savollar',
      access: {
        q: 'Tizimga qanday kiraman?',
        a: 'Hisobni tizim administratori yaratadi va login (email) hamda boshlang‘ich parolni beradi. Birinchi kirishdan keyin parolni «Profil» sahifasida o‘zgartiring.',
      },
      password: {
        q: 'Parolimni unutdim. Nima qilaman?',
        a: 'Tizim administratoriga murojaat qiling: u sizga yangi parol o‘rnatadi. Kirgach, parolni «Profil» sahifasida o‘zingiz almashtiring.',
      },
      returned: {
        q: 'So‘rovim qaytarildi. Endi nima qilaman?',
        a: 'So‘rov sahifasida qaytarish sababi izoh sifatida ko‘rsatiladi. So‘rovni tuzatib qayta yuboring: u yana bo‘lim boshlig‘idan boshlab ko‘rib chiqiladi.',
      },
      stock: {
        q: 'Kerakli tovar omborda bo‘lsa-chi?',
        a: 'So‘rov yaratilganda tizim ombordagi qoldiqni ko‘rsatadi. Mavjud qismini rezerv qilasiz, xarid faqat yetishmagan miqdorga qilinadi. Rezervdagi tovarni SSC ombor mudiri beradi.',
      },
      deadline: {
        q: 'Xarid muddati qanday belgilanadi?',
        a: 'SSC topshirig‘ining muddati odatda topshiriq xati sanasidan 30 kun. So‘rovda kerakli sana ertaroq ko‘rsatilgan bo‘lsa, o‘sha sana olinadi. Muddat yaqinlashganda va o‘tib ketganda mas’ullarga xabar boradi.',
      },
      telegram: {
        q: 'Xabarlarni Telegram’da olsa bo‘ladimi?',
        a: '«Profil» sahifasida «Telegram’ni bog‘lash» tugmasini bosing va bot havolasini oching. Bot faqat xabar yuboradi, tasdiqlash tizimning o‘zida bajariladi. Bu imkoniyat administrator Telegram’ni yoqqan bo‘lsa ishlaydi.',
      },
    },
    footer: {
      contact: 'Tizimga kirish, hisob olish yoki parolni tiklash uchun tizim administratoriga murojaat qiling.',
    },
  },
};
