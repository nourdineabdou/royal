import { Stack, useRouter } from 'expo-router';
import { useState } from 'react';
import { ActivityIndicator, FlatList, Pressable, RefreshControl, StyleSheet, Text, View } from 'react-native';
import { Chips } from '@/components/Chips';
import { money } from '@/components/PurchaseCards';
import { Badge, Empty, Loading, Notice } from '@/components/ui';
import { fmtDate } from '@/lib/format';
import { colors, radius } from '@/lib/theme';
import type { InvoiceState, InvoiceSummary } from '@/lib/types';
import { usePaged } from '@/lib/usePaged';

export const INVOICE_COLORS: Record<InvoiceState, [string, string]> = {
  to_check: ['#B45309', '#FEF3C7'],
  to_pay: ['#B91C1C', '#FEE2E2'],
  paid: ['#047857', '#D1FAE5'],
  waiting: ['#475569', '#F1F5F9'],
};

/** Factures fournisseurs : à contrôler, à payer, payées. */
export default function Invoices() {
  const router = useRouter();
  const [todo, setTodo] = useState('to_check');
  const p = usePaged<InvoiceSummary, { data: InvoiceSummary[]; next_page: number | null; counts: Record<string, number> }>(`/accounting/invoices?todo=${todo}`);
  const counts = p.last?.counts ?? {};

  return (
    <>
      <Stack.Screen options={{ title: 'Factures fournisseurs', headerStyle: { backgroundColor: colors.accounting } }} />
      <View style={st.tabs}>
        <Chips big color={colors.accounting} value={todo} onChange={k => { setTodo(String(k)); p.reset(); }} items={[
          { key: 'to_check', label: 'À contrôler', count: counts.to_check, urgent: true },
          { key: 'to_pay', label: 'À payer', count: counts.to_pay, urgent: true },
          { key: 'paid', label: 'Payées' },
          { key: 'all', label: 'Toutes' },
        ]} />
      </View>
      {p.error && <View style={{ paddingHorizontal: 12 }}><Notice kind="error" text={p.error} /></View>}
      {!p.items && !p.error ? <Loading /> : (
        <FlatList
          data={p.items ?? []}
          keyExtractor={o => String(o.id)}
          contentContainerStyle={{ padding: 12, gap: 10, paddingBottom: 40 }}
          refreshControl={<RefreshControl refreshing={p.refreshing} onRefresh={p.refresh} />}
          onEndReachedThreshold={0.4}
          onEndReached={p.more}
          ListFooterComponent={p.loadingMore ? <ActivityIndicator color={colors.accounting} style={{ margin: 16 }} /> : undefined}
          ListEmptyComponent={<Empty icon="document-text-outline" title="Aucune facture ici" />}
          renderItem={({ item: f }) => {
            const [fg, bg] = INVOICE_COLORS[f.state];
            return (
              <Pressable onPress={() => router.push({ pathname: '/accounting/invoices/[id]', params: { id: String(f.id) } })}
                style={({ pressed }) => [st.card, pressed && { opacity: 0.8 }]}>
                <View style={st.top}>
                  <Text style={st.ref}>{f.reference}</Text>
                  <Badge text={f.state_label} color={fg} bg={bg} />
                </View>
                <Text style={st.supplier}>{f.supplier ?? '—'}</Text>
                <View style={st.top}>
                  <Text style={st.meta}>{f.date ? fmtDate(f.date) : ''} · {f.status_label}</Text>
                  <Text style={[st.amount, f.state === 'to_pay' && { color: colors.danger }]}>
                    {f.state === 'to_pay' && f.paid > 0 ? `reste ${money(f.remaining)}` : money(f.state === 'to_pay' ? f.remaining : f.total)}
                  </Text>
                </View>
              </Pressable>
            );
          }}
        />
      )}
    </>
  );
}

const st = StyleSheet.create({
  tabs: { padding: 12, paddingBottom: 6 },
  card: { backgroundColor: '#fff', borderRadius: radius.lg, padding: 14, borderWidth: 1, borderColor: colors.border, gap: 5 },
  top: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  ref: { fontSize: 16, fontWeight: '800', color: colors.text, flexShrink: 1 },
  supplier: { fontSize: 14, fontWeight: '600', color: colors.muted },
  meta: { fontSize: 12, color: colors.faint, flexShrink: 1 },
  amount: { fontSize: 17, fontWeight: '900', color: colors.text },
});
