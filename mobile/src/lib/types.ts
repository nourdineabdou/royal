export type Module = { key: string; title: string; icon: string; color: string; mobile: boolean; allowed: boolean };

export type User = {
  id: number;
  name: string;
  username: string | null;
  email: string | null;
  roles: string[];
  must_change_password: boolean;
  modules: Module[];
  can: Record<string, boolean>;
};

export type Pack = {
  id: number;
  packaging_id: number;
  variant: number | null;
  brand: string | null;
  level: 'outer' | 'inner' | null;
  inner: { name: string; qty: number } | null;
  name: string;
  qty: number;            // contenance en unité de base
  barcode: string | null;
  breakdown: string | null;
};

export type CatalogProduct = {
  id: number;
  name: string;
  brand: string | null;
  ref: string | null;
  unit: string;
  unit_name: string;
  bulk: boolean;
  variants: number;
  summary: string | null;
  packagings: Pack[];
};

export type StockSummary = { id: number; name: string; location: string | null; module: string | null; products: number; reference: boolean };

export type StockLine = {
  product_id: number; name: string; unit: string; qty: number; qty_label: string;
  breakdown: string; min_label: string | null; low: boolean;
};

export type Movement = {
  id: number; date: string; type: 'in' | 'out'; product: string; qty_label: string;
  origin: string; user: string | null; notes: string | null;
};

export type KrStatus = 'pending' | 'to_approve' | 'prepared' | 'validated' | 'cancelled';

export type KrSummary = {
  id: number; reference: string; status: KrStatus; status_label: string; prepared: boolean;
  kitchen: string; needed_on: string | null; created_at: string;
  requester: string | null; preparer: string | null; receiver: string | null; stock: string | null;
  summary: string; lines: number; contest_note: string | null; bs_number: string | null;
};

export type KrItem = {
  id: number; product_id: number; name: string; unit: string;
  requested: number; requested_label: string; delivered: number | null; delivered_label: string | null;
  sites: { site: string; label: string }[];
};

export type Option = { id: number; name: string };

export type KrDetail = KrSummary & {
  notes: string | null; approver: string | null; validator: string | null; validated_at: string | null;
  items: KrItem[];
  actions: { take: boolean; contest: boolean; prepare: boolean; approve: boolean; cancel: boolean };
  sites?: Option[];
  prepare?: { stocks: Option[]; available: Record<string, Record<string, number>>; default_stock: number | null; cooks: Option[]; default_receiver: number | null };
  approve?: { column: 'requested' | 'delivered'; lines: Record<string, { in_stock: number; reserved: number }> };
};

export type KitchenOverview = {
  threshold: string;
  to_confirm?: KrSummary[]; mine?: KrSummary[]; history?: KrSummary[];
  store?: { pending: KrSummary[]; prepared: KrSummary[]; validated: KrSummary[] };
  to_approve?: KrSummary[];
};

// ─── Achats ───────────────────────────────────────────────────────────────
export type PurchaseOverview = {
  to_receive: number | null; to_confirm: number | null; to_approve: number | null;
  to_validate: number | null; to_order: number | null; ruptures: number | null;
};

export type PoStatus = 'pending' | 'ordered' | 'partial' | 'received' | 'cancelled';

export type PoSummary = {
  id: number; reference: string; supplier: string | null; status: PoStatus; status_label: string;
  origin: string | null; request: string | null; request_id: number | null; items_count: number;
  total: number; payment_status: string | null; date: string | null;
};

export type PoDetail = PoSummary & {
  remaining_amount: number; paid_amount: number; invoice_validated: boolean; missing_prices: boolean;
  lines: { id: number; product: string; qty_label: string; base_label: string | null; received_label: string | null; done: boolean; price: number | null; total: number | null }[];
  receipts: { id: number; reference: string; stock: string | null; by: string | null; date: string | null; bl: string | null; lines: string[] }[];
  actions: { confirm: boolean; cancel: boolean; receive: boolean; validate_invoice: boolean };
};

export type ReceiptSummary = {
  id: number; reference: string; order_id: number; order: string | null; direct: boolean; supplier: string | null;
  stock: string | null; items_count: number; by: string | null; date: string | null; bl: string | null;
};

export type Expected = {
  product_id: number; name: string; unit: string; ordered: number; received: number; remaining: number;
  label: string; primary_pp: number | null; ordered_label: string; received_label: string; remaining_label: string;
};

export type ReceptionForm = {
  order: { id: number; reference: string; supplier_id: number | null; supplier: string | null; expected: Expected[] } | null;
  stocks: Option[]; default_stock: number | null; suppliers: Option[];
};

export type PrStatus = 'draft' | 'pending' | 'to_validate' | 'approved' | 'partially_ordered' | 'ordered' | 'rejected' | 'cancelled';

export type PrSummary = {
  id: number; reference: string; status: PrStatus; status_label: string; by: string | null;
  items_count: number; orders_count: number; date: string | null;
};

export type PrDetail = PrSummary & {
  notes: string | null; auto: boolean; next_step: string | null;
  approved_by: string | null; approved_at: string | null; validated_by: string | null; validated_at: string | null;
  rejected_by: string | null; rejection_reason: string | null;
  items: { product: string; qty_label: string; breakdown: string | null; ordered_label: string | null; notes: string | null }[];
  orders: { id: number; reference: string; supplier: string | null; status: PoStatus; status_label: string }[];
  actions: { approve: boolean; validate: boolean; reject: boolean };
};

export type RuptureAlert = {
  product_id: number; name: string; level: 'rupture' | 'below'; total_label: string; min_label: string;
  incoming_label: string | null; needs_order: boolean; suggested: number; suggested_label: string;
};

export type Paged<T> = { data: T[]; next_page: number | null; counts: Record<string, number> };

// ─── Comptabilité ─────────────────────────────────────────────────────────
export type AccountingOverview = {
  books: boolean; expenses_month: number | null; invoices_to_check: number | null; invoices_to_pay: number | null;
  amount_to_pay: number | null; supplier_debt: number | null; registers_open: number; registers_to_validate: number;
};

export type InvoiceState = 'paid' | 'to_pay' | 'to_check' | 'waiting';

export type InvoiceSummary = {
  id: number; reference: string; supplier: string | null; status_label: string; state: InvoiceState; state_label: string;
  total: number; paid: number; remaining: number; date: string | null;
};

export type InvoiceDetail = InvoiceSummary & {
  validated_by: string | null; validated_at: string | null; blocker: string | null;
  lines: { product: string; qty_label: string; received: string | null; price: number | null; total: number | null }[];
  payments: { id: number; amount: number; type: string | null; date: string | null }[];
  payment_types: Option[];
  actions: { validate: boolean; pay: boolean };
};

export type SupplierBalance = { id: number; name: string; phone: string | null; orders: number; invoiced: number; paid: number; due: number };

export type ExpenseItem = { id: number; type: string | null; amount: number; method: string | null; date: string | null; notes: string | null; by: string | null };
export type ExpenseType = { id: number; name: string; is_fixed_amount: boolean; fixed_amount: string | number | null };
export type ExpensesPage = { month_total: number; types: ExpenseType[]; payment_types: Option[]; data: ExpenseItem[]; next_page: number | null };

export type RegisterStatus = 'open' | 'closed' | 'validated';
export type RegisterSummary = {
  id: number; label: string; module: string | null; shift: string | null; cashier: string | null; status: RegisterStatus; status_label: string;
  opened_at: string | null; closed_at: string | null; validated_by: string | null; opening_balance: number; closing_balance: number | null; collected: number;
};
export type RegisterDetail = RegisterSummary & {
  by_type: { name: string; count: number; total: number }[]; expected: number; difference: number | null;
  declared_excess: number | null; note: string | null; actions: { validate: boolean };
};
