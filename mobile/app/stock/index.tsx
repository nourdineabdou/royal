import Ionicons from '@expo/vector-icons/Ionicons';
import { Stack, useRouter } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { Pressable, RefreshControl, ScrollView, StyleSheet, Text, useWindowDimensions, View } from 'react-native';
import { Badge, Card, Loading, Notice, SectionTitle, type IconName } from '@/components/ui';
import { api } from '@/lib/api';
import { useSession } from '@/lib/session';
import { colors, radius } from '@/lib/theme';
import type { StockSummary } from '@/lib/types';

type Resp = { reference_id: number | null; alerts: number | null; stocks: StockSummary[] };

export default function StockHome() {
  const { user } = useSession();
  const router = useRouter();
  const { width } = useWindowDimensions();
  const [data, setData] = useState<Resp | null>(null);
  const [selected, setSelected] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [refreshing, setRefreshing] = useState(false);
  const can = user?.can ?? {};

  const load = useCallback(async () => {
    try {
      const r = await api<Resp>('/stocks');
      setData(r);
      setSelected(sel => sel ?? r.reference_id ?? r.stocks[0]?.id ?? null);
      setError(null);
    } catch (e: any) { setError(e.message); }
  }, []);
  useEffect(() => { load(); }, [load]);

  const stock = data?.stocks.find(s => s.id === selected);
  const actions: { key: string; title: string; sub: string; icon: IconName; color: string; show: boolean; go: () => void }[] = [
    { key: 'out', title: 'Sortie de produits', sub: 'Scanner ce qui sort', icon: 'scan', color: colors.danger, show: !!can['stock.products.adjust'],
      go: () => router.push({ pathname: '/stock/out', params: { id: String(selected) } }) },
    { key: 'initial', title: 'Stock initial', sub: 'Saisir ce qu\'il y a au départ', icon: 'archive', color: colors.primary, show: !!can.admin,
      go: () => router.push({ pathname: '/stock/count', params: { id: String(selected), mode: 'initial' } }) },
    { key: 'inventory', title: 'Inventaire', sub: 'Compter et corriger', icon: 'clipboard', color: colors.warning, show: !!can.admin,
      go: () => router.push({ pathname: '/stock/count', params: { id: String(selected), mode: 'inventory' } }) },
    { key: 'content', title: 'Voir le stock', sub: 'Quantités par produit', icon: 'list', color: colors.success, show: true,
      go: () => router.push({ pathname: '/stock/[id]', params: { id: String(selected) } }) },
    { key: 'moves', title: 'Mouvements', sub: 'Entrées et sorties', icon: 'swap-vertical', color: '#7C3AED', show: !!(can['stock.movements.view'] || can['stock.movements.all']),
      go: () => router.push({ pathname: '/stock/movements', params: { id: String(selected) } }) },
  ];
  const cols = width >= 700 ? 3 : 2;
  const tileW = (Math.min(width, 1000) - 32 - 10 * (cols - 1)) / cols;

  return (
    <>
      <Stack.Screen options={{ title: 'Stock', headerStyle: { backgroundColor: colors.stock } }} />
      {!data && !error ? <Loading /> : (
        <ScrollView
          contentContainerStyle={st.body}
          refreshControl={<RefreshControl refreshing={refreshing} onRefresh={async () => { setRefreshing(true); await load(); setRefreshing(false); }} />}
        >
          {error && <Notice kind="error" text={error} />}
          {!!data?.alerts && (
            <Notice kind="warning" text={`${data.alerts} produit(s) en rupture ou sous le seuil dans le stock de référence.`} />
          )}

          <SectionTitle>Magasin</SectionTitle>
          <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 8 }}>
            {data?.stocks.map(s => (
              <Pressable key={s.id} onPress={() => setSelected(s.id)} style={[st.chip, selected === s.id && st.chipOn]}>
                <Ionicons name="business-outline" size={16} color={selected === s.id ? '#fff' : colors.muted} />
                <Text style={[st.chipText, selected === s.id && { color: '#fff' }]}>{s.name}</Text>
              </Pressable>
            ))}
          </ScrollView>
          {stock && (
            <Card style={st.stockCard}>
              <View style={{ flex: 1 }}>
                <Text style={st.stockName}>{stock.name}</Text>
                <Text style={st.muted}>{[stock.module && `Module ${stock.module}`, stock.location].filter(Boolean).join(' · ') || 'Magasin'}</Text>
              </View>
              <View style={{ alignItems: 'flex-end', gap: 4 }}>
                <Text style={st.big}>{stock.products}</Text>
                <Text style={st.muted}>produit(s)</Text>
                {stock.reference && <Badge text="Référence" color={colors.success} bg={colors.successSoft} />}
              </View>
            </Card>
          )}

          <SectionTitle>Que voulez-vous faire ?</SectionTitle>
          <View style={st.grid}>
            {actions.filter(a => a.show).map(a => (
              <Pressable key={a.key} onPress={a.go} disabled={!selected} style={({ pressed }) => [st.action, { width: tileW }, pressed && { opacity: 0.8 }]}>
                <View style={[st.actionIcon, { backgroundColor: a.color }]}><Ionicons name={a.icon} size={26} color="#fff" /></View>
                <Text style={st.actionTitle}>{a.title}</Text>
                <Text style={st.muted}>{a.sub}</Text>
              </Pressable>
            ))}
          </View>
          {!can['stock.products.adjust'] && !can.admin && (
            <Text style={st.note}>Votre compte peut consulter le stock. Les sorties, le stock initial et l'inventaire sont réservés au magasinier et aux administrateurs.</Text>
          )}
          <Text style={st.note}>Les entrées en stock se font par la réception des livraisons (module Achats).</Text>
        </ScrollView>
      )}
    </>
  );
}

const st = StyleSheet.create({
  body: { padding: 16, gap: 12, paddingBottom: 40, maxWidth: 1000, width: '100%', alignSelf: 'center' },
  chip: { flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: 14, height: 40, borderRadius: 20, backgroundColor: '#fff', borderWidth: 1, borderColor: colors.border },
  chipOn: { backgroundColor: colors.stock, borderColor: colors.stock },
  chipText: { fontSize: 14, fontWeight: '700', color: colors.text },
  stockCard: { flexDirection: 'row', alignItems: 'center' },
  stockName: { fontSize: 19, fontWeight: '800', color: colors.text },
  big: { fontSize: 24, fontWeight: '800', color: colors.stock },
  muted: { fontSize: 13, color: colors.muted },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: 10 },
  action: { backgroundColor: '#fff', borderRadius: radius.lg, padding: 14, borderWidth: 1, borderColor: colors.border, gap: 4, minHeight: 130 },
  actionIcon: { width: 48, height: 48, borderRadius: 14, alignItems: 'center', justifyContent: 'center', marginBottom: 6 },
  actionTitle: { fontSize: 16, fontWeight: '800', color: colors.text },
  note: { fontSize: 13, color: colors.muted, textAlign: 'center', marginTop: 4 },
});
