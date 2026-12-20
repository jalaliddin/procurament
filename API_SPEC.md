# API_SPEC — `/api/v1`

* Autentifikatsiya: Sanctum SPA. Avval `GET /sanctum/csrf-cookie`, keyin har bir so‘rovda `X-XSRF-TOKEN` header va sessiya cookie.
* Barcha endpointlar (login va Telegram webhook’dan tashqari) `auth:sanctum` + `active` middleware bilan himoyalangan; har bir amal Policy/permission orqali tekshiriladi.
* Javob formati — [ARCHITECTURE.md](ARCHITECTURE.md#bir-xil-json-format). `/api/*` so‘rovlari `Accept` header’idan qat’i nazar har doim JSON qaytaradi: autentifikatsiyasiz — `401`, ruxsatsiz — `403`, limitdan oshganda — `429` (redirect yo‘q).
* Rate limit: umumiy API 240/min (foydalanuvchi yoki IP); login — email+IP 5/min, IP 20/min, email (IP’dan qat’i nazar) 10/min; import 10/min.
* **Ro‘yxat parametrlari** (barcha list endpointlar): `page`, `per_page` (≤100), `search`, `sort` (`field` yoki `-field`), `filter[...]`. Natija foydalanuvchi scope’i bilan cheklanadi.

## Auth va profil
| Metod | Yo‘l | Tavsif | Ruxsat |
|---|---|---|---|
| POST | `/auth/login` | `{email, password, remember}` → foydalanuvchi | ochiq, rate limit (yuqoriga qarang) |
| POST | `/auth/logout` | sessiyani yopish | auth |
| GET | `/auth/me` | foydalanuvchi + `permissions[]` + `roles[]` + tashkilot | auth |
| PUT | `/profile` | ism, telefon | auth |
| PUT | `/profile/password` | `{current_password, password, password_confirmation}` | auth |
| GET/PUT | `/profile/notification-preferences` | voqea bo‘yicha kanal sozlamalari | auth |
| POST | `/profile/telegram/link` | bir martalik bog‘lash kodi + bot havolasi | auth |
| DELETE | `/profile/telegram` | Telegram’ni uzish | auth |
| POST | `/telegram/webhook/{secret}` | Telegram update (faqat `/start <kod>`) | secret |

## Tashkilotlar va bo‘limlar
| Metod | Yo‘l | Ruxsat |
|---|---|---|
| GET | `/organizations` (`?tree=1` daraxt) | `organizations.view` |
| POST/PUT/DELETE | `/organizations`, `/organizations/{id}` | `organizations.manage` |
| GET | `/departments` (`filter[organization_id]`) | `departments.view` |
| POST/PUT/DELETE | `/departments`, `/departments/{id}` | `departments.manage` |
| GET | `/lookups` | auth — scope ichidagi tashkilotlar, bo‘limlar, birliklar, kategoriyalar, statuslar, `execution_methods` (formalar uchun) |

## Foydalanuvchilar va rollar
| Metod | Yo‘l | Ruxsat |
|---|---|---|
| GET/POST | `/users` | `users.view` / `users.manage` |
| GET/PUT/DELETE | `/users/{id}` | `users.view` / `users.manage` |
| PUT | `/users/{id}/roles` `{roles: []}` | `users.manage` |
| GET/POST | `/roles` | `roles.view` / `roles.manage` |
| PUT/DELETE | `/roles/{id}` `{label, permissions: []}` | `roles.manage` (`super_admin` o‘chirilmaydi) |
| GET | `/permissions` (guruhlangan) | `roles.view` |

## Katalog
| Metod | Yo‘l | Ruxsat |
|---|---|---|
| GET | `/categories`, `/units`, `/catalog-items` | `catalog.view` |
| POST/PUT/DELETE | `/categories/{id?}`, `/units/{id?}`, `/catalog-items/{id?}` | `catalog.manage` |
| GET | `/catalog-items/{id}/stock` | `stock.lookup` yoki `stock.view` — omborlar bo‘yicha mavjud/rezerv qoldiq |

## Yillik talabnomalar
| Metod | Yo‘l | Tavsif | Ruxsat |
|---|---|---|---|
| GET | `/annual-plans` | `filter[year,status,organization_id,department_id]` | `annual_plans.view` |
| POST | `/annual-plans` | `{year, department_id?, title}` | `annual_plans.create` |
| GET/PUT/DELETE | `/annual-plans/{id}` | DELETE faqat `draft` | policy |
| GET | `/annual-plans/{id}/items` | bandlar (+ `used_quantity`, `remaining_*`; shakl maydonlari: `q1_quantity`…`q4_quantity`, `object_name`, `contract_number`, `note`, `execution_method` (`own\|local\|foreign`) + `execution_method_label`, `executed_before_quantity`, `executed_before_amount`) | view |
| POST/PUT/DELETE | `/annual-plans/{id}/items/{item?}` | faqat tahrirlanadigan statusda; choraklar to‘ldirilsa yig‘indisi `quantity` ga teng bo‘lishi shart (aks holda `422`, maydon `q1_quantity`) | policy |
| POST | `/annual-plans/{id}/transitions/{action}` | `submit`, `approve`, `return`, `reopen`, `close`; `{comment, expected_status}` — `expected_status` klient ko‘rgan holat; farq qilsa `409 conflict`, joriy holatda o‘tish bo‘lmasa `422 invalid_transition` | workflow |
| GET | `/annual-plans/{id}/versions`, `/versions/{v}` | tasdiqlangan snapshotlar | view |
| GET | `/annual-plans/{id}/export?variant=mtr\|services` | `.xlsx` bo‘limlar shaklida: `mtr` — TMB bandlari «Годовые МТР заявки», `services` — ish va xizmatlar «Годовые заявки по Услугам» (standart — `mtr`); ustunlar shablon bilan bir xil, o‘ngda bandlarda to‘ldirilgan qo‘shimcha maydonlar (`Код`, `Обоснование`/`Технические данные`, `Ожидаемый месяц`); 2-varaq «Ma’lumot» — holat va summalar | view |
| GET | `/annual-plans/import-template?variant=mtr\|services` | «Годовые МТР заявки» yoki «Годовые заявки по Услугам» shakli `.xlsx` (standart — `mtr`) | auth |
| GET | `/annual-plans/{id}/available-items` | so‘rov uchun tasdiqlangan bandlar va qolgan limit | view |

## Excel import (umumiy)
| Metod | Yo‘l | Tavsif | Ruxsat |
|---|---|---|---|
| POST | `/imports` (multipart: `type`, `target_id`, `file`, `section?`) | yuklash + validatsiya → preview. `type`: `annual_plan_items`, `stock_balances`, `stock_report_1c` (1C «Отчет по складу», `target_id` — ombor). 1C faylida bir nechta bo‘lim bo‘lsa va hech biri ombor nomi/kodiga mos kelmasa — `422 section_required`, `details.sections[{index,title,date,items}]`; tanlangan bo‘lim `section` (indeks) bilan qayta yuboriladi | policy, 10/min |
| GET | `/imports` | import tarixi (`filter[type,target_id]`) | auth (o‘zi / scope) |
| GET | `/imports/{id}` | batch (hisoblagichlar, holat; `stock_report_1c` uchun `summary` — bo‘lim, hisobot sanasi, yaratiladi/ko‘payadi/kamayadi/o‘zgarmaydi, 0 ga tushadiganlar va rezerv tufayli saqlanadiganlar ro‘yxati; yakunlangach `result{zeroed, kept}`) | owner/scope |
| GET | `/imports/{id}/rows` | qatorlar: `row_number`, `status`, `raw`, `values`, `errors[{field,message}]` (`filter[status]=invalid,duplicate`) | owner/scope |
| POST | `/imports/{id}/confirm` | `{duplicate_strategy: skip\|import, row_overrides: {row: skip\|import}, accept_partial}` — xatoli qatorlar bo‘lsa `accept_partial: true` shart; `sync_row_limit`dan ko‘p qator → `queued` | owner |
| POST | `/imports/{id}/cancel` | | owner |
| GET | `/imports/{id}/file` | asl faylni yuklab olish | owner/scope |

## Ombor
| Metod | Yo‘l | Tavsif | Ruxsat |
|---|---|---|---|
| GET/POST | `/warehouses` | | `warehouses.view` / `warehouses.manage` |
| GET/PUT/DELETE | `/warehouses/{id}` | | 〃 |
| GET | `/stock-balances` | `filter[warehouse_id, category_id, catalog_item_id, only_available]`, `search` | `stock.view` |
| GET | `/stock-movements` | `filter[warehouse_id, catalog_item_id, type, date_from, date_to]` | `stock.view` |
| POST | `/stock-movements` | `{warehouse_id, catalog_item_id, type: receipt\|issue\|adjustment, quantity, unit_price?, document_number?, comment}` | `stock.manage` |
| GET | `/stock-balances/export`, `/stock-movements/export` | `.xlsx` | `stock.view` |
| GET | `/warehouses/import-template` | `.xlsx` | `stock.manage` |
| GET | `/stock-reservations` | `filter[status, warehouse_id]` | `stock.view` |
| POST | `/stock-reservations/{id}/issue` | rezervdan berish `{quantity, comment}` | `stock.manage` |
| POST | `/stock-reservations/{id}/release` | rezervni bekor qilish | `stock.manage` yoki so‘rov egasi (draft) |

## Xarid so‘rovlari
| Metod | Yo‘l | Tavsif | Ruxsat |
|---|---|---|---|
| GET | `/purchase-requests` | `filter[status (vergul bilan), organization_id, department_id, requester_id, annual_plan_id, year, exceeds_limit, mine, active, inbox, overdue, date_from, date_to]`, `search`, `sort` | `purchase_requests.view` (doirasi bo‘yicha) yoki `procurement.view` (SSC topshiriqlari) |
| POST | `/purchase-requests` | `{annual_plan_id, title, justification, needed_by?, items: [{annual_plan_item_id, quantity, unit_price?, specifications?, comment?}]}` → `draft`, raqam `PR-YYYY-NNNNNN` | `purchase_requests.create` |
| GET | `/purchase-requests/{id}` | so‘rov + bandlar + kelishuvlar + topshiriq; `meta`: `limits`, `letter {id,title,version,download_url}` (faqat eski topshiriqlar), `edo_letter {number, date, files[]}` (yoki null), `available_actions`, `can {update, delete, reserve, stock_check, attach, comment, exceed_limit}` | policy `view` |
| PUT | `/purchase-requests/{id}` | faqat `draft`/`returned`; `annual_plan_id` o‘zgarmaydi; `items` berilsa to‘liq sinxronlanadi (`id` bilan mavjudi yangilanadi) | policy `update` |
| DELETE | `/purchase-requests/{id}` | faqat hech qachon yuborilmagan `draft`; rezervlar bo‘shatiladi | policy `delete` |
| POST | `/purchase-requests/check-limits` | `{annual_plan_id, purchase_request_id?, items: [{annual_plan_item_id, quantity, unit_price?}]}` → `{exceeds, items: [...]}` (formadagi jonli tekshiruv, saqlamaydi) | talabnomani ko‘rish huquqi |
| POST | `/purchase-requests/{id}/items/{item}/stock-check` | barcha faol omborlardagi mavjud qoldiq | `stock.lookup` yoki `stock.reserve` + view |
| GET | `/purchase-requests/{id}/items/{item}/similar-stock?q=` | ombordagi o‘xshash TMBlar: `{data: {query, results[]}}`, qator: `catalog_item_id, code, name, unit, unit_id, warehouse_id, warehouse, available_quantity, score (0–100), same_unit`; chegara 50%, eng ko‘pi 10 ta; `q` bo‘sh bo‘lsa band nomi olinadi | `stock.lookup` yoki `stock.reserve` + view |
| POST | `/purchase-requests/{id}/items/{item}/reserve` | `{warehouse_id, quantity, match_confirmed: true, catalog_item_id?}` → 201; `catalog_item_id` — tasdiqlangan o‘xshash TMB (bandning o‘zi katalogga bog‘lanmagan bo‘lsa ham); `draft`/`returned`. Xatolar: 422 `not_catalog_item`, `unit_mismatch` (boshqa o‘lchov birligi) | `stock.reserve` + update |
| POST | `/purchase-requests/{id}/transitions/{action}` | `submit`, `approve`, `return`, `reject`, `cancel`; `{comment?, expected_status?, limit_override_reason?}`. Xatolar: 409 `conflict`, 422 `invalid_transition` / `limit_exceeded` (`details.items`) / `empty_request` / `ssc_not_configured` | workflow + policy |
| POST | `/purchase-requests/{id}/send-to-ssc` | multipart: `files[]` (1–10 ta, har biri ruxsat etilgan turda va `procurement.attachments.max_kb` dan katta emas, jami ≤ 25 MB), `letter_number` (majburiy, ≤ 100), `letter_date` (majburiy, `Y-m-d`, bugundan keyin emas), `comment?`, `expected_status?`. `procurement_agreed` → `sent_to_ssc`; SSC topshirig‘i yaratiladi (SSCga qaytarilgan bo‘lsa — o‘sha topshiriq qayta ochiladi), fayllar `edo_letter` turida ilova qilinadi. Xatolar: 409 `conflict`, 422 `invalid_transition` / `edo_letter_required` / `ssc_not_configured` | `purchase_requests.send_to_ssc` + o‘z bo‘limi |
| GET | `/approvals/inbox` | foydalanuvchi navbatidagi so‘rov va talabnomalar (yagona ro‘yxat) | auth |
| GET | `/nav-counts` | `{inbox, notifications, procurement}` — menyu hisoblagichlari (`procurement` — qabul kutayotgan SSC topshiriqlari) | auth |

`send_to_ssc` umumiy `transitions/{action}` orqali bajarilmaydi (fayllar kerak), `return_from_ssc` esa tizim amali: SSC topshiriqni qaytarganda bajariladi. So‘rov tarixi — `GET /purchase-requests/{id}/timeline` (quyidagi polimorf bo‘limga qarang).

## SSC xarid topshiriqlari
| Metod | Yo‘l | Tavsif | Ruxsat |
|---|---|---|---|
| GET | `/procurement-assignments` | `filter[status (vergul bilan), responsible_id, ssc_organization_id, organization_id, department_id, mine, active, overdue, date_from, date_to]`, `search`, `sort`; har qatorda `stages_total`, `stages_done`, `stages_overdue`, `current_stage`, `delay_days` | `procurement.view` (SSC doirasi yoki so‘rovni ko‘ra oladiganlar) |
| GET | `/procurement-assignments/{id}` | topshiriq + so‘rov qisqachasi + bosqichlar (`delay_days`, `is_overdue`, hujjat/izoh soni) + `edo_letter {number, date, files[]}` (yoki null) + `letter` (faqat eski topshiriqlar) + `can {accept, return, change_responsible, manage, complete, regenerate_letter, attach, comment, view_request}` | policy `view` |
| POST | `/procurement-assignments/{id}/accept` | `{responsible_id, letter_verified: true, comment?}` — `letter_verified` («EDO xati so‘rovga mos») `edo_letter` mavjud bo‘lsa majburiy, aks holda 422 (EDO xati ilova qilinmagan eski topshiriqlarda talab qilinmaydi va jurnalga yozilmaydi) → bosqichlar shablondan nusxalanadi, so‘rov `accepted_by_ssc`; takroriy — 409 | `procurement.accept` + SSC doirasi |
| POST | `/procurement-assignments/{id}/return` | `{comment}` (majburiy, ≤ 2000) — topshiriq `cancelled`, so‘rov `procurement_agreed` ga qaytadi; topshiriq `new` holatida bo‘lmasa — 409 | `procurement.accept` + SSC doirasi |
| PUT | `/procurement-assignments/{id}/responsible` | `{responsible_id, comment?}` — yakunlanmagan bosqichlar ham yangi mas’ulga o‘tadi | `procurement.accept` + SSC doirasi |
| POST | `/procurement-assignments/{id}/complete` | `{comment?}` — barcha bosqichlar `completed`/`skipped` bo‘lsa (aks holda 422 `stages_not_finished`); so‘rov `completed` | `procurement.manage` + SSC doirasi |
| GET | `/procurement-assignments/{id}/letter` | eski topshiriqlardagi tizim xati PDF (yangilarida EDO xati fayllari `edo_letter` hujjati sifatida) | policy `view` |
| POST | `/procurement-assignments/{id}/letter/regenerate` | PDF’ni joriy rekvizitlar bilan qayta yaratish (yangi versiya) | `settings.manage` yoki `purchase_requests.review_procurement` (so‘rov tashkiloti doirasida). Xato: 422 `no_system_letter` — topshiriqda tizim xati yo‘q (EDO xati bilan yuborilgan) |
| PUT | `/procurement-stages/{id}` | `{status, started_at?, planned_end_date?, actual_end_date?, responsible_id?, comment?}`; `skipped` uchun izoh majburiy; sanalar kelajakda bo‘lmaydi; birinchi harakatda so‘rov `in_procurement` | `procurement.manage` + SSC doirasi, topshiriq faol |
| GET | `/procurement-stages/{id}/logs` | bosqich tarixi (`changes` — maydon bo‘yicha [eski, yangi]) | view |
| GET | `/procurement-stage-templates` | `filter[is_active]` | `procurement.view` yoki `settings.manage` |
| POST | `/procurement-stage-templates` | `{name, default_duration_days (0–365), is_active?}` | `settings.manage` |
| PUT/DELETE | `/procurement-stage-templates/{id}` | o‘chirilganda mavjud bosqichlar nusxa bo‘lib qoladi | `settings.manage` |
| POST | `/procurement-stage-templates/reorder` | `{ids: []}` — barcha shablonlar bir martadan | `settings.manage` |
| GET | `/ssc-users?organization_id=` | mas’ul qilib biriktirish mumkin bo‘lgan SSC xodimlari (shu SSC tashkiloti a’zosi, faol, `procurement.manage`) | `procurement.accept` yoki `procurement.manage` + SSC doirasi |

## Hujjatlar va izohlar (polimorf)
`{type}` ∈ `annual-plans`, `purchase-requests`, `procurement-assignments`, `procurement-stages`.

| Metod | Yo‘l | Ruxsat |
|---|---|---|
| GET | `/{type}/{id}/attachments` | obyektni ko‘rish huquqi |
| POST | `/{type}/{id}/attachments` (multipart `file`, `document_type`, `title`) | obyektga hujjat qo‘shish huquqi |
| POST | `/attachments/{id}/replace` (multipart) | yangi versiya |
| GET | `/attachments/{id}/download` | obyektni ko‘rish huquqi |
| GET | `/attachments/{id}/versions` | 〃 |
| DELETE | `/attachments/{id}` | yuklagan shaxs (obyekt tahrirlanadigan holatda) |

Tizim hujjat turlari (`assignment_letter` — eski topshiriqlar, `edo_letter` — EDO xati fayllari) qo‘lda yuklanmaydi, almashtirilmaydi va o‘chirilmaydi — `assignment_letter` faqat `letter/regenerate` orqali yangi versiya oladi; `edo_letter` faqat `send-to-ssc` orqali qo‘shiladi.
| GET/POST | `/{type}/{id}/comments` | ko‘rish huquqi |
| GET | `/{type}/{id}/timeline` | audit yozuvlari (obyekt va unga bog‘liq hujjat/izoh/bosqichlar), `action_label`, status nomlari bilan |

## Bildirishnomalar va Telegram
| Metod | Yo‘l | Tavsif |
|---|---|---|
| GET | `/notifications` (`filter[unread]=1`, `page`, `per_page≤100`) | faqat o‘z bildirishnomalari: `event`, `title`, `number`, `subject_title`, `status_label`, `actor`, `comment`, `link` (nisbiy), `read_at` |
| GET | `/notifications/unread-count` | `{count}` (shuningdek `/nav-counts` → `notifications`) |
| POST | `/notifications/{uuid}/read`, `/notifications/read-all` | boshqa foydalanuvchining bildirishnomasi → `404` |
| GET/PUT | `/profile/notification-preferences` | `[{event, label, via_database, via_telegram}]`; PUT `{preferences: [...]}` |
| GET | `/profile/telegram` | `{configured, enabled, bot_username, linked, active, username, linked_at}` |
| POST | `/profile/telegram/link` | bir martalik kod (15 daqiqa) + `deep_link` (`t.me/<bot>?start=<kod>`); throttle 10/daq |
| DELETE | `/profile/telegram` | bog‘lanishni o‘chirish |
| POST | `/telegram/webhook` | **ochiq**, lekin `X-Telegram-Bot-Api-Secret-Token` = `TELEGRAM_WEBHOOK_SECRET` bo‘lishi shart (aks holda `403`, secret sozlanmagan bo‘lsa `404`); faqat `/start <kod>` qabul qilinadi |

Hodisalar (`event`): `request.submitted`, `request.awaiting_procurement`, `request.awaiting_edo_letter`, `request.sent_to_ssc`, `request.returned_by_ssc`, `request.returned`, `request.rejected`, `request.cancelled`, `request.completed`, `assignment.new`, `assignment.accepted`, `assignment.responsible`, `stage.changed`, `deadline.approaching`, `deadline.overdue`, `plan.submitted`, `plan.approved`, `plan.returned`. Telegram xabari queue (`SendTelegramMessage`: 5 urinish, 30s→30daq backoff, 429 da `retry_after`, 400/403 da hisob nofaol qilinadi) orqali yuboriladi.

## Dashboard
| Metod | Yo‘l | Ruxsat |
|---|---|---|
| GET | `/dashboard?year=&organization_id=&department_id=&category_id=&status=a,b` | `dashboard.view` |

`year` berilmasa — joriy yil (Toshkent). Javob: `sections` (`plans`/`requests`/`procurement`/`stock` — tegishli `*.view` ruxsati bo‘yicha), `kpi` (faqat ruxsat etilgan bo‘limlar kalitlari), `charts.requests_by_month[12]`, `charts.requests_by_status`, `charts.amount_by_organization` (top 10: talabnoma va so‘rov summasi), `charts.deadlines` (`buckets`: `on_time`, `due_soon`, `overdue`, `completed_on_time`, `completed_late`; eng ko‘p kechikkan 10 ta topshiriq). Barcha raqamlar foydalanuvchi ko‘rish doirasida.

## Hisobotlar
| Metod | Yo‘l | Tavsif | Ruxsat |
|---|---|---|---|
| GET | `/reports` | foydalanuvchiga ruxsat etilgan hisobotlar: `key`, `title`, `description`, `filters` | `reports.view` |
| GET | `/reports/{key}?<filtrlar>&page=&per_page≤500` | `columns` (`key`, `label`, `type`, `sum`, `link`, `width`), `rows` (sahifa), `totals` (barcha qatorlar), `meta` | `reports.view` + hisobot ruxsati |
| GET | `/reports/{key}/export?format=xlsx\|pdf&<filtrlar>` | fayl; har bir eksport audit’ga yoziladi (`report.exported`); PDF’da ≤2000 qator | `reports.export` + hisobot ruxsati; throttle 30/daq |

Filtrlar: `year` (berilmasa — joriy yil; `year=` bo‘sh — barcha yillar), `date_from`, `date_to`, `organization_id` (quyi tashkilotlar bilan), `department_id`, `category_id` (subkategoriyalar bilan), `status` (so‘rov statuslari, vergul bilan), `assignment_status`, `ssc_organization_id`, `warehouse_id`. Ustun turlari: `text`, `date`, `datetime`, `money`, `qty`, `int`, `year`, `percent`, `badge` (`{label, color}`).

| `{key}` | Hisobot | Qo‘shimcha ruxsat (birortasi) |
|---|---|---|
| `annual-plans` | Yillik talabnomalar | `annual_plans.view` |
| `by-organization` | Tashkilotlar kesimida talablar | `annual_plans.view`, `purchase_requests.view` |
| `by-category` | Kategoriya kesimida talablar | `annual_plans.view`, `purchase_requests.view` |
| `purchase-register` | Xarid so‘rovlari reyestri | `purchase_requests.view` |
| `by-status` | Statuslar kesimida xaridlar | `purchase_requests.view` |
| `ssc-procurement` | SSC xarid jarayonlari | `procurement.view` |
| `overdue` | Muddati kechikkan xaridlar | `procurement.view` |
| `stock` | Ombor qoldiqlari va harakatlari (davr boshi, kirim, chiqim, davr oxiri) | `stock.view` |
| `planned-vs-completed` | Rejalashtirilgan va yakunlangan xaridlar | `annual_plans.view` |

## Audit va sozlamalar
| Metod | Yo‘l | Ruxsat |
|---|---|---|
| GET | `/activity-logs` (`search` — kod/izoh/foydalanuvchi/amal nomi; `filter[action]` — kod yoki guruh, `filter[causer_id, subject_type, subject_id, date_from, date_to]`) — faqat o‘qish; `scope.all` bo‘lmasa faqat o‘z doirasidagi xodimlar amallari | `audit.view` |
| GET | `/activity-logs/actions` — filtr uchun amallar (guruhlangan) | `audit.view` |
| GET | `/settings` | `settings.manage` (umumiy qismi `/lookups` da) |
| PUT | `/settings` `{key: value}` | `settings.manage` |
| GET | `/request-statuses`, PUT `/request-statuses/{code}` `{name, color}` | `settings.manage` |
| GET | `/workflow-transitions?entity=purchase_request`, PUT `/workflow-transitions/{id}` `{label, requires_comment, is_active}` — faqat ixtiyoriy amallar (`return`, `reject`, `cancel`, `reopen`, `close`) o‘chiriladi | `settings.manage` |
| POST | `/settings/telegram/test` | `settings.manage` — o‘ziga test xabar |
