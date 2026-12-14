import Ionicons from '@expo/vector-icons/Ionicons';
import { Stack, useFocusEffect, useRouter } from 'expo-router';
import { useCallback, useMemo, useState } from 'react';
import { FlatList, Pressable, RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { KrCard } from '@/components/KrCard';
import { Empty, Loading, Notice } from '@/components/ui';
import { api } from '@/lib/api';
import { useSession } from '@/lib/session';
import { colors, radius } from '@/lib/theme';
import type { KitchenOverview, KrSummary } from '@/lib/types';

type Tab = { key: string; label: string; list: KrSummary[]; empty: string; urgent?: boolean };

/** Sortie cuisine : onglets selon le rôle (cuisinier, magasinier, responsable des achats). */
export default function KitchenHome() {
  const { user } = useSession();
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const [data, setData] = useState<KitchenOverview | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [tab, setTab] = useState<string | null>(null);
  const [refreshing, setRefreshing] = useState(false);
  const can = user?.can ?? {};

  const load = useCallback(async () => {
    try { setData(await api<KitchenOverview>('/kitchen')); setError(null); } catch (e: any) { setError(e.message); }
  }, []);
  useFocusEffect(useCallback(() => { load(); }, [load]));

  const tabs = useMemo<Tab[]>(() => {
    if (!data) return [];
    const t: Tab[] = [];
    if (data.to_approve) t.push({ key: 'approve', label: 'À approuver', list: data.to_approve, empty: 'Aucune sortie à approuver.', urgent: true });
    if (data.to_confirm) t.push({ key: 'confirm', label: 'À confirmer', list: data.to_confirm, empty: 'Rien à recevoir pour l\'instant.', urgent: true });
    if (data.store) {
      t.push({ key: 'pending', label: 'À préparer', list: data.store.pending, empty: 'Aucune demande à préparer.', urgent: true });
      t.push({ key: 'prepared', label: 'Remises', list: data.store.prepared, empty: 'Aucune sortie en attente du cuisinier.' });
    }
    if (data.mine) t.push({ key: 'mine', label: 'Mes demandes', list: data.mine, empty: 'Aucune demande en cours.' });
    if (data.store) t.push({ key: 'validated', label: 'Validées', list: data.store.validated, empty: 'Aucune sortie validée récemment.' });
    if (data.history) t.push({ key: 'history', label: 'Historique', list: data.history, empty: 'Pas encore d\'historique.' });
    return t;
  }, [data]);

  // Onglet ouvert par défaut : le premier qui demande une action, sinon le premier
  const current = tabs.find(x => x.key === tab) ?? tabs.find(x => x.urgent && x.list.length) ?? tabs[0];

  const newButtons = [
    can['kitchen.requests.create'] && { key: 'cook', label: 'Nouvelle demande', icon: 'add-circle' as const },
    can['kitchen.requests.prepare'] && { key: 'store', label: 'Nouvelle sortie', icon: 'exit-outline' as const },
  ].filter(Boolean) as { key: string; label: string; icon: 'add-circle' | 'exit-outline' }[];

  return (
    <>
      <Stack.Screen options={{ title: 'Sortie cuisine', headerStyle: { backgroundColor: colors.kitchen } }} />
      {!data && !error ? <Loading /> : (
        <View style={{ flex: 1 }}>
          {error && <View style={{ padding: 12 }}><Notice kind="error" text={error} /></View>}
          <View>
            <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={st.tabs}>
              {tabs.map(t => {
                const on = current?.key === t.key;
                return (
                  <Pressable key={t.key} onPress={() => setTab(t.key)} style={[st.tab, on && st.tabOn]}>
                    <Text style={[st.tabText, on && { color: '#fff' }]}>{t.label}</Text>
                    {t.list.length > 0 && (
                      <View style={[st.count, t.urgent && !on && { backgroundColor: colors.kitchen }, on && { backgroundColor: '#fff' }]}>
                        <Text style={[st.countText, t.urgent && !on && { color: '#fff' }, on && { color: colors.kitchen }]}>{t.list.length}</Text>
                      </View>
                    )}
                  </Pressable>
                );
              })}
            </ScrollView>
          </View>
          <FlatList
            data={current?.list ?? []}
            keyExtractor={k => String(k.id)}
            contentContainerStyle={{ padding: 12, gap: 10, paddingBottom: 120 }}
            refreshControl={<RefreshControl refreshing={refreshing} onRefresh={async () => { setRefreshing(true); await load(); setRefreshing(false); }} />}
            ListEmptyComponent={<Empty icon="restaurant-outline" title={current?.empty ?? 'Rien ici'} />}
            renderItem={({ item }) => (
              <KrCard kr={item} highlight={current?.urgent} onPress={() => router.push({ pathname: '/kitchen/[id]', params: { id: String(item.id) } })} />
            )}
          />
          {newButtons.length > 0 && (
            <View style={[st.fabRow, { bottom: Math.max(insets.bottom, 12) + 4 }]}>
              {newButtons.map(b => (
                <Pressable key={b.key} onPress={() => router.push({ pathname: '/kitchen/new', params: { mode: b.key } })}
                  style={({ pressed }) => [st.fab, b.key === 'store' && { backgroundColor: colors.stock }, pressed && { opacity: 0.85 }]}>
                  <Ionicons name={b.icon} size={22} color="#fff" />
                  <Text style={st.fabText}>{b.label}</Text>
                </Pressable>
              ))}
            </View>
          )}
        </View>
      )}
    </>
  );
}

const st = StyleSheet.create({
  tabs: { gap: 8, padding: 12, paddingBottom: 4 },
  tab: { flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: 14, height: 40, borderRadius: 20, backgroundColor: '#fff', borderWidth: 1, borderColor: colors.border },
  tabOn: { backgroundColor: colors.kitchen, borderColor: colors.kitchen },
  tabText: { fontSize: 14, fontWeight: '700', color: colors.text },
  count: { minWidth: 22, height: 22, borderRadius: 11, paddingHorizontal: 6, alignItems: 'center', justifyContent: 'center', backgroundColor: colors.bg },
  countText: { fontSize: 12, fontWeight: '800', color: colors.muted },
  fabRow: { position: 'absolute', left: 16, right: 16, flexDirection: 'row', gap: 10, justifyContent: 'center' },
  fab: { flex: 1, maxWidth: 320, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, height: 54, borderRadius: radius.xl, backgroundColor: colors.kitchen, elevation: 4, shadowColor: '#000', shadowOpacity: 0.2, shadowRadius: 8, shadowOffset: { width: 0, height: 3 } },
  fabText: { color: '#fff', fontSize: 16, fontWeight: '800' },
});
