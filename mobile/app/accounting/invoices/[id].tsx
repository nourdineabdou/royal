import Ionicons from '@expo/vector-icons/Ionicons';
import { Stack, useFocusEffect, useLocalSearchParams } from 'expo-router';
import { useCallback, useState } from 'react';
import { Alert, RefreshControl, StyleSheet, Text, View } from 'react-native';
import { BottomBar } from '@/components/BottomBar';
import { Chips } from '@/components/Chips';
import { FormScroll } from '@/components/FormScroll';
import { INVOICE_COLORS, money } from '@/components/PurchaseCards';
import { Badge, Button, Card, Field, Loading, Notice, SectionTitle } from '@/components/ui';
import { api } from '@/lib/api';
import { fmtDate, parseNum } from '@/lib/format';
import { colors } from '@/lib/theme';
import type { InvoiceDetail } from '@/lib/types';

/** Facture fournisseur : contrôle (préalable au paiement), puis paiements partiels ou complet. */
export default function InvoiceScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const [inv, setInv] = useState<InvoiceDetail | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [amount, setAmount] = useState('');
  const [method, setMethod] = useState<number | null>(null);
  const [busy, setBusy] = useState<string | null>(null);
  const [refreshing, setRefreshing] = useState(false);

  const load = useCallback(async () => {
    try {
      const d = await api<InvoiceDetail>(`/accounting/invoices/${id}`);
      setInv(d);
      setAmount(d.remaining > 0 ? String(d.remaining) : '');
      setMethod(m => m ?? d.payment_types[0]?.id ?? null);
      setError(null);
    } catch (e: any) { setError(e.message); }
  }, [id]);
  useFocusEffect(useCallback(() => { load(); }, [load]));

  const validate = () => Alert.alert('Valider la facture ?', inv ? `${inv.supplier ?? ''} · ${money(inv.total)}` : undefined, [
    { text: 'Non', style: 'cancel' },
    {
      text: 'Valider', onPress: async () => {
        setBusy('validate');
        try { const r = await api<{ message: string }>(`/accounting/invoices/${id}/validate`, { method: 'POST' }); Alert.alert('C\'est fait', r.message); await load(); }
        catch (e: any) { setError(e.message); } finally { setBusy(null); }
      },
    },
  ]);

  const pay = () => {
    const n = parseNum(amount);
    if (!inv) return;
    if (n <= 0) { setError('Indiquez le montant payé.'); return; }
    if (n > inv.remaining + 0.001) { setError(`Le montant dépasse le reste à payer (${money(inv.remaining)}).`); return; }
    if (!method) { setError('Choisissez le moyen de paiement.'); return; }
    const how = inv.payment_types.find(t => t.id === method)?.name ?? '';
    Alert.alert('Enregistrer le paiement ?', `${money(n)} à ${inv.supplier ?? 'ce fournisseur'} par ${how}.`, [
      { text: 'Annuler', style: 'cancel' },
      {
        text: 'Payer', onPress: async () => {
          setBusy('pay'); setError(null);
          try {
            const r = await api<{ message: string }>(`/accounting/invoices/${id}/pay`, { method: 'POST', body: { amount: n, payment_type_id: method } });
            Alert.alert('Paiement enregistré', r.message);
            await load();
          } catch (e: any) { setError(e.message); } finally { setBusy(null); }
        },
      },
    ]);
  };

  if (!inv) {
    return (
      <>
        <Stack.Screen options={{ title: 'Facture', headerStyle: { backgroundColor: colors.accounting } }} />
        {error ? <View style={{ padding: 16 }}><Notice kind="error" text={error} /></View> : <Loading />}
      </>
    );
  }

  const [fg, bg] = INVOICE_COLORS[inv.state];

  return (
    <>
      <Stack.Screen options={{ title: inv.reference, headerStyle: { backgroundColor: colors.accounting } }} />
      <View style={{ flex: 1 }}>
        <FormScroll refreshControl={<RefreshControl refreshing={refreshing} onRefresh={async () => { setRefreshing(true); await load(); setRefreshing(false); }} />}>
          {error && <Notice kind="error" text={error} onClose={() => setError(null)} />}

          <Card style={{ gap: 6 }}>
            <View style={st.top}>
              <Text style={st.ref}>{inv.reference}</Text>
              <Badge text={inv.state_label} color={fg} bg={bg} />
            </View>
            <Text style={st.supplier}>{inv.supplier ?? '—'}</Text>
            <View style={st.amounts}>
              <Amount label="Total" value={money(inv.total)} />
              <Amount label="Payé" value={money(inv.paid)} color={colors.success} />
              <Amount label="Reste" value={money(inv.remaining)} color={inv.remaining > 0 ? colors.danger : colors.success} />
            </View>
            {inv.validated_by && (
              <Text style={st.meta}><Ionicons name="shield-checkmark" size={13} color={colors.success} /> Contrôlée par {inv.validated_by}{inv.validated_at ? ` le ${fmtDate(inv.validated_at)}` : ''}</Text>
            )}
          </Card>

          {inv.blocker && <Notice kind="warning" text={inv.blocker} />}

          {inv.actions.pay && (
            <Card style={{ gap: 10 }}>
              <Text style={st.section}>Enregistrer un paiement</Text>
              <Field label="Montant payé" value={amount} onChangeText={v => setAmount(v.replace(/[^0-9.,]/g, ''))}
                keyboardType="decimal-pad" suffix="MRU" selectTextOnFocus hint={`Reste à payer : ${money(inv.remaining)}`} />
              <Text style={st.label}>Moyen de paiement</Text>
              <Chips big color={colors.accounting} value={method} onChange={v => setMethod(Number(v))}
                items={inv.payment_types.map(t => ({ key: t.id, label: t.name }))} />
            </Card>
          )}

          <SectionTitle>Produits</SectionTitle>
          <Card style={{ gap: 0, paddingVertical: 4 }}>
            {inv.lines.map((l, i) => (
              <View key={i} style={[st.line, i > 0 && st.sep]}>
                <View style={{ flex: 1 }}>
                  <Text style={st.product}>{l.product}</Text>
                  <Text style={st.meta}>Commandé {l.qty_label}{l.received ? ` · reçu ${l.received}` : ''}</Text>
                </View>
                <Text style={[st.product, l.total === null && { color: colors.danger }]}>{l.total !== null ? money(l.total) : 'Prix ?'}</Text>
              </View>
            ))}
          </Card>

          {inv.payments.length > 0 && (
            <>
              <SectionTitle>Paiements</SectionTitle>
              <Card style={{ gap: 0, paddingVertical: 4 }}>
                {inv.payments.map((p, i) => (
                  <View key={p.id} style={[st.line, i > 0 && st.sep]}>
                    <Ionicons name="checkmark-circle" size={20} color={colors.success} />
                    <View style={{ flex: 1 }}>
                      <Text style={st.product}>{money(p.amount)}</Text>
                      <Text style={st.meta}>{[p.type, p.date && fmtDate(p.date)].filter(Boolean).join(' · ')}</Text>
                    </View>
                  </View>
                ))}
              </Card>
            </>
          )}
        </FormScroll>

        {(inv.actions.validate || inv.actions.pay) && (
          <BottomBar>
            {inv.actions.validate && <Button title="Valider la facture" icon="shield-checkmark" big style={{ flex: 1 }} loading={busy === 'validate'} onPress={validate} />}
            {inv.actions.pay && <Button title={`Payer ${amount ? money(parseNum(amount)) : ''}`} icon="cash" variant="success" big style={{ flex: 1 }} loading={busy === 'pay'} onPress={pay} />}
          </BottomBar>
        )}
      </View>
    </>
  );
}

function Amount({ label, value, color = colors.text }: { label: string; value: string; color?: string }) {
  return (
    <View style={{ flex: 1 }}>
      <Text style={st.meta}>{label}</Text>
      <Text style={[st.amount, { color }]} numberOfLines={1} adjustsFontSizeToFit>{value}</Text>
    </View>
  );
}

const st = StyleSheet.create({
  top: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  ref: { fontSize: 20, fontWeight: '900', color: colors.text, flexShrink: 1 },
  supplier: { fontSize: 15, fontWeight: '700', color: colors.muted },
  amounts: { flexDirection: 'row', gap: 8, marginTop: 4 },
  amount: { fontSize: 16, fontWeight: '900' },
  meta: { fontSize: 12, color: colors.muted },
  section: { fontSize: 16, fontWeight: '800', color: colors.text },
  label: { fontSize: 13, fontWeight: '700', color: colors.muted },
  line: { flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 10 },
  sep: { borderTopWidth: 1, borderTopColor: colors.border },
  product: { fontSize: 15, fontWeight: '800', color: colors.text },
});
