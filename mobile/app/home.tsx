import Ionicons from '@expo/vector-icons/Ionicons';
import { useRouter } from 'expo-router';
import { useCallback, useState } from 'react';
import { Alert, Pressable, RefreshControl, ScrollView, StyleSheet, Text, useWindowDimensions, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import type { IconName } from '@/components/ui';
import { useSession } from '@/lib/session';
import { colors, radius } from '@/lib/theme';
import type { Module } from '@/lib/types';

const ROUTES: Record<string, string> = { stock: '/stock', purchases: '/purchases', accounting: '/accounting', kitchen: '/kitchen' };
const SUBTITLES: Record<string, string> = {
  stock: 'Magasins, sorties, inventaire',
  purchases: 'Demandes, commandes, réceptions',
  accounting: 'Journal, soldes, factures',
  kitchen: 'Demandes et remises cuisine',
};

export default function Home() {
  const { user, logout, refreshUser } = useSession();
  const router = useRouter();
  const { width } = useWindowDimensions();
  const [refreshing, setRefreshing] = useState(false);
  const cols = width >= 900 ? 4 : width >= 600 ? 3 : 2;
  const gap = 12;
  const tile = (Math.min(width, 1100) - 32 - gap * (cols - 1)) / cols;

  const onRefresh = useCallback(async () => {
    setRefreshing(true);
    try { await refreshUser(); } catch { /* hors ligne */ } finally { setRefreshing(false); }
  }, [refreshUser]);

  if (!user) return null;
  const mobile = user.modules.filter(m => m.mobile);
  const soon = user.modules.filter(m => !m.mobile);

  const open = (m: Module) => {
    if (!m.mobile) { Alert.alert(m.title, 'Ce module n\'est pas encore disponible sur l\'application. Utilisez le site.'); return; }
    if (!m.allowed) { Alert.alert(m.title, 'Votre compte n\'a pas accès à ce module.'); return; }
    router.push(ROUTES[m.key] as any);
  };

  const confirmLogout = () => Alert.alert('Déconnexion', 'Se déconnecter de l\'application ?', [
    { text: 'Annuler', style: 'cancel' },
    { text: 'Se déconnecter', style: 'destructive', onPress: logout },
  ]);

  const Tile = ({ m }: { m: Module }) => {
    const off = !m.mobile || !m.allowed;
    return (
      <Pressable onPress={() => open(m)} style={({ pressed }) => [st.tile, { width: tile }, off && st.off, pressed && { transform: [{ scale: 0.97 }] }]}>
        <View style={[st.iconBox, { backgroundColor: off ? '#E2E8F0' : m.color }]}>
          <Ionicons name={m.icon as IconName} size={28} color={off ? colors.faint : '#fff'} />
        </View>
        <Text style={[st.tileTitle, off && { color: colors.faint }]} numberOfLines={1}>{m.title}</Text>
        <Text style={st.tileSub} numberOfLines={2}>
          {!m.mobile ? 'Bientôt sur mobile' : !m.allowed ? 'Pas d\'accès' : SUBTITLES[m.key]}
        </Text>
        {off && <Ionicons name={m.mobile ? 'lock-closed' : 'time-outline'} size={16} color={colors.faint} style={st.corner} />}
      </Pressable>
    );
  };

  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: colors.primary }} edges={['top']}>
      <View style={st.head}>
        <View style={{ flex: 1 }}>
          <Text style={st.hello}>Bonjour,</Text>
          <Text style={st.name} numberOfLines={1}>{user.name}</Text>
        </View>
        <Pressable onPress={() => router.push('/password')} style={st.headBtn} hitSlop={6}><Ionicons name="key-outline" size={20} color="#fff" /></Pressable>
        <Pressable onPress={confirmLogout} style={st.headBtn} hitSlop={6}><Ionicons name="log-out-outline" size={22} color="#fff" /></Pressable>
      </View>
      <ScrollView
        style={{ backgroundColor: colors.bg }}
        contentContainerStyle={st.body}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={onRefresh} />}
      >
        <Text style={st.section}>Modules</Text>
        <View style={[st.grid, { gap }]}>{mobile.map(m => <Tile key={m.key} m={m} />)}</View>
        <Text style={[st.section, { marginTop: 20 }]}>Bientôt sur mobile</Text>
        <View style={[st.grid, { gap }]}>{soon.map(m => <Tile key={m.key} m={m} />)}</View>
      </ScrollView>
    </SafeAreaView>
  );
}

const st = StyleSheet.create({
  head: { flexDirection: 'row', alignItems: 'center', gap: 8, paddingHorizontal: 16, paddingVertical: 14, backgroundColor: colors.primary },
  hello: { color: '#C7D2FE', fontSize: 14 },
  name: { color: '#fff', fontSize: 22, fontWeight: '800' },
  headBtn: { width: 42, height: 42, borderRadius: 21, backgroundColor: 'rgba(255,255,255,0.15)', alignItems: 'center', justifyContent: 'center' },
  body: { padding: 16, paddingBottom: 40, maxWidth: 1100, width: '100%', alignSelf: 'center' },
  section: { fontSize: 13, fontWeight: '800', color: colors.muted, textTransform: 'uppercase', letterSpacing: 0.5, marginBottom: 10 },
  grid: { flexDirection: 'row', flexWrap: 'wrap' },
  tile: { backgroundColor: '#fff', borderRadius: radius.xl, padding: 16, borderWidth: 1, borderColor: colors.border, minHeight: 150 },
  off: { backgroundColor: '#F8FAFC' },
  iconBox: { width: 54, height: 54, borderRadius: 16, alignItems: 'center', justifyContent: 'center', marginBottom: 12 },
  tileTitle: { fontSize: 17, fontWeight: '800', color: colors.text },
  tileSub: { fontSize: 13, color: colors.muted, marginTop: 4 },
  corner: { position: 'absolute', top: 14, right: 14 },
});
