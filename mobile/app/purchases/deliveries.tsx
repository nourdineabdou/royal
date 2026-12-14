import Ionicons from '@expo/vector-icons/Ionicons';
import { Stack, useFocusEffect, useRouter } from 'expo-router';
import { useCallback, useState } from 'react';
import { FlatList, Pressable, RefreshControl, StyleSheet, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { Chips } from '@/components/Chips';
import { PoCard, ReceiptCard } from '@/components/PurchaseCards';
import { Empty, Loading, Notice } from '@/components/ui';
import { api } from '@/lib/api';
import { colors, radius } from '@/lib/theme';
import type { PoSummary, ReceiptSummary } from '@/lib/types';

type Data = { to_receive: PoSummary[]; to_confirm: PoSummary[]; receipts: ReceiptSummary[] };
type Tab = 'receive' | 'confirm' | 'history';

/** Livraisons : commandes à réceptionner, commandes pas encore confirmées, dernières réceptions. */
export default function Deliveries() {
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const [data, setData] = useState<Data | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [tab, setTab] = useState<Tab>('receive');
  const [refreshing, setRefreshing] = useState(false);

  const load = useCallback(async () => {
    try { setData(await api<Data>('/purchases/deliveries')); setError(null); } catch (e: any) { setError(e.message); }
  }, []);
  useFocusEffect(useCallback(() => { load(); }, [load]));

  const openOrder = (id: number) => router.push({ pathname: '/purchases/orders/[id]', params: { id: String(id) } });
  const refresh = <RefreshControl refreshing={refreshing} onRefresh={async () => { setRefreshing(true); await load(); setRefreshing(false); }} />;

  return (
    <>
      <Stack.Screen options={{ title: 'Livraisons', headerStyle: { backgroundColor: colors.stock } }} />
      {!data && !error ? <Loading /> : (
        <View style={{ flex: 1 }}>
          <View style={st.tabs}>
            <Chips big color={colors.stock} value={tab} onChange={k => setTab(k as Tab)} items={[
              { key: 'receive', label: 'À réceptionner', count: data?.to_receive.length, urgent: true },
              { key: 'confirm', label: 'Pas encore confirmées', count: data?.to_confirm.length },
              { key: 'history', label: 'Dernières réceptions' },
            ]} />
          </View>
          {error && <View style={{ paddingHorizontal: 12 }}><Notice kind="error" text={error} /></View>}

          {tab === 'history' ? (
            <FlatList
              data={data?.receipts ?? []}
              keyExtractor={r => String(r.id)}
              contentContainerStyle={st.list}
              refreshControl={refresh}
              ListEmptyComponent={<Empty icon="cube-outline" title="Aucune réception pour l'instant" />}
              renderItem={({ item }) => <ReceiptCard r={item} onPress={() => openOrder(item.order_id)} />}
            />
          ) : (
            <FlatList
              data={(tab === 'receive' ? data?.to_receive : data?.to_confirm) ?? []}
              keyExtractor={o => String(o.id)}
              contentContainerStyle={st.list}
              refreshControl={refresh}
              ListHeaderComponent={tab === 'confirm' && data?.to_confirm.length
                ? <Notice kind="warning" text="Ces commandes doivent être confirmées par le responsable des achats avant de pouvoir être réceptionnées." />
                : undefined}
              ListEmptyComponent={<Empty icon="checkmark-done-outline" title={tab === 'receive' ? 'Aucune livraison attendue' : 'Aucune commande en attente'}
                text={tab === 'receive' ? 'Pour un achat sans bon de commande (marché…), faites une réception directe.' : undefined} />}
              renderItem={({ item }) => (
                <PoCard po={item} highlight={tab === 'receive'}
                  onPress={() => tab === 'receive'
                    ? router.push({ pathname: '/purchases/receive', params: { order: String(item.id) } })
                    : openOrder(item.id)} />
              )}
            />
          )}

          <View style={[st.fabRow, { bottom: Math.max(insets.bottom, 12) + 4 }]}>
            <Pressable onPress={() => router.push('/purchases/receive')} style={({ pressed }) => [st.fab, pressed && { opacity: 0.85 }]}>
              <Ionicons name="scan" size={22} color="#fff" />
              <Text style={st.fabText}>Réception directe</Text>
            </Pressable>
          </View>
        </View>
      )}
    </>
  );
}

const st = StyleSheet.create({
  tabs: { padding: 12, paddingBottom: 6 },
  list: { padding: 12, gap: 10, paddingBottom: 120 },
  fabRow: { position: 'absolute', left: 16, right: 16, alignItems: 'center' },
  fab: { width: '100%', maxWidth: 360, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, height: 54, borderRadius: radius.xl, backgroundColor: colors.stock, elevation: 4, shadowColor: '#000', shadowOpacity: 0.2, shadowRadius: 8, shadowOffset: { width: 0, height: 3 } },
  fabText: { color: '#fff', fontSize: 16, fontWeight: '800' },
});
