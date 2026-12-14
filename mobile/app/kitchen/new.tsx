import Ionicons from '@expo/vector-icons/Ionicons';
import { Stack, useLocalSearchParams, useRouter } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { Alert, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { BottomBar } from '@/components/BottomBar';
import { Chips } from '@/components/Chips';
import { FormScroll } from '@/components/FormScroll';
import { ProductPicker } from '@/components/ProductPicker';
import { Scanner } from '@/components/Scanner';
import { Button, Card, Empty, Field, Loading, Notice, SectionTitle, Stepper } from '@/components/ui';
import { api } from '@/lib/api';
import { displayUnit, fmtQty, parseNum, plural, shortName } from '@/lib/format';
import { useSession } from '@/lib/session';
import { colors, radius } from '@/lib/theme';
import type { CatalogProduct, Option, Pack } from '@/lib/types';

type Form = { kitchens: string[]; last_kitchen: string | null; stocks?: Option[]; available?: Record<string, Record<string, number>>; default_stock?: number | null; cooks?: Option[] };
type Line = { key: string; product: CatalogProduct; packId: number | null; count: string };

const packOf = (l: Line): Pack | undefined => l.product.packagings.find(p => p.id === l.packId);
const baseQty = (l: Line) => parseNum(l.count) * (packOf(l)?.qty ?? displayUnit(l.product.unit).factor);
const defaultPack = (p: CatalogProduct) =>
  (p.packagings.find(x => x.level === 'inner' && (x.variant ?? 0) === 0) ?? p.packagings.find(x => x.qty > 0))?.id ?? null;
const day = (offset: number) => { const d = new Date(); d.setDate(d.getDate() + offset); return d.toISOString().slice(0, 10); };

/** Nouvelle demande (cuisinier) ou nouvelle sortie initiée par le magasinier (mode = store). */
export default function NewKitchenRequest() {
  const { mode } = useLocalSearchParams<{ mode: 'cook' | 'store' }>();
  const isStore = mode === 'store';
  const router = useRouter();
  const { loadCatalog, lookup } = useSession();
  const [form, setForm] = useState<Form | null>(null);
  const [kitchen, setKitchen] = useState('');
  const [stockId, setStockId] = useState<number | null>(null);
  const [receiver, setReceiver] = useState<number | null>(null);
  const [neededOn, setNeededOn] = useState<string | null>(null);
  const [notes, setNotes] = useState('');
  const [lines, setLines] = useState<Line[]>([]);
  const [scan, setScan] = useState(false);
  const [pick, setPick] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const seq = useRef(0);

  useEffect(() => {
    (async () => {
      try {
        const [f] = await Promise.all([api<Form>('/kitchen/form'), loadCatalog()]);
        setForm(f);
        setKitchen(isStore ? '' : f.last_kitchen ?? '');
        setStockId(f.default_stock ?? f.stocks?.[0]?.id ?? null);
      } catch (e: any) { setError(e.message); }
    })();
  }, [isStore, loadCatalog]);

  const avail = (pid: number) => (stockId && form?.available ? form.available[String(stockId)]?.[String(pid)] ?? 0 : null);

  const addOne = (product: CatalogProduct, packId: number | null) => setLines(list => {
    const i = list.findIndex(l => l.product.id === product.id && l.packId === packId);
    if (i >= 0) return [{ ...list[i], count: String(parseNum(list[i].count) + 1).replace('.', ',') }, ...list.filter((_, k) => k !== i)];
    return [{ key: String(++seq.current), product, packId, count: '1' }, ...list];
  });
  const update = (key: string, patch: Partial<Line>) => setLines(list => list.map(l => l.key === key ? { ...l, ...patch } : l));

  const onCode = async (code: string) => {
    const hit = await lookup(code);
    if (!hit) return { ok: false, text: `Code inconnu : ${code}` };
    addOne(hit.product, hit.pack.id);
    return { ok: true, text: `${hit.product.name} : +1 ${shortName(hit.pack.name).toLowerCase()}` };
  };

  const perProduct: Record<number, number> = {};
  lines.forEach(l => { perProduct[l.product.id] = (perProduct[l.product.id] ?? 0) + baseQty(l); });
  const shortage = isStore && Object.entries(perProduct).some(([pid, q]) => q > (avail(Number(pid)) ?? 0) + 0.0001);
  const valid = lines.filter(l => baseQty(l) > 0);

  const submit = async () => {
    if (!isStore && !kitchen.trim()) { setError('Indiquez la cuisine.'); return; }
    if (isStore && !receiver) { setError('Choisissez le cuisinier qui reçoit.'); return; }
    if (!valid.length) { setError('Ajoutez au moins un produit.'); return; }
    if (shortage) { setError('Certaines quantités dépassent le disponible (en rouge).'); return; }
    setBusy(true); setError(null);
    try {
      const items = Object.entries(perProduct).filter(([, q]) => q > 0).map(([pid, q]) => ({ product_id: Number(pid), quantity: Math.round(q * 100) / 100 }));
      const body = isStore
        ? { stock_id: stockId, receiver_id: receiver, kitchen: kitchen.trim() || null, needed_on: neededOn, notes, items }
        : { kitchen: kitchen.trim(), needed_on: neededOn, notes, items };
      const r = await api<{ id: number; message: string }>(isStore ? '/kitchen/store-requests' : '/kitchen/requests', { method: 'POST', body });
      Alert.alert('Envoyé', r.message, [{ text: 'OK', onPress: () => router.replace({ pathname: '/kitchen/[id]', params: { id: String(r.id) } }) }]);
    } catch (e: any) {
      setError(e.message);
    } finally { setBusy(false); }
  };

  const title = isStore ? 'Nouvelle sortie' : 'Nouvelle demande';

  return (
    <>
      <Stack.Screen options={{ title, headerStyle: { backgroundColor: isStore ? colors.stock : colors.kitchen } }} />
      {!form && !error ? <Loading /> : (
        <View style={{ flex: 1 }}>
          <FormScroll>
            {error && <Notice kind="error" text={error} onClose={() => setError(null)} />}
            {isStore && <Notice kind="info" text="Sortie remise directement : le cuisinier la confirme ensuite sur son téléphone." />}

            {isStore && form?.stocks && (
              <>
                <SectionTitle>Magasin</SectionTitle>
                <Chips items={form.stocks.map(s => ({ key: s.id, label: s.name }))} value={stockId} onChange={v => setStockId(Number(v))} color={colors.stock} />
                <SectionTitle>Cuisinier qui reçoit</SectionTitle>
                <Chips items={(form.cooks ?? []).map(c => ({ key: c.id, label: c.name }))} value={receiver} onChange={v => setReceiver(Number(v))} color={colors.kitchen} />
              </>
            )}

            <SectionTitle>Cuisine</SectionTitle>
            <Chips items={(form?.kitchens ?? []).map(k => ({ key: k, label: k }))} value={kitchen} onChange={v => setKitchen(String(v))} color={colors.kitchen} />
            <Field value={kitchen} onChangeText={setKitchen} placeholder={isStore ? 'Facultatif : celle du cuisinier par défaut' : 'Ou écrivez le nom de la cuisine'} />

            <SectionTitle>Pour quand</SectionTitle>
            <Chips
              items={[{ key: '', label: 'Dès que possible' }, { key: day(0), label: 'Aujourd\'hui' }, { key: day(1), label: 'Demain' }]}
              value={neededOn ?? ''} onChange={v => setNeededOn(v ? String(v) : null)} color={colors.primary}
            />

            <SectionTitle right={lines.length ? <Text style={st.count}>{valid.length} produit(s)</Text> : undefined}>Produits</SectionTitle>
            <View style={st.tools}>
              <Pressable onPress={() => setScan(true)} style={({ pressed }) => [st.tool, { backgroundColor: colors.kitchen }, pressed && { opacity: 0.85 }]}>
                <Ionicons name="barcode-outline" size={28} color="#fff" /><Text style={st.toolText}>Scanner</Text>
              </Pressable>
              <Pressable onPress={() => setPick(true)} style={({ pressed }) => [st.tool, st.toolAlt, pressed && { opacity: 0.85 }]}>
                <Ionicons name="search" size={26} color={colors.kitchen} /><Text style={[st.toolText, { color: colors.kitchen }]}>Chercher</Text>
              </Pressable>
            </View>

            {!lines.length ? <Empty icon="basket-outline" title="Aucun produit" text="Scannez un article ou cherchez un produit." /> : lines.map(l => {
              const p = l.product;
              const pack = packOf(l);
              const d = displayUnit(p.unit);
              const free = avail(p.id);
              const over = isStore && free !== null && (perProduct[p.id] ?? 0) > free + 0.0001;
              return (
                <Card key={l.key} style={[{ gap: 10 }, over && { borderColor: colors.danger, borderWidth: 2 }]}>
                  <View style={st.head}>
                    <View style={{ flex: 1 }}>
                      <Text style={st.name}>{p.name}</Text>
                      {isStore && free !== null && <Text style={[st.sub, over && { color: colors.danger, fontWeight: '700' }]}>Disponible : {fmtQty(free, p.unit)}</Text>}
                    </View>
                    <Pressable hitSlop={10} onPress={() => setLines(list => list.filter(x => x.key !== l.key))}><Ionicons name="trash-outline" size={22} color={colors.danger} /></Pressable>
                  </View>
                  <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 6 }} keyboardShouldPersistTaps="handled">
                    {p.packagings.filter(x => x.qty > 0).map(x => (
                      <Pressable key={x.id} onPress={() => update(l.key, { packId: x.id })} style={[st.chip, l.packId === x.id && st.chipOn]}>
                        <Text style={[st.chipText, l.packId === x.id && { color: '#fff' }]}>{shortName(x.name)}{p.variants > 1 && x.brand ? ` · ${x.brand}` : ''} ({fmtQty(x.qty, p.unit)})</Text>
                      </Pressable>
                    ))}
                    <Pressable onPress={() => update(l.key, { packId: null })} style={[st.chip, l.packId === null && st.chipOn]}>
                      <Text style={[st.chipText, l.packId === null && { color: '#fff' }]}>En {d.label}</Text>
                    </Pressable>
                  </ScrollView>
                  <View style={st.qtyRow}>
                    <Stepper value={l.count} onChange={v => update(l.key, { count: v })} suffix={pack ? plural(pack.name, Math.max(parseNum(l.count), 2)) : d.label} width={190} />
                    <Text style={st.eq}>= {fmtQty(baseQty(l), p.unit)}</Text>
                  </View>
                </Card>
              );
            })}

            <Field label="Remarque (facultatif)" value={notes} onChangeText={setNotes} placeholder="Ex : pour le repas du soir" multiline />
          </FormScroll>

          <BottomBar>
            <Button title={isStore ? 'Remettre au cuisinier' : 'Envoyer la demande'} icon="send" variant={isStore ? 'success' : 'primary'} big loading={busy} style={{ flex: 1 }} onPress={submit} disabled={!valid.length} />
          </BottomBar>
        </View>
      )}

      <Scanner visible={scan} onClose={() => setScan(false)} onCode={onCode} title={title} />
      <ProductPicker
        visible={pick}
        onClose={() => setPick(false)}
        onPick={p => { addOne(p, defaultPack(p)); setPick(false); }}
        extra={p => { const f = avail(p.id); return isStore && f !== null ? `Disponible : ${fmtQty(f, p.unit)}` : null; }}
      />
    </>
  );
}

const st = StyleSheet.create({
  count: { fontSize: 13, fontWeight: '700', color: colors.muted },
  tools: { flexDirection: 'row', gap: 10 },
  tool: { flex: 1, height: 72, borderRadius: radius.lg, alignItems: 'center', justifyContent: 'center', gap: 2 },
  toolAlt: { backgroundColor: '#fff', borderWidth: 2, borderColor: colors.dangerSoft },
  toolText: { color: '#fff', fontSize: 15, fontWeight: '800' },
  head: { flexDirection: 'row', gap: 10 },
  name: { fontSize: 17, fontWeight: '800', color: colors.text },
  sub: { fontSize: 13, color: colors.muted, marginTop: 1 },
  chip: { paddingHorizontal: 12, height: 36, borderRadius: 18, justifyContent: 'center', backgroundColor: colors.bg, borderWidth: 1, borderColor: colors.border },
  chipOn: { backgroundColor: colors.kitchen, borderColor: colors.kitchen },
  chipText: { fontSize: 13, fontWeight: '700', color: colors.text },
  qtyRow: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  eq: { flex: 1, textAlign: 'right', fontSize: 17, fontWeight: '800', color: colors.text },
});
