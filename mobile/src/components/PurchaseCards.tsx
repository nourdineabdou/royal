import Ionicons from '@expo/vector-icons/Ionicons';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { fmtDate } from '@/lib/format';
import { colors, radius } from '@/lib/theme';
import type { InvoiceState, RegisterStatus, PoStatus, PoSummary, PrStatus, PrSummary, ReceiptSummary } from '@/lib/types';
import { Badge } from './ui';

export const PO_COLORS: Record<PoStatus, [string, string]> = {
  pending: ['#A16207', '#FEF9C3'],
  ordered: ['#1D4ED8', '#DBEAFE'],
  partial: ['#B45309', '#FEF3C7'],
  received: ['#047857', '#D1FAE5'],
  cancelled: ['#B91C1C', '#FEE2E2'],
};

export const PR_COLORS: Record<PrStatus, [string, string]> = {
  draft: ['#475569', '#F1F5F9'],
  pending: ['#B45309', '#FEF3C7'],
  to_validate: ['#6D28D9', '#EDE9FE'],
  approved: ['#0369A1', '#E0F2FE'],
  partially_ordered: ['#1D4ED8', '#DBEAFE'],
  ordered: ['#047857', '#D1FAE5'],
  rejected: ['#B91C1C', '#FEE2E2'],
  cancelled: ['#B91C1C', '#FEE2E2'],
};

export const money = (n: number) => `${Math.round(n).toLocaleString('fr-FR').replace(/ | /g, ' ')} MRU`;

/** Bon de commande dans une liste. */
export function PoCard({ po, onPress, highlight }: { po: PoSummary; onPress: () => void; highlight?: boolean }) {
  const [fg, bg] = PO_COLORS[po.status] ?? PO_COLORS.pending;
  return (
    <Pressable onPress={onPress} style={({ pressed }) => [st.card, highlight && st.hl, pressed && { opacity: 0.8 }]}>
      <View style={st.top}>
        <Text style={st.ref}>{po.reference}</Text>
        <Badge text={po.status_label} color={fg} bg={bg} />
      </View>
      <Text style={st.line}><Ionicons name="business-outline" size={14} /> {po.supplier ?? 'Fournisseur à préciser'}</Text>
      <View style={st.bottom}>
        <Text style={st.meta} numberOfLines={1}>
          {po.items_count} produit(s){po.total > 0 ? ` · ${money(po.total)}` : ''}{po.request ? ` · ${po.request}` : ''}
        </Text>
        <Text style={st.meta}>{po.date ? fmtDate(po.date) : ''}</Text>
      </View>
    </Pressable>
  );
}

/** Demande d'achat dans une liste. */
export function PrCard({ pr, onPress, highlight }: { pr: PrSummary; onPress: () => void; highlight?: boolean }) {
  const [fg, bg] = PR_COLORS[pr.status] ?? PR_COLORS.draft;
  return (
    <Pressable onPress={onPress} style={({ pressed }) => [st.card, highlight && st.hl, pressed && { opacity: 0.8 }]}>
      <View style={st.top}>
        <Text style={st.ref}>{pr.reference}</Text>
        <Badge text={pr.status_label} color={fg} bg={bg} />
      </View>
      <View style={st.bottom}>
        <Text style={st.meta} numberOfLines={1}>
          {pr.items_count} produit(s){pr.by ? ` · par ${pr.by}` : ''}{pr.orders_count ? ` · ${pr.orders_count} BC` : ''}
        </Text>
        <Text style={st.meta}>{pr.date ? fmtDate(pr.date) : ''}</Text>
      </View>
    </Pressable>
  );
}

/** Réception (BL) dans l'historique. */
export function ReceiptCard({ r, onPress }: { r: ReceiptSummary; onPress: () => void }) {
  return (
    <Pressable onPress={onPress} style={({ pressed }) => [st.card, pressed && { opacity: 0.8 }]}>
      <View style={st.top}>
        <Text style={st.ref}>{r.reference}</Text>
        <Badge text={r.direct ? 'Directe' : (r.order ?? 'BC')} color={r.direct ? colors.purchases : colors.primaryDark} bg={r.direct ? '#FFEDD5' : colors.primarySoft} />
      </View>
      <Text style={st.line}><Ionicons name="business-outline" size={14} /> {r.supplier ?? '—'}{r.stock ? `  →  ${r.stock}` : ''}</Text>
      <View style={st.bottom}>
        <Text style={st.meta} numberOfLines={1}>{r.items_count} produit(s){r.bl ? ` · BL ${r.bl}` : ''}{r.by ? ` · ${r.by}` : ''}</Text>
        <Text style={st.meta}>{r.date ? fmtDate(r.date) : ''}</Text>
      </View>
    </Pressable>
  );
}

const st = StyleSheet.create({
  card: { backgroundColor: '#fff', borderRadius: radius.lg, padding: 14, borderWidth: 1, borderColor: colors.border, gap: 6 },
  hl: { borderColor: '#FDBA74', borderWidth: 2 },
  top: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  ref: { fontSize: 16, fontWeight: '800', color: colors.text, flexShrink: 1 },
  line: { fontSize: 14, fontWeight: '600', color: colors.muted },
  bottom: { flexDirection: 'row', justifyContent: 'space-between', gap: 8 },
  meta: { fontSize: 12, color: colors.faint, flexShrink: 1 },
});

export const INVOICE_COLORS: Record<InvoiceState, [string, string]> = {
  to_check: ['#B45309', '#FEF3C7'],
  to_pay: ['#B91C1C', '#FEE2E2'],
  paid: ['#047857', '#D1FAE5'],
  waiting: ['#475569', '#F1F5F9'],
};

export const REGISTER_COLORS: Record<RegisterStatus, [string, string]> = {
  open: ['#1D4ED8', '#DBEAFE'],
  closed: ['#B45309', '#FEF3C7'],
  validated: ['#047857', '#D1FAE5'],
};
