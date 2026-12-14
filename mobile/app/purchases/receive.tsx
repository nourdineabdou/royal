import Ionicons from '@expo/vector-icons/Ionicons';
import { Stack, useLocalSearchParams, useRouter } from 'expo-router';
import { useEffect, useMemo, useState } from 'react';
import { Alert, Pressable, StyleSheet, Text, View } from 'react-native';
import { BottomBar } from '@/components/BottomBar';
import { Chips } from '@/components/Chips';
import { FormScroll } from '@/components/FormScroll';
import { ProductPicker } from '@/components/ProductPicker';
import { Scanner } from '@/components/Scanner';
import { Button, Card, Empty, Field, Loading, Notice, SectionTitle, Stepper } from '@/components/ui';
import { api } from '@/lib/api';
import { displayUnit, fmtQty, num, parseNum, plural, shortName } from '@/lib/format';
import { useSession } from '@/lib/session';
import { colors, radius } from '@/lib/theme';
import type { CatalogProduct, Expected, ReceptionForm } from '@/lib/types';

const BULK = 'bulk';
type Entry = { product: CatalogProduct; counts: Record<string, string>; amount: string; expected?: Expected };

const usablePacks = (p: CatalogProduct) => p.packagings.filter(x => x.qty > 0);
/** Quantité reçue en unité de base (emballages + vrac saisi en kg / L). */
const baseOf = (e: Entry) =>
  usablePacks(e.product).reduce((t, x) => t + parseNum(e.counts[x.id]) * x.qty, 0) + parseNum(e.counts[BULK]) * displayUnit(e.product.unit).factor;
const inc = (v: string | undefined) => String(parseNum(v) + 1).replace('.', ',');

/**
 * Réception d'une livraison : depuis un bon de commande (?order=) ou réception directe (achat au marché…).
 * On scanne les cartons, bouteilles… ou on saisit le vrac pesé ; le stock est mis à jour à la validation.
 */
export default function Receive() {
  const { order: orderParam } = useLocalSearchParams<{ order?: string }>();
  const router = useRouter();
  const { loadCatalog, lookup } = useSession();
  const [form, setForm] = useState<ReceptionForm | null>(null);
  const [entries, setEntries] = useState<Entry[]>([]);
  const [supplierId, setSupplierId] = useState<number | null>(null);
  const [stockId, setStockId] = useState<number | null>(null);
  const [bl, setBl] = useState('');
  const [notes, setNotes] = useState('');
  const [scan, setScan] = useState(false);
  const [pick, setPick] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const order = form?.order ?? null;
  const direct = !orderParam;

  useEffect(() => {
    (async () => {
      try {
        const [f, catalog] = await Promise.all([
          api<ReceptionForm>(`/purchases/reception-form${orderParam ? `?order=${orderParam}` : ''}`),
          loadCatalog(),
        ]);
        setForm(f);
        setStockId(f.default_stock ?? f.stocks[0]?.id ?? null);
        setSupplierId(f.order?.supplier_id ?? null);
        if (f.order) {
          const byId = new Map(catalog.map(p => [p.id, p]));
          setEntries(f.order.expected.filter(e => byId.has(e.product_id)).map(e => ({ product: byId.get(e.product_id)!, counts: {}, amount: '', expected: e })));
        }
      } catch (e: any) { setError(e.message); }
    })();
  }, [orderParam, loadCatalog]);

  const setCount = (pid: number, key: string, v: string) =>
    setEntries(list => list.map(e => e.product.id === pid ? { ...e, counts: { ...e.counts, [key]: v } } : e));
  const setAmount = (pid: number, v: string) => setEntries(list => list.map(e => e.product.id === pid ? { ...e, amount: v } : e));

  /** Ajoute un emballage (scan) ou le produit (recherche). Refusé si le produit n'est pas dans la commande. */
  const add = (product: CatalogProduct, packId: number | null): string | null => {
    if (order && !entries.some(e => e.product.id === product.id)) {
      return `« ${product.name} » ne fait pas partie de cette commande : faites une réception directe pour ce produit.`;
    }
    setEntries(list => {
      const i = list.findIndex(e => e.product.id === product.id);
      const e: Entry = i >= 0 ? { ...list[i], counts: { ...list[i].counts } } : { product, counts: {}, amount: '' };
      if (packId) e.counts[packId] = inc(e.counts[packId]);
      if (i >= 0) return list.map((x, k) => k === i ? e : x);
      return [e, ...list];
    });
    return null;
  };

  const onCode = async (code: string) => {
    const hit = await lookup(code);
    if (!hit) return { ok: false, text: `Code inconnu : ${code}` };
    const err = add(hit.product, hit.pack.id);
    if (err) return { ok: false, text: err };
    const before = entries.find(e => e.product.id === hit.product.id);
    const n = parseNum(before?.counts[hit.pack.id]) + 1;
    return { ok: true, text: `${hit.product.name} : ${num(n)} ${plural(hit.pack.name, n)}` };
  };

  /** « Reçu conforme » : remplit le reste à recevoir, en emballages commandés si possible. */
  const fillRemaining = (e: Entry) => {
    const x = e.expected;
    if (!x || x.remaining <= 0) return;
    const pack = usablePacks(e.product).find(p => p.id === x.primary_pp);
    const counts: Record<string, string> = {};
    if (pack && Math.abs(x.remaining / pack.qty - Math.round(x.remaining / pack.qty)) < 0.001) {
      counts[pack.id] = String(Math.round(x.remaining / pack.qty));
    } else {
      counts[BULK] = String(Math.round((x.remaining / displayUnit(e.product.unit).factor) * 1000) / 1000).replace('.', ',');
    }
    setEntries(list => list.map(y => y.product.id === e.product.id ? { ...y, counts } : y));
  };

  const received = entries.filter(e => baseOf(e) > 0);
  const stockName = form?.stocks.find(s => s.id === stockId)?.name ?? '';
  const totalAmount = useMemo(() => entries.reduce((t, e) => t + parseNum(e.amount), 0), [entries]);

  const submit = () => {
    if (!supplierId) { setError('Choisissez le fournisseur qui a livré.'); return; }
    if (!stockId) { setError('Choisissez le stock de destination.'); return; }
    if (!received.length) { setError('Toutes les quantités sont à zéro.'); return; }
    setError(null);
    Alert.alert('Valider la réception ?', `${received.length} produit(s) vont entrer dans « ${stockName} ».`, [
      { text: 'Annuler', style: 'cancel' },
      { text: 'Valider', onPress: send },
    ]);
  };

  const send = async () => {
    setBusy(true);
    try {
      const products = received.map(e => ({
        product_id: e.product.id,
        levels: usablePacks(e.product).filter(x => parseNum(e.counts[x.id]) > 0).map(x => ({ product_packaging_id: x.id, count: parseNum(e.counts[x.id]) })),
        loose: Math.round(parseNum(e.counts[BULK]) * displayUnit(e.product.unit).factor * 100) / 100,
        amount: direct ? parseNum(e.amount) : undefined,
      }));
      const r = await api<{ message: string }>('/purchases/receptions', {
        method: 'POST',
        body: { purchase_order_id: order?.id ?? null, supplier_id: supplierId, stock_id: stockId, supplier_delivery_note: bl.trim() || null, notes: notes.trim() || null, products },
      });
      Alert.alert('Réception enregistrée', r.message, [{ text: 'OK', onPress: () => router.back() }]);
    } catch (e: any) {
      setError(e.message);
    } finally { setBusy(false); }
  };

  const title = order ? `Réception ${order.reference}` : 'Réception directe';

  return (
    <>
      <Stack.Screen options={{ title, headerStyle: { backgroundColor: colors.stock } }} />
      {!form && !error ? <Loading /> : !form ? <View style={{ padding: 16 }}><Notice kind="error" text={error!} /></View> : (
        <View style={{ flex: 1 }}>
          <FormScroll>
            {error && <Notice kind="error" text={error} onClose={() => setError(null)} />}
            {direct && <Notice kind="info" text="Achat sans bon de commande (marché, dépannage…) : le bon de commande est créé automatiquement." />}

            <SectionTitle>Fournisseur</SectionTitle>
            <Chips big color={colors.purchases} value={supplierId} onChange={v => setSupplierId(Number(v))}
              items={form.suppliers.map(s => ({ key: s.id, label: s.name }))} />

            <SectionTitle>Entre dans le stock</SectionTitle>
            <Chips big color={colors.stock} value={stockId} onChange={v => setStockId(Number(v))}
              items={form.stocks.map(s => ({ key: s.id, label: s.name }))} />

            <Field label="N° du bon de livraison (facultatif)" value={bl} onChangeText={setBl} placeholder="Ex : BL 2024-118" autoCapitalize="characters" />

            <SectionTitle right={received.length ? <Text style={st.counter}>{received.length} / {entries.length} reçu(s)</Text> : undefined}>Articles reçus</SectionTitle>
            <View style={st.tools}>
              <Pressable onPress={() => setScan(true)} style={({ pressed }) => [st.tool, { backgroundColor: colors.stock }, pressed && { opacity: 0.85 }]}>
                <Ionicons name="barcode-outline" size={28} color="#fff" /><Text style={st.toolText}>Scanner</Text>
              </Pressable>
              <Pressable onPress={() => setPick(true)} style={({ pressed }) => [st.tool, st.toolAlt, pressed && { opacity: 0.85 }]}>
                <Ionicons name="search" size={26} color={colors.stock} /><Text style={[st.toolText, { color: colors.stock }]}>Chercher</Text>
              </Pressable>
            </View>

            {!entries.length ? <Empty icon="cube-outline" title="Aucun article" text="Scannez les cartons, sacs, bouteilles… ou cherchez un produit à peser." /> : entries.map(e => {
              const p = e.product;
              const d = displayUnit(p.unit);
              const got = baseOf(e);
              const x = e.expected;
              const diff = x ? got - x.remaining : 0;
              const state = !x || got <= 0 ? null : Math.abs(diff) < 0.01 ? 'ok' : diff < 0 ? 'short' : 'over';
              return (
                <Card key={p.id} style={[{ gap: 10 }, state === 'ok' && { borderColor: colors.success, borderWidth: 2 }]}>
                  <View style={st.head}>
                    <View style={{ flex: 1 }}>
                      <Text style={st.name}>{p.name}</Text>
                      {x ? (
                        <Text style={st.sub}>
                          Commandé : {x.label} ({x.ordered_label}){x.received > 0 ? ` · déjà reçu ${x.received_label}` : ''}
                        </Text>
                      ) : p.summary ? <Text style={st.sub}>{p.summary}</Text> : null}
                    </View>
                    {!x && (
                      <Pressable hitSlop={10} onPress={() => setEntries(list => list.filter(y => y.product.id !== p.id))}>
                        <Ionicons name="trash-outline" size={22} color={colors.danger} />
                      </Pressable>
                    )}
                  </View>

                  {x && x.remaining > 0 && got <= 0 && (
                    <Pressable onPress={() => fillRemaining(e)} style={({ pressed }) => [st.fill, pressed && { opacity: 0.8 }]}>
                      <Ionicons name="checkmark-done" size={18} color={colors.success} />
                      <Text style={st.fillText}>Reçu conforme : {x.remaining_label}</Text>
                    </Pressable>
                  )}

                  {usablePacks(p).map(pk => (
                    <View key={pk.id} style={st.row}>
                      <Text style={st.rowLabel} numberOfLines={2}>
                        {shortName(pk.name)}{p.variants > 1 && pk.brand ? ` · ${pk.brand}` : ''}
                        <Text style={st.rowSub}>{`\n${fmtQty(pk.qty, p.unit)}`}</Text>
                      </Text>
                      <Stepper value={e.counts[pk.id] ?? ''} onChange={v => setCount(p.id, String(pk.id), v)} suffix={plural(pk.name, Math.max(parseNum(e.counts[pk.id]), 2))} width={180} />
                    </View>
                  ))}
                  <View style={st.row}>
                    <Text style={st.rowLabel}>En vrac<Text style={st.rowSub}>{`\npesé / compté`}</Text></Text>
                    <Stepper value={e.counts[BULK] ?? ''} onChange={v => setCount(p.id, BULK, v)} suffix={d.label} width={180} />
                  </View>

                  {direct && (
                    <Field value={e.amount} onChangeText={v => setAmount(p.id, v.replace(/[^0-9.,]/g, ''))} keyboardType="decimal-pad"
                      placeholder="Montant payé (facultatif)" suffix="MRU" />
                  )}

                  <View style={st.total}>
                    <Text style={st.totalLabel}>Reçu</Text>
                    <Text style={st.totalValue}>{fmtQty(got, p.unit)}</Text>
                  </View>
                  {state === 'short' && <Text style={[st.state, { color: colors.warning }]}>Il manque {fmtQty(-diff, p.unit)} (reliquat attendu plus tard)</Text>}
                  {state === 'over' && <Text style={[st.state, { color: colors.accounting }]}>Surplus de {fmtQty(diff, p.unit)} par rapport à la commande</Text>}
                  {state === 'ok' && <Text style={[st.state, { color: colors.success }]}>Conforme à la commande</Text>}
                </Card>
              );
            })}

            {direct && totalAmount > 0 && <Notice kind="info" text={`Montant total payé : ${num(totalAmount, 2)} MRU`} />}
            <Field label="Remarque (facultatif)" value={notes} onChangeText={setNotes} placeholder="Ex : 2 cartons abîmés refusés" multiline />
          </FormScroll>

          <BottomBar>
            <Button title={`Valider la réception${received.length ? ` (${received.length})` : ''}`} icon="checkmark-circle" variant="success" big
              loading={busy} disabled={!received.length} style={{ flex: 1 }} onPress={submit} />
          </BottomBar>
        </View>
      )}

      <Scanner visible={scan} onClose={() => setScan(false)} onCode={onCode} title={title} />
      <ProductPicker
        visible={pick}
        onClose={() => setPick(false)}
        onPick={p => {
          const err = add(p, null);
          if (err) Alert.alert('Produit hors commande', err);
          setPick(false);
        }}
        extra={p => order ? (entries.some(e => e.product.id === p.id) ? 'Dans la commande' : 'Hors commande') : null}
      />
    </>
  );
}

const st = StyleSheet.create({
  counter: { fontSize: 13, fontWeight: '700', color: colors.muted },
  tools: { flexDirection: 'row', gap: 10 },
  tool: { flex: 1, height: 72, borderRadius: radius.lg, alignItems: 'center', justifyContent: 'center', gap: 2 },
  toolAlt: { backgroundColor: '#fff', borderWidth: 2, borderColor: colors.successSoft },
  toolText: { color: '#fff', fontSize: 15, fontWeight: '800' },
  head: { flexDirection: 'row', gap: 10 },
  name: { fontSize: 17, fontWeight: '800', color: colors.text },
  sub: { fontSize: 13, color: colors.muted, marginTop: 2 },
  fill: { flexDirection: 'row', alignItems: 'center', gap: 8, alignSelf: 'flex-start', paddingHorizontal: 12, height: 38, borderRadius: 19, backgroundColor: colors.successSoft },
  fillText: { color: colors.success, fontWeight: '800', fontSize: 14 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  rowLabel: { flex: 1, fontSize: 15, fontWeight: '700', color: colors.text },
  rowSub: { fontSize: 12, fontWeight: '500', color: colors.muted },
  total: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', borderTopWidth: 1, borderTopColor: colors.border, paddingTop: 8 },
  totalLabel: { fontSize: 14, fontWeight: '700', color: colors.muted },
  totalValue: { fontSize: 19, fontWeight: '900', color: colors.text },
  state: { fontSize: 13, fontWeight: '700' },
});
