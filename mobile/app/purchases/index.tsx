import Ionicons from '@expo/vector-icons/Ionicons';
import { Stack, useFocusEffect, useRouter, type Href } from 'expo-router';
import { useCallback, useState } from 'react';
import { Pressable, RefreshControl, ScrollView, StyleSheet, Text, useWindowDimensions, View } from 'react-native';
import { Loading, Notice, SectionTitle, type IconName } from '@/components/ui';
import { api } from '@/lib/api';
import { useSession } from '@/lib/session';
import { colors, radius } from '@/lib/theme';
import type { PurchaseOverview } from '@/lib/types';

type Tile = { key: string; title: string; text: string; icon: IconName; color: string; href: Href; count?: number | null; countText?: string };

/** Accueil Achats : ce qui attend une action, puis les grands raccourcis. */
export default function PurchasesHome() {
  const { user } = useSession();
  const router = useRouter();
  const { width } = useWindowDimensions();
  const [data, setData] = useState<PurchaseOverview | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [refreshing, setRefreshing] = useState(false);
  const can = user?.can ?? {};

  const load = useCallback(async () => {
    try { setData(await api<PurchaseOverview>('/purchases')); setError(null); } catch (e: any) { setError(e.message); }
  }, []);
  useFocusEffect(useCallback(() => { load(); }, [load]));

  const reqCount = (data?.to_approve ?? 0) + (data?.to_validate ?? 0);
  const tiles: Tile[] = [
    can['purchases.orders.receipt'] && {
      key: 'deliveries', title: 'Livraisons', text: 'Réceptionner avec le scan', icon: 'cube', color: colors.stock,
      href: '/purchases/deliveries', count: data?.to_receive, countText: 'à recevoir',
    },
    can['purchases.requests.view'] && {
      key: 'requests', title: 'Demandes d\'achat', text: 'Approuver, valider, suivre', icon: 'document-text', color: '#7C3AED',
      href: '/purchases/requests', count: reqCount || data?.to_order, countText: reqCount ? 'à traiter' : 'à commander',
    },
    can['purchases.orders.view'] && {
      key: 'orders', title: 'Bons de commande', text: 'Confirmer, suivre la livraison', icon: 'receipt', color: colors.accounting,
      href: '/purchases/orders', count: data?.to_confirm, countText: 'à confirmer',
    },
    can['purchases.stock-ruptures.view'] && {
      key: 'ruptures', title: 'Ruptures', text: 'Produits sous le seuil', icon: 'warning', color: colors.danger,
      href: '/purchases/ruptures', count: data?.ruptures, countText: 'produits',
    },
  ].filter(Boolean) as Tile[];

  const cols = width >= 700 ? 2 : 1;
  const quick = [
    can['purchases.orders.receipt'] && { key: 'direct', label: 'Réception directe', icon: 'scan' as IconName, color: colors.stock, href: '/purchases/receive' as Href },
    can['purchases.requests.create'] && { key: 'new', label: 'Nouvelle demande', icon: 'add-circle' as IconName, color: colors.purchases, href: '/purchases/requests/new' as Href },
  ].filter(Boolean) as { key: string; label: string; icon: IconName; color: string; href: Href }[];

  return (
    <>
      <Stack.Screen options={{ title: 'Achats', headerStyle: { backgroundColor: colors.purchases } }} />
      {!data && !error ? <Loading /> : (
        <ScrollView
          contentContainerStyle={st.page}
          refreshControl={<RefreshControl refreshing={refreshing} onRefresh={async () => { setRefreshing(true); await load(); setRefreshing(false); }} />}
        >
          {error && <Notice kind="error" text={error} />}

          {quick.length > 0 && (
            <View style={st.quickRow}>
              {quick.map(q => (
                <Pressable key={q.key} onPress={() => router.push(q.href)} style={({ pressed }) => [st.quick, { backgroundColor: q.color }, pressed && { opacity: 0.85 }]}>
                  <Ionicons name={q.icon} size={28} color="#fff" />
                  <Text style={st.quickText}>{q.label}</Text>
                </Pressable>
              ))}
            </View>
          )}

          <SectionTitle>Suivi</SectionTitle>
          <View style={st.grid}>
            {tiles.map(t => (
              <Pressable key={t.key} onPress={() => router.push(t.href)}
                style={({ pressed }) => [st.tile, { width: cols === 2 ? '48.5%' : '100%' }, pressed && { opacity: 0.85 }]}>
                <View style={[st.icon, { backgroundColor: t.color }]}><Ionicons name={t.icon} size={26} color="#fff" /></View>
                <View style={{ flex: 1 }}>
                  <Text style={st.title}>{t.title}</Text>
                  <Text style={st.text}>{t.text}</Text>
                </View>
                {!!t.count && (
                  <View style={st.countBox}>
                    <Text style={[st.count, { color: t.color }]}>{t.count}</Text>
                    <Text style={st.countLabel}>{t.countText}</Text>
                  </View>
                )}
                <Ionicons name="chevron-forward" size={20} color={colors.faint} />
              </Pressable>
            ))}
          </View>
          {!tiles.length && <Notice kind="info" text="Vous n'avez accès à aucune partie des achats sur l'application." />}
        </ScrollView>
      )}
    </>
  );
}

const st = StyleSheet.create({
  page: { padding: 16, gap: 12, paddingBottom: 40 },
  quickRow: { flexDirection: 'row', gap: 10 },
  quick: { flex: 1, height: 86, borderRadius: radius.lg, alignItems: 'center', justifyContent: 'center', gap: 4 },
  quickText: { color: '#fff', fontSize: 15, fontWeight: '800', textAlign: 'center' },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: 10, justifyContent: 'space-between' },
  tile: { flexDirection: 'row', alignItems: 'center', gap: 12, backgroundColor: '#fff', borderRadius: radius.lg, padding: 14, borderWidth: 1, borderColor: colors.border },
  icon: { width: 48, height: 48, borderRadius: 14, alignItems: 'center', justifyContent: 'center' },
  title: { fontSize: 17, fontWeight: '800', color: colors.text },
  text: { fontSize: 13, color: colors.muted, marginTop: 1 },
  countBox: { alignItems: 'center', minWidth: 54 },
  count: { fontSize: 22, fontWeight: '900' },
  countLabel: { fontSize: 11, color: colors.muted, fontWeight: '600' },
});
