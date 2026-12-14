import Ionicons from '@expo/vector-icons/Ionicons';
import { Stack, useFocusEffect, useRouter } from 'expo-router';
import { useCallback, useMemo, useState } from 'react';
import { FlatList, Pressable, RefreshControl, StyleSheet, Text, View } from 'react-native';
import { BottomBar } from '@/components/BottomBar';
import { Chips } from '@/components/Chips';
import { Badge, Button, Empty, Field, Loading, Notice } from '@/components/ui';
import { api } from '@/lib/api';
import { useSession } from '@/lib/session';
import { colors, radius } from '@/lib/theme';
import type { RuptureAlert } from '@/lib/types';

type Data = { reference: string | null; alerts: RuptureAlert[] };

/** Produits en rupture ou sous le seuil (stock de référence) ; sélection → demande d'achat pré-remplie. */
export default function Ruptures() {
  const router = useRouter();
  const { user } = useSession();
  const canRequest = !!user?.can['purchases.requests.create'];
  const [data, setData] = useState<Data | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [refreshing, setRefreshing] = useState(false);
  const [filter, setFilter] = useState<'order' | 'rupture' | 'all'>('order');
  const [q, setQ] = useState('');
  const [picked, setPicked] = useState<Set<number>>(new Set());

  const load = useCallback(async () => {
    try {
      const d = await api<Data>('/purchases/ruptures');
      setData(d);
      setPicked(new Set(d.alerts.filter(a => a.needs_order).map(a => a.product_id)));
      setError(null);
    } catch (e: any) { setError(e.message); }
  }, []);
  useFocusEffect(useCallback(() => { load(); }, [load]));

  const alerts = data?.alerts ?? [];
  const shown = useMemo(() => alerts.filter(a =>
    (filter === 'all' || (filter === 'order' ? a.needs_order : a.level === 'rupture'))
    && (!q.trim() || a.name.toLowerCase().includes(q.trim().toLowerCase()))), [alerts, filter, q]);

  const toggle = (id: number) => setPicked(s => { const n = new Set(s); n.has(id) ? n.delete(id) : n.add(id); return n; });
  const chosen = alerts.filter(a => picked.has(a.product_id) && a.suggested > 0);

  return (
    <>
      <Stack.Screen options={{ title: 'Ruptures', headerStyle: { backgroundColor: colors.danger } }} />
      {!data && !error ? <Loading /> : (
        <View style={{ flex: 1 }}>
          <View style={st.head}>
            <Chips big color={colors.danger} value={filter} onChange={k => setFilter(k as typeof filter)} items={[
              { key: 'order', label: 'À commander', count: alerts.filter(a => a.needs_order).length, urgent: true },
              { key: 'rupture', label: 'En rupture', count: alerts.filter(a => a.level === 'rupture').length },
              { key: 'all', label: 'Tous', count: alerts.length },
            ]} />
            <Field value={q} onChangeText={setQ} placeholder="Chercher un produit" returnKeyType="search" />
          </View>
          {error && <View style={{ paddingHorizontal: 12 }}><Notice kind="error" text={error} /></View>}
          <FlatList
            data={shown}
            keyExtractor={a => String(a.product_id)}
            keyboardShouldPersistTaps="handled"
            contentContainerStyle={{ padding: 12, gap: 8, paddingBottom: 120 }}
            refreshControl={<RefreshControl refreshing={refreshing} onRefresh={async () => { setRefreshing(true); await load(); setRefreshing(false); }} />}
            ListHeaderComponent={data?.reference ? <Text style={st.ref}>Comparé au stock « {data.reference} »</Text> : undefined}
            ListEmptyComponent={<Empty icon="happy-outline" title="Rien à signaler" text="Aucun produit ici." />}
            renderItem={({ item: a }) => {
              const on = picked.has(a.product_id);
              const selectable = canRequest && a.suggested > 0;
              return (
                <Pressable disabled={!selectable} onPress={() => toggle(a.product_id)}
                  style={({ pressed }) => [st.card, on && selectable && st.cardOn, pressed && { opacity: 0.85 }]}>
                  {selectable && <Ionicons name={on ? 'checkbox' : 'square-outline'} size={24} color={on ? colors.purchases : colors.faint} />}
                  <View style={{ flex: 1, gap: 3 }}>
                    <View style={st.row}>
                      <Text style={st.name} numberOfLines={2}>{a.name}</Text>
                      <Badge text={a.level === 'rupture' ? 'Rupture' : 'Sous le seuil'} color={a.level === 'rupture' ? colors.danger : colors.warning} bg={a.level === 'rupture' ? colors.dangerSoft : colors.warningSoft} />
                    </View>
                    <Text style={st.sub}>En stock : <Text style={st.strong}>{a.total_label}</Text> · seuil {a.min_label}</Text>
                    {a.incoming_label && <Text style={[st.sub, { color: colors.accounting }]}>En commande : {a.incoming_label}</Text>}
                    <Text style={[st.sub, { color: a.needs_order ? colors.purchases : colors.success, fontWeight: '700' }]}>
                      {a.needs_order ? `À commander : ${a.suggested_label}` : a.suggested_label}
                    </Text>
                  </View>
                </Pressable>
              );
            }}
          />
          {canRequest && (
            <BottomBar>
              <Button title={`Demander ${chosen.length} produit(s)`} icon="cart" big disabled={!chosen.length} style={{ flex: 1, backgroundColor: colors.purchases }}
                onPress={() => router.push({ pathname: '/purchases/requests/new', params: { prefill: JSON.stringify(chosen.map(a => [a.product_id, a.suggested])) } })} />
            </BottomBar>
          )}
        </View>
      )}
    </>
  );
}

const st = StyleSheet.create({
  head: { padding: 12, paddingBottom: 4, gap: 8 },
  ref: { fontSize: 13, color: colors.muted, marginBottom: 2 },
  card: { flexDirection: 'row', alignItems: 'center', gap: 12, backgroundColor: '#fff', borderRadius: radius.lg, padding: 12, borderWidth: 1, borderColor: colors.border },
  cardOn: { borderColor: '#FDBA74', borderWidth: 2 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 8, justifyContent: 'space-between' },
  name: { fontSize: 15, fontWeight: '800', color: colors.text, flexShrink: 1 },
  sub: { fontSize: 13, color: colors.muted },
  strong: { fontWeight: '800', color: colors.text },
});
