import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { colors } from '@/lib/theme';

export type ChipItem = { key: string | number; label: string; count?: number | null; urgent?: boolean };

/** Rangée de choix qui défile horizontalement (magasin, fournisseur, filtre…), avec un compteur facultatif. */
export function Chips({ items, value, onChange, color = colors.primary, big }: {
  items: ChipItem[]; value: string | number | null; onChange: (k: string | number) => void; color?: string; big?: boolean;
}) {
  return (
    <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 8 }} keyboardShouldPersistTaps="handled">
      {items.map(o => {
        const on = String(value ?? '') === String(o.key);
        const n = o.count ?? 0;
        return (
          <Pressable key={String(o.key)} onPress={() => onChange(o.key)}
            style={[st.chip, big && { height: 40 }, on && { backgroundColor: color, borderColor: color }]}>
            <Text style={[st.text, on && { color: '#fff' }]}>{o.label}</Text>
            {n > 0 && (
              <View style={[st.count, o.urgent && !on && { backgroundColor: color }, on && { backgroundColor: '#fff' }]}>
                <Text style={[st.countText, o.urgent && !on && { color: '#fff' }, on && { color }]}>{n}</Text>
              </View>
            )}
          </Pressable>
        );
      })}
    </ScrollView>
  );
}

const st = StyleSheet.create({
  chip: { flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: 14, height: 38, borderRadius: 20, backgroundColor: '#fff', borderWidth: 1, borderColor: colors.border },
  text: { fontSize: 14, fontWeight: '700', color: colors.text },
  count: { minWidth: 22, height: 22, borderRadius: 11, paddingHorizontal: 6, alignItems: 'center', justifyContent: 'center', backgroundColor: colors.bg },
  countText: { fontSize: 12, fontWeight: '800', color: colors.muted },
});
