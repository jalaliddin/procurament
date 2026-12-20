export interface PaginationMeta {
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
  from: number | null;
  to: number | null;
}

export interface Paginated<T> {
  data: T[];
  meta: PaginationMeta;
}

export interface Resource<T> {
  data: T;
}

export interface Option<V = string> {
  value: V;
  label: string;
  color?: string;
}

export interface UserRef {
  id: number;
  name: string;
}

export interface User {
  id: number;
  name: string;
  email: string;
  phone: string | null;
  position: string | null;
  organization_id: number;
  department_id: number | null;
  organization?: { id: number; name: string; type: string } | null;
  department?: { id: number; name: string } | null;
  include_descendants: boolean;
  extra_organizations?: { id: number; name: string; include_descendants: boolean }[];
  is_active: boolean;
  last_login_at: string | null;
  roles?: { id: number; name: string; label: string }[];
  permissions?: string[];
  telegram_linked?: boolean;
  created_at: string | null;
}

export interface Organization {
  id: number;
  parent_id: number | null;
  parent?: { id: number; name: string } | null;
  name: string;
  short_name: string | null;
  code: string;
  type: 'head' | 'subsidiary' | 'ssc';
  type_label: string;
  tin: string | null;
  address: string | null;
  phone: string | null;
  is_active: boolean;
  children_count?: number;
  departments_count?: number;
  users_count?: number;
}

export interface Department {
  id: number;
  organization_id: number;
  organization?: { id: number; name: string };
  name: string;
  code: string;
  is_active: boolean;
  users_count?: number;
}

export interface Lookups {
  organizations: { id: number; name: string; short_name: string | null; parent_id: number | null; type: string }[];
  departments: { id: number; name: string; organization_id: number }[];
  warehouses: { id: number; name: string; code: string; organization_id: number }[];
  units: { id: number; name: string; short_name: string; code: string }[];
  categories: { id: number; name: string; parent_id: number | null; code: string | null }[];
  request_statuses: { value: string; name: string; color: string; is_final: boolean }[];
  annual_plan_statuses: Option[];
  item_types: Option[];
  execution_methods: Option[];
  stock_movement_types: Option[];
  assignment_statuses: Option[];
  stage_statuses: Option[];
  organization_types: Option[];
  document_types: (Option & { system?: boolean })[];
  approval_stages: Option[];
  attachment_rules: { max_kb: number; mimes: string[] };
  company: { name: string; short_name: string };
  currency: string;
  display_timezone: string;
  telegram: { enabled: boolean; bot_username: string | null };
}

export interface Category {
  id: number;
  parent_id: number | null;
  parent?: { id: number; name: string } | null;
  name: string;
  code: string | null;
  description: string | null;
  is_active: boolean;
  items_count?: number;
  children_count?: number;
}

export interface Unit {
  id: number;
  name: string;
  short_name: string;
  code: string;
  is_active: boolean;
}

export interface Specification {
  name: string;
  value: string;
}

export interface CatalogItem {
  id: number;
  code: string | null;
  name: string;
  type: 'goods' | 'work' | 'service';
  type_label: string;
  category_id: number;
  category?: { id: number; name: string };
  unit_id: number;
  unit?: { id: number; name: string; short_name: string };
  description: string | null;
  specifications: Specification[];
  specifications_text: string;
  is_active: boolean;
}

export interface RoleItem {
  id: number;
  name: string;
  label: string;
  description: string | null;
  is_system: boolean;
  users_count: number | null;
  permissions: string[];
}

export interface PermissionGroup {
  group: string;
  label: string;
  permissions: { name: string; label: string }[];
}

export interface SettingItem {
  key: string;
  label: string;
  group: string;
  value: unknown;
}

export interface WorkflowAction {
  action: string;
  label: string;
  to_status: string;
  requires_comment: boolean;
  variant: 'success' | 'warning' | 'danger' | 'primary';
}

export interface AnnualPlan {
  id: number;
  title: string;
  year: number;
  status: string;
  status_label: string;
  status_color: string;
  version: number;
  currency: string;
  total_amount: string;
  approved_total_amount: string | null;
  organization_id: number;
  organization?: { id: number; name: string };
  department_id: number;
  department?: { id: number; name: string };
  creator?: UserRef;
  approver?: UserRef | null;
  items_count?: number;
  submitted_at: string | null;
  approved_at: string | null;
  created_at: string;
  updated_at: string;
  available_actions?: WorkflowAction[];
  can?: { update: boolean; delete: boolean; attach: boolean; comment: boolean };
}

export interface AnnualPlanItem {
  id: number;
  line_no: number;
  catalog_item_id: number | null;
  catalog_item?: { id: number; code: string | null; name: string } | null;
  name: string;
  type: string;
  type_label: string;
  category_id: number | null;
  category?: { id: number; name: string } | null;
  unit_id: number;
  unit?: { id: number; name: string; short_name: string };
  specifications: string | null;
  quantity: string;
  unit_price: string;
  total_amount: string;
  approved_quantity: string | null;
  approved_unit_price: string | null;
  approved_amount: string | null;
  currency: string;
  expected_month: number | null;
  justification: string | null;
  q1_quantity: string | null;
  q2_quantity: string | null;
  q3_quantity: string | null;
  q4_quantity: string | null;
  object_name: string | null;
  contract_number: string | null;
  note: string | null;
  execution_method: string | null;
  execution_method_label: string | null;
  executed_before_quantity: string;
  executed_before_amount: string;
  status: 'new' | 'approved' | 'modified';
  used_quantity?: string;
  used_amount?: string;
  remaining_quantity?: string | null;
  remaining_amount?: string | null;
}

export interface SnapshotItem {
  id: number;
  line_no: number;
  catalog_code: string | null;
  name: string;
  type: string;
  category: string | null;
  unit: string | null;
  specifications: string | null;
  quantity: string;
  unit_price: string;
  total_amount: string;
  expected_month: number | null;
  justification: string | null;
}

export interface AnnualPlanVersion {
  id: number;
  version: number;
  total_amount: string;
  items_count: number;
  approver?: UserRef | null;
  approved_at: string;
  snapshot?: { plan: Record<string, unknown>; items: SnapshotItem[] };
}

export interface Attachment {
  id: number;
  document_type: string;
  document_type_label: string;
  title: string;
  original_name: string;
  mime_type: string;
  size: number;
  version: number;
  is_current: boolean;
  is_system?: boolean;
  uploader?: UserRef;
  can_delete?: boolean;
  created_at: string;
}

export interface CommentItem {
  id: number;
  body: string;
  user?: UserRef & { position?: string | null };
  created_at: string;
}

export interface ActivityEntry {
  id: number;
  action: string;
  action_label: string;
  subject_type: string | null;
  subject_id: number | null;
  old_status: string | null;
  new_status: string | null;
  old_status_label: string | null;
  new_status_label: string | null;
  comment: string | null;
  properties: Record<string, unknown> | null;
  causer?: UserRef | null;
  ip_address?: string | null;
  created_at: string;
}

export interface ImportBatch {
  id: number;
  type: string;
  target_type: string;
  target_id: number;
  target_label?: string | null;
  status: 'previewed' | 'queued' | 'processing' | 'completed' | 'failed' | 'cancelled';
  status_label: string;
  original_name: string;
  total_rows: number;
  valid_rows: number;
  error_rows: number;
  duplicate_rows: number;
  imported_rows: number;
  skipped_rows: number;
  failed_rows: number;
  duplicate_strategy: string | null;
  summary?: StockSyncSummary | null;
  result?: { zeroed: number; kept: number } | null;
  error_message: string | null;
  user?: UserRef;
  can_manage: boolean;
  created_at: string;
  completed_at: string | null;
}

/** 1C hisoboti bo‘yicha ombor qoldiqlarini tenglashtirish — preview xulosasi */
export interface StockSyncLine {
  code: string | null;
  name: string | null;
  quantity: string;
  reserved: string;
}

export interface StockSyncSummary {
  created: number;
  increase: number;
  decrease: number;
  unchanged: number;
  section: string | null;
  report_date: string | null;
  sections_total: number;
  zeroed_count: number;
  zeroed: StockSyncLine[];
  kept_count: number;
  kept: StockSyncLine[];
}

export interface ImportRow {
  id: number;
  row_number: number;
  status: 'valid' | 'invalid' | 'duplicate' | 'imported' | 'skipped' | 'failed';
  status_label: string;
  decision: 'import' | 'skip' | null;
  raw: Record<string, unknown>;
  values: Record<string, unknown>;
  errors: { field: string; message: string }[];
  message: string | null;
}

export interface Warehouse {
  id: number;
  organization_id: number;
  organization?: { id: number; name: string };
  name: string;
  code: string;
  address: string | null;
  manager_id: number | null;
  manager?: UserRef | null;
  is_active: boolean;
  items_count?: number;
  can_manage_stock: boolean;
  created_at: string;
}

export interface StockBalance {
  id: number;
  warehouse_id: number;
  warehouse?: { id: number; name: string; code: string };
  catalog_item_id: number;
  catalog_item?: { id: number; code: string | null; name: string; specifications_text: string; category: string | null; unit: string | null };
  quantity: string;
  reserved_quantity: string;
  available_quantity: string;
  last_unit_price: string | null;
  total_value: string | null;
  currency: string;
  updated_at: string;
}

export interface StockMovement {
  id: number;
  number: string;
  type: string;
  type_label: string;
  warehouse?: { id: number; name: string };
  catalog_item?: { id: number; code: string | null; name: string; unit: string | null };
  quantity: string;
  quantity_change: string;
  reserved_change: string;
  balance_after: string;
  reserved_after: string;
  unit_price: string | null;
  currency: string;
  reference_type: string | null;
  reference_id: number | null;
  document_number: string | null;
  comment: string | null;
  user?: UserRef;
  created_at: string;
}

export interface StockReservation {
  id: number;
  status: 'active' | 'issued' | 'released';
  status_label: string;
  warehouse?: { id: number; name: string };
  catalog_item?: { id: number; code: string | null; name: string; unit: string | null };
  quantity: string;
  issued_quantity: string;
  remaining_quantity: string;
  purchase_request: { id: number; number: string; title: string; status: string } | null;
  user?: UserRef;
  created_at: string;
  updated_at: string;
}

export interface CatalogItemStock {
  catalog_item: { id: number; code: string | null; name: string; specifications_text: string };
  warehouses: { warehouse_id: number; warehouse: string; quantity: string; reserved_quantity: string; available_quantity: string }[];
  total_available: string;
}

export interface LimitRow {
  annual_plan_item_id: number;
  line_no: number | null;
  name: string | null;
  approved_quantity: string;
  used_quantity: string;
  remaining_quantity: string;
  requested_quantity: string;
  approved_amount: string;
  used_amount: string;
  remaining_amount: string;
  requested_amount: string;
  quantity_exceeded: boolean;
  amount_exceeded: boolean;
  exceeds: boolean;
}

export interface LimitResult {
  exceeds: boolean;
  items: LimitRow[];
}

export interface PurchaseRequestItem {
  id: number;
  annual_plan_item_id: number;
  plan_item?: { id: number; line_no: number; name: string; approved_quantity: string | null; approved_unit_price: string | null; approved_amount: string | null };
  catalog_item_id: number | null;
  catalog_item?: { id: number; code: string | null; name: string; specifications_text: string | null } | null;
  name: string;
  specifications: string | null;
  unit_id: number;
  unit?: { id: number; name: string; short_name: string };
  quantity: string;
  unit_price: string;
  total_amount: string;
  stock_available_quantity: string | null;
  stock_checked_at: string | null;
  stock_match_confirmed: boolean;
  reserved_quantity: string;
  purchase_quantity: string;
  purchase_amount: string;
  exceeds_limit: boolean;
  comment: string | null;
  reservations?: StockReservation[];
}

export interface ApprovalEntry {
  id: number;
  stage: string;
  stage_label: string;
  decision: 'approved' | 'returned' | 'rejected';
  decision_label: string;
  user?: { id: number; name: string; position: string | null };
  comment: string | null;
  created_at: string;
}

export interface AssignmentSummary {
  id: number;
  number: string;
  status: string;
  status_label: string;
  due_date: string | null;
  letter_date: string | null;
  ssc_organization: { id: number; name: string } | null;
  responsible: UserRef | null;
}

export interface EdoLetter {
  number: string | null;
  date: string | null;
  files: { id: number; title: string; original_name: string; size: number; download_url: string }[];
}

export interface PurchaseRequest {
  id: number;
  number: string;
  request_date: string;
  title: string;
  justification: string;
  needed_by: string | null;
  status: string;
  status_label: string;
  status_color: string;
  is_final: boolean;
  currency: string;
  total_amount: string;
  purchase_amount: string;
  exceeds_limit: boolean;
  limit_override_reason: string | null;
  organization_id: number;
  organization?: { id: number; name: string };
  department_id: number;
  department?: { id: number; name: string };
  requester?: UserRef;
  annual_plan_id: number;
  annual_plan?: { id: number; title: string; year: number; version: number };
  items_count?: number;
  items?: PurchaseRequestItem[];
  assignment?: AssignmentSummary | null;
  approvals?: ApprovalEntry[];
  submitted_at: string | null;
  completed_at: string | null;
  cancelled_at: string | null;
  created_at: string;
  updated_at: string;
  limits?: LimitResult;
  letter?: { id: number; title: string; version: number; created_at: string; download_url: string } | null;
  edo_letter?: EdoLetter | null;
  available_actions?: WorkflowAction[];
  can?: { update: boolean; delete: boolean; reserve: boolean; stock_check: boolean; attach: boolean; comment: boolean; exceed_limit: boolean };
}

export interface StockCheckResult {
  catalog_item_id: number | null;
  warehouses: { warehouse_id: number; warehouse: string; quantity: string; reserved_quantity: string; available_quantity: string }[];
  total_available: string;
  checked_at: string | null;
}

export interface SimilarStockRow {
  catalog_item_id: number;
  code: string | null;
  name: string;
  unit: string | null;
  unit_id: number;
  warehouse_id: number;
  warehouse: string;
  available_quantity: string;
  score: number;
  same_unit: boolean;
}

export interface SimilarStockResult {
  query: string;
  results: SimilarStockRow[];
}

export interface InboxRow {
  type: 'purchase_request' | 'annual_plan';
  type_label: string;
  id: number;
  number: string;
  title: string;
  status: string;
  status_label: string;
  status_color: string;
  organization: string | null;
  department: string | null;
  author: string | null;
  amount: string;
  currency: string;
  exceeds_limit: boolean;
  submitted_at: string | null;
  waiting_since: string | null;
  url: string;
}

export interface WorkflowTransitionSetting {
  id: number;
  entity: string;
  from_status: string;
  action: string;
  to_status: string;
  permission: string | null;
  label: string;
  is_active: boolean;
  requires_comment: boolean;
  can_deactivate: boolean;
}

export interface RequestStatusSetting {
  code: string;
  name: string;
  color: string;
  sort_order: number;
  is_final: boolean;
}

export interface ProcurementStage {
  id: number;
  procurement_assignment_id: number;
  template_id: number | null;
  name: string;
  sort_order: number;
  status: 'pending' | 'in_progress' | 'completed' | 'skipped';
  status_label: string;
  is_done: boolean;
  started_at: string | null;
  planned_end_date: string | null;
  actual_end_date: string | null;
  delay_days: number;
  is_overdue: boolean;
  responsible?: UserRef | null;
  responsible_id: number | null;
  comment: string | null;
  attachments_count?: number;
  comments_count?: number;
  updated_at: string;
}

export interface ProcurementStageLog {
  id: number;
  action: 'status_changed' | 'updated';
  old_status: string | null;
  new_status: string | null;
  old_status_label: string | null;
  new_status_label: string | null;
  changes: Record<string, [unknown, unknown]> | null;
  comment: string | null;
  user?: UserRef | null;
  created_at: string;
}

export interface ProcurementAssignment {
  id: number;
  number: string;
  status: 'new' | 'accepted' | 'in_progress' | 'completed' | 'cancelled';
  status_label: string;
  is_final: boolean;
  letter_number: string | null;
  letter_date: string | null;
  due_date: string | null;
  delay_days: number;
  is_overdue: boolean;
  total_amount: string;
  currency: string;
  ssc_organization?: { id: number; name: string } | null;
  responsible?: UserRef | null;
  acceptor?: UserRef | null;
  accepted_at: string | null;
  completed_at: string | null;
  stages_total?: number;
  stages_done?: number;
  stages_overdue?: number;
  current_stage?: string | null;
  request?: {
    id: number;
    number: string;
    title: string;
    justification: string;
    status: string;
    status_label: string;
    status_color: string;
    request_date: string | null;
    needed_by: string | null;
    total_amount: string;
    purchase_amount: string;
    organization: { id: number; name: string } | null;
    department: { id: number; name: string } | null;
    requester: UserRef | null;
  };
  stages?: ProcurementStage[];
  letter?: { id: number; title: string; version: number; download_url: string; created_at: string } | null;
  edo_letter?: EdoLetter | null;
  can?: {
    accept: boolean;
    return: boolean;
    change_responsible: boolean;
    manage: boolean;
    complete: boolean;
    regenerate_letter: boolean;
    attach: boolean;
    comment: boolean;
    view_request: boolean;
  };
  created_at: string;
}

export interface StageTemplate {
  id: number;
  name: string;
  sort_order: number;
  default_duration_days: number;
  is_active: boolean;
}

export interface SscUser {
  id: number;
  name: string;
  position: string | null;
  organization: string | null;
}

// ---- Phase 7: dashboard, hisobotlar, bildirishnomalar ----

export interface DashboardKpi {
  plans_count?: number;
  plans_amount?: string;
  plans_approved_amount?: string;
  requests_total?: number;
  requests_amount?: string;
  requests_in_approval?: number;
  requests_awaiting_edo_letter?: number;
  requests_completed?: number;
  assignments_sent?: number;
  assignments_new?: number;
  assignments_in_progress?: number;
  assignments_completed?: number;
  assignments_overdue?: number;
  stock_positions?: number;
  stock_warehouses?: number;
  stock_value?: string;
  stock_unpriced?: number;
}

export interface DashboardOverdueItem {
  id: number;
  number: string;
  request_number: string | null;
  title: string | null;
  organization: string | null;
  responsible: string | null;
  due_date: string | null;
  overdue_stage: string | null;
  delay_days: number;
}

export interface DashboardData {
  year: number | null;
  today: string;
  sections: { plans: boolean; requests: boolean; procurement: boolean; stock: boolean };
  kpi: DashboardKpi;
  charts: {
    requests_by_month?: { month: number; count: number; amount: string }[];
    requests_by_status?: { status: string; label: string; color: string; count: number }[];
    amount_by_organization?: { organization_id: number; name: string; plan_amount: string | null; request_amount: string | null }[];
    deadlines?: {
      warning_days: number;
      buckets: { key: 'on_time' | 'due_soon' | 'overdue' | 'completed_on_time' | 'completed_late'; count: number }[];
      overdue: DashboardOverdueItem[];
    };
  };
}

export type ReportFilterKey = 'year' | 'date_range' | 'organization' | 'department' | 'category' | 'status' | 'assignment_status' | 'ssc_organization' | 'warehouse';

export interface ReportMeta {
  key: string;
  title: string;
  description: string;
  filters: ReportFilterKey[];
}

export type ReportColumnType = 'text' | 'date' | 'datetime' | 'money' | 'qty' | 'int' | 'year' | 'percent' | 'badge';

export interface ReportColumn {
  key: string;
  label: string;
  type: ReportColumnType;
  sum?: boolean;
  link?: string;
  /** Excel kengligi (belgi) — UI’da minimal kenglik */
  width?: number;
}

export type ReportRow = Record<string, unknown>;

export interface ReportData {
  report: ReportMeta;
  columns: ReportColumn[];
  rows: ReportRow[];
  totals: ReportRow;
  meta: { current_page: number; per_page: number; total: number; last_page: number; filters: Record<string, unknown>; generated_at: string };
}

export interface AppNotification {
  id: string;
  event: string;
  title: string;
  body: string | null;
  number: string | null;
  subject_title: string | null;
  status_label: string | null;
  actor: string | null;
  comment: string | null;
  link: string | null;
  read_at: string | null;
  created_at: string;
}

export interface NotificationPreference {
  event: string;
  label: string;
  via_database: boolean;
  via_telegram: boolean;
}

export interface TelegramStatus {
  configured: boolean;
  enabled: boolean;
  bot_username: string | null;
  linked: boolean;
  active: boolean;
  username: string | null;
  linked_at: string | null;
  code?: string;
  deep_link?: string;
  expires_at?: string;
}

export interface AuditEntry extends ActivityEntry {
  context_type: string | null;
  context_id: number | null;
}

export interface AuditActionGroup {
  group: string;
  actions: { value: string; label: string }[];
}
