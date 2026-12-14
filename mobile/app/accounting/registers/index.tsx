import { Stack, useRouter } from 'expo-router';
import { useState } from 'react';
import { ActivityIndicator, FlatList, Pressable, RefreshControl, StyleSheet, Text, View } from 'react-native';
import { Chips } from '@/components/Chips';
import { money, REGISTER_COLORS } from '@/components/PurchaseCards';
import { Badge, Empty, Loading, Notice } from '@/components/ui';
import { fmtDate } from '@/lib/format';
import { colors, radius } from '@/lib/theme';
import type { RegisterSummary } from '@/lib/types';
import { usePaged } from '@/lib/usePaged';


/** Sessions de caisse : fermées (à valider), ouvertes, validées. */
export default function Registers() {
  const router = useRouter();
  const [status, setStatus] = useState('closed');
  const p = usePaged<RegisterSummary, { data: RegisterSummary[]; next_page: number | null; counts: Record<string, number> }>(
    `/accounting/registers${status === 'all' ? '' : `?status=${status}`}`);
  const counts = p.last?.counts ?? {};

  return (
    <>
      <Stack.Screen options={{ title: 'Caisses', headerStyle: { backgroundColor: colors.success } }} />
      <View style={st.tabs}>
        <Chips big color={colors.success} value={status} onChange={k => { setStatus(String(k)); p.reset(); }} items={[
          { key: 'closed', label: 'À valider', count: counts.closed, urgent: true },
          { key: 'open', label: 'Ouvertes', count: counts.open },
          { key: 'validated', label: 'Validées' },
          { key: 'all', label: 'Toutes' },
        ]} />
      </View>
      {p.error && <View style={{ paddingHorizontal: 12 }}><Notice kind="error" text={p.error} /></View>}
      {!p.items && !p.error ? <Loading /> : (
        <FlatList
          data={p.items ?? []}
          keyExtractor={r => String(r.id)}
          contentContainerStyle={{ padding: 12, gap: 10, paddingBottom: 40 }}
          refreshControl={<RefreshControl refreshing={p.refreshing} onRefresh={p.refresh} />}
          onEndReachedThreshold={0.4}
          onEndReached={p.more}
          ListFooterComponent={p.loadingMore ? <ActivityIndicator color={colors.success} style={{ margin: 16 }} /> : undefined}
          ListEmptyComponent={<Empty icon="cash-outline" title="Aucune caisse ici" />}
          renderItem={({ item: r }) => {
            const [fg, bg] = REGISTER_COLORS[r.status] ?? REGISTER_COLORS.open;
            return (
              <Pressable onPress={() => router.push({ pathname: '/accounting/registers/[id]', params: { id: String(r.id) } })}
                style={({ pressed }) => [st.card, r.status === 'closed' && st.hl, pressed && { opacity: 0.8 }]}>
                <View style={st.top}>
                  <Text style={st.label} numberOfLines={1}>{r.label}</Text>
                  <Badge text={r.status_label} color={fg} bg={bg} />
                </View>
                <Text style={st.meta}>{[r.cashier, r.shift, r.opened_at && `ouverte ${fmtDate(r.opened_at)}`].filter(Boolean).join(' · ')}</Text>
                <View style={st.top}>
                  <Text style={st.meta}>Fond de caisse {money(r.opening_balance)}</Text>
                  <Text style={st.amount}>{money(r.collected)}</Text>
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
  hl: { borderColor: '#FCD34D', borderWidth: 2 },
  top: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  label: { fontSize: 16, fontWeight: '800', color: colors.text, flexShrink: 1 },
  meta: { fontSize: 12, color: colors.muted, flexShrink: 1 },
  amount: { fontSize: 17, fontWeight: '900', color: colors.text },
});
