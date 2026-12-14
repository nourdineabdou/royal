import Ionicons from '@expo/vector-icons/Ionicons';
import { Stack, useLocalSearchParams } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { Alert, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { BottomBar } from '@/components/BottomBar';
import { FormScroll } from '@/components/FormScroll';
import { ProductPicker } from '@/components/ProductPicker';
import { Scanner } from '@/components/Scanner';
import { Button, Card, Empty, Field, Loading, Notice, Stepper } from '@/components/ui';
import { api } from '@/lib/api';
import { displayUnit, fmtQty, parseNum, plural, shortName } from '@/lib/format';
import { useSession } from '@/lib/session';
import { colors, radius } from '@/lib/theme';
import type { CatalogProduct, Pack } from '@/lib/types';
import { useStockLevels } from '@/lib/useStock';

type Line = { key: string; product: CatalogProduct; packId: number | null; count: string };

const packOf = (l: Line): Pack | undefined => l.product.packagings.find(p => p.id === l.packId);
/** Quantité de la ligne en unité de base (vrac saisi en kg / L). */
const baseQty = (l: Line) => {
  const p = packOf(l);
  return parseNum(l.count) * (p ? p.qty : displayUnit(l.product.unit).factor);
};
/** Emballage proposé par défaut : le contenant unitaire (bocal…) de la 1re marque, sinon le premier. */
const defaultPack = (p: CatalogProduct) =>
  (p.packagings.find(x => x.level === 'inner' && (x.variant ?? 0) === 0) ?? p.packagings.find(x => x.qty > 0))?.id ?? null;

/** Sortie de produits par scan : chaque scan ajoute 1, puis on valide la sortie. */
export default function StockOut() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const { loadCatalog, lookup } = useSession();
  const { name, levels, error: loadError, reload } = useStockLevels(id);
  const [lines, setLines] = useState<Line[]>([]);
  const [scan, setScan] = useState(false);
  const [pick, setPick] = useState(false);
  const [notes, setNotes] = useState('');
  const [busy, setBusy] = useState(false);
  const [msg, setMsg] = useState<{ kind: 'success' | 'error'; text: string } | null>(null);
  const seq = useRef(0);

  useEffect(() => { loadCatalog().catch(e => setMsg({ kind: 'error', text: e.message })); }, [loadCatalog]);

  const addOne = (product: CatalogProduct, packId: number | null) => {
    setLines(list => {
      const i = list.findIndex(l => l.product.id === product.id && l.packId === packId);
      if (i >= 0) {
        const l = { ...list[i], count: String(parseNum(list[i].count) + 1).replace('.', ',') };
        return [l, ...list.filter((_, k) => k !== i)];
      }
      return [{ key: String(++seq.current), product, packId, count: '1' }, ...list];
    });
  };

  const onCode = async (code: string) => {
    const hit = await lookup(code);
    if (!hit) return { ok: false, text: `Code inconnu : ${code}` };
    addOne(hit.product, hit.pack.id);
    return { ok: true, text: `${hit.product.name} : +1 ${shortName(hit.pack.name).toLowerCase()}` };
  };

  const update = (key: string, patch: Partial<Line>) => setLines(list => list.map(l => l.key === key ? { ...l, ...patch } : l));

  // Total sorti par produit (plusieurs lignes possibles) comparé au disponible
  const outByProduct: Record<number, number> = {};
  lines.forEach(l => { outByProduct[l.product.id] = (outByProduct[l.product.id] ?? 0) + baseQty(l); });
  const shortages = Object.entries(outByProduct).filter(([pid, q]) => q > (levels?.[pid] ?? 0) + 0.0001);
  const valid = lines.filter(l => parseNum(l.count) > 0);

  const save = () => {
    if (!valid.length) return;
    if (shortages.length) {
      Alert.alert('Stock insuffisant', 'Certaines quantités dépassent ce qui est disponible. Corrigez les lignes en rouge.');
      return;
    }
    Alert.alert('Valider la sortie', `${valid.length} ligne(s) vont sortir de « ${name} ».`, [
      { text: 'Annuler', style: 'cancel' },
      {
        text: 'Valider', onPress: async () => {
          setBusy(true); setMsg(null);
          try {
            const body = {
              stock_id: Number(id),
              notes,
              lines: valid.map(l => packOf(l)
                ? { product_id: l.product.id, product_packaging_id: l.packId, count: parseNum(l.count) }
                : { product_id: l.product.id, product_packaging_id: null, count: Math.round(baseQty(l) * 100) / 100 }),
            };
            const r = await api<{ message: string }>('/stock/out', { method: 'POST', body });
            setMsg({ kind: 'success', text: r.message });
            setLines([]); setNotes('');
            reload();
          } catch (e: any) {
            setMsg({ kind: 'error', text: e.message });
          } finally { setBusy(false); }
        },
      },
    ]);
  };

  return (
    <>
      <Stack.Screen options={{ title: 'Sortie de produits', headerStyle: { backgroundColor: colors.danger } }} />
      {!levels && !loadError ? <Loading /> : (
        <View style={{ flex: 1 }}>
          <FormScroll>
            <Text style={st.where}><Ionicons name="business-outline" size={14} /> Depuis : {name}</Text>
            {loadError && <Notice kind="error" text={loadError} />}
            {msg && <Notice kind={msg.kind} text={msg.text} onClose={() => setMsg(null)} />}

            <View style={st.tools}>
              <Pressable onPress={() => setScan(true)} style={({ pressed }) => [st.tool, { backgroundColor: colors.danger }, pressed && { opacity: 0.85 }]}>
                <Ionicons name="barcode-outline" size={30} color="#fff" />
                <Text style={st.toolText}>Scanner</Text>
              </Pressable>
              <Pressable onPress={() => setPick(true)} style={({ pressed }) => [st.tool, st.toolAlt, pressed && { opacity: 0.85 }]}>
                <Ionicons name="search" size={28} color={colors.danger} />
                <Text style={[st.toolText, { color: colors.danger }]}>Chercher</Text>
              </Pressable>
            </View>

            {!lines.length ? (
              <Empty icon="scan-outline" title="Rien à sortir pour l'instant" text="Scannez chaque article qui sort du magasin : un scan = 1. Ou cherchez un produit." />
            ) : lines.map(l => {
              const p = l.product;
              const avail = levels?.[p.id] ?? 0;
              const short = (outByProduct[p.id] ?? 0) > avail + 0.0001;
              const pack = packOf(l);
              const d = displayUnit(p.unit);
              return (
                <Card key={l.key} style={[{ gap: 10 }, short && { borderColor: colors.danger, borderWidth: 2 }]}>
                  <View style={st.head}>
                    <View style={{ flex: 1 }}>
                      <Text style={st.name}>{p.name}</Text>
                      <Text style={[st.sub, short && { color: colors.danger, fontWeight: '700' }]}>Disponible : {fmtQty(avail, p.unit)}</Text>
                    </View>
                    <Pressable hitSlop={10} onPress={() => setLines(list => list.filter(x => x.key !== l.key))}>
                      <Ionicons name="trash-outline" size={22} color={colors.danger} />
                    </Pressable>
                  </View>
                  <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 6 }} keyboardShouldPersistTaps="handled">
                    {p.packagings.filter(x => x.qty > 0).map(x => (
                      <Pressable key={x.id} onPress={() => update(l.key, { packId: x.id })} style={[st.chip, l.packId === x.id && st.chipOn]}>
                        <Text style={[st.chipText, l.packId === x.id && { color: '#fff' }]}>
                          {shortName(x.name)}{p.variants > 1 && x.brand ? ` · ${x.brand}` : ''} ({fmtQty(x.qty, p.unit)})
                        </Text>
                      </Pressable>
                    ))}
                    <Pressable onPress={() => update(l.key, { packId: null })} style={[st.chip, l.packId === null && st.chipOn]}>
                      <Text style={[st.chipText, l.packId === null && { color: '#fff' }]}>Vrac ({d.label})</Text>
                    </Pressable>
                  </ScrollView>
                  <View style={st.qtyRow}>
                    <Stepper value={l.count} onChange={v => update(l.key, { count: v })} suffix={pack ? plural(pack.name, Math.max(parseNum(l.count), 2)) : d.label} width={190} />
                    <Text style={st.eq}>= {fmtQty(baseQty(l), p.unit)}</Text>
                  </View>
                </Card>
              );
            })}

            {lines.length > 0 && (
              <Field label="Motif (facultatif)" value={notes} onChangeText={setNotes} placeholder="Ex : service du soir, cuisine centrale" />
            )}
          </FormScroll>

          {lines.length > 0 && (
            <BottomBar>
              <Button title={`Valider la sortie (${valid.length})`} icon="checkmark-done" variant="danger" big loading={busy} onPress={save} style={{ flex: 1 }} disabled={!valid.length} />
            </BottomBar>
          )}
        </View>
      )}

      <Scanner visible={scan} onClose={() => setScan(false)} onCode={onCode} title="Sortie de produits" />
      <ProductPicker
        visible={pick}
        onClose={() => setPick(false)}
        onPick={p => { addOne(p, defaultPack(p)); setPick(false); }}
        extra={p => `Disponible : ${fmtQty(levels?.[p.id] ?? 0, p.unit)}`}
      />
    </>
  );
}

const st = StyleSheet.create({
  where: { fontSize: 14, color: colors.muted, fontWeight: '600' },
  tools: { flexDirection: 'row', gap: 10 },
  tool: { flex: 1, height: 84, borderRadius: radius.lg, alignItems: 'center', justifyContent: 'center', gap: 4 },
  toolAlt: { backgroundColor: '#fff', borderWidth: 2, borderColor: colors.dangerSoft },
  toolText: { color: '#fff', fontSize: 16, fontWeight: '800' },
  head: { flexDirection: 'row', gap: 10 },
  name: { fontSize: 17, fontWeight: '800', color: colors.text },
  sub: { fontSize: 13, color: colors.muted, marginTop: 1 },
  chip: { paddingHorizontal: 12, height: 36, borderRadius: 18, justifyContent: 'center', backgroundColor: colors.bg, borderWidth: 1, borderColor: colors.border },
  chipOn: { backgroundColor: colors.danger, borderColor: colors.danger },
  chipText: { fontSize: 13, fontWeight: '700', color: colors.text },
  qtyRow: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  eq: { flex: 1, textAlign: 'right', fontSize: 17, fontWeight: '800', color: colors.text },
});
