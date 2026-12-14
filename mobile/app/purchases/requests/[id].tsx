import Ionicons from '@expo/vector-icons/Ionicons';
import { Stack, useFocusEffect, useLocalSearchParams, useRouter } from 'expo-router';
import { useCallback, useState } from 'react';
import { Alert, RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { BottomBar } from '@/components/BottomBar';
import { NoteModal } from '@/components/NoteModal';
import { PO_COLORS, PR_COLORS } from '@/components/PurchaseCards';
import { Badge, Button, Card, Loading, Notice, SectionTitle } from '@/components/ui';
import { api } from '@/lib/api';
import { fmtDate } from '@/lib/format';
import { colors } from '@/lib/theme';
import type { PrDetail } from '@/lib/types';

const VIOLET = '#7C3AED';

/** Détail d'une demande d'achat, avec approbation (acheteur), validation (responsable) ou refus motivé. */
export default function RequestDetail() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const router = useRouter();
  const [pr, setPr] = useState<PrDetail | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState<string | null>(null);
  const [rejecting, setRejecting] = useState(false);
  const [refreshing, setRefreshing] = useState(false);

  const load = useCallback(async () => {
    try { setPr(await api<PrDetail>(`/purchases/requests/${id}`)); setError(null); } catch (e: any) { setError(e.message); }
  }, [id]);
  useFocusEffect(useCallback(() => { load(); }, [load]));

  const post = async (action: 'approve' | 'validate' | 'reject', body?: object) => {
    setBusy(action);
    try {
      const r = await api<{ message: string }>(`/purchases/requests/${id}/${action}`, { method: 'POST', body });
      Alert.alert('C\'est fait', r.message);
      await load();
    } catch (e: any) {
      if (action === 'reject') throw e;
      setError(e.message);
    } finally { setBusy(null); }
  };

  if (!pr) {
    return (
      <>
        <Stack.Screen options={{ title: 'Demande d\'achat', headerStyle: { backgroundColor: VIOLET } }} />
        {error ? <View style={{ padding: 16 }}><Notice kind="error" text={error} /></View> : <Loading />}
      </>
    );
  }

  const [fg, bg] = PR_COLORS[pr.status] ?? PR_COLORS.draft;
  const { approve, validate, reject } = pr.actions;

  return (
    <>
      <Stack.Screen options={{ title: pr.reference, headerStyle: { backgroundColor: VIOLET } }} />
      <View style={{ flex: 1 }}>
        <ScrollView
          contentContainerStyle={st.page}
          refreshControl={<RefreshControl refreshing={refreshing} onRefresh={async () => { setRefreshing(true); await load(); setRefreshing(false); }} />}
        >
          {error && <Notice kind="error" text={error} onClose={() => setError(null)} />}

          <Card style={{ gap: 8 }}>
            <View style={st.top}>
              <Text style={st.ref}>{pr.reference}</Text>
              <Badge text={pr.status_label} color={fg} bg={bg} />
            </View>
            {pr.auto && <Text style={st.auto}><Ionicons name="flash" size={13} /> Demande automatique (produits sous le seuil)</Text>}
            <Step done icon="person-outline" text={`Demandée par ${pr.by ?? '—'}${pr.date ? ` le ${fmtDate(pr.date)}` : ''}`} />
            {pr.approved_by && <Step done icon="checkmark-circle-outline" text={`Approuvée par ${pr.approved_by}${pr.approved_at ? ` le ${fmtDate(pr.approved_at)}` : ''}`} />}
            {pr.validated_by && <Step done icon="shield-checkmark-outline" text={`Validée par ${pr.validated_by}${pr.validated_at ? ` le ${fmtDate(pr.validated_at)}` : ''}`} />}
            {pr.rejected_by && <Step danger icon="close-circle-outline" text={`Refusée par ${pr.rejected_by}`} />}
          </Card>

          {pr.rejection_reason && <Notice kind="error" text={`Motif du refus : ${pr.rejection_reason}`} />}
          {pr.next_step && <Notice kind="info" text={pr.next_step.charAt(0).toUpperCase() + pr.next_step.slice(1)} />}
          {pr.notes && <Notice kind="warning" text={`Remarque : ${pr.notes}`} />}

          <SectionTitle>Produits demandés ({pr.items.length})</SectionTitle>
          <Card style={{ gap: 0, paddingVertical: 4 }}>
            {pr.items.map((it, i) => (
              <View key={i} style={[st.line, i > 0 && st.sep]}>
                <View style={{ flex: 1 }}>
                  <Text style={st.product}>{it.product}</Text>
                  {it.breakdown && it.breakdown !== it.qty_label && <Text style={st.sub}>{it.breakdown}</Text>}
                  {it.ordered_label && <Text style={[st.sub, { color: colors.success, fontWeight: '700' }]}>Commandé : {it.ordered_label}</Text>}
                  {it.notes && <Text style={[st.sub, { fontStyle: 'italic' }]}>{it.notes}</Text>}
                </View>
                <Text style={st.qty}>{it.qty_label}</Text>
              </View>
            ))}
          </Card>

          {pr.orders.length > 0 && (
            <>
              <SectionTitle>Bons de commande</SectionTitle>
              {pr.orders.map(o => {
                const [ofg, obg] = PO_COLORS[o.status] ?? PO_COLORS.pending;
                return (
                  <Card key={o.id} onPress={() => router.push({ pathname: '/purchases/orders/[id]', params: { id: String(o.id) } })} style={st.order}>
                    <View style={{ flex: 1 }}>
                      <Text style={st.product}>{o.reference}</Text>
                      <Text style={st.sub}>{o.supplier ?? 'Fournisseur à préciser'}</Text>
                    </View>
                    <Badge text={o.status_label} color={ofg} bg={obg} />
                    <Ionicons name="chevron-forward" size={18} color={colors.faint} />
                  </Card>
                );
              })}
            </>
          )}
          {(pr.status === 'approved' || pr.status === 'partially_ordered') && (
            <Notice kind="info" text="Les bons de commande (fournisseurs, prix, devis) se font sur le site." />
          )}
        </ScrollView>

        {(approve || validate || reject) && (
          <BottomBar>
            {reject && <Button title="Refuser" icon="close-circle" variant="danger" onPress={() => setRejecting(true)} disabled={!!busy} />}
            {approve && <Button title="Approuver" icon="checkmark-circle" variant="success" big style={{ flex: 1 }} loading={busy === 'approve'} onPress={() => post('approve')} />}
            {validate && <Button title="Valider" icon="shield-checkmark" variant="success" big style={{ flex: 1 }} loading={busy === 'validate'} onPress={() => post('validate')} />}
          </BottomBar>
        )}
      </View>

      <NoteModal
        visible={rejecting}
        title="Refuser la demande"
        placeholder="Motif du refus (obligatoire)"
        confirm="Refuser"
        danger
        onClose={() => setRejecting(false)}
        onSubmit={async note => {
          if (!note.trim()) { Alert.alert('Motif obligatoire', 'Indiquez le motif du refus.'); return; }
          try { await post('reject', { note }); setRejecting(false); } catch (e: any) { Alert.alert('Erreur', e.message); }
        }}
      />
    </>
  );
}

function Step({ icon, text, done, danger }: { icon: keyof typeof Ionicons.glyphMap; text: string; done?: boolean; danger?: boolean }) {
  const c = danger ? colors.danger : done ? colors.success : colors.muted;
  return (
    <View style={st.step}>
      <Ionicons name={icon} size={17} color={c} />
      <Text style={st.stepText}>{text}</Text>
    </View>
  );
}

const st = StyleSheet.create({
  page: { padding: 12, gap: 10, paddingBottom: 40 },
  top: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  ref: { fontSize: 20, fontWeight: '900', color: colors.text, flexShrink: 1 },
  auto: { fontSize: 13, color: colors.purchases, fontWeight: '700' },
  step: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  stepText: { fontSize: 14, color: colors.text, flex: 1 },
  line: { flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 10 },
  sep: { borderTopWidth: 1, borderTopColor: colors.border },
  product: { fontSize: 15, fontWeight: '800', color: colors.text },
  sub: { fontSize: 13, color: colors.muted, marginTop: 1 },
  qty: { fontSize: 16, fontWeight: '900', color: colors.text },
  order: { flexDirection: 'row', alignItems: 'center', gap: 10 },
});
