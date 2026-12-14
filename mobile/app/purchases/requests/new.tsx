import Ionicons from '@expo/vector-icons/Ionicons';
import { Stack, useLocalSearchParams, useRouter } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { Alert, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { BottomBar } from '@/components/BottomBar';
import { FormScroll } from '@/components/FormScroll';
import { ProductPicker } from '@/components/ProductPicker';
import { Scanner } from '@/components/Scanner';
import { Button, Card, Empty, Field, Loading, Notice, SectionTitle, Stepper } from '@/components/ui';
import { api } from '@/lib/api';
import { displayUnit, fmtQty, num, parseNum, plural, shortName } from '@/lib/format';
import { useSession } from '@/lib/session';
import { colors, radius } from '@/lib/theme';
import type { CatalogProduct, Pack } from '@/lib/types';

type Line = { key: string; product: CatalogProduct; packId: number | null; count: string; note: string };

const packOf = (l: Line): Pack | undefined => l.product.packagings.find(p => p.id === l.packId);
const baseQty = (l: Line) => parseNum(l.count) * (packOf(l)?.qty ?? displayUnit(l.product.unit).factor);
/** Emballage d'achat proposé : le plus grand (carton, sac…), celui qu'on commande au fournisseur. */
const buyPack = (p: CatalogProduct) =>
  [...p.packagings].filter(x => x.qty > 0 && (x.variant ?? 0) === 0).sort((a, b) => b.qty - a.qty)[0] ?? p.packagings.find(x => x.qty > 0);

/**
 * Nouvelle demande d'achat. Elle part au bon niveau selon qui l'envoie :
 * magasinier → approbation de l'acheteur ; acheteur → validation du responsable ; responsable → validée d'office.
 * Paramètre facultatif « prefill » : [[produit, quantité de base], …] depuis l'écran Ruptures.
 */
export default function NewPurchaseRequest() {
  const { prefill } = useLocalSearchParams<{ prefill?: string }>();
  const router = useRouter();
  const { loadCatalog, lookup } = useSession();
  const [ready, setReady] = useState(false);
  const [lines, setLines] = useState<Line[]>([]);
  const [notes, setNotes] = useState('');
  const [scan, setScan] = useState(false);
  const [pick, setPick] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const seq = useRef(0);

  useEffect(() => {
    (async () => {
      try {
        const catalog = await loadCatalog();
        if (prefill) {
          const byId = new Map(catalog.map(p => [p.id, p]));
          const rows: [number, number][] = JSON.parse(prefill);
          setLines(rows.filter(([pid]) => byId.has(pid)).map(([pid, qty]) => {
            const product = byId.get(pid)!;
            const pack = buyPack(product);
            // En emballages entiers si possible, sinon en kg / L
            const n = pack ? qty / pack.qty : 0;
            const whole = pack && Math.abs(n - Math.round(n)) < 0.001 && n >= 1;
            return {
              key: String(++seq.current), product, note: '',
              packId: whole ? pack!.id : null,
              count: String(whole ? Math.round(n) : Math.round((qty / displayUnit(product.unit).factor) * 1000) / 1000).replace('.', ','),
            };
          }));
        }
        setReady(true);
      } catch (e: any) { setError(e.message); setReady(true); }
    })();
  }, [prefill, loadCatalog]);

  const addOne = (product: CatalogProduct, packId: number | null) => setLines(list => {
    const i = list.findIndex(l => l.product.id === product.id && l.packId === packId);
    if (i >= 0) return [{ ...list[i], count: String(parseNum(list[i].count) + 1).replace('.', ',') }, ...list.filter((_, k) => k !== i)];
    return [{ key: String(++seq.current), product, packId, count: '1', note: '' }, ...list];
  });
  const update = (key: string, patch: Partial<Line>) => setLines(list => list.map(l => l.key === key ? { ...l, ...patch } : l));

  const onCode = async (code: string) => {
    const hit = await lookup(code);
    if (!hit) return { ok: false, text: `Code inconnu : ${code}` };
    addOne(hit.product, hit.pack.id);
    return { ok: true, text: `${hit.product.name} : +1 ${shortName(hit.pack.name).toLowerCase()}` };
  };

  const valid = lines.filter(l => baseQty(l) > 0);

  const submit = async () => {
    if (!valid.length) { setError('Ajoutez au moins un produit.'); return; }
    setBusy(true); setError(null);
    try {
      // Une ligne par produit (quantités additionnées, en unité de base)
      const per = new Map<number, { quantity: number; notes: string[] }>();
      valid.forEach(l => {
        const e = per.get(l.product.id) ?? { quantity: 0, notes: [] };
        e.quantity += baseQty(l);
        if (l.note.trim()) e.notes.push(l.note.trim());
        per.set(l.product.id, e);
      });
      const items = [...per.entries()].map(([product_id, e]) => ({ product_id, quantity: Math.round(e.quantity * 100) / 100, notes: e.notes.join(' · ') || null }));
      const r = await api<{ id: number; message: string }>('/purchases/requests', { method: 'POST', body: { notes: notes.trim() || null, items } });
      Alert.alert('Demande envoyée', r.message, [{ text: 'OK', onPress: () => router.replace({ pathname: '/purchases/requests/[id]', params: { id: String(r.id) } }) }]);
    } catch (e: any) {
      setError(e.message);
    } finally { setBusy(false); }
  };

  return (
    <>
      <Stack.Screen options={{ title: 'Nouvelle demande d\'achat', headerStyle: { backgroundColor: colors.purchases } }} />
      {!ready ? <Loading /> : (
        <View style={{ flex: 1 }}>
          <FormScroll>
            {error && <Notice kind="error" text={error} onClose={() => setError(null)} />}
            {prefill && lines.length > 0 && <Notice kind="info" text="Quantités conseillées pour remonter au-dessus du seuil : ajustez si besoin." />}

            <SectionTitle right={lines.length ? <Text style={st.count}>{valid.length} produit(s)</Text> : undefined}>Produits</SectionTitle>
            <View style={st.tools}>
              <Pressable onPress={() => setScan(true)} style={({ pressed }) => [st.tool, { backgroundColor: colors.purchases }, pressed && { opacity: 0.85 }]}>
                <Ionicons name="barcode-outline" size={28} color="#fff" /><Text style={st.toolText}>Scanner</Text>
              </Pressable>
              <Pressable onPress={() => setPick(true)} style={({ pressed }) => [st.tool, st.toolAlt, pressed && { opacity: 0.85 }]}>
                <Ionicons name="search" size={26} color={colors.purchases} /><Text style={[st.toolText, { color: colors.purchases }]}>Chercher</Text>
              </Pressable>
            </View>

            {!lines.length ? <Empty icon="cart-outline" title="Aucun produit" text="Scannez un article ou cherchez un produit à commander." /> : lines.map(l => {
              const p = l.product;
              const pack = packOf(l);
              const d = displayUnit(p.unit);
              return (
                <Card key={l.key} style={{ gap: 10 }}>
                  <View style={st.head}>
                    <Text style={[st.name, { flex: 1 }]}>{p.name}</Text>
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
                  <Field value={l.note} onChangeText={v => update(l.key, { note: v })} placeholder="Précision (marque, qualité…) — facultatif" />
                </Card>
              );
            })}

            <Field label="Remarque (facultatif)" value={notes} onChangeText={setNotes} placeholder="Ex : pour l'événement de samedi" multiline />
          </FormScroll>

          <BottomBar>
            <Button title={`Envoyer la demande${valid.length ? ` (${num(valid.length)})` : ''}`} icon="send" big loading={busy} style={{ flex: 1, backgroundColor: colors.purchases }} onPress={submit} disabled={!valid.length} />
          </BottomBar>
        </View>
      )}

      <Scanner visible={scan} onClose={() => setScan(false)} onCode={onCode} title="Demande d'achat" />
      <ProductPicker visible={pick} onClose={() => setPick(false)} onPick={p => { addOne(p, buyPack(p)?.id ?? null); setPick(false); }} />
    </>
  );
}

const st = StyleSheet.create({
  count: { fontSize: 13, fontWeight: '700', color: colors.muted },
  tools: { flexDirection: 'row', gap: 10 },
  tool: { flex: 1, height: 72, borderRadius: radius.lg, alignItems: 'center', justifyContent: 'center', gap: 2 },
  toolAlt: { backgroundColor: '#fff', borderWidth: 2, borderColor: '#FFEDD5' },
  toolText: { color: '#fff', fontSize: 15, fontWeight: '800' },
  head: { flexDirection: 'row', gap: 10 },
  name: { fontSize: 17, fontWeight: '800', color: colors.text },
  chip: { paddingHorizontal: 12, height: 36, borderRadius: 18, justifyContent: 'center', backgroundColor: colors.bg, borderWidth: 1, borderColor: colors.border },
  chipOn: { backgroundColor: colors.purchases, borderColor: colors.purchases },
  chipText: { fontSize: 13, fontWeight: '700', color: colors.text },
  qtyRow: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  eq: { flex: 1, textAlign: 'right', fontSize: 17, fontWeight: '800', color: colors.text },
});
