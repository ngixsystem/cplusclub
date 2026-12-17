/** Quote (КП) statuses shared by the sales pages. */
export const STATUSES: Record<string, { label: string; tone: string }> = {
  sent: { label: 'Отправлено', tone: '' },
  viewed: { label: 'Клиент открыл', tone: 'info' },
  questions: { label: 'Есть вопросы', tone: 'warning' },
  accepted: { label: 'Согласовано', tone: 'success' },
  lost: { label: 'Отказ', tone: 'danger' },
};
export const statusOf = (s: string) => STATUSES[s] ?? { label: s, tone: '' };

export type Line = { code: string; category: string; name: string; unit: string; qty: number; currency: 'usd' | 'uzs'; unit_price: number; list_usd: number; sum_usd: number; sum_uzs: number;
  sub_off: number; free: string | null; notes: string[]; note: string | null; from: boolean };
export type QuoteResult = { rate: number; pcs: number; city: string; tariff: { code: string; name: string; base_usd: number; per_pc_usd: number; features: string[] } | null;
  discount: number; discount_scope: string; subscriber_pct: number; lines: Line[];
  totals: { monthly_list: number; monthly_off: number; monthly: number; monthly_uzs: number; once_list: number; once_benefits: number; once_seller_off: number; once: number; once_uzs: number; first: number; first_uzs: number; saved: number; has_from: boolean } };
export type Quote = { id: number; number: string; client_name: string; contact_name: string | null; phone: string | null; comment: string | null; status: string;
  created_at: string; valid_until: string; viewed_at: string | null; answered_at: string | null; client_answer: string | null; result: QuoteResult; terms: string[]; categories: Record<string, string> };

export const usd = (v: number) => '$' + v.toLocaleString('ru-RU', { minimumFractionDigits: v % 1 ? 2 : 0, maximumFractionDigits: 2 });
export const uzs = (v: number) => Math.round(v).toLocaleString('ru-RU') + ' сум';
