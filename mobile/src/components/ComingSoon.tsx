import Ionicons from '@expo/vector-icons/Ionicons';
import * as Linking from 'expo-linking';
import { ScrollView, StyleSheet, Text, View } from 'react-native';
import { useSession } from '@/lib/session';
import { colors } from '@/lib/theme';
import { Button, Card, type IconName } from './ui';

/** Module en cours d'intégration : ce qui arrive, et accès au site en attendant. */
export function ComingSoon({ icon, color, title, items, webPath }: { icon: IconName; color: string; title: string; items: string[]; webPath: string }) {
  const { server } = useSession();
  return (
    <ScrollView contentContainerStyle={st.body}>
      <View style={[st.icon, { backgroundColor: color }]}><Ionicons name={icon} size={40} color="#fff" /></View>
      <Text style={st.title}>{title}</Text>
      <Text style={st.text}>Les écrans de ce module arrivent dans la prochaine version de l'application.</Text>
      <Card style={{ gap: 10, alignSelf: 'stretch' }}>
        {items.map(i => (
          <View key={i} style={st.row}>
            <Ionicons name="checkmark-circle-outline" size={20} color={color} />
            <Text style={st.item}>{i}</Text>
          </View>
        ))}
      </Card>
      <Button title="Ouvrir sur le site en attendant" icon="open-outline" variant="secondary" onPress={() => Linking.openURL(server + webPath)} style={{ alignSelf: 'stretch' }} />
    </ScrollView>
  );
}

const st = StyleSheet.create({
  body: { padding: 20, gap: 14, alignItems: 'center', maxWidth: 700, width: '100%', alignSelf: 'center' },
  icon: { width: 80, height: 80, borderRadius: 24, alignItems: 'center', justifyContent: 'center', marginTop: 10 },
  title: { fontSize: 24, fontWeight: '800', color: colors.text },
  text: { fontSize: 15, color: colors.muted, textAlign: 'center' },
  row: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  item: { flex: 1, fontSize: 15, color: colors.text },
});
