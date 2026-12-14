import { useState } from 'react';
import { FormScroll } from '@/components/FormScroll';
import { Button, Card, Field, Notice } from '@/components/ui';
import { api } from '@/lib/api';
import { useSession } from '@/lib/session';
import type { User } from '@/lib/types';

/** Changement du mot de passe (obligatoire après un mot de passe provisoire). */
export default function Password() {
  const { user, setUser, logout } = useSession();
  const [current, setCurrent] = useState('');
  const [next, setNext] = useState('');
  const [confirm, setConfirm] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [done, setDone] = useState(false);

  const submit = async () => {
    setBusy(true); setError(null);
    try {
      const r = await api<{ user: User }>('/password', { method: 'POST', body: { current_password: current, password: next, password_confirmation: confirm } });
      setDone(true);
      setUser(r.user);
    } catch (e: any) {
      setError(e.message);
    } finally {
      setBusy(false);
    }
  };

  return (
    <FormScroll>
      {user?.must_change_password && <Notice kind="warning" text="Votre mot de passe est provisoire : choisissez-en un nouveau pour continuer." />}
      {error && <Notice kind="error" text={error} />}
      {done && <Notice kind="success" text="Mot de passe changé." />}
      <Card style={{ gap: 14 }}>
        <Field label="Mot de passe actuel" value={current} onChangeText={setCurrent} secureTextEntry />
        <Field label="Nouveau mot de passe" value={next} onChangeText={setNext} secureTextEntry hint="Au moins 6 caractères." />
        <Field label="Confirmer le nouveau mot de passe" value={confirm} onChangeText={setConfirm} secureTextEntry returnKeyType="done" onSubmitEditing={submit} />
        <Button title="Enregistrer" icon="checkmark" big loading={busy} onPress={submit} />
      </Card>
      {user?.must_change_password && <Button title="Se déconnecter" variant="ghost" onPress={logout} />}
    </FormScroll>
  );
}
