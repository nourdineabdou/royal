import Ionicons from '@expo/vector-icons/Ionicons';
import { Stack, useFocusEffect, useLocalSearchParams, useRouter } from 'expo-router';
import { useCallback, useState } from 'react';
import { Alert, RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { BottomBar } from '@/components/BottomBar';
import { money, PO_COLORS } from '@/components/PurchaseCards';
import { Badge, Button, Card, Loading, Notice, SectionTitle } from '@/components/ui';
import { api } from '@/lib/api';
import { fmtDate } from '@/lib/format';
import { colors } from '@/lib/theme';
import type { PoDetail } from '@/lib/types';

/** Détail d'un bon de commande : lignes, réceptions, et actions (confirmer, annuler, réceptionner). */
export default function OrderDetail() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const router = useRouter();
  const [po, setPo] = useState<PoDetail | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState<string | null>(null);
  const [refreshing, setRefreshing] = useState(false);

  const load = useCallback(async () => {
    try { setPo(await api<PoDetail>(`/purchases/orders/${id}`)); setError(null); } catch (e: any) { setError(e.message); }
  }, [id]);
  useFocusEffect(useCallback(() => { load(); }, [load]));

  const act = (action: 'confirm' | 'cancel' | 'validate-invoice', question: string) => Alert.alert(question, undefined, [
    { text: 'Non', style: 'cancel' },
    {
      text: 'Oui', style: action === 'cancel' ? 'destructive' : 'default', onPress: async () => {
        setBusy(action);
        try {
          const r = await api<{ message: string }>(`/purchases/orders/${id}/${action}`, { method: 'POST' });
          Alert.alert('C\'est fait', r.message);
          await load();
        } catch (e: any) { setError(e.message); } finally { setBusy(null); }
      },
    },
  ]);

  if (!po) {
    return (
      <>
        <Stack.Screen options={{ title: 'Commande', headerStyle: { backgroundColor: colors.accounting } }} />
        {error ? <View style={{ padding: 16 }}><Notice kind="error" text={error} /></View> : <Loading />}
      </>
    );
  }

  const [fg, bg] = PO_COLORS[po.status] ?? PO_COLORS.pending;
  const hasActions = po.actions.confirm || po.actions.cancel || po.actions.receive || po.actions.validate_invoice;

  return (
    <>
      <Stack.Screen options={{ title: po.reference, headerStyle: { backgroundColor: colors.accounting } }} />
      <View style={{ flex: 1 }}>
        <ScrollView
          contentContainerStyle={st.page}
          refreshControl={<RefreshControl refreshing={refreshing} onRefresh={async () => { setRefreshing(true); await load(); setRefreshing(false); }} />}
        >
          {error && <Notice kind="error" text={error} onClose={() => setError(null)} />}

          <Card style={{ gap: 8 }}>
            <View style={st.top}>
              <Text style={st.ref}>{po.reference}</Text>
              <Badge text={po.status_label} color={fg} bg={bg} />
            </View>
            <Info icon="business-outline" text={po.supplier ?? 'Fournisseur à préciser à la livraison'} />
            {po.origin && <Info icon="git-branch-outline" text={po.origin + (po.request ? ` · ${po.request}` : '')} />}
            {po.date && <Info icon="calendar-outline" text={`Créée le ${fmtDate(po.date)}`} />}
            {po.total > 0 && (
              <Info icon="cash-outline" text={`${money(po.total)}${po.paid_amount > 0 ? ` · payé ${money(po.paid_amount)}` : ''}${po.remaining_amount > 0 && po.paid_amount > 0 ? ` · reste ${money(po.remaining_amount)}` : ''}`} />
            )}
          </Card>

          {po.status === 'pending' && <Notice kind="warning" text="Cette commande doit être confirmée (envoyée au fournisseur) avant de pouvoir être réceptionnée." />}
          {po.missing_prices && po.status !== 'cancelled' && <Notice kind="info" text="Des prix manquent : ils seront saisis sur le site (devis ou facture)." />}

          <SectionTitle>Produits commandés</SectionTitle>
          <Card style={{ gap: 0, paddingVertical: 4 }}>
            {po.lines.map((l, i) => (
              <View key={l.id} style={[st.line, i > 0 && st.sep]}>
                <View style={{ flex: 1 }}>
                  <Text style={st.product}>{l.product}</Text>
                  <Text style={st.sub}>{l.qty_label}{l.base_label ? ` (${l.base_label})` : ''}{l.price !== null ? ` · ${money(l.total ?? 0)}` : ''}</Text>
                  {l.received_label && <Text style={[st.sub, { color: l.done ? colors.success : colors.warning, fontWeight: '700' }]}>Reçu : {l.received_label}</Text>}
                </View>
                {l.done && <Ionicons name="checkmark-circle" size={22} color={colors.success} />}
              </View>
            ))}
          </Card>

          {po.receipts.length > 0 && (
            <>
              <SectionTitle>Réceptions</SectionTitle>
              {po.receipts.map(r => (
                <Card key={r.id} style={{ gap: 4 }}>
                  <View style={st.top}>
                    <Text style={st.product}>{r.reference}</Text>
                    <Text style={st.sub}>{r.date ? fmtDate(r.date) : ''}</Text>
                  </View>
                  <Text style={st.sub}>{[r.stock && `Stock : ${r.stock}`, r.bl && `BL ${r.bl}`, r.by && `par ${r.by}`].filter(Boolean).join(' · ')}</Text>
                  {r.lines.map((t, k) => <Text key={k} style={st.receiptLine}>• {t}</Text>)}
                </Card>
              ))}
            </>
          )}
        </ScrollView>

        {hasActions && (
          <BottomBar>
            {po.actions.cancel && <Button title="Annuler" icon="close-circle" variant="secondary" loading={busy === 'cancel'} onPress={() => act('cancel', 'Annuler cette commande ?')} />}
            {po.actions.confirm && <Button title="Confirmer" icon="send" big style={{ flex: 1 }} loading={busy === 'confirm'} onPress={() => act('confirm', 'Confirmer et envoyer la commande au fournisseur ?')} />}
            {po.actions.receive && (
              <Button title="Réceptionner" icon="cube" variant="success" big style={{ flex: 1 }}
                onPress={() => router.push({ pathname: '/purchases/receive', params: { order: String(po.id) } })} />
            )}
            {po.actions.validate_invoice && (
              <Button title="Valider la facture" icon="document-text" big style={{ flex: 1 }} loading={busy === 'validate-invoice'}
                onPress={() => act('validate-invoice', `Valider la facture de ${money(po.total)} ? Le paiement pourra ensuite être enregistré.`)} />
            )}
          </BottomBar>
        )}
      </View>
    </>
  );
}

function Info({ icon, text }: { icon: keyof typeof Ionicons.glyphMap; text: string }) {
  return (
    <View style={st.info}>
      <Ionicons name={icon} size={16} color={colors.muted} />
      <Text style={st.infoText}>{text}</Text>
    </View>
  );
}

const st = StyleSheet.create({
  page: { padding: 12, gap: 10, paddingBottom: 40 },
  top: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  ref: { fontSize: 20, fontWeight: '900', color: colors.text, flexShrink: 1 },
  info: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  infoText: { fontSize: 14, color: colors.text, flex: 1 },
  line: { flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 10 },
  sep: { borderTopWidth: 1, borderTopColor: colors.border },
  product: { fontSize: 15, fontWeight: '800', color: colors.text },
  sub: { fontSize: 13, color: colors.muted, marginTop: 1 },
  receiptLine: { fontSize: 14, color: colors.text },
});
