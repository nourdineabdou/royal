import Ionicons from '@expo/vector-icons/Ionicons';
import { Stack, useRouter } from 'expo-router';
import { ActivityIndicator, FlatList, Pressable, RefreshControl, StyleSheet, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { money } from '@/components/PurchaseCards';
import { Empty, Loading, Notice } from '@/components/ui';
import { colors, radius } from '@/lib/theme';
import type { ExpenseItem, ExpensesPage } from '@/lib/types';
import { usePaged } from '@/lib/usePaged';

const dayLabel = (d: string) => new Date(d + 'T12:00:00').toLocaleDateString('fr-FR', { weekday: 'short', day: 'numeric', month: 'short' });

/** Dépenses payées (électricité, loyer, transport…), les plus récentes en premier. */
export default function Expenses() {
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const p = usePaged<ExpenseItem, ExpensesPage>('/accounting/expenses');

  return (
    <>
      <Stack.Screen options={{ title: 'Dépenses', headerStyle: { backgroundColor: colors.purchases } }} />
      {!p.items && !p.error ? <Loading /> : (
        <FlatList
          data={p.items ?? []}
          keyExtractor={e => String(e.id)}
          contentContainerStyle={{ padding: 12, gap: 8, paddingBottom: 120 }}
          refreshControl={<RefreshControl refreshing={p.refreshing} onRefresh={p.refresh} />}
          onEndReachedThreshold={0.4}
          onEndReached={p.more}
          ListHeaderComponent={
            <View style={{ gap: 8, marginBottom: 4 }}>
              {p.error && <Notice kind="error" text={p.error} />}
              <View style={st.total}>
                <Text style={st.totalLabel}>Dépenses du mois</Text>
                <Text style={st.totalValue}>{money(p.last?.month_total ?? 0)}</Text>
              </View>
            </View>
          }
          ListFooterComponent={p.loadingMore ? <ActivityIndicator color={colors.purchases} style={{ margin: 16 }} /> : undefined}
          ListEmptyComponent={<Empty icon="wallet-outline" title="Aucune dépense enregistrée" />}
          renderItem={({ item: e }) => (
            <View style={st.card}>
              <View style={st.icon}><Ionicons name="receipt-outline" size={20} color={colors.purchases} /></View>
              <View style={{ flex: 1 }}>
                <Text style={st.type}>{e.type ?? 'Dépense'}</Text>
                <Text style={st.meta} numberOfLines={2}>{[e.date && dayLabel(e.date), e.method, e.by].filter(Boolean).join(' · ')}</Text>
                {e.notes ? <Text style={st.notes} numberOfLines={2}>{e.notes}</Text> : null}
              </View>
              <Text style={st.amount}>{money(e.amount)}</Text>
            </View>
          )}
        />
      )}
      <View style={[st.fabRow, { bottom: Math.max(insets.bottom, 12) + 4 }]}>
        <Pressable onPress={() => router.push('/accounting/expenses/new')} style={({ pressed }) => [st.fab, pressed && { opacity: 0.85 }]}>
          <Ionicons name="add-circle" size={22} color="#fff" />
          <Text style={st.fabText}>Nouvelle dépense</Text>
        </Pressable>
      </View>
    </>
  );
}

const st = StyleSheet.create({
  total: { backgroundColor: colors.purchases, borderRadius: radius.lg, padding: 16 },
  totalLabel: { color: '#FFEDD5', fontSize: 13, fontWeight: '700' },
  totalValue: { color: '#fff', fontSize: 26, fontWeight: '900', marginTop: 2 },
  card: { flexDirection: 'row', alignItems: 'center', gap: 12, backgroundColor: '#fff', borderRadius: radius.lg, padding: 12, borderWidth: 1, borderColor: colors.border },
  icon: { width: 40, height: 40, borderRadius: 12, backgroundColor: '#FFEDD5', alignItems: 'center', justifyContent: 'center' },
  type: { fontSize: 15, fontWeight: '800', color: colors.text },
  meta: { fontSize: 12, color: colors.muted, marginTop: 1 },
  notes: { fontSize: 13, color: colors.text, marginTop: 2, fontStyle: 'italic' },
  amount: { fontSize: 16, fontWeight: '900', color: colors.text },
  fabRow: { position: 'absolute', left: 16, right: 16, alignItems: 'center' },
  fab: { width: '100%', maxWidth: 360, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, height: 54, borderRadius: radius.xl, backgroundColor: colors.purchases, elevation: 4, shadowColor: '#000', shadowOpacity: 0.2, shadowRadius: 8, shadowOffset: { width: 0, height: 3 } },
  fabText: { color: '#fff', fontSize: 16, fontWeight: '800' },
});
