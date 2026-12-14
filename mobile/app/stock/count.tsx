import Ionicons from '@expo/vector-icons/Ionicons';
import { Stack, useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { Alert, Pressable, StyleSheet, Text, View } from 'react-native';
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

type Entry = { product: CatalogProduct; counts: Record<string, string>; flash?: number };
const BULK = 'bulk';

function total(e: Entry): number {
  const d = displayUnit(e.product.unit);
  return e.product.packagings.reduce((t, p) => t + parseNum(e.counts[p.id]) * p.qty, 0) + parseNum(e.counts[BULK]) * d.factor;
}

const packLabel = (p: Pack, product: CatalogProduct) =>
  `${shortName(p.name)}${product.variants > 1 && p.brand ? ` · ${p.brand}` : ''}`;

/**
 * Stock initial et inventaire : on scanne ou on cherche chaque produit, on compte
 * (en cartons, bocaux… et en vrac), puis on enregistre la quantité comptée.
 */
export default function Count() {
  const { id, mode } = useLocalSearchParams<{ id: string; mode: 'initial' | 'inventory' }>();
  const isInitial = mode === 'initial';
  const { loadCatalog, lookup } = useSession();
  const { name, levels, error: loadError, reload } = useStockLevels(id);
  const [entries, setEntries] = useState<Entry[]>([]);
  const [scan, setScan] = useState(false);
  const [pick, setPick] = useState(false);
  const [notes, setNotes] = useState('');
  const [busy, setBusy] = useState(false);
  const [msg, setMsg] = useState<{ kind: 'success' | 'error'; text: string } | null>(null);

  useEffect(() => { loadCatalog().catch(e => setMsg({ kind: 'error', text: e.message })); }, [loadCatalog]);

  const current = (pid: number) => levels?.[pid] ?? 0;

  const add = (product: CatalogProduct, packId?: number) => {
    setEntries(list => {
      const i = list.findIndex(e => e.product.id === product.id);
      const e: Entry = i >= 0 ? { ...list[i], counts: { ...list[i].counts } } : { product, counts: {} };
      if (packId) e.counts[packId] = String(parseNum(e.counts[packId]) + 1).replace('.', ',');
      e.flash = Date.now();
      const rest = list.filter((_, k) => k !== i);
      return [e, ...rest]; // le dernier produit touché remonte en haut
    });
  };

  const onCode = async (code: string) => {
    const hit = await lookup(code);
    if (!hit) return { ok: false, text: `Code inconnu : ${code}` };
    add(hit.product, hit.pack.id);
    return { ok: true, text: `${hit.product.name} : +1 ${packLabel(hit.pack, hit.product).toLowerCase()}` };
  };

  const setCount = (pid: number, key: string, v: string) =>
    setEntries(list => list.map(e => e.product.id === pid ? { ...e, counts: { ...e.counts, [key]: v } } : e));

  const remove = (pid: number) => setEntries(list => list.filter(e => e.product.id !== pid));

  const save = () => {
    if (!entries.length) return;
    const n = entries.length;
    Alert.alert(
      isInitial ? 'Enregistrer le stock initial' : 'Enregistrer l\'inventaire',
      `${n} produit(s) dans « ${name} ». La quantité comptée remplacera la quantité actuelle.`,
      [
        { text: 'Annuler', style: 'cancel' },
        {
          text: 'Enregistrer', onPress: async () => {
            setBusy(true); setMsg(null);
            try {
              const quantities: Record<string, number> = {};
              entries.forEach(e => { quantities[e.product.id] = Math.round(total(e) * 100) / 100; });
              const r = await api<{ message: string }>('/stock/adjust', { method: 'POST', body: { stock_id: Number(id), quantities, notes } });
              setMsg({ kind: 'success', text: r.message });
              setEntries([]); setNotes('');
              reload();
            } catch (e: any) {
              setMsg({ kind: 'error', text: e.message });
            } finally { setBusy(false); }
          },
        },
      ],
    );
  };

  const title = isInitial ? 'Stock initial' : 'Inventaire';

  return (
    <>
      <Stack.Screen options={{ title, headerStyle: { backgroundColor: isInitial ? colors.primary : colors.warning } }} />
      {!levels && !loadError ? <Loading /> : (
        <View style={{ flex: 1 }}>
          <FormScroll>
            <Text style={st.where}><Ionicons name="business-outline" size={14} /> {name}</Text>
            {loadError && <Notice kind="error" text={loadError} />}
            {msg && <Notice kind={msg.kind} text={msg.text} onClose={() => setMsg(null)} />}

            <View style={st.tools}>
              <Pressable onPress={() => setScan(true)} style={({ pressed }) => [st.tool, { backgroundColor: colors.primary }, pressed && { opacity: 0.85 }]}>
                <Ionicons name="barcode-outline" size={30} color="#fff" />
                <Text style={st.toolText}>Scanner</Text>
              </Pressable>
              <Pressable onPress={() => setPick(true)} style={({ pressed }) => [st.tool, st.toolAlt, pressed && { opacity: 0.85 }]}>
                <Ionicons name="search" size={28} color={colors.primary} />
                <Text style={[st.toolText, { color: colors.primary }]}>Chercher</Text>
              </Pressable>
            </View>

            {!entries.length ? (
              <Empty
                icon={isInitial ? 'archive-outline' : 'clipboard-outline'}
                title="Aucun produit compté"
                text={isInitial
                  ? 'Scannez les cartons et bocaux du magasin, ou cherchez un produit, puis indiquez ce qu\'il y a.'
                  : 'Scannez ou cherchez un produit, comptez ce qu\'il y a vraiment : l\'écart avec le stock sera corrigé.'}
              />
            ) : entries.map(e => {
              const p = e.product;
              const t = total(e);
              const cur = current(p.id);
              const diff = Math.round((t - cur) * 100) / 100;
              const d = displayUnit(p.unit);
              return (
                <Card key={p.id} style={[{ gap: 10 }, e.flash && Date.now() - e.flash < 1200 ? { borderColor: colors.primary, borderWidth: 2 } : null]}>
                  <View style={st.head}>
                    <View style={{ flex: 1 }}>
                      <Text style={st.name}>{p.name}</Text>
                      {p.summary ? <Text style={st.sub}>{p.summary}</Text> : null}
                      <Text style={st.sub}>En stock actuellement : <Text style={{ fontWeight: '800', color: colors.text }}>{fmtQty(cur, p.unit)}</Text></Text>
                    </View>
                    <Pressable hitSlop={10} onPress={() => remove(p.id)}><Ionicons name="trash-outline" size={22} color={colors.danger} /></Pressable>
                  </View>

                  {p.packagings.filter(x => x.qty > 0).map(x => (
                    <View key={x.id} style={st.line}>
                      <View style={{ flex: 1 }}>
                        <Text style={st.lineName}>{packLabel(x, p)}</Text>
                        <Text style={st.sub}>1 = {fmtQty(x.qty, p.unit)}</Text>
                      </View>
                      <Stepper value={e.counts[x.id] ?? ''} onChange={v => setCount(p.id, String(x.id), v)} suffix={plural(x.name, Math.max(parseNum(e.counts[x.id]), 2))} width={170} />
                    </View>
                  ))}
                  <View style={st.line}>
                    <View style={{ flex: 1 }}>
                      <Text style={st.lineName}>En vrac</Text>
                      <Text style={st.sub}>Reste ouvert, au poids</Text>
                    </View>
                    <Stepper value={e.counts[BULK] ?? ''} onChange={v => setCount(p.id, BULK, v)} suffix={d.label} width={170} />
                  </View>

                  <View style={st.total}>
                    <Text style={st.totalLbl}>Total compté</Text>
                    <Text style={st.totalVal}>{fmtQty(t, p.unit)}</Text>
                  </View>
                  {cur !== 0 || !isInitial ? (
                    <Text style={[st.diff, { color: diff === 0 ? colors.muted : diff > 0 ? colors.success : colors.danger }]}>
                      {diff === 0 ? 'Aucun écart' : `Écart : ${diff > 0 ? '+' : '−'}${fmtQty(Math.abs(diff), p.unit)}`}
                    </Text>
                  ) : null}
                  {isInitial && cur !== 0 && <Notice kind="warning" text={`Déjà ${fmtQty(cur, p.unit)} en stock : la quantité comptée la remplacera.`} />}
                </Card>
              );
            })}

            {entries.length > 0 && (
              <Field label="Remarque (facultatif)" value={notes} onChangeText={setNotes} placeholder={isInitial ? 'Stock initial' : 'Inventaire de fin de mois'} />
            )}
          </FormScroll>

          {entries.length > 0 && (
            <BottomBar>
              <Button title="Vider" variant="secondary" onPress={() => Alert.alert('Vider la liste ?', '', [{ text: 'Non' }, { text: 'Vider', style: 'destructive', onPress: () => setEntries([]) }])} />
              <Button title={`Enregistrer (${entries.length})`} icon="checkmark-done" variant="success" big loading={busy} onPress={save} style={{ flex: 1 }} />
            </BottomBar>
          )}
        </View>
      )}

      <Scanner visible={scan} onClose={() => setScan(false)} onCode={onCode} title={title} />
      <ProductPicker
        visible={pick}
        onClose={() => setPick(false)}
        onPick={p => { add(p); setPick(false); }}
        extra={p => levels?.[p.id] ? `En stock : ${fmtQty(levels[p.id], p.unit)}` : null}
      />
    </>
  );
}

const st = StyleSheet.create({
  where: { fontSize: 14, color: colors.muted, fontWeight: '600' },
  tools: { flexDirection: 'row', gap: 10 },
  tool: { flex: 1, height: 84, borderRadius: radius.lg, alignItems: 'center', justifyContent: 'center', gap: 4 },
  toolAlt: { backgroundColor: '#fff', borderWidth: 2, borderColor: colors.primarySoft },
  toolText: { color: '#fff', fontSize: 16, fontWeight: '800' },
  head: { flexDirection: 'row', gap: 10 },
  name: { fontSize: 17, fontWeight: '800', color: colors.text },
  sub: { fontSize: 13, color: colors.muted, marginTop: 1 },
  line: { flexDirection: 'row', alignItems: 'center', gap: 10, paddingTop: 8, borderTopWidth: 1, borderColor: colors.border },
  lineName: { fontSize: 15, fontWeight: '700', color: colors.text },
  total: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', backgroundColor: colors.successSoft, borderRadius: radius.md, padding: 10 },
  totalLbl: { fontSize: 14, fontWeight: '700', color: colors.success },
  totalVal: { fontSize: 20, fontWeight: '800', color: colors.success },
  diff: { fontSize: 14, fontWeight: '700', textAlign: 'right' },
});
