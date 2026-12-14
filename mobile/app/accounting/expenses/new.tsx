import { Stack, useRouter } from 'expo-router';
import { useEffect, useState } from 'react';
import { Alert, View } from 'react-native';
import { BottomBar } from '@/components/BottomBar';
import { Chips } from '@/components/Chips';
import { FormScroll } from '@/components/FormScroll';
import { money } from '@/components/PurchaseCards';
import { Button, Field, Loading, Notice, SectionTitle } from '@/components/ui';
import { api } from '@/lib/api';
import { parseNum } from '@/lib/format';
import { colors } from '@/lib/theme';
import type { ExpensesPage } from '@/lib/types';

const iso = (offset: number) => { const d = new Date(); d.setDate(d.getDate() + offset); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };
/** « 05/12/2026 » → « 2026-12-05 » (null si la date n'est pas valide). */
const parseFr = (s: string) => {
  const m = s.trim().match(/^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$/);
  if (!m) return null;
  const d = new Date(Number(m[3]), Number(m[2]) - 1, Number(m[1]));
  return d.getDate() === Number(m[1]) ? `${m[3]}-${m[2].padStart(2, '0')}-${m[1].padStart(2, '0')}` : null;
};

/** Nouvelle dépense payée : type, montant, moyen de paiement, date. L'écriture comptable est passée automatiquement. */
export default function NewExpense() {
  const router = useRouter();
  const [form, setForm] = useState<ExpensesPage | null>(null);
  const [typeId, setTypeId] = useState<number | null>(null);
  const [amount, setAmount] = useState('');
  const [method, setMethod] = useState<number | null>(null);
  const [day, setDay] = useState<string>(iso(0));
  const [other, setOther] = useState('');
  const [notes, setNotes] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    api<ExpensesPage>('/accounting/expenses').then(f => {
      setForm(f);
      setMethod(f.payment_types.find(t => /esp[eè]ces/i.test(t.name))?.id ?? f.payment_types[0]?.id ?? null);
    }).catch(e => setError(e.message));
  }, []);

  const pickType = (id: number) => {
    setTypeId(id);
    const t = form?.types.find(x => x.id === id);
    if (t?.is_fixed_amount && t.fixed_amount) setAmount(String(parseNum(t.fixed_amount)));
  };

  const date = day === 'other' ? parseFr(other) : day;

  const submit = async () => {
    if (!typeId) { setError('Choisissez le type de dépense.'); return; }
    if (parseNum(amount) <= 0) { setError('Indiquez le montant.'); return; }
    if (!method) { setError('Choisissez le moyen de paiement.'); return; }
    if (!date) { setError('Date invalide : écrivez-la comme 05/12/2026.'); return; }
    setBusy(true); setError(null);
    try {
      const r = await api<{ message: string }>('/accounting/expenses', {
        method: 'POST',
        body: { expense_type_id: typeId, payment_type_id: method, amount: parseNum(amount), payment_date: date, notes: notes.trim() || null },
      });
      Alert.alert('Dépense enregistrée', r.message, [{ text: 'OK', onPress: () => router.back() }]);
    } catch (e: any) { setError(e.message); } finally { setBusy(false); }
  };

  return (
    <>
      <Stack.Screen options={{ title: 'Nouvelle dépense', headerStyle: { backgroundColor: colors.purchases } }} />
      {!form && !error ? <Loading /> : (
        <View style={{ flex: 1 }}>
          <FormScroll>
            {error && <Notice kind="error" text={error} onClose={() => setError(null)} />}
            {form && !form.types.length && <Notice kind="warning" text="Aucun type de dépense : créez-les d'abord sur le site (Comptabilité → Dépenses)." />}

            <SectionTitle>Type de dépense</SectionTitle>
            <Chips big color={colors.purchases} value={typeId} onChange={v => pickType(Number(v))}
              items={(form?.types ?? []).map(t => ({ key: t.id, label: t.name }))} />

            <Field label="Montant" value={amount} onChangeText={v => setAmount(v.replace(/[^0-9.,]/g, ''))}
              keyboardType="decimal-pad" suffix="MRU" placeholder="0" inputStyle={{ fontSize: 22, fontWeight: '800' }} />

            <SectionTitle>Payé par</SectionTitle>
            <Chips big color={colors.accounting} value={method} onChange={v => setMethod(Number(v))}
              items={(form?.payment_types ?? []).map(t => ({ key: t.id, label: t.name }))} />

            <SectionTitle>Date du paiement</SectionTitle>
            <Chips big color={colors.primary} value={day} onChange={v => setDay(String(v))}
              items={[{ key: iso(0), label: 'Aujourd\'hui' }, { key: iso(-1), label: 'Hier' }, { key: iso(-2), label: 'Avant-hier' }, { key: 'other', label: 'Autre date' }]} />
            {day === 'other' && (
              <Field value={other} onChangeText={setOther} placeholder="JJ/MM/AAAA" keyboardType="numbers-and-punctuation"
                error={other && !parseFr(other) ? 'Exemple : 05/12/2026' : null} />
            )}

            <Field label="Remarque (facultatif)" value={notes} onChangeText={setNotes} placeholder="Ex : facture SOMELEC de novembre" multiline />
          </FormScroll>
          <BottomBar>
            <Button title={`Enregistrer${parseNum(amount) > 0 ? ` ${money(parseNum(amount))}` : ''}`} icon="checkmark-circle" big
              style={{ flex: 1, backgroundColor: colors.purchases }} loading={busy} onPress={submit} />
          </BottomBar>
        </View>
      )}
    </>
  );
}
