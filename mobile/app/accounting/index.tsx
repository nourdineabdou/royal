import Ionicons from '@expo/vector-icons/Ionicons';
import { Stack, useFocusEffect, useRouter, type Href } from 'expo-router';
import { useCallback, useState } from 'react';
import { Pressable, RefreshControl, ScrollView, StyleSheet, Text, useWindowDimensions, View } from 'react-native';
import { money } from '@/components/PurchaseCards';
import { Loading, Notice, SectionTitle, type IconName } from '@/components/ui';
import { api } from '@/lib/api';
import { colors, radius } from '@/lib/theme';
import type { AccountingOverview } from '@/lib/types';

type Tile = { key: string; title: string; text: string; icon: IconName; color: string; href: Href; count?: number | null; countText?: string };

/** Accueil Comptabilité : chiffres clés, puis factures, fournisseurs, dépenses et caisses. */
export default function AccountingHome() {
  const router = useRouter();
  const { width } = useWindowDimensions();
  const [data, setData] = useState<AccountingOverview | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [refreshing, setRefreshing] = useState(false);

  const load = useCallback(async () => {
    try { setData(await api<AccountingOverview>('/accounting')); setError(null); } catch (e: any) { setError(e.message); }
  }, []);
  useFocusEffect(useCallback(() => { load(); }, [load]));

  const books = !!data?.books;
  const invoiceCount = (data?.invoices_to_check ?? 0) + (data?.invoices_to_pay ?? 0);
  const tiles: Tile[] = [
    books && { key: 'inv', title: 'Factures fournisseurs', text: 'Contrôler et payer', icon: 'document-text', color: colors.accounting, href: '/accounting/invoices', count: invoiceCount, countText: 'à traiter' },
    books && { key: 'sup', title: 'Soldes fournisseurs', text: 'Ce qu\'on doit à chacun', icon: 'business', color: '#0891B2', href: '/accounting/suppliers' },
    books && { key: 'exp', title: 'Dépenses', text: 'Électricité, loyer, transport…', icon: 'wallet', color: colors.purchases, href: '/accounting/expenses' },
    { key: 'reg', title: 'Caisses', text: 'Sessions et validation', icon: 'cash', color: colors.success, href: '/accounting/registers', count: data?.registers_to_validate, countText: 'à valider' },
  ].filter(Boolean) as Tile[];

  const kpis = data && books ? [
    { label: 'À payer aux fournisseurs', value: money(data.amount_to_pay ?? 0), sub: `${data.invoices_to_pay ?? 0} facture(s) contrôlée(s)`, color: colors.danger },
    { label: 'Dette fournisseurs totale', value: money(data.supplier_debt ?? 0), sub: 'Reçu mais pas encore payé', color: colors.warning },
    { label: 'Dépenses du mois', value: money(data.expenses_month ?? 0), sub: new Date().toLocaleDateString('fr-FR', { month: 'long', year: 'numeric' }), color: colors.purchases },
    { label: 'Caisses ouvertes', value: String(data.registers_open), sub: `${data.registers_to_validate} à valider`, color: colors.success },
  ] : [];
  const cols = width >= 700 ? 4 : 2;

  return (
    <>
      <Stack.Screen options={{ title: 'Comptabilité', headerStyle: { backgroundColor: colors.accounting } }} />
      {!data && !error ? <Loading /> : (
        <ScrollView
          contentContainerStyle={st.page}
          refreshControl={<RefreshControl refreshing={refreshing} onRefresh={async () => { setRefreshing(true); await load(); setRefreshing(false); }} />}
        >
          {error && <Notice kind="error" text={error} />}

          {kpis.length > 0 && (
            <View style={st.kpis}>
              {kpis.map(k => (
                <View key={k.label} style={[st.kpi, { width: cols === 4 ? '23.5%' : '48.5%' }]}>
                  <Text style={st.kpiLabel} numberOfLines={2}>{k.label}</Text>
                  <Text style={[st.kpiValue, { color: k.color }]} numberOfLines={1} adjustsFontSizeToFit>{k.value}</Text>
                  <Text style={st.kpiSub} numberOfLines={1}>{k.sub}</Text>
                </View>
              ))}
            </View>
          )}

          {books && (
            <Pressable onPress={() => router.push('/accounting/expenses/new')} style={({ pressed }) => [st.quick, pressed && { opacity: 0.85 }]}>
              <Ionicons name="add-circle" size={26} color="#fff" />
              <Text style={st.quickText}>Nouvelle dépense</Text>
            </Pressable>
          )}

          <SectionTitle>Suivi</SectionTitle>
          <View style={st.grid}>
            {tiles.map(t => (
              <Pressable key={t.key} onPress={() => router.push(t.href)}
                style={({ pressed }) => [st.tile, { width: width >= 700 ? '48.5%' : '100%' }, pressed && { opacity: 0.85 }]}>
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
          {!books && <Notice kind="info" text={`Vous avez accès aux caisses. Les factures, dépenses et soldes sont réservés à la comptabilité.`} />}
        </ScrollView>
      )}
    </>
  );
}

const st = StyleSheet.create({
  page: { padding: 16, gap: 12, paddingBottom: 40 },
  kpis: { flexDirection: 'row', flexWrap: 'wrap', gap: 10, justifyContent: 'space-between' },
  kpi: { backgroundColor: '#fff', borderRadius: radius.lg, padding: 12, borderWidth: 1, borderColor: colors.border, gap: 2 },
  kpiLabel: { fontSize: 12, fontWeight: '700', color: colors.muted, minHeight: 30 },
  kpiValue: { fontSize: 20, fontWeight: '900' },
  kpiSub: { fontSize: 11, color: colors.faint },
  quick: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, height: 58, borderRadius: radius.lg, backgroundColor: colors.purchases },
  quickText: { color: '#fff', fontSize: 16, fontWeight: '800' },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: 10, justifyContent: 'space-between' },
  tile: { flexDirection: 'row', alignItems: 'center', gap: 12, backgroundColor: '#fff', borderRadius: radius.lg, padding: 14, borderWidth: 1, borderColor: colors.border },
  icon: { width: 48, height: 48, borderRadius: 14, alignItems: 'center', justifyContent: 'center' },
  title: { fontSize: 17, fontWeight: '800', color: colors.text },
  text: { fontSize: 13, color: colors.muted, marginTop: 1 },
  countBox: { alignItems: 'center', minWidth: 54 },
  count: { fontSize: 22, fontWeight: '900' },
  countLabel: { fontSize: 11, color: colors.muted, fontWeight: '600' },
});
