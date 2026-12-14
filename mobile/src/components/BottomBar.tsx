import type { ReactNode } from 'react';
import { StyleSheet, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { colors } from '@/lib/theme';
import { useKeyboardHeight } from './FormScroll';

/** Barre d'action fixée en bas ; masquée quand le clavier est ouvert pour laisser la place au champ. */
export function BottomBar({ children }: { children: ReactNode }) {
  const kb = useKeyboardHeight();
  const insets = useSafeAreaInsets();
  if (kb > 0) return null;
  return <View style={[st.bar, { paddingBottom: Math.max(insets.bottom, 12) }]}>{children}</View>;
}

const st = StyleSheet.create({
  bar: { flexDirection: 'row', gap: 10, paddingHorizontal: 16, paddingTop: 12, backgroundColor: '#fff', borderTopWidth: 1, borderColor: colors.border },
});
