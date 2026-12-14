import Ionicons from '@expo/vector-icons/Ionicons';
import { Stack, useFocusEffect, useRouter } from 'expo-router';
import { useCallback, useRef, useState } from 'react';
import { ActivityIndicator, FlatList, Pressable, RefreshControl, StyleSheet, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { Chips } from '@/components/Chips';
import { PrCard } from '@/components/PurchaseCards';
import { Empty, Loading, Notice } from '@/components/ui';
import { api } from '@/lib/api';
import { useSession } from '@/lib/session';
import { colors, radius } from '@/lib/theme';
import type { Paged, PrSummary } from '@/lib/types';

const VIOLET = '#7C3AED';

/** Demandes d'achat : à approuver (acheteur), à valider (responsable), en cours, refusées… */
export default function Requests() {
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const { user } = useSession();
  const can = user?.can ?? {};
  const [filter, setFilter] = useState('open');
  const [list, setList] = useState<PrSummary[] | null>(null);
  const [counts, setCounts] = useState<Record<string, number>>({});
  const [next, setNext] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [refreshing, setRefreshing] = useState(false);
  const [more, setMore] = useState(false);
  const req = useRef(0);
  const first = useRef(true);

  const load = useCallback(async (f: string, page = 1) => {
    const id = ++req.current;
    try {
      const r = await api<Paged<PrSummary>>(`/purchases/requests?status=${f === 'all' ? '' : f}&page=${page}`);
      if (id !== req.current) return;
      // Premier affichage : ce que l'utilisateur doit traiter, s'il y en a
      if (first.current) {
        first.current = false;
        const mine = can['purchases.requests.approve'] && r.counts.pending ? 'pending'
          : can['purchases.requests.validate'] && r.counts.to_validate ? 'to_validate' : null;
        if (mine) { setFilter(mine); return; }
      }
      setCounts(r.counts);
      setList(old => page === 1 ? r.data : [...(old ?? []), ...r.data]);
      setNext(r.next_page);
      setError(null);
    } catch (e: any) { setError(e.message); }
  }, [can]);

  useFocusEffect(useCallback(() => { load(filter); }, [load, filter]));

  const open = ['pending', 'to_validate', 'approved', 'partially_ordered'].reduce((t, k) => t + (counts[k] ?? 0), 0);
  const filters = [
    { key: 'pending', label: 'À approuver', count: counts.pending, urgent: !!can['purchases.requests.approve'] },
    { key: 'to_validate', label: 'À valider', count: counts.to_validate, urgent: !!can['purchases.requests.validate'] },
    { key: 'open', label: 'En cours', count: open },
    { key: 'approved', label: 'À commander', count: counts.approved },
    { key: 'ordered', label: 'Commandées' },
    { key: 'rejected', label: 'Refusées' },
    { key: 'all', label: 'Toutes' },
  ];

  return (
    <>
      <Stack.Screen options={{ title: 'Demandes d\'achat', headerStyle: { backgroundColor: VIOLET } }} />
      <View style={st.tabs}>
        <Chips big color={VIOLET} value={filter} onChange={k => { setFilter(String(k)); setList(null); }} items={filters} />
      </View>
      {error && <View style={{ paddingHorizontal: 12 }}><Notice kind="error" text={error} /></View>}
      {!list && !error ? <Loading /> : (
        <FlatList
          data={list ?? []}
          keyExtractor={o => String(o.id)}
          contentContainerStyle={{ padding: 12, gap: 10, paddingBottom: 120 }}
          refreshControl={<RefreshControl refreshing={refreshing} onRefresh={async () => { setRefreshing(true); await load(filter); setRefreshing(false); }} />}
          ListEmptyComponent={<Empty icon="document-text-outline" title="Aucune demande ici" />}
          onEndReachedThreshold={0.4}
          onEndReached={async () => {
            if (!next || more) return;
            setMore(true); await load(filter, next); setMore(false);
          }}
          ListFooterComponent={more ? <ActivityIndicator color={VIOLET} style={{ margin: 16 }} /> : undefined}
          renderItem={({ item }) => (
            <PrCard pr={item}
              highlight={(item.status === 'pending' && !!can['purchases.requests.approve']) || (item.status === 'to_validate' && !!can['purchases.requests.validate'])}
              onPress={() => router.push({ pathname: '/purchases/requests/[id]', params: { id: String(item.id) } })} />
          )}
        />
      )}
      {can['purchases.requests.create'] && (
        <View style={[st.fabRow, { bottom: Math.max(insets.bottom, 12) + 4 }]}>
          <Pressable onPress={() => router.push('/purchases/requests/new')} style={({ pressed }) => [st.fab, pressed && { opacity: 0.85 }]}>
            <Ionicons name="add-circle" size={22} color="#fff" />
            <Text style={st.fabText}>Nouvelle demande</Text>
          </Pressable>
        </View>
      )}
    </>
  );
}

const st = StyleSheet.create({
  tabs: { padding: 12, paddingBottom: 6 },
  fabRow: { position: 'absolute', left: 16, right: 16, alignItems: 'center' },
  fab: { width: '100%', maxWidth: 360, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, height: 54, borderRadius: radius.xl, backgroundColor: colors.purchases, elevation: 4, shadowColor: '#000', shadowOpacity: 0.2, shadowRadius: 8, shadowOffset: { width: 0, height: 3 } },
  fabText: { color: '#fff', fontSize: 16, fontWeight: '800' },
});
