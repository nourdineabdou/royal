import Ionicons from '@expo/vector-icons/Ionicons';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { fmtDate } from '@/lib/format';
import { colors, radius } from '@/lib/theme';
import type { KrStatus, KrSummary } from '@/lib/types';
import { Badge } from './ui';

export const STATUS_COLORS: Record<KrStatus, [string, string]> = {
  pending: ['#1D4ED8', '#DBEAFE'],
  to_approve: ['#B45309', '#FEF3C7'],
  prepared: ['#7C3AED', '#EDE9FE'],
  validated: ['#047857', '#D1FAE5'],
  cancelled: ['#64748B', '#F1F5F9'],
};

/** Une demande de cuisine dans une liste. */
export function KrCard({ kr, onPress, highlight }: { kr: KrSummary; onPress: () => void; highlight?: boolean }) {
  const [fg, bg] = STATUS_COLORS[kr.status];
  const who = [kr.requester && `Par ${kr.requester}`, kr.receiver && `pour ${kr.receiver}`].filter(Boolean).join(' ');
  return (
    <Pressable onPress={onPress} style={({ pressed }) => [st.card, highlight && st.hl, pressed && { opacity: 0.8 }]}>
      <View style={st.top}>
        <Text style={st.ref}>{kr.reference}</Text>
        <Badge text={kr.status_label} color={fg} bg={bg} />
      </View>
      <Text style={st.kitchen}><Ionicons name="restaurant-outline" size={14} /> {kr.kitchen}{kr.stock ? ` · ${kr.stock}` : ''}</Text>
      <Text style={st.summary} numberOfLines={2}>{kr.summary || `${kr.lines} produit(s)`}</Text>
      <View style={st.bottom}>
        <Text style={st.meta} numberOfLines={1}>{who}</Text>
        <Text style={st.meta}>{kr.created_at ? fmtDate(kr.created_at) : ''}</Text>
      </View>
      {kr.contest_note && kr.status !== 'validated' ? (
        <Text style={st.contest} numberOfLines={2}><Ionicons name="alert-circle" size={13} /> {kr.contest_note}</Text>
      ) : null}
    </Pressable>
  );
}

const st = StyleSheet.create({
  card: { backgroundColor: '#fff', borderRadius: radius.lg, padding: 14, borderWidth: 1, borderColor: colors.border, gap: 6 },
  hl: { borderColor: '#A78BFA', borderWidth: 2 },
  top: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  ref: { fontSize: 16, fontWeight: '800', color: colors.text },
  kitchen: { fontSize: 14, fontWeight: '600', color: colors.muted },
  summary: { fontSize: 15, color: colors.text },
  bottom: { flexDirection: 'row', justifyContent: 'space-between', gap: 8 },
  meta: { fontSize: 12, color: colors.faint, flexShrink: 1 },
  contest: { fontSize: 13, color: colors.danger, fontWeight: '600' },
});
