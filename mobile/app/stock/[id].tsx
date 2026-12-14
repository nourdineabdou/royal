import Ionicons from '@expo/vector-icons/Ionicons';
import { Stack, useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { FlatList, Pressable, RefreshControl, StyleSheet, Text, TextInput, View } from 'react-native';
import { Badge, Empty, Loading, Notice } from '@/components/ui';
import { api } from '@/lib/api';
import { colors, radius } from '@/lib/theme';
import type { StockLine } from '@/lib/types';

const clean = (t: string) => t.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');

/** Contenu d'un magasin : quantités lisibles, produits sous le seuil en premier. */
export default function StockContent() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const [name, setName] = useState('Stock');
  const [items, setItems] = useState<StockLine[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [q, setQ] = useState('');
  const [onlyLow, setOnlyLow] = useState(false);
  const [refreshing, setRefreshing] = useState(false);

  const load = useCallback(async () => {
    try {
      const r = await api<{ stock: { name: string }; items: StockLine[] }>(`/stocks/${id}/items`);
      setName(r.stock.name); setItems(r.items); setError(null);
    } catch (e: any) { setError(e.message); }
  }, [id]);
  useEffect(() => { load(); }, [load]);

  const lowCount = items?.filter(i => i.low).length ?? 0;
  const list = useMemo(() => {
    const w = clean(q).split(/\s+/).filter(Boolean);
    return (items ?? []).filter(i => (!onlyLow || i.low) && w.every(x => clean(i.name).includes(x)));
  }, [items, q, onlyLow]);

  return (
    <>
      <Stack.Screen options={{ title: name, headerStyle: { backgroundColor: colors.stock } }} />
      <View style={st.bar}>
        <View style={st.search}>
          <Ionicons name="search" size={18} color={colors.muted} />
          <TextInput value={q} onChangeText={setQ} placeholder="Chercher un produit…" placeholderTextColor={colors.faint} style={st.input} />
        </View>
        {lowCount > 0 && (
          <Pressable onPress={() => setOnlyLow(v => !v)} style={[st.low, onlyLow && { backgroundColor: colors.warning }]}>
            <Ionicons name="warning" size={16} color={onlyLow ? '#fff' : colors.warning} />
            <Text style={[st.lowText, onlyLow && { color: '#fff' }]}>{lowCount}</Text>
          </Pressable>
        )}
      </View>
      {error && <View style={{ padding: 12 }}><Notice kind="error" text={error} /></View>}
      {!items && !error ? <Loading /> : (
        <FlatList
          data={list}
          keyExtractor={i => String(i.product_id)}
          contentContainerStyle={{ padding: 12, gap: 8, paddingBottom: 40 }}
          keyboardShouldPersistTaps="handled"
          refreshControl={<RefreshControl refreshing={refreshing} onRefresh={async () => { setRefreshing(true); await load(); setRefreshing(false); }} />}
          ListEmptyComponent={<Empty icon="cube-outline" title={q || onlyLow ? 'Aucun produit trouvé' : 'Magasin vide'} text={q || onlyLow ? undefined : 'Aucun produit en stock dans ce magasin.'} />}
          renderItem={({ item }) => (
            <View style={[st.row, item.low && { borderColor: '#FCD34D', backgroundColor: colors.warningSoft }]}>
              <View style={{ flex: 1, gap: 2 }}>
                <Text style={st.name}>{item.name}</Text>
                {item.breakdown ? <Text style={st.sub}>{item.breakdown}</Text> : null}
                {item.min_label ? <Text style={st.sub}>Seuil : {item.min_label}</Text> : null}
              </View>
              <View style={{ alignItems: 'flex-end', gap: 4 }}>
                <Text style={[st.qty, item.qty < 0 && { color: colors.danger }]}>{item.qty_label}</Text>
                {item.low && <Badge text="Sous le seuil" color={colors.warning} bg="#FEF3C7" />}
              </View>
            </View>
          )}
        />
      )}
    </>
  );
}

const st = StyleSheet.create({
  bar: { flexDirection: 'row', gap: 8, padding: 12, paddingBottom: 0 },
  search: { flex: 1, flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: '#fff', borderRadius: radius.md, paddingHorizontal: 12, borderWidth: 1, borderColor: colors.border },
  input: { flex: 1, height: 46, fontSize: 16, color: colors.text },
  low: { flexDirection: 'row', alignItems: 'center', gap: 4, paddingHorizontal: 12, borderRadius: radius.md, backgroundColor: colors.warningSoft, borderWidth: 1, borderColor: '#FCD34D' },
  lowText: { fontWeight: '800', color: colors.warning },
  row: { flexDirection: 'row', gap: 12, backgroundColor: '#fff', borderRadius: radius.md, padding: 12, borderWidth: 1, borderColor: colors.border },
  name: { fontSize: 16, fontWeight: '700', color: colors.text },
  sub: { fontSize: 13, color: colors.muted },
  qty: { fontSize: 17, fontWeight: '800', color: colors.stock },
});
