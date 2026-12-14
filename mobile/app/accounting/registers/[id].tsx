import { Stack, useFocusEffect, useLocalSearchParams } from 'expo-router';
import { useCallback, useState } from 'react';
import { Alert, RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { BottomBar } from '@/components/BottomBar';
import { money, REGISTER_COLORS } from '@/components/PurchaseCards';
import { Badge, Button, Card, Empty, Loading, Notice, SectionTitle } from '@/components/ui';
import { api } from '@/lib/api';
import { fmtDate } from '@/lib/format';
import { colors } from '@/lib/theme';
import type { RegisterDetail } from '@/lib/types';

/** Détail d'une session de caisse : encaissements par moyen de paiement, écart, validation. */
export default function RegisterScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const [reg, setReg] = useState<RegisterDetail | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [refreshing, setRefreshing] = useState(false);

  const load = useCallback(async () => {
    try { setReg(await api<RegisterDetail>(`/accounting/registers/${id}`)); setError(null); } catch (e: any) { setError(e.message); }
  }, [id]);
  useFocusEffect(useCallback(() => { load(); }, [load]));

  const validate = () => Alert.alert('Valider cette caisse ?', reg?.difference ? `Écart constaté : ${money(reg.difference)}` : 'Aucun écart constaté.', [
    { text: 'Non', style: 'cancel' },
    {
      text: 'Valider', onPress: async () => {
        setBusy(true);
        try { const r = await api<{ message: string }>(`/accounting/registers/${id}/validate`, { method: 'POST' }); Alert.alert('C\'est fait', r.message); await load(); }
        catch (e: any) { setError(e.message); } finally { setBusy(false); }
      },
    },
  ]);

  if (!reg) {
    return (
      <>
        <Stack.Screen options={{ title: 'Caisse', headerStyle: { backgroundColor: colors.success } }} />
        {error ? <View style={{ padding: 16 }}><Notice kind="error" text={error} /></View> : <Loading />}
      </>
    );
  }

  const [fg, bg] = REGISTER_COLORS[reg.status] ?? REGISTER_COLORS.open;
  const diff = reg.difference;

  return (
    <>
      <Stack.Screen options={{ title: reg.label, headerStyle: { backgroundColor: colors.success } }} />
      <View style={{ flex: 1 }}>
        <ScrollView contentContainerStyle={st.page}
          refreshControl={<RefreshControl refreshing={refreshing} onRefresh={async () => { setRefreshing(true); await load(); setRefreshing(false); }} />}>
          {error && <Notice kind="error" text={error} onClose={() => setError(null)} />}

          <Card style={{ gap: 6 }}>
            <View style={st.top}>
              <Text style={st.title} numberOfLines={2}>{reg.label}</Text>
              <Badge text={reg.status_label} color={fg} bg={bg} />
            </View>
            <Text style={st.meta}>{[reg.cashier && `Caissier : ${reg.cashier}`, reg.shift].filter(Boolean).join(' · ')}</Text>
            {reg.opened_at && <Text style={st.meta}>Ouverte le {fmtDate(reg.opened_at)}{reg.closed_at ? ` · fermée le ${fmtDate(reg.closed_at)}` : ''}</Text>}
            {reg.validated_by && <Text style={[st.meta, { color: colors.success, fontWeight: '700' }]}>Validée par {reg.validated_by}</Text>}
          </Card>

          <Card style={{ gap: 0, paddingVertical: 4 }}>
            <Row label="Fond de caisse" value={money(reg.opening_balance)} />
            <Row label="Encaissé (système)" value={money(reg.collected)} sep />
            <Row label="Attendu en caisse" value={money(reg.expected)} sep bold />
            {reg.closing_balance !== null && <Row label="Compté à la fermeture" value={money(reg.closing_balance)} sep bold />}
            {diff !== null && (
              <Row label="Écart" sep bold
                value={Math.abs(diff) < 0.01 ? 'Aucun' : `${diff > 0 ? '+' : ''}${money(diff)}`}
                color={Math.abs(diff) < 0.01 ? colors.success : diff > 0 ? colors.accounting : colors.danger} />
            )}
          </Card>
          {diff !== null && diff < -0.01 && <Notice kind="error" text={`Il manque ${money(-diff)} dans la caisse.`} />}
          {reg.note ? <Notice kind="info" text={`Note : ${reg.note}`} /> : null}

          <SectionTitle>Encaissements par moyen de paiement</SectionTitle>
          {!reg.by_type.length ? <Empty icon="cash-outline" title="Aucun encaissement" /> : (
            <Card style={{ gap: 0, paddingVertical: 4 }}>
              {reg.by_type.map((t, i) => <Row key={t.name} label={`${t.name} (${t.count})`} value={money(t.total)} sep={i > 0} />)}
            </Card>
          )}
        </ScrollView>

        {reg.actions.validate && (
          <BottomBar>
            <Button title="Valider la caisse" icon="shield-checkmark" variant="success" big style={{ flex: 1 }} loading={busy} onPress={validate} />
          </BottomBar>
        )}
      </View>
    </>
  );
}

function Row({ label, value, sep, bold, color = colors.text }: { label: string; value: string; sep?: boolean; bold?: boolean; color?: string }) {
  return (
    <View style={[st.row, sep && st.sep]}>
      <Text style={[st.rowLabel, bold && { fontWeight: '800', color: colors.text }]}>{label}</Text>
      <Text style={[st.rowValue, { color }, bold && { fontSize: 17 }]}>{value}</Text>
    </View>
  );
}

const st = StyleSheet.create({
  page: { padding: 12, gap: 10, paddingBottom: 40 },
  top: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  title: { fontSize: 19, fontWeight: '900', color: colors.text, flexShrink: 1 },
  meta: { fontSize: 13, color: colors.muted },
  row: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', paddingVertical: 11, gap: 10 },
  sep: { borderTopWidth: 1, borderTopColor: colors.border },
  rowLabel: { fontSize: 14, color: colors.muted, flex: 1 },
  rowValue: { fontSize: 15, fontWeight: '800' },
});
