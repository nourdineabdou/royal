import Ionicons from '@expo/vector-icons/Ionicons';
import { Stack, useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { ActivityIndicator, FlatList, Pressable, RefreshControl, StyleSheet, Text, View } from 'react-native';
import { Empty, Loading, Notice } from '@/components/ui';
import { api } from '@/lib/api';
import { fmtDate } from '@/lib/format';
import { colors, radius } from '@/lib/theme';
import type { Movement } from '@/lib/types';

type Filter = '' | 'in' | 'out';

export default function Movements() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const [rows, setRows] = useState<Movement[] | null>(null);
  const [next, setNext] = useState<number | null>(null);
  const [filter, setFilter] = useState<Filter>('');
  const [error, setError] = useState<string | null>(null);
  const [more, setMore] = useState(false);
  const [refreshing, setRefreshing] = useState(false);

  const load = useCallback(async (page = 1) => {
    try {
      const r = await api<{ data: Movement[]; next_page: number | null }>(`/stocks/${id}/movements?page=${page}${filter ? `&type=${filter}` : ''}`);
      setRows(prev => page === 1 ? r.data : [...(prev ?? []), ...r.data]);
      setNext(r.next_page); setError(null);
    } catch (e: any) { setError(e.message); }
  }, [id, filter]);
  useEffect(() => { setRows(null); load(1); }, [load]);

  const tabs: [Filter, string][] = [['', 'Tous'], ['in', 'Entrées'], ['out', 'Sorties']];

  return (
    <>
      <Stack.Screen options={{ title: 'Mouvements', headerStyle: { backgroundColor: colors.stock } }} />
      <View style={st.tabs}>
        {tabs.map(([k, label]) => (
          <Pressable key={k} onPress={() => setFilter(k)} style={[st.tab, filter === k && st.tabOn]}>
            <Text style={[st.tabText, filter === k && { color: '#fff' }]}>{label}</Text>
          </Pressable>
        ))}
      </View>
      {error && <View style={{ padding: 12 }}><Notice kind="error" text={error} /></View>}
      {!rows && !error ? <Loading /> : (
        <FlatList
          data={rows ?? []}
          keyExtractor={m => String(m.id)}
          contentContainerStyle={{ padding: 12, gap: 8, paddingBottom: 40 }}
          refreshControl={<RefreshControl refreshing={refreshing} onRefresh={async () => { setRefreshing(true); await load(1); setRefreshing(false); }} />}
          onEndReachedThreshold={0.4}
          onEndReached={async () => { if (next && !more) { setMore(true); await load(next); setMore(false); } }}
          ListFooterComponent={more ? <ActivityIndicator color={colors.primary} style={{ margin: 16 }} /> : undefined}
          ListEmptyComponent={<Empty icon="swap-vertical" title="Aucun mouvement" />}
          renderItem={({ item }) => {
            const isIn = item.type === 'in';
            return (
              <View style={st.row}>
                <View style={[st.icon, { backgroundColor: isIn ? colors.successSoft : colors.dangerSoft }]}>
                  <Ionicons name={isIn ? 'arrow-down' : 'arrow-up'} size={20} color={isIn ? colors.success : colors.danger} />
                </View>
                <View style={{ flex: 1, gap: 2 }}>
                  <Text style={st.name} numberOfLines={2}>{item.product}</Text>
                  <Text style={st.sub}>{item.origin}{item.user ? ` · ${item.user}` : ''}</Text>
                  {item.notes ? <Text style={st.sub} numberOfLines={2}>{item.notes}</Text> : null}
                </View>
                <View style={{ alignItems: 'flex-end' }}>
                  <Text style={[st.qty, { color: isIn ? colors.success : colors.danger }]}>{isIn ? '+' : '−'}{item.qty_label}</Text>
                  <Text style={st.sub}>{fmtDate(item.date)}</Text>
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
  tabs: { flexDirection: 'row', gap: 8, padding: 12, paddingBottom: 0 },
  tab: { flex: 1, height: 40, borderRadius: 20, alignItems: 'center', justifyContent: 'center', backgroundColor: '#fff', borderWidth: 1, borderColor: colors.border },
  tabOn: { backgroundColor: colors.stock, borderColor: colors.stock },
  tabText: { fontWeight: '700', color: colors.text },
  row: { flexDirection: 'row', alignItems: 'center', gap: 10, backgroundColor: '#fff', borderRadius: radius.md, padding: 12, borderWidth: 1, borderColor: colors.border },
  icon: { width: 38, height: 38, borderRadius: 19, alignItems: 'center', justifyContent: 'center' },
  name: { fontSize: 15, fontWeight: '700', color: colors.text },
  sub: { fontSize: 12, color: colors.muted },
  qty: { fontSize: 15, fontWeight: '800' },
});
