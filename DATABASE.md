# DATABASE — MySQL 8.4 sxemasi

Umumiy qoidalar:
* Barcha jadvallar `BIGINT UNSIGNED` primary key, `created_at`/`updated_at` (UTC). Biznes obyektlarida `deleted_at` (soft delete).
* Pul — `DECIMAL(18,2)`, miqdor — `DECIMAL(15,3)`, valyuta — `CHAR(3) DEFAULT 'UZS'`.
* FK’lar: master data’ga `RESTRICT` (tarixni buzmaslik uchun), ichki bandlarga (`*_items`) `CASCADE`.
* Audit jadvallari (`activity_logs`, `procurement_stage_logs`, `stock_movements`, `approvals`, `annual_plan_versions`) — faqat INSERT, `updated_at` yo‘q.

## ERD

```mermaid
erDiagram
    organizations ||--o{ organizations : "parent"
    organizations ||--o{ departments : has
    organizations ||--o{ users : employs
    departments ||--o{ users : has
    users ||--o{ user_organizations : "qo‘shimcha scope"
    organizations ||--o{ user_organizations : ""
    users }o--o{ roles : model_has_roles
    roles }o--o{ permissions : role_has_permissions

    categories ||--o{ categories : "parent"
    categories ||--o{ catalog_items : ""
    units ||--o{ catalog_items : ""

    departments ||--o{ annual_plans : ""
    annual_plans ||--o{ annual_plan_items : ""
    annual_plans ||--o{ annual_plan_versions : snapshot
    catalog_items ||--o{ annual_plan_items : ""

    organizations ||--o{ warehouses : "SSC"
    warehouses ||--o{ stock_balances : ""
    catalog_items ||--o{ stock_balances : ""
    warehouses ||--o{ stock_movements : ""
    stock_balances ||..o{ stock_reservations : ""

    annual_plans ||--o{ purchase_requests : ""
    purchase_requests ||--o{ purchase_request_items : ""
    annual_plan_items ||--o{ purchase_request_items : "limit"
    purchase_request_items ||--o{ stock_reservations : ""
    request_statuses ||--o{ purchase_requests : status
    request_statuses ||--o{ workflow_transitions : ""

    purchase_requests ||--o| procurement_assignments : "SSC topshirig‘i"
    procurement_assignments ||--o{ procurement_stages : ""
    procurement_stage_templates ||--o{ procurement_stages : "nusxa"
    procurement_stages ||--o{ procurement_stage_logs : ""

    purchase_requests ||--o{ approvals : "morph"
    purchase_requests ||--o{ attachments : "morph"
    purchase_requests ||--o{ comments : "morph"
    purchase_requests ||--o{ activity_logs : "context morph"

    users ||--o| telegram_accounts : ""
    users ||--o{ notification_preferences : ""
    users ||--o{ notifications : "morph"
    import_batches ||--o{ import_rows : ""
```

## Jadvallar

### Tashkiliy tuzilma
| Jadval | Asosiy ustunlar | Indeks / cheklov |
|---|---|---|
| `organizations` | `parent_id` FK self NULL, `name`, `short_name`, `code`, `type` ENUM(`head`,`subsidiary`,`ssc`), `tin`, `address`, `phone`, `is_active`, soft delete | `UNIQUE(code)`, `INDEX(parent_id)`, `INDEX(type)` |
| `departments` | `organization_id` FK, `name`, `code`, `is_active`, soft delete | `UNIQUE(organization_id, code)` |
| `users` | `name`, `email`, `phone`, `position`, `organization_id` FK, `department_id` FK NULL, `include_descendants` BOOL, `is_active`, `password`, `last_login_at`, soft delete | `UNIQUE(email)`, `INDEX(organization_id, department_id)` |
| `user_organizations` | `user_id`, `organization_id`, `include_descendants` | `UNIQUE(user_id, organization_id)` |
| `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions` | spatie/laravel-permission; `roles.label`, `permissions.label`, `permissions.group` qo‘shilgan | `UNIQUE(name, guard_name)` |

### Master data
| Jadval | Asosiy ustunlar | Indeks / cheklov |
|---|---|---|
| `categories` | `parent_id` NULL (subkategoriya), `name`, `code`, `description`, `is_active`, soft delete | `UNIQUE(code)` |
| `units` | `name`, `short_name`, `code`, `is_active` | `UNIQUE(code)` |
| `catalog_items` | `code` NULL, `name`, `type` ENUM(`goods`,`work`,`service`), `category_id`, `unit_id`, `description`, `specifications` JSON (`[{name, value}]`), `is_active`, `created_by`, soft delete | `UNIQUE(code)`, `INDEX(category_id)`, `INDEX(type)`, `INDEX(name)` |

### Yillik talabnoma
| Jadval | Asosiy ustunlar | Indeks / cheklov |
|---|---|---|
| `annual_plans` | `organization_id`, `department_id`, `year` SMALLINT, `title`, `status` ENUM(`draft`,`submitted`,`approved`,`returned`,`revision`,`closed`), `version` INT (oxirgi tasdiqlangan), `currency`, `total_amount`, `approved_total_amount`, `submitted_at`, `approved_at`, `approved_by`, `created_by`, soft delete | `UNIQUE(department_id, year)`, `INDEX(organization_id, year)`, `INDEX(status)` |
| `annual_plan_items` | `annual_plan_id` FK CASCADE, `line_no`, `catalog_item_id` NULL, `name`, `type`, `category_id` NULL, `unit_id`, `specifications` TEXT, `quantity` DEC(15,3), `unit_price` DEC(18,2), `total_amount` DEC(18,2), `approved_quantity`, `approved_unit_price`, `approved_amount` (NULL — hali tasdiqlanmagan), `justification`, `expected_month` TINYINT, `status` ENUM(`new`,`approved`,`modified`), `currency` | `INDEX(annual_plan_id)`, `INDEX(catalog_item_id)`; `CHECK(quantity > 0)`, `CHECK(unit_price >= 0)` |
| `annual_plan_versions` | `annual_plan_id`, `version`, `snapshot` JSON, `total_amount`, `approved_by`, `approved_at`, `created_at` | `UNIQUE(annual_plan_id, version)` |

### Excel import
| Jadval | Asosiy ustunlar |
|---|---|
| `import_batches` | `type` ENUM(`annual_plan_items`,`stock_balances`), `target_type`/`target_id` (morph), `user_id`, `original_name`, `file_path`, `status` ENUM(`previewed`,`queued`,`processing`,`completed`,`failed`,`cancelled`), `total_rows`, `valid_rows`, `error_rows`, `duplicate_rows`, `imported_rows`, `skipped_rows`, `failed_rows`, `options` JSON, `error_message`, `completed_at` |
| `import_rows` | `import_batch_id` CASCADE, `row_number`, `data` JSON, `status` ENUM(`valid`,`invalid`,`duplicate`,`imported`,`skipped`,`failed`), `errors` JSON, `message` — `INDEX(import_batch_id, status)` |

### Ombor
| Jadval | Asosiy ustunlar | Indeks / cheklov |
|---|---|---|
| `warehouses` | `organization_id` (SSC), `name`, `code`, `address`, `manager_id` NULL, `is_active`, soft delete | `UNIQUE(code)` |
| `stock_balances` | `warehouse_id`, `catalog_item_id`, `quantity` DEC(15,3), `reserved_quantity` DEC(15,3), `last_unit_price` DEC(18,2) NULL, `currency` | `UNIQUE(warehouse_id, catalog_item_id)`; `CHECK(quantity >= 0)`, `CHECK(reserved_quantity >= 0 AND reserved_quantity <= quantity)` |
| `stock_movements` | `number` (`OB-YYYY-NNNNN`), `warehouse_id`, `catalog_item_id`, `type` ENUM(`initial`,`receipt`,`issue`,`adjustment`,`reserve`,`release`,`issue_reserved`), `quantity` (musbat), `quantity_change` (±), `reserved_change` (±), `balance_after`, `reserved_after`, `unit_price` NULL, `reference_type`/`reference_id` (morph), `document_number` NULL, `comment`, `user_id`, `created_at` | `UNIQUE(number)`, `INDEX(warehouse_id, catalog_item_id, created_at)`, `INDEX(type)` |
| `stock_reservations` | `warehouse_id`, `catalog_item_id`, `purchase_request_item_id`, `quantity`, `issued_quantity`, `status` ENUM(`active`,`issued`,`released`), `user_id` | `INDEX(purchase_request_item_id)`, `INDEX(status)` |

### Xarid so‘rovi va workflow
| Jadval | Asosiy ustunlar | Indeks / cheklov |
|---|---|---|
| `request_statuses` | `code` (PK, string), `name`, `color`, `sort_order`, `is_final` | — |
| `workflow_transitions` | `entity` (`purchase_request`, `annual_plan`), `from_status`, `action`, `to_status`, `permission`, `requires_comment`, `is_active`, `label`, `sort_order` | `UNIQUE(entity, from_status, action)` |
| `purchase_requests` | `number` (`PR-YYYY-NNNNNN`), `request_date`, `organization_id`, `department_id`, `requester_id`, `annual_plan_id`, `title`, `justification`, `needed_by` DATE, `status` (FK → `request_statuses.code`), `currency`, `total_amount` (umumiy ehtiyoj), `purchase_amount` (xarid qilinadigan), `exceeds_limit`, `limit_override_reason`, `submitted_at`, `completed_at`, `cancelled_at`, soft delete | `UNIQUE(number)`, `INDEX(status)`, `INDEX(organization_id, department_id)`, `INDEX(annual_plan_id)`, `INDEX(request_date)` |
| `purchase_request_items` | `purchase_request_id` CASCADE, `annual_plan_item_id` RESTRICT, `catalog_item_id` NULL, `name`, `specifications`, `unit_id`, `quantity`, `unit_price`, `total_amount`, `stock_available_quantity`, `stock_checked_at`, `stock_match_confirmed`, `reserved_quantity`, `purchase_quantity`, `purchase_amount`, `exceeds_limit`, `comment` | `INDEX(annual_plan_item_id)`; `CHECK(quantity > 0)`, `CHECK(reserved_quantity <= quantity)` |
| `approvals` | `approvable_type`/`approvable_id`, `stage` (`department_head`,`procurement`,`management` — faqat eski tarix, yangi yozuv yaratilmaydi), `decision` (`approved`,`returned`,`rejected`), `user_id`, `comment`, `created_at` | `INDEX(approvable_type, approvable_id)` |

### SSC xarid jarayoni
| Jadval | Asosiy ustunlar | Indeks / cheklov |
|---|---|---|
| `procurement_assignments` | `number` (`TX-YYYY-NNNNN`), `purchase_request_id`, `ssc_organization_id`, `status` ENUM(`new`,`accepted`,`in_progress`,`completed`,`cancelled`), `letter_number`, `letter_date` (EDO xatiniki; eski topshiriqlarda — tizim xatiniki), `due_date`, `responsible_id` NULL, `accepted_by`, `accepted_at`, `completed_at`, `total_amount`, `currency`, `comment` | `UNIQUE(number)`, `UNIQUE(purchase_request_id)`, `INDEX(ssc_organization_id, status)` |
| `procurement_stage_templates` | `name`, `sort_order`, `default_duration_days`, `is_active` | `INDEX(sort_order)` |
| `procurement_stages` | `procurement_assignment_id` CASCADE, `template_id` NULL, `name`, `sort_order`, `status` ENUM(`pending`,`in_progress`,`completed`,`skipped`), `started_at` DATE, `planned_end_date` DATE, `actual_end_date` DATE, `responsible_id`, `comment` | `INDEX(procurement_assignment_id, sort_order)`, `INDEX(status, planned_end_date)` |
| `procurement_stage_logs` | `procurement_stage_id`, `user_id`, `action`, `old_status`, `new_status`, `changes` JSON, `comment`, `created_at` | `INDEX(procurement_stage_id)` |

### Umumiy
| Jadval | Asosiy ustunlar | Indeks / cheklov |
|---|---|---|
| `attachments` | `attachable_type`/`attachable_id`, `document_type`, `title`, `original_name`, `disk`, `path`, `mime_type`, `size`, `checksum` (sha256), `version`, `previous_id` NULL, `is_current`, `uploaded_by`, soft delete | `INDEX(attachable_type, attachable_id)` |
| `comments` | `commentable_type`/`commentable_id`, `user_id`, `body` | `INDEX(commentable_type, commentable_id)` |
| `activity_logs` | `subject_type`/`subject_id`, `context_type`/`context_id` (timeline ildizi — masalan, so‘rov), `causer_id` NULL, `action`, `old_status`, `new_status`, `comment`, `properties` JSON, `ip_address`, `user_agent`, `created_at` | `INDEX(context_type, context_id, id)`, `INDEX(subject_type, subject_id)`, `INDEX(causer_id)`, `INDEX(action)`, `INDEX(created_at)` |
| `notifications` | Laravel standart (`uuid`, `type`, `notifiable`, `data`, `read_at`) | `INDEX(notifiable_type, notifiable_id, read_at)` |
| `notification_preferences` | `user_id`, `event`, `via_database`, `via_telegram` | `UNIQUE(user_id, event)` |
| `telegram_accounts` | `user_id`, `chat_id` NULL, `username`, `link_token_hash`, `link_token_expires_at`, `linked_at`, `is_active` | `UNIQUE(user_id)`, `UNIQUE(chat_id)` |
| `system_settings` | `key`, `value` JSON, `group` | `UNIQUE(key)` |
| `document_sequences` | `type`, `year`, `last_number` | `UNIQUE(type, year)` |
| `sessions`, `cache`, `jobs`, `failed_jobs`, `job_batches`, `personal_access_tokens` | Laravel/Sanctum standart | — |

## Tranzaksiya va bir vaqtdagi amallar
* **Workflow**: `DB::transaction` + `PurchaseRequest::lockForUpdate()->find()` → status qayta o‘qiladi → o‘tish tekshiriladi. Shu sababli bir so‘rovni ikki marta tasdiqlab bo‘lmaydi.
* **Ombor**: `StockBalance::lockForUpdate()` → yangi qiymat hisoblanadi → manfiy bo‘lsa `422`. Bazadagi `CHECK` cheklovi kod xatosida ham manfiy qoldiqqa yo‘l qo‘ymaydi.
* **Raqamlash**: `document_sequences` qatori `lockForUpdate` bilan oshiriladi — raqamlar noyob va ketma-ket.
* **Limit**: so‘rov yuborilayotganda tegishli `annual_plan_items` qatorlari `lockForUpdate` bilan olinadi, shuning uchun parallel ikki so‘rov limitni birgalikda oshira olmaydi.

## Limit hisoblash
```
ishlatilgan(band) = SUM(purchase_request_items.quantity | amount)
                   WHERE annual_plan_item_id = band.id
                     AND so‘rov statusi NOT IN (draft, returned, rejected, cancelled)
                     AND so‘rov ≠ joriy so‘rov
qoldiq_limit = band.approved_quantity − ishlatilgan  (summa uchun ham xuddi shunday)
oshib_ketdi  = joriy.quantity > qoldiq_miqdor  YOKI  joriy.total_amount > qoldiq_summa
```
