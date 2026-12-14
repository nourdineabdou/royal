import { Stack, useFocusEffect, useRouter } from 'expo-router';
import { useCallback, useRef, useState } from 'react';
import { ActivityIndicator, FlatList, RefreshControl, StyleSheet, View } from 'react-native';
import { Chips } from '@/components/Chips';
import { PoCard } from '@/components/PurchaseCards';
import { Empty, Loading, Notice } from '@/components/ui';
import { api } from '@/lib/api';
import { colors } from '@/lib/theme';
import type { Paged, PoSummary } from '@/lib/types';

const FILTERS = [
  { key: 'to_confirm', label: 'À confirmer', urgent: true },
  { key: 'to_receive', label: 'À recevoir' },
  { key: 'to_check', label: 'Facture à contrôler' },
  { key: 'to_pay', label: 'À payer' },
  { key: 'all', label: 'Toutes' },
];

/** Bons de commande, filtrés par ce qui attend une action. */
export default function Orders() {
  const router = useRouter();
  const [filter, setFilter] = useState('to_confirm');
  const first = useRef(true);
  const [list, setList] = useState<PoSummary[] | null>(null);
  const [counts, setCounts] = useState<Record<string, number>>({});
  const [next, setNext] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [refreshing, setRefreshing] = useState(false);
  const [more, setMore] = useState(false);
  const req = useRef(0);

  const load = useCallback(async (f: string, page = 1) => {
    const id = ++req.current;
    try {
      const r = await api<Paged<PoSummary>>(`/purchases/orders?todo=${f}&page=${page}`);
      if (id !== req.current) return;
      // Premier affichage : « À confirmer » s'il y en a, sinon « Toutes »
      if (first.current) {
        first.current = false;
        if (!r.counts.to_confirm && f === 'to_confirm') { setFilter('all'); return; }
      }
      setCounts(r.counts);
      setList(old => page === 1 ? r.data : [...(old ?? []), ...r.data]);
      setNext(r.next_page);
      setError(null);
    } catch (e: any) { setError(e.message); }
  }, []);

  useFocusEffect(useCallback(() => { load(filter); }, [load, filter]));

  const change = (k: string) => { setFilter(k); setList(null); };

  return (
    <>
      <Stack.Screen options={{ title: 'Bons de commande', headerStyle: { backgroundColor: colors.accounting } }} />
      <View style={st.tabs}>
        <Chips big color={colors.accounting} value={filter} onChange={k => change(String(k))}
          items={FILTERS.map(f => ({ ...f, count: f.key === 'all' ? null : counts[f.key] }))} />
      </View>
      {error && <View style={{ paddingHorizontal: 12 }}><Notice kind="error" text={error} /></View>}
      {!list && !error ? <Loading /> : (
        <FlatList
          data={list ?? []}
          keyExtractor={o => String(o.id)}
          contentContainerStyle={{ padding: 12, gap: 10, paddingBottom: 40 }}
          refreshControl={<RefreshControl refreshing={refreshing} onRefresh={async () => { setRefreshing(true); await load(filter); setRefreshing(false); }} />}
          ListEmptyComponent={<Empty icon="receipt-outline" title="Aucune commande ici" />}
          onEndReachedThreshold={0.4}
          onEndReached={async () => {
            if (!next || more) return;
            setMore(true); await load(filter, next); setMore(false);
          }}
          ListFooterComponent={more ? <ActivityIndicator color={colors.accounting} style={{ margin: 16 }} /> : undefined}
          renderItem={({ item }) => (
            <PoCard po={item} highlight={item.status === 'pending'} onPress={() => router.push({ pathname: '/purchases/orders/[id]', params: { id: String(item.id) } })} />
          )}
        />
      )}
    </>
  );
}

const st = StyleSheet.create({
  tabs: { padding: 12, paddingBottom: 6 },
});
