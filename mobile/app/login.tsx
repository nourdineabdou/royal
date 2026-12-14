import Ionicons from '@expo/vector-icons/Ionicons';
import { useRef, useState } from 'react';
import { Pressable, StyleSheet, Text, View, type TextInputInstance } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { FormScroll } from '@/components/FormScroll';
import { Button, Field, Notice } from '@/components/ui';
import { useSession } from '@/lib/session';
import { colors, radius } from '@/lib/theme';

export default function Login() {
  const { login, server: savedServer } = useSession();
  const [server, setServer] = useState(savedServer);
  const [showServer, setShowServer] = useState(!savedServer);
  const [id, setId] = useState('');
  const [password, setPassword] = useState('');
  const [hide, setHide] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const pwdRef = useRef<TextInputInstance>(null);

  const submit = async () => {
    if (!server.trim()) { setShowServer(true); setError('Indiquez l\'adresse du serveur (ex : gestion.complexroyal.com).'); return; }
    if (!id.trim() || !password) { setError('Tapez votre identifiant et votre mot de passe.'); return; }
    setBusy(true); setError(null);
    try {
      await login(server, id.trim(), password);
    } catch (e: any) {
      setError(e?.message || 'Connexion impossible.');
    } finally {
      setBusy(false);
    }
  };

  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: colors.primary }} edges={['top']}>
      <FormScroll style={{ backgroundColor: colors.bg }} contentContainerStyle={{ padding: 0 }}>
        <View style={st.hero}>
          <View style={st.logo}><Ionicons name="business" size={40} color={colors.primary} /></View>
          <Text style={st.brand}>Complex Royal</Text>
          <Text style={st.tag}>Stock · Achats · Comptabilité · Cuisine</Text>
        </View>

        <View style={st.form}>
          <Text style={st.h1}>Connexion</Text>
          {error && <Notice kind="error" text={error} onClose={() => setError(null)} />}
          <Field
            label="Nom d'utilisateur ou e-mail"
            value={id}
            onChangeText={setId}
            autoCapitalize="none"
            autoCorrect={false}
            autoComplete="username"
            returnKeyType="next"
            onSubmitEditing={() => pwdRef.current?.focus()}
            placeholder="ex : tandia"
          />
          <View>
            <Field
              ref={pwdRef}
              label="Mot de passe"
              value={password}
              onChangeText={setPassword}
              secureTextEntry={hide}
              autoComplete="password"
              returnKeyType="go"
              onSubmitEditing={submit}
              placeholder="••••••••"
            />
            <Pressable onPress={() => setHide(h => !h)} style={st.eye} hitSlop={10}>
              <Ionicons name={hide ? 'eye-outline' : 'eye-off-outline'} size={22} color={colors.muted} />
            </Pressable>
          </View>

          {showServer ? (
            <Field
              label="Adresse du serveur"
              value={server}
              onChangeText={setServer}
              autoCapitalize="none"
              autoCorrect={false}
              keyboardType="url"
              placeholder="ex : gestion.complexroyal.com"
              hint="La même adresse que le site dans le navigateur."
            />
          ) : (
            <Pressable onPress={() => setShowServer(true)} style={st.serverRow}>
              <Ionicons name="server-outline" size={16} color={colors.muted} />
              <Text style={st.serverText} numberOfLines={1}>{savedServer}</Text>
              <Text style={st.change}>Changer</Text>
            </Pressable>
          )}

          <Button title="Se connecter" icon="log-in-outline" big loading={busy} onPress={submit} style={{ marginTop: 4 }} />
        </View>
      </FormScroll>
    </SafeAreaView>
  );
}

const st = StyleSheet.create({
  hero: { backgroundColor: colors.primary, alignItems: 'center', paddingTop: 28, paddingBottom: 48, gap: 6 },
  logo: { width: 76, height: 76, borderRadius: 22, backgroundColor: '#fff', alignItems: 'center', justifyContent: 'center', marginBottom: 6 },
  brand: { color: '#fff', fontSize: 26, fontWeight: '800' },
  tag: { color: '#C7D2FE', fontSize: 14 },
  form: { margin: 16, marginTop: -28, backgroundColor: '#fff', borderRadius: radius.xl, padding: 18, gap: 14, borderWidth: 1, borderColor: colors.border },
  h1: { fontSize: 20, fontWeight: '800', color: colors.text },
  eye: { position: 'absolute', right: 12, top: 38 },
  serverRow: { flexDirection: 'row', alignItems: 'center', gap: 6 },
  serverText: { flex: 1, color: colors.muted, fontSize: 13 },
  change: { color: colors.primary, fontWeight: '700', fontSize: 13 },
});
