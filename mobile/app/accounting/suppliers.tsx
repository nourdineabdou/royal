import Ionicons from '@expo/vector-icons/Ionicons';
import { Stack, useFocusEffect } from 'expo-router';
import { useCallback, useMemo, useState } from 'react';
import { FlatList, Linking, Pressable, RefreshControl, StyleSheet, Text, View } from 'react-native';
import { money } from '@/components/PurchaseCards';
import { Empty, Field, Loading, Notice } from '@/components/ui';
import { api } from '@/lib/api';
import { colors, radius } from '@/lib/theme';
import type { SupplierBalance } from '@/lib/types';

/** Ce qu'on doit à chaque fournisseur (commandes reçues ou en cours), le plus gros solde en premier. */
export default function SupplierBalances() {
  const [data, setData] = useState<{ total_due: number; suppliers: SupplierBalance[] } | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [refreshing, setRefreshing] = useState(false);
  const [q, setQ] = useState('');

  const load = useCallback(async () => {
    try { setData(await api('/accounting/supplier-balances')); setError(null); } catch (e: any) { setError(e.message); }
  }, []);
  useFocusEffect(useCallback(() => { load(); }, [load]));

  const list = useMemo(() => (data?.suppliers ?? []).filter(s => !q.trim() || s.name.toLowerCase().includes(q.trim().toLowerCase())), [data, q]);

  return (
    <>
      <Stack.Screen options={{ title: 'Soldes fournisseurs', headerStyle: { backgroundColor: '#0891B2' } }} />
      {!data && !error ? <Loading /> : (
        <FlatList
          data={list}
          keyExtractor={s => String(s.id)}
          keyboardShouldPersistTaps="handled"
          contentContainerStyle={{ padding: 12, gap: 8, paddingBottom: 40 }}
          refreshControl={<RefreshControl refreshing={refreshing} onRefresh={async () => { setRefreshing(true); await load(); setRefreshing(false); }} />}
          ListHeaderComponent={
            <View style={{ gap: 8, marginBottom: 4 }}>
              {error && <Notice kind="error" text={error} />}
              <View style={st.total}>
                <Text style={st.totalLabel}>Total dû aux fournisseurs</Text>
                <Text style={st.totalValue}>{money(data?.total_due ?? 0)}</Text>
              </View>
              <Field value={q} onChangeText={setQ} placeholder="Chercher un fournisseur" returnKeyType="search" />
            </View>
          }
          ListEmptyComponent={<Empty icon="business-outline" title="Aucun fournisseur" />}
          renderItem={({ item: s }) => {
            const ratio = s.invoiced > 0 ? Math.min(1, s.paid / s.invoiced) : 1;
            return (
              <View style={st.card}>
                <View style={st.row}>
                  <Text style={st.name} numberOfLines={1}>{s.name}</Text>
                  <Text style={[st.due, { color: s.due > 0 ? colors.danger : colors.success }]}>{s.due > 0 ? money(s.due) : 'À jour'}</Text>
                </View>
                <View style={st.bar}><View style={[st.fill, { width: `${ratio * 100}%` }]} /></View>
                <View style={st.row}>
                  <Text style={st.meta}>{s.orders} commande(s) · payé {money(s.paid)} / {money(s.invoiced)}</Text>
                  {s.phone ? (
                    <Pressable hitSlop={10} onPress={() => Linking.openURL(`tel:${s.phone}`)} style={st.call}>
                      <Ionicons name="call" size={16} color="#0891B2" />
                      <Text style={st.callText}>{s.phone}</Text>
                    </Pressable>
                  ) : null}
                </View>
              </View>
            );
          }}
        />
      )}
    </>
  );
}

const st = StyleSheet.create({
  total: { backgroundColor: '#0891B2', borderRadius: radius.lg, padding: 16 },
  totalLabel: { color: '#CFFAFE', fontSize: 13, fontWeight: '700' },
  totalValue: { color: '#fff', fontSize: 26, fontWeight: '900', marginTop: 2 },
  card: { backgroundColor: '#fff', borderRadius: radius.lg, padding: 14, borderWidth: 1, borderColor: colors.border, gap: 8 },
  row: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  name: { fontSize: 16, fontWeight: '800', color: colors.text, flex: 1 },
  due: { fontSize: 17, fontWeight: '900' },
  bar: { height: 6, borderRadius: 3, backgroundColor: colors.dangerSoft, overflow: 'hidden' },
  fill: { height: 6, backgroundColor: colors.success },
  meta: { fontSize: 12, color: colors.muted, flexShrink: 1 },
  call: { flexDirection: 'row', alignItems: 'center', gap: 4 },
  callText: { color: '#0891B2', fontWeight: '700', fontSize: 13 },
});
