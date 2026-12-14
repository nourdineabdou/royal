import Ionicons from '@expo/vector-icons/Ionicons';
import { Stack, useLocalSearchParams, useRouter } from 'expo-router';
import { useCallback, useEffect, useRef, useState } from 'react';
import { Alert, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { BottomBar } from '@/components/BottomBar';
import { FormScroll } from '@/components/FormScroll';
import { STATUS_COLORS } from '@/components/KrCard';
import { NoteModal } from '@/components/NoteModal';
import { Scanner } from '@/components/Scanner';
import { Badge, Button, Card, Loading, Notice, SectionTitle, Stepper } from '@/components/ui';
import { api } from '@/lib/api';
import { displayUnit, fmtDate, fmtQty, fromInput, shortName, toInput } from '@/lib/format';
import { useSession } from '@/lib/session';
import { colors } from '@/lib/theme';
import type { KrDetail } from '@/lib/types';

type Msg = { kind: 'success' | 'error'; text: string } | null;

export default function KitchenRequestScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const router = useRouter();
  const { lookup } = useSession();
  const [kr, setKr] = useState<KrDetail | null>(null);
  const [msg, setMsg] = useState<Msg>(null);
  const [busy, setBusy] = useState<string | null>(null);
  const [note, setNote] = useState<null | 'contest' | 'reject'>(null);
  const [scan, setScan] = useState(false);

  // Saisies (en kg / L) par ligne
  const [qty, setQty] = useState<Record<number, string>>({});
  const [split, setSplit] = useState<Record<number, Record<number, string>>>({});
  const [stockId, setStockId] = useState<number | null>(null);
  const [receiver, setReceiver] = useState<number | null>(null);
  const scanned = useRef<Set<number>>(new Set());
  const qtyRef = useRef(qty);
  qtyRef.current = qty;

  const load = useCallback(async () => {
    try {
      const d = await api<KrDetail>(`/kitchen/requests/${id}`);
      setKr(d);
      scanned.current = new Set();
      if (d.actions.prepare && d.prepare) {
        const sid = d.prepare.default_stock ?? d.prepare.stocks[0]?.id ?? null;
        setStockId(sid);
        setReceiver(d.prepare.default_receiver);
        // Proposé : la quantité demandée, sans dépasser le disponible
        const q: Record<number, string> = {};
        d.items.forEach(i => { q[i.id] = toInput(Math.min(i.requested, d.prepare!.available[String(sid)]?.[String(i.product_id)] ?? 0), i.unit); });
        setQty(q);
      } else if (d.actions.approve && d.approve) {
        const q: Record<number, string> = {};
        d.items.forEach(i => { q[i.id] = toInput(d.approve!.column === 'delivered' ? i.delivered : i.requested, i.unit); });
        setQty(q);
      } else if (d.actions.take && (d.sites?.length ?? 0) > 1) {
        // Plusieurs sites : tout sur le premier, à répartir
        const s: Record<number, Record<number, string>> = {};
        d.items.forEach(i => { s[i.id] = { [d.sites![0].id]: toInput(i.delivered, i.unit) }; });
        setSplit(s);
      }
    } catch (e: any) { setMsg({ kind: 'error', text: e.message }); }
  }, [id]);
  useEffect(() => { load(); }, [load]);

  const run = async (key: string, path: string, body?: unknown, back = false) => {
    setBusy(key); setMsg(null);
    try {
      const r = await api<{ message: string }>(`/kitchen/requests/${id}/${path}`, { method: 'POST', body: body ?? {} });
      if (back) {
        Alert.alert('C\'est fait', r.message, [{ text: 'OK', onPress: () => router.back() }]);
      } else {
        setMsg({ kind: 'success', text: r.message });
        await load();
      }
    } catch (e: any) {
      setMsg({ kind: 'error', text: e.message });
    } finally { setBusy(null); }
  };

  if (!kr) return (<><Stack.Screen options={{ title: 'Demande', headerStyle: { backgroundColor: colors.kitchen } }} />{msg ? <View style={{ padding: 16 }}><Notice kind={msg.kind} text={msg.text} /></View> : <Loading />}</>);

  const [fg, bg] = STATUS_COLORS[kr.status];
  const a = kr.actions;
  const avail = (pid: number) => (stockId && kr.prepare ? kr.prepare.available[String(stockId)]?.[String(pid)] ?? 0 : 0);

  // Préparation au scan : un produit scanné remplace la quantité proposée, puis chaque scan ajoute
  const onCode = async (code: string) => {
    const hit = await lookup(code);
    if (!hit) return { ok: false, text: `Code inconnu : ${code}` };
    const item = kr.items.find(i => i.product_id === hit.product.id);
    if (!item) return { ok: false, text: `${hit.product.name} n'est pas dans cette demande.` };
    const first = !scanned.current.has(item.id);
    scanned.current.add(item.id);
    const total = (first ? 0 : fromInput(qtyRef.current[item.id] ?? '', item.unit)) + hit.pack.qty;
    qtyRef.current = { ...qtyRef.current, [item.id]: toInput(total, item.unit) };
    setQty(qtyRef.current);
    return { ok: true, text: `${item.name} : +1 ${shortName(hit.pack.name).toLowerCase()} (total ${fmtQty(total, item.unit)})` };
  };

  const prepare = () => {
    if (!stockId) { setMsg({ kind: 'error', text: 'Choisissez le magasin.' }); return; }
    if (!receiver) { setMsg({ kind: 'error', text: 'Choisissez le cuisinier qui reçoit.' }); return; }
    const delivered: Record<number, number> = {};
    kr.items.forEach(i => { delivered[i.id] = fromInput(qty[i.id] ?? '', i.unit); });
    run('prepare', 'prepare', { stock_id: stockId, delivered, receiver_id: receiver }, true);
  };

  const approve = () => {
    const q: Record<number, number> = {};
    kr.items.forEach(i => { q[i.id] = fromInput(qty[i.id] ?? '', i.unit); });
    run('approve', 'approve', { qty: q }, true);
  };

  const take = () => {
    const sites: Record<number, Record<number, number>> = {};
    Object.entries(split).forEach(([itemId, per]) => {
      const unit = kr.items.find(i => i.id === Number(itemId))?.unit ?? '';
      sites[Number(itemId)] = Object.fromEntries(Object.entries(per).map(([sid, v]) => [sid, fromInput(v, unit)]));
    });
    Alert.alert('Je prends', 'Confirmez que vous avez reçu cette marchandise. Elle sort du stock.', [
      { text: 'Annuler', style: 'cancel' },
      { text: 'Je confirme', onPress: () => run('take', 'take', { sites }) },
    ]);
  };

  const cancel = () => Alert.alert('Annuler la demande', `Annuler ${kr.reference} ?`, [
    { text: 'Non', style: 'cancel' },
    { text: 'Annuler la demande', style: 'destructive', onPress: () => run('cancel', 'cancel', {}, true) },
  ]);

  const multiSites = a.take && (kr.sites?.length ?? 0) > 1;
  const hasMainAction = a.take || a.prepare || a.approve;

  return (
    <>
      <Stack.Screen options={{ title: kr.reference, headerStyle: { backgroundColor: colors.kitchen } }} />
      <View style={{ flex: 1 }}>
        <FormScroll>
          {msg && <Notice kind={msg.kind} text={msg.text} onClose={() => setMsg(null)} />}

          <Card style={{ gap: 8 }}>
            <View style={st.row}>
              <Text style={st.kitchen}>{kr.kitchen}</Text>
              <Badge text={kr.status_label} color={fg} bg={bg} />
            </View>
            <Info icon="person-outline" text={`Demandée par ${kr.requester ?? '—'}${kr.created_at ? ' le ' + fmtDate(kr.created_at) : ''}`} />
            {kr.needed_on && <Info icon="calendar-outline" text={`Pour le ${kr.needed_on.split('-').reverse().join('/')}`} />}
            {kr.stock && <Info icon="business-outline" text={`Magasin : ${kr.stock}`} />}
            {kr.preparer && <Info icon="cube-outline" text={`Préparée par ${kr.preparer}${kr.receiver ? `, remise à ${kr.receiver}` : ''}`} />}
            {kr.approver && <Info icon="shield-checkmark-outline" text={`Approuvée par ${kr.approver}`} />}
            {kr.validator && <Info icon="checkmark-done-outline" text={`Prise par ${kr.validator}${kr.bs_number ? ` · ${kr.bs_number}` : ''}`} />}
            {kr.notes ? <Info icon="chatbox-outline" text={kr.notes} /> : null}
            {kr.contest_note ? <Notice kind="warning" text={kr.contest_note} /> : null}
          </Card>

          {/* ── Préparation (magasinier) ── */}
          {a.prepare && kr.prepare && (
            <>
              <SectionTitle>Magasin</SectionTitle>
              <Chips options={kr.prepare.stocks} value={stockId} onChange={setStockId} color={colors.stock} />
              <SectionTitle>Cuisinier qui reçoit</SectionTitle>
              <Chips options={kr.prepare.cooks} value={receiver} onChange={setReceiver} color={colors.kitchen} />
              <Button title="Scanner ce que je remets" icon="barcode-outline" variant="secondary" onPress={() => setScan(true)} />
            </>
          )}

          <SectionTitle>Produits ({kr.items.length})</SectionTitle>
          {kr.items.map(i => {
            const d = displayUnit(i.unit);
            const editing = a.prepare || a.approve;
            const line = kr.approve?.lines[String(i.id)];
            const entered = fromInput(qty[i.id] ?? '', i.unit);
            const free = a.prepare ? avail(i.product_id) : line ? line.in_stock - line.reserved : null;
            const over = editing && free !== null && entered > free + 0.0001;
            return (
              <Card key={i.id} style={[{ gap: 8 }, over && { borderColor: colors.danger, borderWidth: 2 }]}>
                <Text style={st.name}>{i.name}</Text>
                <View style={st.qtyInfo}>
                  <Text style={st.muted}>Demandé : <Text style={st.strong}>{i.requested_label}</Text></Text>
                  {i.delivered_label && !a.prepare ? <Text style={st.muted}>Remis : <Text style={st.strong}>{i.delivered_label}</Text></Text> : null}
                </View>
                {a.prepare && <Text style={[st.muted, over && st.bad]}>Disponible : {fmtQty(free ?? 0, i.unit)}</Text>}
                {a.approve && line && (
                  <Text style={[st.muted, over && st.bad]}>
                    En stock : {fmtQty(line.in_stock, i.unit)}{line.reserved ? ` · réservé ailleurs : ${fmtQty(line.reserved, i.unit)}` : ''}
                    {' · '}reste après : <Text style={st.strong}>{fmtQty(line.in_stock - line.reserved - entered, i.unit)}</Text>
                  </Text>
                )}
                {editing && (
                  <View style={st.editRow}>
                    <Text style={st.label}>{a.prepare ? 'Je remets' : 'Quantité approuvée'}</Text>
                    <Stepper value={qty[i.id] ?? ''} onChange={v => setQty(q => ({ ...q, [i.id]: v }))} suffix={d.label} width={170} />
                  </View>
                )}
                {multiSites && kr.sites!.map(s => (
                  <View key={s.id} style={st.editRow}>
                    <Text style={st.label}>{s.name}</Text>
                    <Stepper value={split[i.id]?.[s.id] ?? ''} onChange={v => setSplit(p => ({ ...p, [i.id]: { ...(p[i.id] ?? {}), [s.id]: v } }))} suffix={d.label} width={170} />
                  </View>
                ))}
                {i.sites.length > 0 && <Text style={st.muted}>Réparti : {i.sites.map(x => `${x.site} ${x.label}`).join(', ')}</Text>}
              </Card>
            );
          })}
          {multiSites && <Notice kind="info" text="Répartissez ce que vous recevez entre vos sites (le total doit correspondre)." />}

          {a.cancel && <Button title="Annuler la demande" icon="close-circle-outline" variant="ghost" onPress={cancel} loading={busy === 'cancel'} />}
        </FormScroll>

        {hasMainAction && (
          <BottomBar>
            {a.take && (
              <>
                <Button title="Problème" icon="alert-circle-outline" variant="secondary" onPress={() => setNote('contest')} />
                <Button title="Je prends" icon="checkmark-done" variant="success" big style={{ flex: 1 }} loading={busy === 'take'} onPress={take} />
              </>
            )}
            {a.prepare && <Button title="Remettre au cuisinier" icon="send" variant="success" big style={{ flex: 1 }} loading={busy === 'prepare'} onPress={prepare} />}
            {a.approve && (
              <>
                <Button title="Refuser" icon="close" variant="secondary" onPress={() => setNote('reject')} />
                <Button title="Approuver" icon="shield-checkmark" variant="success" big style={{ flex: 1 }} loading={busy === 'approve'} onPress={approve} />
              </>
            )}
          </BottomBar>
        )}
      </View>

      <NoteModal
        visible={note !== null}
        title={note === 'reject' ? (kr.prepared ? 'Renvoyer au magasinier' : 'Refuser la demande') : 'Signaler un problème'}
        placeholder={note === 'reject' ? 'Motif du refus…' : 'Ex : quantité incorrecte, produit abîmé…'}
        confirm={note === 'reject' ? 'Refuser' : 'Renvoyer au magasin'}
        danger
        onClose={() => setNote(null)}
        onSubmit={async n => { setNote(null); await run(note!, note === 'reject' ? 'reject' : 'contest', { note: n }, true); }}
      />
      <Scanner visible={scan} onClose={() => setScan(false)} onCode={onCode} title="Préparation" />
    </>
  );
}

function Info({ icon, text }: { icon: React.ComponentProps<typeof Ionicons>['name']; text: string }) {
  return (
    <View style={st.info}>
      <Ionicons name={icon} size={16} color={colors.muted} />
      <Text style={st.infoText}>{text}</Text>
    </View>
  );
}

function Chips({ options, value, onChange, color }: { options: { id: number; name: string }[]; value: number | null; onChange: (id: number) => void; color: string }) {
  return (
    <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 8 }} keyboardShouldPersistTaps="handled">
      {options.map(o => (
        <Pressable key={o.id} onPress={() => onChange(o.id)} style={[st.chip, value === o.id && { backgroundColor: color, borderColor: color }]}>
          <Text style={[st.chipText, value === o.id && { color: '#fff' }]}>{o.name}</Text>
        </Pressable>
      ))}
    </ScrollView>
  );
}

const st = StyleSheet.create({
  row: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  kitchen: { fontSize: 19, fontWeight: '800', color: colors.text, flexShrink: 1 },
  info: { flexDirection: 'row', alignItems: 'flex-start', gap: 8 },
  infoText: { flex: 1, fontSize: 14, color: colors.text },
  name: { fontSize: 17, fontWeight: '800', color: colors.text },
  qtyInfo: { flexDirection: 'row', flexWrap: 'wrap', gap: 14 },
  muted: { fontSize: 14, color: colors.muted },
  strong: { fontWeight: '800', color: colors.text },
  bad: { color: colors.danger, fontWeight: '700' },
  editRow: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 10, paddingTop: 6, borderTopWidth: 1, borderColor: colors.border },
  label: { flex: 1, fontSize: 15, fontWeight: '700', color: colors.text },
  chip: { paddingHorizontal: 14, height: 40, borderRadius: 20, justifyContent: 'center', backgroundColor: '#fff', borderWidth: 1, borderColor: colors.border },
  chipText: { fontSize: 14, fontWeight: '700', color: colors.text },
});
