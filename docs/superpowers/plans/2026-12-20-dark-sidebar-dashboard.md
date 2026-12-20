# To‘q ko‘k sidebar va zamonaviy dashboard — amalga oshirish rejasi

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Ilova qobig‘ini to‘q ko‘k sidebar bilan yangilash va bosh sahifadagi dashboard’ni guruhlangan, zamonaviy ko‘rinishga keltirish.

**Architecture:** Faqat frontend. Mantine theme defaultProps (Paper/Card) va CSS modullar orqali bezatiladi. AppShell `layout="alt"` bilan sidebar to‘liq bo‘yda bo‘ladi. Dashboard mavjud `/dashboard` javobidan foydalanadi, `sections` bo‘yicha guruhlar ko‘rsatiladi.

**Tech Stack:** React 19, Mantine 9 (core, charts), @tabler/icons-react, Vitest + Testing Library.

**Spec:** `docs/superpowers/specs/2026-12-20-dark-sidebar-dashboard-design.md`

## Global Constraints
- Sidebar foni `#13294b`; sahifa foni `#f4f7fb`.
- Backend va API o‘zgarmaydi; yangi ko‘rsatkich (trend, %) qo‘shilmaydi.
- Ruxsatga qarab ko‘rinadigan menyu bandlari va dashboard bo‘limlari o‘zgarmaydi (`navigation.ts`, `sections`).
- Diagramma palitrasi o‘zgarmaydi: `SERIES` va `STATUS` (`DashboardPage.tsx`).
- Matnlar o‘zbekcha; yangi i18n kalitlar `i18n/locales/uz/reports.ts` ning `dashboard` bo‘limiga qo‘shiladi.

## Review Focus
1. **Mobil (< md) holatda sidebar ochilganda header’ni to‘liq yopadi** (alt layout): sidebar ichida yopish tugmasi bo‘lishi kerak, aks holda foydalanuvchi menyudan chiqa olmaydi → Task 1 testi.
2. **Hech qanday bo‘lim ruxsati yo‘q rol** (`sections` hammasi `false`): dashboard yiqilmasligi, hero va bo‘sh guruh sarlavhalari chiqmasligi kerak → Task 2 testi.
3. **Faqat `requests` ruxsati bor rol:** hero so‘rovlar summasini ko‘rsatadi, boshqa guruhlar ko‘rinmaydi → Task 2 testi.
4. **Muddati o‘tgan topshiriqlar 0 dan ko‘p:** karta qizil urg‘u oladi, 0 da olmaydi → Task 2 testi.
5. **Boshqa sahifalardagi Paper’lar** (jadval konteynerlari, modal’lar) yangi defaultProps bilan buzilmasligi kerak → Task 1 da skrinshot bilan tekshiriladi.

---

### Task 1: Ilova qobig‘i — to‘q ko‘k sidebar, oq header, umumiy ko‘rinish

**Files:**
- Create: `frontend/src/layout/AppLayout.module.css`
- Modify: `frontend/src/layout/AppLayout.tsx`, `frontend/src/theme.ts`, `frontend/src/styles.css`
- Test: `frontend/src/layout/navigation.test.tsx`

**Interfaces:**
- Produces: `theme.ts` dagi Paper/Card defaultProps `{ withBorder: false, shadow: 'xs', radius: 'lg' }` (Task 2 kartalari shunga tayanadi); CSS o‘zgaruvchi `--app-surface: #f4f7fb` (`styles.css`, `:root`).

- [ ] **Step 1: Failing test yozish** (`navigation.test.tsx` ga):
  - `'tizim nomi sidebar tepasida'`: `within(nav).getByText('Procurement')` mavjud.
  - `'mobil menyuni sidebar ichidan yopish mumkin'`: `within(nav).getByRole('button', { name: 'Menyuni yopish' })` mavjud.
- [ ] **Step 2:** `cd frontend && npx vitest run src/layout/navigation.test.tsx` — 2 ta yangi test FAIL.
- [ ] **Step 3: AppLayout.** `layout="alt"`; logo + `t('app.name')` sidebar tepasidagi brend blokiga ko‘chadi; sidebar ichida `Burger` (`hiddenFrom="md"`, `aria-label="Menyuni yopish"`, `opened`, `onClick={close}`); header: burger (`aria-label="Menyu"`), tashkilot badge, qo‘ng‘iroqcha, profil menyusi; `AppShell.Main` foni `var(--app-surface)`. NavLink’larga `classNames` (CSS modul) beriladi.
- [ ] **Step 4: AppLayout.module.css.** `.navbar` foni `#13294b`, chegara yo‘q; NavLink: `--nl-color` ≈ `rgba(255,255,255,.78)`, `--nl-hover` ≈ `rgba(255,255,255,.07)`, `[data-active]` → fon `var(--mantine-color-brand-6)`, matn oq; ichki menyu (`children`) chap chizig‘i `rgba(255,255,255,.12)`; badge sidebar fonida o‘qiladigan bo‘ladi.
- [ ] **Step 5: theme.ts va styles.css.** Paper/Card defaultProps yuqoridagidek; `body` va `--app-surface` = `#f4f7fb`.
- [ ] **Step 6:** `npx vitest run src/layout` — PASS; `npm run typecheck && npm run lint` — xatosiz.
- [ ] **Step 7: Vizual tekshiruv.** Dev frontend’ni ishga tushirib, admin uchun `/`, `/purchase-requests` va bitta modal ochilgan holat skrinshoti (1440×900), hamda 390×844 da menyu ochiq holat. Matn kontrasti, faol band, ichki menyular, badge’lar tekshiriladi.
- [ ] **Step 8: Commit** (`git add -- <fayllar>`; faqat shu task fayllari).

### Task 2: Dashboard — guruhlar, hero karta, yangilangan kartalar

**Files:**
- Create: `frontend/src/pages/dashboard/DashboardPage.module.css`, `frontend/src/pages/dashboard/DashboardPage.test.tsx`
- Modify: `frontend/src/pages/dashboard/DashboardPage.tsx`, `frontend/src/i18n/locales/uz/reports.ts`

**Interfaces:**
- Consumes: Task 1 Paper defaultProps.
- Produces (fayl ichida): `KpiGroup({ title, color, children })` — `role="region"` va `aria-label={title}` bilan; `HeroTile({ label, value, hint })`; `StatTile` ga `color: MantineColor` prop va `data-tone="critical"` atributi.

- [ ] **Step 1: Failing testlar** (`renderApp('/')`, `mockApi`: `GET /auth/me`, `GET /nav-counts`, `GET /lookups`, `GET /dashboard`):
  - `'barcha bo‘limlar guruhlarga bo‘lingan'`: sections hammasi `true` → `getByRole('region', { name })` 4 ta: `'Yillik talabnomalar'`, `'Xarid so‘rovlari'`, `'SSC xarid topshiriqlari'`, `'Ombor'`; hero `plans_amount: '565060000.00'` uchun `'565,1 mln'` matni.
  - `'faqat so‘rovlar ruxsati'`: `{ plans: false, requests: true, procurement: false, stock: false }` → faqat `'Xarid so‘rovlari'` region; hero sarlavhasi `'So‘rovlar summasi'`.
  - `'bo‘limsiz rol'`: hammasi `false` → `queryAllByRole('region')` bo‘sh, sahifa sarlavhasi (`'Xush kelibsiz, …'`) ko‘rinadi.
  - `'muddati o‘tganlar qizil urg‘u oladi'`: `assignments_overdue: 2` → «Muddati kechikayotgan» kartasi `data-tone="critical"`; `0` da atribut yo‘q.
- [ ] **Step 2:** `npx vitest run src/pages/dashboard` — FAIL.
- [ ] **Step 3: DashboardPage.tsx.** Guruh sarlavhalari menyu nomlaridan (`nav.annualPlans`, `nav.purchaseRequests`, `nav.procurement`, `nav.warehouse`); guruh ranglari: rejalar `brand`, so‘rovlar `indigo`, SSC `teal`, ombor `orange` (ikonka chip’i uchun, matn emas). Hero: `plans` bo‘lsa `kpi.plans_amount` (`dashboard.kpi.plansAmount`), aks holda `requests` bo‘lsa `kpi.requests_amount` (`dashboard.requestAmount`), aks holda hero yo‘q; hero ichida `formatCompact` qiymat va `formatMoney` izoh. Hero o‘rnini egallagan summa kartasi guruhda takrorlanmaydi. Diagrammalar: palitra o‘zgarmaydi, statuslar bitta rangda qoladi; kartalar sarlavhasi va bo‘shliqlari yangi uslubda.
- [ ] **Step 4: DashboardPage.module.css.** Hero: `#13294b` → `brand-8` gradient, oq matn; tile hover’da yengil ko‘tarilish (faqat bosiladigan tile’larda); guruh sarlavhasi kichik, katta harflarda, yonida rangli nuqta.
- [ ] **Step 5:** `npx vitest run` (butun frontend) — PASS; `npm run typecheck && npm run lint` — xatosiz.
- [ ] **Step 6: Vizual tekshiruv.** admin, `at.xodim`, `ssc.mutaxassis` uchun `/` skrinshotlari (1440×900) va admin uchun 390×844. Diagrammalarda yorliqlar to‘qnashmasligi, hero o‘qilishi tekshiriladi.
- [ ] **Step 7: Commit** (faqat shu task fayllari).
